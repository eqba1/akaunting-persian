@php
    use App\Utilities\Ashkra;
    use App\Utilities\Jalali;
    use Modules\SmsNotifications\Services\DueCalendar;
    use Modules\SmsNotifications\Support\IranianMobile;

    $time = Jalali::toPersianDigits(DueCalendar::SEND_AT);
@endphp
<x-layouts.admin>
    <x-slot name="title">پیامک سررسید مدیر</x-slot>
    <x-slot name="info"><small class="as-page-note">تنظیمات / پیام‌ها و زمان‌بندی</small></x-slot>
    <x-slot name="buttons">
        <a class="as-act as-white" href="{{ route('sms-notifications.calendar') }}">{{ Ashkra::icon('calendar-days') }} تقویم</a>
    </x-slot>
    <x-slot name="content">
        <div class="as-finance as-split" lang="fa" dir="rtl">
            <form class="as-panel as-form" id="manager-rule" method="POST" action="{{ route('sms-notifications.calendar.rule') }}">
                @csrf
                <div class="as-between">
                    <h3><span class="as-tile as-good">{{ Ashkra::icon('bell-ring') }}</span>قانون یادآوری</h3>
                    <span class="as-chip {{ $ready ? 'as-good' : 'as-warn' }}">{{ $ready ? 'فعال' : 'خاموش' }}</span>
                </div>
                @if (session('due_saved'))<p role="status">تنظیمات یادآوری مدیر ذخیره شد.</p>@endif
                @foreach ($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
                <label class="as-toggle"><input type="checkbox" name="enabled" value="1" @checked(setting('sms-notifications.manager_due_enabled', false))> یادآوری پیامکی به مدیر شرکت</label>
                <div class="as-fields">
                    <label>شماره موبایل مدیر
                        <input type="tel" dir="ltr" autocomplete="off" name="phone" maxlength="40" placeholder="{{ $number ? IranianMobile::mask($number) : '09…' }}" aria-describedby="phone-note">
                    </label>
                    <label>زمان ارسال به وقت تهران
                        <input type="text" readonly value="{{ $time }}">
                    </label>
                </div>
                @if ($number)<small id="phone-note">برای نگه داشتن شماره قبلی، کادر را خالی بگذارید.</small>@endif
                <div class="as-total">یک روز تقویمی پیش از سررسید</div>
                <h4>اسناد مشمول یادآوری</h4>
                <label class="as-toggle"><input type="checkbox" name="bills" value="1" @checked(setting('sms-notifications.manager_due_bills', true))> صورت‌حساب خرید با ماندهٔ پرداختنی</label>
                <label class="as-toggle"><input type="checkbox" name="cheques" value="1" @checked(setting('sms-notifications.manager_due_cheques', true))> چک پرداختنی صادرشده</label>
                @unless ($hasCheques)<small>ماژول چک برای این شرکت فعال نیست؛ تا فعال شدن آن چکی یادآوری نمی‌شود.</small>@endunless
                <p>پس از تسویه یا ابطال، یادآوری ارسال نمی‌شود. با تغییر سررسید، زمان ارسال هم تغییر می‌کند. برای هر سند یک پیامک از اعتبار پنل شرکت کسر می‌شود.</p>
                <button class="as-act as-primary" type="submit">ذخیره تنظیمات</button>
            </form>
            <div class="as-stack">
                <section class="as-panel">
                    <div class="as-between as-top"><h3><span class="as-tile as-good">{{ Ashkra::icon('message-square') }}</span>نمونهٔ پیامک</h3></div>
                    <div class="as-total as-sms">{{ $sample ?? 'سند مشمول یادآوری وجود ندارد.' }}</div>
                    <p>پیامک فقط برای مدیر است. مشتری و فروشنده گیرنده نیستند.</p>
                    <a class="as-act as-tiny" href="{{ route('sms-notifications.settings.edit') }}">{{ Ashkra::icon('chevron-left', 15) }} سرویس پیامک · {{ ['kavenegar' => 'کاوه‌نگار', 'ippanel' => 'آی‌پی‌پنل'][$settings->provider()] ?? $settings->provider() }}</a>
                    @can('read-sms-notifications-messages')
                        <a class="as-act as-tiny" href="{{ route('sms-notifications.messages.index') }}">{{ Ashkra::icon('chevron-left', 15) }} گزارش ارسال</a>
                    @endcan
                </section>
                <section class="as-panel">
                    <div class="as-between as-top"><h3><span class="as-tile as-good">{{ Ashkra::icon('calendar-clock') }}</span>برنامهٔ یادآورها</h3></div>
                    @if (! $ready)<p>یادآوری خاموش است؛ پس از فعال شدن، این موارد یادآوری می‌شوند.</p>@endif
                    @forelse ($upcoming->take(8) as $entry)
                        <div class="as-between as-line"><span>{{ $entry['name'] }}</span><small>{{ Jalali::format(\App\Utilities\Date::parse($entry['day'])->subDay(), 'j F', true) }}، ساعت {{ $time }}</small></div>
                    @empty
                        <p>در ۳۰ روز آینده یادآوری ندارید.</p>
                    @endforelse
                </section>
            </div>
        </div>
    </x-slot>
</x-layouts.admin>
