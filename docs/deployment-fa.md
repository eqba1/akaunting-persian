# استقرار، ساخت مدیر و Google Authenticator

این راهنما برای سرور مستقل Debian 12، Nginx، PHP 8.2-FPM و MySQL 8 نوشته شده است. مسیر نمونه `/var/www/akaunting-fa` و دامنه نمونه `accounting.example.com` را جایگزین کنید. سرور واقعی در این کار در دسترس نبود؛ استقرار این تنظیمات روی سرور انجام نشده است. Docker Compose فعلی پروژه برای توسعه است و از PHP built-in server و رمزهای آزمایشی استفاده می‌کند؛ آن را عیناً روی اینترنت اجرا نکنید.

## ۱. آماده‌سازی

روی سیستم دارای مخزن PHP 8.2:

```sh
sudo apt-get update
sudo apt-get install nginx php8.2-fpm php8.2-cli php8.2-bcmath php8.2-curl php8.2-gd php8.2-intl php8.2-mbstring php8.2-mysql php8.2-xml php8.2-zip unzip
```

Composer 2 و MySQL 8 را نصب کنید. در MySQL یک دیتابیس UTF8MB4 و کاربر مختص همان دیتابیس بسازید؛ اتصال MySQL را عمومی نکنید. سورس همین نسخه، `composer.lock`، ماژول‌های سفارشی و فایل‌های ساخته‌شده `public/css` و `public/js` را منتقل کنید. `.env.e2e`، دیتابیس آزمایش، `tests/e2e/.runtime`، گزارش‌ها و فایل‌های شخصی را منتقل نکنید. ساخت asset روی سرور لازم نیست اگر فایل‌های build همین نسخه همراه release هستند.

```sh
cd /var/www/akaunting-fa
cp .env.example .env  # فقط نصب تازه؛ فایل موجود را بازنویسی نکنید
composer install --no-dev --prefer-dist --no-interaction --no-scripts --optimize-autoloader
composer check-platform-reqs --no-dev
php artisan package:discover --ansi
mkdir -p storage/fonts storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/temp/mpdf
sudo chgrp -R www-data storage bootstrap/cache
sudo chmod -R g+rwX storage bootstrap/cache
sudo chgrp www-data .env
sudo chmod 660 .env
```

مقادیر مهم `.env`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://accounting.example.com
APP_INSTALLED=false
APP_LOCALE=fa-IR
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=akaunting
DB_USERNAME=akaunting
DB_PASSWORD="رمز اختصاصی دیتابیس"
DB_PREFIX=ak_
SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
QUEUE_AFTER_COMMIT=true
```

کلید `APP_KEY` در نصب تازه ایجاد می‌شود. هنگام انتقال نصب موجود، **همان APP_KEY و همان DB_PREFIX قبلی** را نگه دارید؛ تغییر کلید، رمزگشایی secretهای TOTP و کلیدهای سرویس را خراب می‌کند. `.env` و نسخه پشتیبان کلید باید خصوصی باشند.

## ۲. وب‌سرور و نصب نخستین مدیر

گواهی معتبر HTTPS برای دامنه بگیرید. فایل `deploy/nginx.conf.example` را با دامنه، مسیر پروژه، گواهی و socket PHP سرور تطبیق دهید و در sites-enabled فعال کنید. ریشه وب عمداً `public` است؛ rewrite مربوط به `/public/` برای URLهای asset این فورک لازم است.

```sh
sudo nginx -t
sudo systemctl reload nginx
```

تا پایان نصب، دسترسی را به IP خودتان محدود کنید. در مرورگر `https://accounting.example.com/install` را باز کنید. مراحل زبان، دیتابیس و تنظیمات شرکت را تکمیل کنید؛ در مرحله تنظیمات، ایمیل و رمز **اولین مدیر** را وارد کنید. نصاب همان‌جا شرکت، مجوزها و کاربر مدیر را ایجاد می‌کند. از نصب دوباره یا `migrate:fresh` روی دیتابیس موجود استفاده نکنید.

پس از نصب، `APP_INSTALLED=true`، `APP_DEBUG=false` و APP_URL صحیح را کنترل کنید و نوشتن وب‌سرور روی `.env` را ببندید:

```sh
sudo chmod 640 .env
php artisan migrate --force
php artisan view:clear
php artisan queue:restart
```

در این فورک `env()` بیرون از config نیز استفاده شده است؛ `config:cache` را بدون اصلاح و تست این مسیرها اجرا نکنید. `route:cache` هم در این راهنما فرض نشده است.

برای مدیر دوم: با مدیر اول وارد شوید ← منوی پروفایل ← کاربران ← افزودن کاربر؛ نقش **مدیر (admin)**، شرکت‌های مجاز، ایمیل، رمز و وضعیت فعال را تعیین کنید. فرمان `user:seed` سازنده مدیر جدید نیست. رمز را در آرگومان shell یا history قرار ندهید.

## ۳. صف و زمان‌بندی

پس از migration، وجود جدول jobs را کنترل کنید. فایل `deploy/queue.service.example` را در `/etc/systemd/system/akaunting-queue.service` نصب کنید:

```sh
sudo systemctl daemon-reload
sudo systemctl enable --now akaunting-queue
sudo systemctl status akaunting-queue --no-pager
```

timeout پردازش ۶۰ ثانیه است و از retry_after=90 دیتابیس کمتر است. Worker با پایان یک ساعت یا `queue:restart` توسط systemd دوباره اجرا می‌شود. کرون برای کاربر `www-data`:

```cron
* * * * * PHP_BIN=/usr/bin/php /bin/bash /var/www/akaunting-fa/deploy/run-scheduler.sh
```

اسکریپت Cron خروجی فرمان را به `scheduler.log` با سقف حجمی می‌فرستد و وضعیت خطای فرمان را حفظ می‌کند. در cPanel نیز همین فرمان را در بخش Cron Jobs بگذارید و `PHP_BIN` و مسیر پروژه را با مسیر واقعی هاست جایگزین کنید.

لاگ اصلی و لاگ Cron هرکدام حداکثر ۱۰ مگابایت برای فایل فعال و ۷ فایل قبلی دارند (حداکثر ۸۰ مگابایت برای هر منبع). مقدارها با `LOG_MAX_FILE_MB=10` و `LOG_MAX_FILES=7` در `.env` قابل تغییرند؛ `LOG_CHANNEL=bounded` و `LOG_LEVEL=warning` را نیز در محیط تولید تنظیم کنید. فایل‌های قدیمی بزرگ‌تر از سقف در نخستین نوشتن تا آخرین اندازهٔ مجاز کوچک می‌شوند؛ اگر سابقهٔ قدیمی لازم است پیش از استقرار از آن نسخه بگیرید. پس از تغییر تنظیمات، `php artisan config:clear` و برای workerها `php artisan queue:restart` را اجرا کنید. لاگ‌های Apache، PHP-FPM و سیستم خارج از برنامه‌اند و سیاست چرخش آن‌ها باید روی خود هاست تنظیم شود.

پشتیبان‌گیری دیتابیس، storage خصوصی و APP_KEY را انجام دهید. ساعت سرور با NTP همگام باشد؛ TOTP به ساعت دقیق نیاز دارد.

## ۴. Google Authenticator مدیر

این قابلیت TOTP است و Google OAuth یا client id نیاز ندارد. در منوی پروفایل «احراز هویت دومرحله‌ای»، یا لینک Google Authenticator داخل ویرایش پروفایل خودتان، وارد شوید. مسیر مستقیم برای شرکت ۱:

`https://accounting.example.com/1/auth/two-factor`

رمز فعلی را وارد کنید، QR را با Google Authenticator اسکن و کد شش‌رقمی را تأیید کنید. تا تأیید کد، فعال‌سازی کامل نیست. کدهای بازیابی یک‌بارمصرف را در محل امن نگه دارید. QR محلی ساخته می‌شود، secret رمزگذاری و کدهای بازیابی هش می‌شوند. تنظیم متعلق به کاربر است و بین شرکت‌های همان کاربر مشترک است.

منطق موجود و فرمان زیر با تست هدفمند بررسی می‌شوند. برای هیچ حساب واقعی در این تغییر، secret ساخته یا 2FA به‌صورت خودکار روشن/خاموش نشده است؛ تأیید گوشی صاحب حساب لازم است.

## ۵. غیرفعال‌سازی اضطراری از سرور

در پوشه پروژه با کاربر مجاز سیستم:

```sh
sudo -u www-data php artisan security:2fa-disable --user=admin@example.com --reason="Lost authenticator"
```

مشخصات هدف نمایش داده می‌شود و تأیید صریح می‌خواهد. در اجرای بدون ترمینال، فقط وقتی از هدف مطمئن هستید:

```sh
sudo -u www-data php artisan security:2fa-disable --user=admin@example.com --force --reason="Approved account recovery"
```

`--user` شناسه عددی یا ایمیل دقیق است. فرمان secret و کدها را باطل، نشست‌ها و remember-me را لغو و رویداد audit ثبت می‌کند؛ secret چاپ نمی‌شود. این فرمان دسترسی shell مجاز می‌خواهد و دکمه عمومی تحت وب نیست.

## ۶. به‌روزرسانی و کنترل پس از استقرار

پیش از تغییر نسخه، از دیتابیس و فایل‌های خصوصی پشتیبان بگیرید. روی staging با همان موتور دیتابیس تست کنید. سپس در پنجره نگهداری:

```sh
php artisan down
# انتقال release آزموده‌شده؛ .env و storage فعلی حفظ شوند
composer install --no-dev --prefer-dist --no-interaction --no-scripts --optimize-autoloader
php artisan package:discover
php artisan migrate --force
php artisan view:clear
php artisan queue:restart
php artisan up
```

ورود، assetها، فاکتور فروشگاهی، PDF فارسی، مسیر 2FA، صف و لینک امضاشده را بررسی کنید. `/.env` و `/composer.json` نباید محتوی فایل بدهند. برای بازگشت، release قبلی سازگار با schema را برگردانید؛ rollback کور migration مالی انجام ندهید. تنظیمات پیامک در پنل هر شرکت جدا وارد می‌شود؛ مقادیر mock محیط E2E روی تولید قرار نگیرند.

مراجع رسمی بررسی‌شده: [استقرار Laravel 10](https://laravel.com/docs/10.x/deployment)، [صف Laravel 10](https://laravel.com/docs/10.x/queues). تنظیمات مسیرها و نصاب این راهنما از کد همین مخزن استخراج شده‌اند.

## ۷. به‌روزرسانی روی هاست بدون ترمینال

پس از پشتیبان‌گیری و باز کردن فایل نسخهٔ تازه روی پروژه، در cPanel یک Cron هر دقیقه بسازید (مسیرها را عوض کنید):

    PHP_BIN=/usr/local/bin/php /bin/bash /home/USER/PROJECT/deploy/update-from-cron.sh

اسکریپت برای هر نسخه فقط یک بار اجرا می‌شود: migration، پاک کردن کش و گزارش آزمایشی تبدیل به تومان. نتیجه در `storage/logs/update-result.txt` است و با `RESULT: OK` تمام می‌شود؛ بعد Cron را حذف کنید. برای تبدیل واقعی، همان فرمان را با `toman 1` (نرخ ثبت‌شده) یا `toman 1 10` (ده ریال برابر یک تومان) در انتها اجرا کنید.
