{{-- Top of the Persian dashboard. The widgets keep their own data, filters and edit menus. --}}
@php
    use App\Utilities\Ashkra;
    use App\Utilities\DisplayScale;
    use App\Utilities\Jalali;

    $widget_of = fn ($name) => $overview->first(fn ($widget) => class_basename($widget->class) === $name);
    $wallet = $widget_of('AccountBalance');
    $flow = $widget_of('CashFlow');
    $dues = array_filter([$widget_of('Receivables'), $widget_of('Payables')]);
    $can_tx = user()->can('read-banking-transactions');

    if ($can_tx) {
        $cash = app(\App\Utilities\MonthlyCash::class);
        $now = $cash->of(\App\Utilities\Date::now(Ashkra::TZ));
        $before = $cash->of(Jalali::addMonths($now['start'], -1));
        $recent = \App\Models\Banking\Transaction::whereIn('type', ['income', 'expense'])->with('contact')
            ->orderByDesc('paid_at')->orderByDesc('id')->limit(3)->get();
    }
@endphp
<div @class(['as-dash', 'as-single' => ! $wallet && ! $dues])>
    @if ($wallet)<div class="as-cell as-cell-wallet">@widget($wallet)</div>@endif

    @if ($can_tx || $flow)
        <div class="as-cell as-cell-main">
            @if ($can_tx)
                <div class="as-metrics">
                    @foreach (['income' => ['درآمد ماه', 'trending-up'], 'expense' => ['هزینه‌های ماه', 'receipt-text']] as $key => [$label, $icon])
                        @php $change = Ashkra::change($now[$key], $before[$key]); @endphp
                        <section class="as-panel" data-testid="month-{{ $key }}">
                            <div class="as-between as-top">
                                <h3><span class="as-tile as-good">{{ Ashkra::icon($icon) }}</span>{{ $label }}</h3>
                                <a class="as-round as-plain" href="{{ route('transactions.index', ['search' => 'type:' . $key]) }}" aria-label="مشاهدهٔ {{ $label }}">{{ Ashkra::icon('ellipsis') }}</a>
                            </div>
                            <div class="as-money">{{ Ashkra::money(DisplayScale::format(money($now[$key]))) }}</div>
                            <div class="as-trend">
                                @if ($change === null)
                                    ماه قبل رقمی ثبت نشده است
                                @else
                                    <span class="as-chip {{ $change < 0 ? 'as-bad' : 'as-good' }}">{{ Ashkra::icon($change < 0 ? 'trending-down' : 'trending-up', 15) }}{{ Ashkra::percent($change) }}</span> نسبت به ماه قبل
                                @endif
                            </div>
                        </section>
                    @endforeach
                </div>
            @endif
            @if ($flow) @widget($flow) @endif
        </div>
    @endif

    @if ($dues)
        <section class="as-panel as-cell as-cell-dues">
            <div class="as-between as-top">
                <h3><span class="as-tile as-good">{{ Ashkra::icon('calendar-clock') }}</span>مطالبات و بدهی‌ها</h3>
                @if (Ashkra::hasCalendar())<a class="as-round as-plain" href="{{ route('sms-notifications.calendar') }}" aria-label="مشاهده تقویم">{{ Ashkra::icon('chevron-left') }}</a>@endif
            </div>
            @foreach ($dues as $due) @widget($due) @endforeach
        </section>
    @endif

    @if ($can_tx)
        <section class="as-panel as-cell as-cell-recent">
            <div class="as-between as-top">
                <h3><span class="as-tile as-good">{{ Ashkra::icon('arrow-down-up') }}</span>تراکنش‌های اخیر</h3>
                <a class="as-act as-tiny" href="{{ route('transactions.index') }}">{{ Ashkra::icon('list-filter', 15) }} همه</a>
            </div>
            <div class="as-tx as-th"><span>شرح تراکنش</span><span>تاریخ</span><span>مبلغ</span><span>نوع</span></div>
            @forelse ($recent as $row)
                <a class="as-tx" href="{{ route('transactions.show', $row->id) }}">
                    <span><span class="as-tile as-{{ $row->type === 'income' ? 'info' : 'bad' }}">{{ Ashkra::icon($row->type === 'income' ? 'arrow-down-left' : 'arrow-up-right') }}</span>{{ \Illuminate\Support\Str::limit($row->description ?: ($row->contact?->name ?: $row->number), 60) }}</span>
                    <span>{{ Jalali::format($row->paid_at, 'j F Y', true) }}</span>
                    <b>{{ DisplayScale::format(money($row->amount, $row->currency_code)) }}</b>
                    <span><span class="as-chip as-{{ $row->type === 'income' ? 'good' : 'bad' }}">{{ $row->type === 'income' ? 'درآمد' : 'هزینه' }}</span></span>
                </a>
            @empty
                <p class="as-empty">هنوز تراکنشی ثبت نشده است.</p>
            @endforelse
        </section>
    @endif
</div>
