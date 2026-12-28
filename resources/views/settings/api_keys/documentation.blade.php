<x-layouts.admin>
    <x-slot name="title">{{ trans('api_keys.documentation') }}</x-slot>
    <x-slot name="buttons"><x-link href="{{ route('api-keys.index') }}">بازگشت به کلیدهای API</x-link></x-slot>
    <x-slot name="content">
        <article dir="rtl" style="width:100%; max-width:1000px; min-width:0; overflow-wrap:anywhere; line-height:2" data-testid="api-documentation">
            <nav class="mb-6 flex flex-wrap gap-4" aria-label="بخش‌های مستندات">
                <a href="#authentication" class="text-purple underline">احراز هویت</a>
                <a href="#quick-start" class="text-purple underline">شروع سریع</a>
                <a href="#api-resources" class="text-purple underline">مسیرهای API</a>
                <a href="#api-errors" class="text-purple underline">خطاها</a>
            </nav>
            <section id="authentication" class="mb-8">
                <h2 class="text-lg font-semibold">احراز هویت و محدوده شرکت</h2>
                <p>در صفحه کلیدهای API یک کلید برای کاربر و شرکت موردنظر بسازید. مقدار کامل کلید فقط یک بار نمایش داده می‌شود؛ پس از آن قابل بازیابی نیست. کلید را روی سرور خود نگه دارید، نه در کد عمومی مرورگر.</p>
                <p>در هر درخواست یکی از سرآیندهای <code dir="ltr">X-API-Key</code> یا <code dir="ltr">Authorization: Bearer</code> را بفرستید. کلید شرکت را مشخص می‌کند؛ ارسال شناسه شرکت لازم نیست. اگر <code dir="ltr">company_id</code> یا <code dir="ltr">X-Company</code> مربوط به شرکت دیگری باشد، درخواست رد می‌شود.</p>
                <p>دسترسی کلید از مجوزهای کاربر بیشتر نیست: کاربر باید مجوز دسترسی API و مجوز عملیات مربوطه را داشته باشد. کلید غیرفعال، منقضی یا متعلق به کاربر غیرفعال پذیرفته نمی‌شود. احراز هویت دومرحله‌ای ورود به پنل جای کلید API را نمی‌گیرد.</p>
            </section>
            <section id="quick-start" class="mb-8">
                <h2 class="text-lg font-semibold">شروع سریع</h2>
                <p>متغیر <code dir="ltr">API_KEY</code> را در محیط امن برنامه خود تنظیم کنید. نمونه‌ها صرفاً خواندنی هستند و هیچ کلید واقعی در این صفحه درج نمی‌شود. در سرور عملیاتی از HTTPS استفاده کنید.</p>
                <pre dir="ltr" style="text-align:left; overflow:auto; max-width:100%; padding:16px; border:1px solid #ddd; border-radius:10px; background:#f7f7fb"><code>curl --fail-with-body --max-time 20 \
  -H "X-API-Key: $API_KEY" \
  -H "Accept: application/json" \
  '{{ $pingUrl }}'</code></pre>
                <p>پاسخ موفق بررسی اتصال شامل <code dir="ltr">status: ok</code> و زمان سرور در <code dir="ltr">timestamp</code> است. این مسیر نیز احراز هویت می‌خواهد.</p>
                <p>نمونه دریافت فهرست اسناد:</p>
                <pre dir="ltr" style="text-align:left; overflow:auto; max-width:100%; padding:16px; border:1px solid #ddd; border-radius:10px; background:#f7f7fb"><code>curl --fail-with-body --max-time 20 \
  -H "Authorization: Bearer $API_KEY" \
  -H "Accept: application/json" \
  '{{ $documentsUrl }}?page=1&amp;limit=25'</code></pre>
                <p>فاکتورها و صورت‌حساب‌ها از منبع <code dir="ltr">documents</code> استفاده می‌کنند. برای نوشتن JSON، سرآیند <code dir="ltr">Content-Type: application/json</code> لازم است. <code dir="ltr">POST</code> ایجاد، <code dir="ltr">PUT/PATCH</code> ویرایش و <code dir="ltr">DELETE</code> حذف است؛ این عملیات را ابتدا روی شرکت آزمایشی انجام دهید.</p>
                <p>مبلغ را عددی و ارز را صریح با <code dir="ltr">currency_code</code> و نرخ <code dir="ltr">currency_rate</code> بفرستید؛ ریال و تومان یکی نیستند. فیلدهای اجباری و خطاهای هر ورودی در پاسخ اعتبارسنجی مشخص می‌شوند. درخواست ایجادِ ناموفق با نتیجه نامشخص را بدون بررسی رکوردها تکرار نکنید.</p>
            </section>
            <section id="api-resources" class="mb-8">
                <h2 class="text-lg font-semibold">مسیرهای ثبت‌شده در همین نسخه</h2>
                <p>فهرست زیر از مسیرهای واقعی برنامه ساخته می‌شود. عبارت داخل آکولاد، مانند <code dir="ltr">{document}</code>، باید با شناسه رکورد مجاز جایگزین شود. وجود مسیر به معنی داشتن مجوز اجرای آن نیست.</p>
                <div style="overflow-x:auto">
                    <table style="width:100%; border-collapse:collapse" aria-label="مسیرهای API">
                        <thead><tr><th style="text-align:right; padding:8px">روش درخواست</th><th style="text-align:right; padding:8px">مسیر</th></tr></thead>
                        <tbody>@foreach ($endpoints as $endpoint)
                            <tr style="border-top:1px solid #ddd"><td style="padding:8px"><code dir="ltr">{{ $endpoint['methods'] }}</code></td><td style="padding:8px"><code dir="ltr">{{ $endpoint['path'] }}</code></td></tr>
                        @endforeach</tbody>
                    </table>
                </div>
            </section>
            <section id="api-errors" class="mb-8">
                <h2 class="text-lg font-semibold">تفسیر خطاها</h2>
                <ul style="list-style:disc; padding-right:20px">
                    <li><code>401</code>: اطلاعات ورود یا کلید معتبر نیست؛ فعال‌بودن کاربر، کلید و تاریخ انقضا را بررسی کنید.</li>
                    <li><code>403</code>: مجوز کافی ندارید یا شرکت درخواست با شرکت کلید متفاوت است.</li>
                    <li><code>404</code>: مسیر یا رکورد در محدوده دسترسی پیدا نشده است.</li>
                    <li><code>422</code>: ورودی معتبر نیست؛ جزئیات خطاهای پاسخ را بخوانید.</li>
                    <li><code>429</code>: محدودیت درخواست؛ مطابق سرآیند پاسخ با فاصله دوباره تلاش کنید.</li>
                    <li><code>5xx</code>: خطای سرور؛ درخواست‌های مالیِ نوشتنی را کورکورانه تکرار نکنید.</li>
                </ul>
            </section>
        </article>
    </x-slot>
</x-layouts.admin>
