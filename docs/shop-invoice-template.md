# قالب فاکتور فروشگاهی

قالب `shop` بر اساس تصویر مرجع اضافه شد: اطلاعات فروشنده کنار لوگوی فروشگاه، شماره و تاریخ در سمت مقابل، یک کادر خریدار، جدول خاکستری اقلام، جمع‌ها و مانده واقعی حسابداری، جای خالی امضای خریدار و فروشنده و نام کوچک فروشگاه در پایین صفحه. کادر سایت، اسناد دریافتی و بنر تبلیغاتی مرجع وجود ندارند. امضای تصویری جعلی ایجاد نشده است.

## فعال‌سازی و بازگشت

در تنظیمات ← فاکتور ← قالب، «فروشگاهی» را انتخاب و ذخیره کنید. در انتخاب قالب خود فاکتور نیز موجود است. قالب پیش‌فرض بدون درخواست تغییر داده نشده است. Migration، ماژول یا build لازم نیست. برای بازگشت، یکی از قالب‌های قبلی را انتخاب کنید؛ اطلاعات مالی تغییر نمی‌کند.

اطلاعات فروشگاه از تنظیمات شرکت جاری و اطلاعات خریدار از snapshot فاکتور خوانده می‌شود. لوگوی فروشگاه استفاده می‌شود، حتی اگر مشتری لوگوی جداگانه داشته باشد. اطلاعات خالی به داده ساختگی تبدیل نمی‌شود.

## نقاط اتصال

- `app/Traits/Documents.php`: ثبت قالب برای invoice و invoice-recurring.
- `resources/views/settings/invoice/edit.blade.php`: گزینه و پیش‌نمایش انتخاب قالب.
- `app/View/Components/Documents/Template/Shop.php` و `resources/views/components/documents/template/shop.blade.php`: رندر مشترک.
- `resources/views/sales/invoices/print_shop.blade.php`: چاپ/PDF.
- `resources/views/components/documents/show/template.blade.php`: نمایش قالب.
- `resources/views/components/documents/customer/invoice.blade.php`: حذف تحمیل قالب پیش‌فرض به لینک مشتری؛ انتخاب روی خود سند مقدم است.
- `app/Models/Document/Document.php`: چاپ/PDF نیز انتخاب روی سند را رعایت می‌کنند؛ مسیر نامعتبر به قالب default برمی‌گردد.
- `app/Utilities/Pdf/MpdfWrapper.php`: انتقال فوتر فروشگاهی به footer واقعی mPDF، تا پایین همه صفحات قرار بگیرد.
- `resources/lang/{fa-IR,en-GB,en-US}/shop_invoice.php` و `public/img/invoice_templates/shop.png`.

## تست و شواهد

دیتابیس پنل reset نشد. تست مرورگری قالب دو فاکتور ثابت را موقتاً تغییر می‌دهد و در finally مقدار اصلی را برمی‌گرداند. صفحه تنظیمات انتخاب می‌شود ولی تنظیم شرکت ذخیره نمی‌شود.

```sh
# PHP: دیتابیس حافظه‌ای مستقل، timeout مشخص
 docker run --rm -v "$PWD:/app" -w /app akaunting-php:8.2 timeout 240 php -d memory_limit=1G vendor/bin/phpunit tests/Feature/Common/ShopInvoiceTest.php tests/Feature/Sales/InvoicesTest.php tests/Unit/Utilities/MpdfHtmlTest.php --no-coverage
# مرورگر واقعی، Laravel و MySQL موجود؛ بدون حذف داده‌ها
 E2E_SKIP_RESET=1 tests/e2e/node_modules/.bin/playwright test --config tests/e2e/playwright.config.ts 42-shop-invoice --global-timeout=180000
```

- رگرسیون هدفمند: 30 تست و 112 assertion موفق.
- مرورگر: 2 تست موفق، فاکتور کوتاه و 25 قلمی؛ چاپ، دانلود PDF، لینک امضاشده و انتخاب قالب در تنظیمات. متن فارسی و مختصات فوتر در پایین هر صفحه PDF assert می‌شود.
- بررسی بصری: `storage/app/test-reports/shop-invoice/short-preview.png` و `long-last-preview.png`.
- گزارش مرورگر: `storage/app/test-reports/shop-invoice/e2e/html/index.html`؛ PDF و screenshots در پوشه artifacts همان گزارش.
- شکست اولیه اختلاف قالب چاپ با نمایش، screenshot و trace: `storage/app/test-reports/shop-invoice/before-fix`.
- لاگ PHP: `regression.log` و `final-phpunit.log` در همان پوشه گزارش.

کل مجموعه تست اجرا نشده است؛ برای این تغییر، تست‌های مرتبط اجرا شدند. اطلاعات سرویس پرداخت/پیامک و داده‌های حسابداری تغییر نکردند.
