@php
    use App\Utilities\Ashkra;
    use App\Utilities\Jalali;
    use Modules\SmsNotifications\Services\DueCalendar;

    $link = fn ($id, $more = []) => route('sms-notifications.compact', ['tab' => $id] + $more);
    $long = fn ($value) => Jalali::format($value, 'j F Y', true);
    $money = fn ($value, $code = null) => DueCalendar::amount((float) $value, $code ?: default_currency());
    $fa = fn ($value) => Jalali::toPersianDigits((string) $value);
    // Amount and unit apart, so the unit can be set smaller.
    $split = function ($value) use ($money) {
        $text = $money($value);

        return str_ends_with($text, ' تومان') ? [mb_substr($text, 0, -6), 'تومان'] : [$text, ''];
    };
@endphp
<div class="as-pocket" lang="fa" dir="rtl">
    <header>
        @if ($tab === 'home')
            <details class="as-more as-person">
                <summary aria-label="حساب کاربری"><span class="as-avatar">{{ mb_substr(user()->name, 0, 1) }}</span>
                    <span class="as-two"><strong>سلام، {{ explode(' ', trim(user()->name))[0] }}</strong><small>خلاصهٔ حساب‌ها در {{ $long($today) }}</small></span>
                </summary>
                <div><small>{{ setting('company.name') }}</small><a href="{{ route('logout') }}" data-leave>خروج</a></div>
            </details>
            <a class="as-round" href="{{ $link($can['dates'] ? 'dates' : 'home') }}" aria-label="سررسیدهای فردا">{{ Ashkra::icon('bell') }}</a>
        @else
            <a class="as-round" href="{{ $link('home') }}" aria-label="بازگشت به خانه">{{ Ashkra::icon('chevron-right') }}</a>
            <h2>{{ ['dates' => 'تقویم سررسیدها', 'activity' => 'تراکنش‌ها', 'wallet' => 'موجودی حساب‌ها', 'summary' => 'هزینه‌های ' . ($monthLabel ?? '')][$tab] }}</h2>
            <details class="as-more"><summary aria-label="بیشتر">{{ Ashkra::icon('ellipsis') }}</summary>
                <div>
                    @if ($can['dates'])<a href="{{ $link('dates') }}">سررسیدهای فردا</a>@endif
                    @if ($tab === 'dates')<a href="{{ $link('dates', ['day' => $today->toDateString()]) }}">امروز</a>@endif
                    @if ($can['wallet'])<a href="{{ $link('wallet') }}">موجودی حساب‌ها</a>@endif
                    <a href="{{ route('logout') }}" data-leave>خروج</a>
                </div>
            </details>
        @endif
    </header>

    @isset ($payments)
        <label class="as-search">{{ Ashkra::icon('search') }}<input type="search" placeholder="جست‌وجوی تراکنش یا سند" value="{{ $q }}" maxlength="60" enterkeyhint="search"
            data-search="{{ $link('activity', $tab === 'activity' && $kind !== 'all' ? ['kind' => $kind] : []) }}" aria-label="جست‌وجوی تراکنش یا سند"></label>
    @endisset

    @if ($tab === 'home')
        <a class="as-hero" href="{{ $link($can['dates'] ? 'dates' : 'home') }}">
            <span class="as-between"><span class="as-dot">سررسید فردا</span>{{ Ashkra::icon('ellipsis') }}</span>
            <small>{{ $long($today) }}</small>
            @if ($soon->isEmpty())
                <strong>فردا بدهی بازی ندارید</strong>
            @else
                <strong>فردا <b>{{ $fa($soon->count()) }} بدهی</b> دارید<br>{{ DueCalendar::total($soon) }}</strong>
            @endif
            <span>مشاهدهٔ تقویم {{ Ashkra::icon('chevron-left', 14) }}</span>
        </a>
        @if ($can['tx'])
            <div class="as-kpis">
                @foreach (['expense' => 'هزینه‌ها', 'net' => 'خالص جریان نقدی'] as $key => $label)
                    @php [$number, $unit] = $split($now[$key]); @endphp
                    @php $change = Ashkra::change($now[$key], $before[$key]); @endphp
                    <a class="as-box" href="{{ $link('summary') }}">
                        <span class="as-between">{{ $label }}{{ Ashkra::icon('ellipsis', 16) }}</span>
                        <strong><bdi>{{ $number }}</bdi> <small>{{ $unit }}</small></strong>
                        <small>@if ($change === null){{ $monthLabel }}، بدون سابقهٔ ماه قبل@else<b class="{{ $change >= 0 ? 'as-up' : 'as-down' }}">{{ Ashkra::icon($change >= 0 ? 'trending-up' : 'trending-down', 14) }} {{ Ashkra::percent($change) }}</b> نسبت به ماه قبل@endif</small>
                    </a>
                @endforeach
            </div>
        @endif
    @elseif ($tab === 'dates')
        <section class="as-box as-cal">
            <div class="as-between">
                <a class="as-arrow" href="{{ $link('dates', ['day' => $start->copy()->subDay()->toDateString()]) }}" aria-label="ماه پیش">{{ Ashkra::icon('chevron-right') }}</a>
                <strong>{{ Jalali::format($start, 'F Y', true) }}</strong>
                <a class="as-arrow" href="{{ $link('dates', ['day' => $end->toDateString()]) }}" aria-label="ماه بعد">{{ Ashkra::icon('chevron-left') }}</a>
            </div>
            <div class="as-days">
                @foreach (['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'] as $name)<small>{{ $name }}</small>@endforeach
                @for ($i = 0; $i < $offset; ++$i)<span></span>@endfor
                @for ($i = 0; $i < $length; ++$i)
                    @php
                        $key = $start->copy()->addDays($i)->toDateString();
                        $rows = $byDay->get($key, collect());
                    @endphp
                    <a href="{{ $link('dates', ['day' => $key]) }}" @class(['as-day', 'as-now' => $key === $today->toDateString(), 'as-on' => $key === $day])
                        aria-label="{{ $long($start->copy()->addDays($i)) }}، {{ $fa($rows->count()) }} سررسید" @if ($key === $day) aria-current="date" @endif>
                        {{ $fa($i + 1) }}
                        <span>@if ($rows->contains('payable', true))<i class="as-pay"></i>@endif @if ($rows->contains('kind', 'invoice'))<i class="as-get"></i>@endif</span>
                    </a>
                @endfor
            </div>
        </section>
        <div class="as-between as-heading"><h3>{{ $dayLabel }}</h3><small>{{ $fa($selected->count()) }} سررسید</small></div>
        @forelse ($selected as $entry)
            <details class="as-record">
                <summary>
                    <span class="as-tile">{{ Ashkra::icon($entry['kind'] === 'cheque' ? 'banknote' : 'receipt-text') }}</span>
                    <span class="as-two"><strong>{{ $entry['name'] }}</strong><small>{{ $entry['title'] }}</small></span>
                    <b>{{ $entry['amount'] }}</b>{{ Ashkra::icon('chevron-left', 14) }}
                </summary>
                <p>{{ $entry['payable'] ? 'پرداختنی' : 'دریافتنی' }} · {{ $entry['state'] }} · سررسید {{ $entry['date'] }}</p>
                @if (($canMove[$entry['kind']] ?? false) && $entry['state'] !== 'تسویه‌شده')
                    <form class="as-due" method="post" action="{{ route('sms-notifications.compact.due.move', $entry['id']) }}">
                        @csrf @method('PATCH')
                        @include('sms-notifications::calendar.pick', ['value' => $date])
                        <p role="alert" hidden></p>
                        <button type="submit" class="as-act as-soft">تغییر سررسید</button>
                    </form>
                @endif
            </details>
        @empty
            <p class="as-empty">این روز سررسید بازی ندارد.</p>
        @endforelse
        @foreach (['پرداختنی' => true, 'دریافتنی' => false] as $label => $payable)
            @if ($selected->contains('payable', $payable))
                <div class="as-between as-total">جمع {{ $label }} <b>{{ DueCalendar::total($selected->where('payable', $payable)) }}</b></div>
            @endif
        @endforeach
        @if ($canAdd)
            <details class="as-new">
                <summary class="as-outline">{{ Ashkra::icon('plus') }} ثبت سررسید جدید</summary>
                <form class="as-due as-box" method="post" action="{{ route('sms-notifications.compact.due.add') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <label>به چه کسی بدهکارید؟<input name="name" list="as-vendors" maxlength="120" autocomplete="off" required></label>
                    <datalist id="as-vendors">@foreach ($vendors as $vendor)<option value="{{ $vendor }}"></option>@endforeach</datalist>
                    <label>مبلغ ({{ in_array(default_currency(), ['IRR', 'IRT'], true) ? 'تومان' : default_currency() }})<input name="amount" inputmode="decimal" maxlength="24" autocomplete="off" data-amount required></label>
                    @include('sms-notifications::calendar.pick', ['value' => $date])
                    <label>بابت (اختیاری)<input name="note" maxlength="190" autocomplete="off"></label>
                    <small>به‌عنوان صورت‌حساب خرید باز ثبت می‌شود.</small>
                    <p role="alert" hidden></p>
                    <button type="submit" class="as-act as-primary">ثبت سررسید</button>
                </form>
            </details>
        @endif
    @elseif ($tab === 'summary')
        <section class="as-box as-chart">
            @if ($parts)
                @php
                    $toman = default_currency() === 'IRR' ? $now['expense'] * \App\Utilities\DisplayScale::tomanPerRial() : $now['expense'];
                    $isToman = in_array(default_currency(), ['IRR', 'IRT'], true);
                    [$scaled, $unit] = match (true) {
                        ! $isToman => [$money($now['expense']), ''],
                        $toman >= 1e9 => [DueCalendar::number($toman / 1e9, 1), 'میلیارد تومان'],
                        $toman >= 1e6 => [DueCalendar::number($toman / 1e6, 1), 'میلیون تومان'],
                        $toman >= 1e3 => [DueCalendar::number($toman / 1e3, 1), 'هزار تومان'],
                        default => [DueCalendar::number($toman), 'تومان'],
                    };
                @endphp
                <div class="as-ring" style="background:conic-gradient({{ implode(',', array_map(fn ($p) => "{$p['color']} {$p['from']}% {$p['to']}%", $parts)) }})">
                    <div><small>مجموع هزینه‌ها</small><strong>{{ $scaled }}</strong><span>{{ $unit }}</span></div>
                    @foreach ($parts as $part)<em style="left:{{ $part['x'] }}%;top:{{ $part['y'] }}%">{{ $part['share'] }}</em>@endforeach
                </div>
                <b>بیشترین هزینه مربوط به {{ array_key_first($now['categories']) }} بود</b>
                <small>{{ $money(reset($now['categories'])) }} در {{ $monthLabel }}</small>
                <details class="as-breakdown"><summary class="as-outline">جزئیات هزینه‌ها</summary>
                    @foreach ($now['categories'] as $name => $amount)<div class="as-between as-line">{{ $name }}<b>{{ $money($amount) }}</b></div>@endforeach
                </details>
                <div class="as-key">@foreach ($parts as $part)<span><i style="background:{{ $part['color'] }}"></i>{{ $part['name'] }}</span>@endforeach</div>
            @else
                <p class="as-empty">در این ماه هزینه‌ای برای نمایش نیست.</p>
            @endif
        </section>
        @php [$number, $unit] = $split($now['net']); @endphp
        @php $flow = $now['income'] + $now['expense']; @endphp
        <section class="as-box as-flow-box">
            <div class="as-between"><b>خالص جریان نقدی</b><small>دریافت / پرداخت</small></div>
            <div class="as-between"><strong><bdi>{{ $number }}</bdi> <small>{{ $unit }}</small></strong><small>خالص ماه</small></div>
            <div class="as-track" role="img" aria-label="دریافت {{ $money($now['income']) }}، پرداخت {{ $money($now['expense']) }}">@if ($flow > 0)<i style="width:{{ round(100 * $now['income'] / $flow, 2) }}%"></i>@endif</div>
            <div class="as-between"><small>دریافت {{ $money($now['income']) }}</small><small>پرداخت {{ $money($now['expense']) }}</small></div>
        </section>
        @if ($can['wallet'])<a href="{{ $link('wallet') }}" class="as-outline">{{ Ashkra::icon('landmark') }} موجودی حساب‌ها</a>@endif
    @elseif ($tab === 'wallet')
        @forelse ($accounts as $account)
            <div class="as-record"><div><span class="as-tile">{{ Ashkra::icon($account->type === 'cash' ? 'banknote' : 'landmark') }}</span><strong>{{ $account->name }}</strong><b>{{ $money($account->balance, $account->currency_code) }}</b></div></div>
        @empty
            <p class="as-empty">حساب فعالی ندارید.</p>
        @endforelse
    @endif

    @isset ($payments)
        @if ($tab === 'home')
            <div class="as-between as-heading"><h3>آخرین تراکنش‌ها</h3><a class="as-arrow" href="{{ $link('activity') }}" aria-label="تمام تراکنش‌ها">{{ Ashkra::icon('ellipsis') }}</a></div>
        @else
            <div class="as-filters">
                @foreach (['all' => 'همه', 'income' => 'دریافت', 'expense' => 'پرداخت'] as $key => $name)
                    <a href="{{ $link('activity', array_filter(['kind' => $key === 'all' ? null : $key, 'q' => $q])) }}" @if ($key === $kind) aria-current="true" @endif>{{ $name }}</a>
                @endforeach
            </div>
        @endif
        @foreach ($payments as $payment)
            <details class="as-record">
                <summary>
                    <span class="as-tile">{{ Ashkra::icon($payment->type === 'income' ? 'arrow-down-left' : 'arrow-up-right') }}</span>
                    <span class="as-two"><strong>{{ $payment->description ?: ($payment->contact?->name ?: $payment->number) }}</strong><small>{{ $long($payment->paid_at) }}</small></span>
                    <span class="as-two as-end"><small class="{{ $payment->type === 'income' ? 'as-up' : 'as-down' }}">{{ $payment->type === 'income' ? 'دریافت' : 'پرداخت' }}</small><b>{{ $money($payment->amount, $payment->currency_code) }}</b></span>
                </summary>
                <p>شماره {{ $fa($payment->number) }}@if ($payment->contact?->name) · {{ $payment->contact->name }}@endif</p>
            </details>
        @endforeach
        @if ($payments->isEmpty())<p class="as-empty">تراکنشی پیدا نشد.</p>@endif
        @if ($more)<a class="as-outline" href="{{ $link('activity', array_filter(['kind' => $kind === 'all' ? null : $kind, 'q' => $q, 'show' => $show + 40])) }}">نمایش بیشتر</a>@endif
        @if ($found->isNotEmpty())
            <div class="as-heading"><h3>اسناد</h3></div>
            @foreach ($found as $document)
                <div class="as-record"><div>
                    <span class="as-tile">{{ Ashkra::icon('receipt-text') }}</span>
                    <span class="as-two"><strong>{{ $document->contact_name }}</strong><small>{{ $document->type === 'bill' ? 'صورت‌حساب خرید' : 'فاکتور فروش' }} {{ $fa($document->document_number) }} · سررسید {{ $long($document->due_at) }}</small></span>
                    <b>{{ $money($document->amount, $document->currency_code) }}</b>
                </div></div>
            @endforeach
        @endif
    @endisset

    <x-attribution class="as-attribution" />

    <nav aria-label="منوی پایین">
        @foreach (['home' => ['خانه', 'house', true], 'dates' => ['تقویم', 'calendar-days', $can['dates']], 'summary' => ['خلاصهٔ مالی', 'chart-pie', $can['tx'] || $can['wallet']], 'activity' => ['تراکنش‌ها', 'wallet-cards', $can['tx']]] as $id => [$label, $icon, $shown])
            @if ($shown)
                <a aria-label="{{ $label }}" href="{{ $link($id === 'summary' && ! $can['tx'] ? 'wallet' : $id) }}" @if ($id === $tab || ($id === 'summary' && $tab === 'wallet')) aria-current="page" @endif>{{ Ashkra::icon($icon, 22) }}</a>
            @endif
        @endforeach
    </nav>
</div>
