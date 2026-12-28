# Akaunting، نسخهٔ فارسی

An unofficial Persian edition of [Akaunting](https://github.com/akaunting/akaunting): right-to-left interface, Jalali dates, toman amounts, card-to-card payments, cheques, due-date calendar and SMS. It is not made or endorsed by Akaunting, Inc. The [Business Source License](LICENSE.txt) of Akaunting and its usage limits apply.

<div dir="rtl">

نسخهٔ فارسی و غیررسمی نرم‌افزار حسابداری Akaunting برای کسب‌وکارهای کوچک: رابط راست‌چین، تاریخ شمسی، مبلغ به تومان و نمای جدا برای موبایل.

![داشبورد](docs/screenshots/desktop-dashboard.png)

## امکانات

- **فروش و خرید:** فاکتور، صورت‌حساب خرید، اسناد تکرارشونده، مشتری و فروشنده
- **پرداخت مشتری:** لینک فاکتور با کارت‌به‌کارت و ارسال رسید، چک و حواله؛ هر پرداخت پس از تأیید مدیر ثبت می‌شود
- **چک:** دریافت، واگذاری، وصول، واخواست، خرج‌کردن چک و دسته‌چک
- **تقویم سررسیدها** و پیامک یادآور مدیر، یک روز پیش از سررسید
- **پیامک مشتری** با کاوه‌نگار یا IPPanel
- **گزارش‌ها:** سود و زیان، ترازنامه، جریان وجوه نقد، درآمد، هزینه و مالیات
- ورود دومرحله‌ای، برچسب پستی، API و اتصال هوش مصنوعی (MCP)

درگاه پرداخت آنلاین ندارد.

## تصویرها

همهٔ نام‌ها و مبلغ‌ها نمایشی هستند.

### دسکتاپ

| | |
|---|---|
| **فهرست فاکتورها**<br>![](docs/screenshots/desktop-invoices.png) | **فاکتور جدید**<br>![](docs/screenshots/desktop-invoice-new.png) |
| **نمای فاکتور**<br>![](docs/screenshots/desktop-invoice.png) | **لینک فاکتور برای مشتری**<br>![](docs/screenshots/desktop-customer-invoice.png) |
| **تقویم سررسیدها**<br>![](docs/screenshots/desktop-due-calendar.png) | **دریافت و پرداخت چک**<br>![](docs/screenshots/desktop-cheques.png) |
| **سود و زیان**<br>![](docs/screenshots/desktop-report-profit-loss.png) | **گزارش‌ها**<br>![](docs/screenshots/desktop-reports.png) |
| **حساب‌ها**<br>![](docs/screenshots/desktop-accounts.png) | **ورود**<br>![](docs/screenshots/desktop-login.png) |

### موبایل

| خانه | تقویم سررسیدها | تراکنش‌ها |
|---|---|---|
| ![](docs/screenshots/mobile-home.png) | ![](docs/screenshots/mobile-due-calendar.png) | ![](docs/screenshots/mobile-transactions.png) |
| **خلاصهٔ مالی** | **لینک فاکتور مشتری** | **ورود** |
| ![](docs/screenshots/mobile-summary.png) | ![](docs/screenshots/mobile-customer-invoice.png) | ![](docs/screenshots/mobile-login.png) |

## راه‌اندازی روی هاست

این مراحل برای هاست اشتراکی (cPanel یا DirectAdmin) است و روی هاست به ترمینال نیاز ندارد. برای سرور مجازی با Nginx، [راهنمای استقرار](docs/deployment-fa.md) را ببینید.

### ۱. پیش‌نیازهای هاست

- PHP نسخهٔ 8.1، 8.2 یا 8.3
- افزونه‌های PHP: <span dir="ltr">`bcmath` `ctype` `curl` `dom` `fileinfo` `gd` `intl` `json` `mbstring` `openssl` `pdo_mysql` `tokenizer` `xml` `zip`</span>
- فعال بودن توابع <span dir="ltr">`proc_open`</span> و <span dir="ltr">`proc_close`</span>
- MySQL 8 (نصب با MySQL 8.0 آزمایش شده است)
- Apache یا LiteSpeed با <span dir="ltr">`mod_rewrite`</span>
- دامنه یا زیردامنه با گواهی SSL

در cPanel نسخه و افزونه‌ها را از «Select PHP Version» یا «MultiPHP Manager» تنظیم کنید. مقدارهای پیشنهادی: <span dir="ltr">`memory_limit=256M`</span>، <span dir="ltr">`max_execution_time=300`</span>، <span dir="ltr">`upload_max_filesize=10M`</span>.

### ۲. ساخت بستهٔ نصب روی کامپیوتر خودتان

بسته‌های PHP و جاوااسکریپت ساخته‌شده در مخزن نیستند؛ فایل ZIP خود گیت‌هاب را مستقیم روی هاست نگذارید. به Git، PHP، Composer 2، Node.js 18 یا بالاتر و zip نیاز دارید (در ویندوز از WSL استفاده کنید).

</div>

```bash
git clone https://github.com/eqba1/akaunting-persian.git
cd akaunting-persian
deploy/build-release.sh
```

<div dir="rtl">

ساخت چند دقیقه طول می‌کشد و حدود ۶ گیگابایت حافظهٔ آزاد می‌خواهد. نتیجه در <span dir="ltr">`storage/app/release/akaunting-fa-<commit>.zip`</span> است.

### ۳. ساخت دیتابیس

در بخش «MySQL Databases» هاست:

1. یک دیتابیس با <span dir="ltr">`utf8mb4_unicode_ci`</span> بسازید.
2. یک کاربر با رمز قوی بسازید.
3. کاربر را با همهٔ دسترسی‌ها (All Privileges) به همان دیتابیس وصل کنید.

نام کامل دیتابیس و کاربر را یادداشت کنید؛ در cPanel معمولاً پیشوند دارند، مثل <span dir="ltr">`user_accounting`</span>.

### ۴. آپلود فایل‌ها

1. برنامه را در ریشهٔ یک دامنه یا زیردامنهٔ جدا بگذارید، مثل <span dir="ltr">`accounting.example.com`</span>، نه داخل یک زیرپوشه.
2. فایل ZIP را در پوشهٔ همان دامنه آپلود و همان‌جا Extract کنید. فایل <span dir="ltr">`index.php`</span> باید مستقیم در ریشهٔ دامنه باشد.
3. نمایش فایل‌های مخفی را روشن کنید و مطمئن شوید <span dir="ltr">`.htaccess`</span> و <span dir="ltr">`.env.example`</span> هم آنجا هستند.
4. پوشه‌های <span dir="ltr">`storage`</span> و <span dir="ltr">`bootstrap/cache`</span> باید برای PHP قابل نوشتن باشند (معمولاً 755). از 777 استفاده نکنید.
5. فایل ZIP را از هاست حذف کنید.

### ۵. نصب از مرورگر

تا پایان نصب، هر کسی که نشانی را باز کند می‌تواند آن را کامل کند؛ پس بلافاصله پس از آپلود انجامش دهید.

1. نشانی دامنه را باز کنید؛ صفحهٔ نصب خودش می‌آید. اگر پیش‌نیازی کم باشد، همان‌جا نوشته می‌شود.
2. زبان فارسی را انتخاب کنید.
3. مشخصات دیتابیس را وارد کنید. نام میزبان در بیشتر هاست‌ها <span dir="ltr">`localhost`</span> است. ساخت جدول‌ها ممکن است یکی دو دقیقه طول بکشد.
4. نام و ایمیل شرکت و ایمیل و گذرواژهٔ مدیر را وارد کنید و سپس وارد شوید.

### ۶. تنظیم فایل <span dir="ltr">`.env`</span>

در File Manager فایل <span dir="ltr">`.env`</span> را باز و این مقدارها را کنترل کنید:

</div>

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_INSTALLED=true
APP_URL=https://accounting.example.com
```

<div dir="rtl">

از <span dir="ltr">`APP_KEY`</span> و <span dir="ltr">`DB_PREFIX`</span> نسخه‌ای جای امن نگه دارید و عوضشان نکنید؛ با تغییر کلید، ورود دومرحله‌ای و کلیدهای پیامک خوانده نمی‌شوند. سپس <span dir="ltr">`https://accounting.example.com/.env`</span> را در مرورگر باز کنید: نباید محتوای فایل دیده شود.

### ۷. زمان‌بندی (Cron)

یادآورها، اسناد تکرارشونده و پیامک‌های زمان‌دار به این مرحله نیاز دارند. در «Cron Jobs» یک کار با اجرای **هر دقیقه** بسازید و مسیرها را با مسیر هاست خودتان عوض کنید:

</div>

```bash
PHP_BIN=/usr/local/bin/php /bin/bash /home/USER/accounting.example.com/deploy/run-scheduler.sh
```

<div dir="rtl">

مسیر PHP همان نسخه‌ای باشد که برای سایت انتخاب کرده‌اید؛ در cPanel معمولاً <span dir="ltr">`/opt/cpanel/ea-php82/root/usr/bin/php`</span> یا <span dir="ltr">`/usr/local/bin/php`</span> است.

### ۸. روشن‌کردن ماژول چک و حساب‌های بانکی

این ماژول در نصب تازه خاموش است. چک، دسته‌چک و شمارهٔ کارتی که مشتری روی فاکتور می‌بیند به آن نیاز دارند. ابتدا وارد برنامه شوید و مراحل راه‌اندازی را تمام کنید، سپس این Cron را برای هر دقیقه بسازید:

</div>

```bash
PHP_BIN=/usr/local/bin/php /bin/bash /home/USER/accounting.example.com/deploy/update-from-cron.sh cheques 1
```

<div dir="rtl">

اسکریپت فقط یک بار اجرا می‌شود. وقتی انتهای <span dir="ltr">`storage/logs/update-result.txt`</span> عبارت <span dir="ltr">`RESULT: OK`</span> آمد، Cron را حذف کنید. عدد ۱ شناسهٔ شرکت است که در نشانی صفحه‌ها دیده می‌شود.

### ۹. تنظیمات برنامه

- **تنظیمات ← شرکت:** نشانی، لوگو و شمارهٔ مالیاتی
- **تنظیمات ← سرویس ایمیل:** SMTP هاست، برای ارسال فاکتور و بازیابی گذرواژه
- **دریافت و پرداخت ← حساب‌های بانکی:** شمارهٔ کارت و شبایی که مشتری می‌بیند
- **تنظیمات پیامک:** کلید کاوه‌نگار یا IPPanel؛ تا کلید وارد نشود پیامکی ارسال نمی‌شود
- **منوی پروفایل ← احراز هویت دومرحله‌ای** برای حساب مدیر

### به‌روزرسانی

1. از دیتابیس، <span dir="ltr">`.env`</span> و پوشهٔ <span dir="ltr">`storage`</span> پشتیبان بگیرید.
2. بستهٔ تازه را بسازید و روی فایل‌های قبلی Extract کنید. <span dir="ltr">`.env`</span> و فایل‌های آپلودشده در بسته نیستند و سر جایشان می‌مانند.
3. این Cron را برای هر دقیقه بسازید:

</div>

```bash
PHP_BIN=/usr/local/bin/php /bin/bash /home/USER/accounting.example.com/deploy/update-from-cron.sh
```

<div dir="rtl">

4. وقتی انتهای <span dir="ltr">`storage/logs/update-result.txt`</span> عبارت <span dir="ltr">`RESULT: OK`</span> آمد، این Cron را حذف کنید.

### رفع اشکال

| نشانه | بررسی |
|---|---|
| خطای 500 یا صفحهٔ سفید | نسخه و افزونه‌های PHP، دسترسی نوشتن <span dir="ltr">`storage`</span> و فایل <span dir="ltr">`storage/logs/laravel.log`</span> |
| فقط صفحهٔ اول باز می‌شود | وجود <span dir="ltr">`.htaccess`</span> و فعال بودن <span dir="ltr">`mod_rewrite`</span> |
| پیام نبودن فایل‌های جاوااسکریپت | بسته با <span dir="ltr">`deploy/build-release.sh`</span> ساخته نشده است |
| اتصال به دیتابیس برقرار نمی‌شود | پیشوند نام دیتابیس و کاربر و دسترسی کاربر |
| یادآورها اجرا نمی‌شوند | فایل <span dir="ltr">`storage/logs/scheduler.log`</span> و مسیر PHP در Cron |

## اجرا برای توسعه

</div>

```bash
composer install
npm ci
docker compose up -d --build
php artisan test
```

<div dir="rtl">

روش ساخت جاوااسکریپت و ساختار کد در [معماری](docs/ARCHITECTURE.md)، تست‌های مرورگر در [tests/e2e](tests/e2e/README.md) و راهنماهای دیگر در [docs](docs) هستند.

## مجوز و اعتبار

کد اصلی متعلق به Akaunting, Inc. است و این نسخه با همان [Business Source License](LICENSE.txt) منتشر می‌شود. پیش از استفاده، محدودیت‌های آن را بخوانید: از جمله استفادهٔ عملیاتی با بیش از دو کاربر، یک شرکت یا هزار فاکتور، ارائهٔ آن به‌عنوان سرویس حسابداری، و انتشار با حذف نام و نشان Akaunting مجاز نیست. فونت رابط [وزیرمتن](https://github.com/rastikerdar/vazirmatn) با مجوز SIL OFL 1.1 است.

</div>
