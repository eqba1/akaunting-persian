# صفحه داخلی مستندات API و چیدمان جریان نقدی

## مستندات

مسیر: `/{company_id}/settings/api-keys/documentation`؛ لینک «مستندات API» در محتوای صفحه کلیدها، حتی وقتی هیچ کلیدی ساخته نشده است، نمایش داده می‌شود. صفحه نیازمند ورود و مجوز `read-settings-api-keys` است. شامل احراز هویت X-API-Key/Bearer، محدودیت شرکت و کاربر، نمونه خواندنی curl، فهرست مسیرهای واقعی ثبت‌شده برنامه و خطاهای رایج است. هیچ کلید واقعی بارگذاری/نمایش داده نمی‌شود و دکمه اجرای درخواست ندارد.

فایل‌ها: `Settings/ApiDocumentation.php`، `routes/admin.php`، viewهای `settings/api_keys` و کلید ترجمه documentation. مسیرهای جدول از Route collection گرفته می‌شوند تا با API_PREFIX نسخه هماهنگ بمانند. این صفحه راهنمای شروع و فهرست مسیرهاست؛ schema کامل OpenAPI نیست. مرجع متنی قبلی `docs/api.md` و `docs/api-invoice-postman.md` همچنان موجودند.

## جریان نقدی

ستون باریک جمع‌ها به سه کارت ورودی، خروجی و سود زیر نمودار تبدیل شد. نمودار تمام عرض widget را استفاده می‌کند. در موبایل کارت‌ها زیر هم قرار دارند. اعداد و محاسبات تغییر نکرده‌اند؛ tooltip مبلغ دقیق و شناسه‌های قبلی برای رگرسیون بازه تاریخ حفظ شده‌اند. CSS از stack سربرگ بارگذاری می‌شود تا Vue آن را حذف نکند. فایل: `resources/views/widgets/cash_flow.blade.php`.

## تست و بازگشت

- `ApiKeysTest.php`: ۱۲ تست، ۳۴ assertion موفق.
- `DashboardDateRangeTest.php --filter testValidRangeDrivesTheWidgets`: ۷ تست، ۲۱ assertion موفق.
- Playwright `45-cashflow-summary 46-api-documentation --global-timeout=180000` با `E2E_SKIP_RESET=1`: هر دو موفق؛ جریان نقدی در ۱۳۶۶، ۷۶۸، ۳۹۰، ۳۶۰ و مستندات در دسکتاپ و موبایل بررسی شد.
- گزارش مرورگر و screenshotها: `storage/app/test-reports/api-documentation/e2e/`؛ لاگ PHP در `storage/app/test-reports/api-documentation/phpunit.log` و `storage/app/test-reports/cashflow-layout/phpunit.log`.

Migration و build لازم نیست. در استقرار view cache را پاک کنید. بازگشت با برگرداندن همین view/route/controller انجام می‌شود؛ کلیدها و داده مالی تغییری نمی‌کنند. تست‌ها دیتابیس پنل را reset نکردند و کلید واقعی برای تست ساخته نشد.
