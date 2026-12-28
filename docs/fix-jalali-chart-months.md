# اصلاح ماه‌های نمودار داشبورد

علت: برچسب جلالی با گروه‌بندی میلادی تراکنش‌ها ترکیب شده بود. انتخاب تیر یک ستون برای ژوئن و یک ستون برای ژوئیه ایجاد می‌کرد؛ تعداد ماه‌های برچسب نیز با diffInMonths میلادی محاسبه می‌شد.

DateTime::getChartPeriods و getChartPeriodKey اکنون مرز و کلید مشترک برای برچسب و مبلغ دارند. CashFlow و ProfitLoss از آن استفاده می‌کنند. شروع هر ماه به روز اول همان تقویم متصل است؛ فصل‌ها کلید دارای سال دارند. فیلتر روز شروع و پایان درخواست حفظ شده است. ظاهر فارسی و ماه‌های نمودار جلالی‌اند؛ ذخیره‌سازی داخلی تاریخ برای حفظ سوابق و قرارداد API تغییر نکرده است.

migration یا build نیاز ندارد. برای بازگشت فقط تغییرات این اصلاح در سه فایل فوق بازگردانده شود؛ داده‌ای تغییر نکرده است.

## آزمون

- بازتولید مرورگری با کلیک واقعی: تیر دو ستون، تیر تا شهریور چهار ستون؛ گزارش شکست در `storage/app/test-reports/chart-months/before`.
- تست مرورگری: `E2E_SKIP_RESET=1 tests/e2e/node_modules/.bin/playwright test --config tests/e2e/playwright.config.ts 51-chart-months --global-timeout=90000`؛ دیتابیس بازنشانی نمی‌شود.
- تست PHP: ChartPeriodsTest، JalaliPeriodTest، Feature/Localisation و DashboardDateRangeTest، در Docker با `timeout 180 php -d memory_limit=1G vendor/bin/phpunit ... --no-coverage`.
- تست مبلغ هر ستون برای هر دو ویجت: `DashboardDateRangeTest --filter testChartAmountsUseJalaliMonthsInsteadOfGregorianMonths`؛ ۱ تست و ۴ assertion موفق.
- گزارش‌ها و تصاویر پس از اصلاح: `storage/app/test-reports/chart-months/after`؛ لاگ PHP در همان پوشهٔ اصلی.

نتیجه نهایی: مجموعه PHP شامل ۶۰ تست / ۲۰۷ assertion موفق؛ آزمون اضافه مبلغ ستون‌ها ۱ تست / ۴ assertion موفق؛ E2E چهار سناریوی موفق در عرض ۱۳۶۶ و ۳۹۰. هیچ تستی skip نشد.
