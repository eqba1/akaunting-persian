@php
    use App\Utilities\Ashkra;
    use App\Utilities\Jalali;
    use Modules\SmsNotifications\Services\DueCalendar;

    $fa = fn ($value) => Jalali::toPersianDigits((string) $value);
    $to = fn ($value, $key = null) => route('sms-notifications.calendar', array_filter(['day' => $value, 'scope' => ($key ?? $scope) === 'all' ? null : ($key ?? $scope)]));
@endphp
<x-layouts.admin>
    <x-slot name="title">تقویم سررسیدها</x-slot>
    <x-slot name="info"><small class="as-page-note">صورت‌حساب خرید، چک پرداختنی و فاکتور فروش</small></x-slot>
    <x-slot name="buttons">
        @if ($allowSettings)
            <a class="as-act as-white" href="{{ route('sms-notifications.calendar.rule.edit') }}">{{ Ashkra::icon('message-square') }} یادآور پیامکی</a>
        @endif
        @can('create-purchases-bills')
            <a class="as-act as-primary" href="{{ route('bills.create') }}">{{ Ashkra::icon('plus') }} صورت‌حساب خرید</a>
        @endcan
    </x-slot>
    <x-slot name="content">
        <div class="as-finance" lang="fa" dir="rtl">
            <div class="as-calwrap">
                <section class="as-panel" aria-label="تقویم">
                    <div class="as-between">
                        <div class="as-inline">
                            <a class="as-round" href="{{ $to($start->copy()->subDay()->toDateString()) }}" aria-label="ماه پیش">{{ Ashkra::icon('chevron-right') }}</a>
                            <h3>{{ Jalali::format($start, 'F Y', true) }}</h3>
                            <a class="as-round" href="{{ $to($end->toDateString()) }}" aria-label="ماه بعد">{{ Ashkra::icon('chevron-left') }}</a>
                        </div>
                        <a class="as-act as-tiny" href="{{ $to($today->toDateString()) }}">امروز</a>
                    </div>
                    <div class="as-tabs">
                        @foreach (\Modules\SmsNotifications\Http\Controllers\Calendar::SCOPES as $key => $label)
                            <a href="{{ $to($day, $key) }}" @class(['as-act', 'as-tiny', 'as-sel' => $key === $scope]) @if ($key === $scope) aria-current="true" @endif>{{ $label }}</a>
                        @endforeach
                    </div>
                    <div class="as-month">
                        @foreach (['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'] as $name)<small>{{ $name }}</small>@endforeach
                        @for ($i = 0; $i < $cells; ++$i)
                            @php
                                $cell = $first->copy()->addDays($i);
                                $key = $cell->toDateString();
                                $rows = $byDay->get($key, collect());
                            @endphp
                            <a href="{{ $to($key) }}" @class(['as-date', 'as-out' => $i < $offset || $i >= $offset + $length, 'as-now' => $key === $today->toDateString(), 'as-on' => $key === $day])
                                aria-label="{{ Jalali::format($cell, 'j F Y', true) }}، {{ $fa($rows->count()) }} سند" @if ($key === $day) aria-current="date" @endif>
                                <strong>{{ Jalali::format($cell, 'j', true) }}</strong>
                                <span class="as-pips">@foreach ($rows->take(3) as $row)<i class="as-{{ $row['tone'] }}"></i>@endforeach</span>
                                <small>@if ($rows->isNotEmpty()){{ $fa($rows->count()) }} سند@endif</small>
                            </a>
                        @endfor
                    </div>
                    <div class="as-legend">
                        <span><i class="as-warn"></i>پرداختنی</span><span><i class="as-good"></i>دریافتنی</span><span><i class="as-bad"></i>معوق</span>
                    </div>
                </section>
                <div class="as-stack">
                    <section class="as-panel">
                        <div class="as-between as-top">
                            <h3><span class="as-tile as-good">{{ Ashkra::icon('calendar-days') }}</span>{{ $dayLabel }}</h3>
                            <span class="as-chip as-neutral">{{ $fa($selected->count()) }} سند</span>
                        </div>
                        @forelse ($selected as $entry)
                            @include('sms-notifications::calendar.row', ['detail' => true])
                        @empty
                            <p class="as-empty">در این روز سررسیدی با این فیلتر ندارید.</p>
                        @endforelse
                        @if ($selected->contains('payable', true))
                            <div class="as-between as-total">ماندهٔ پرداختنی <b>{{ DueCalendar::total($selected->where('payable', true)) }}</b></div>
                        @endif
                    </section>
                    @if ($allowSettings)
                        <section class="as-panel">
                            <div class="as-between as-top">
                                <h3><span class="as-tile as-good">{{ Ashkra::icon('bell-ring') }}</span>پیامک مدیر</h3>
                                <a class="as-round as-plain" href="{{ route('sms-notifications.calendar.rule.edit') }}" aria-label="تنظیم یادآور">{{ Ashkra::icon('settings') }}</a>
                            </div>
                            <p>{{ $ready ? 'یک روز پیش از سررسید، ساعت ' . $fa(DueCalendar::SEND_AT) . ' به وقت تهران' : 'یادآوری پیامکی غیرفعال است.' }}</p>
                            <span class="as-chip {{ $ready ? 'as-good' : 'as-warn' }}">{{ $ready ? 'فعال' : 'خاموش · پیامکی ارسال نمی‌شود' }}</span>
                        </section>
                    @endif
                </div>
            </div>
            @if (in_array($scope, ['all', 'pay'], true))
                <section class="as-panel as-spaced">
                    <div class="as-between as-top">
                        <h3><span class="as-tile as-good">{{ Ashkra::icon('wallet') }}</span>بدهی‌های باز ماه</h3>
                        <strong>{{ DueCalendar::total($debts) }}</strong>
                    </div>
                    @forelse ($debts as $entry)
                        @include('sms-notifications::calendar.row', ['detail' => false])
                    @empty
                        <p class="as-empty">بدهی بازی در این ماه ندارید.</p>
                    @endforelse
                </section>
            @endif
        </div>
    </x-slot>
</x-layouts.admin>
