<div id="widget-{{ $class->model->id }}" class="as-wallet {{ $class->model->settings->width }} my-8">
    @include($class->views['header'], ['header_class' => ''])

    @if (\App\Utilities\Ashkra::active())
        <div class="as-money">{{ \App\Utilities\Ashkra::money(\App\Utilities\DisplayScale::format($total)) }}</div>
        @can('create-banking-transactions')
            <div class="as-inline as-pair">
                <a class="as-act as-primary" href="{{ route('transactions.create', ['type' => 'income']) }}">{{ \App\Utilities\Ashkra::icon('arrow-down-to-line') }} ثبت درآمد</a>
                <a class="as-act as-soft" href="{{ route('transactions.create', ['type' => 'expense']) }}">{{ \App\Utilities\Ashkra::icon('arrow-up-from-line') }} ثبت هزینه</a>
            </div>
        @endcan
        <div class="as-between"><h4>حساب‌های من</h4><a class="as-act as-tiny" href="{{ route('accounts.index') }}">{{ \App\Utilities\Ashkra::icon('chevron-left', 15) }} همه</a></div>
        <div class="as-accounts">
            @foreach (array_slice($accounts, 0, 4) as $i => $item)
                <a class="as-account" href="{{ route('accounts.show', $item->id) }}">
                    <h4><span class="as-tile as-{{ $item->type === 'cash' ? 'good' : ['bad', 'info', 'warn', 'good'][$i] }}">{{ \App\Utilities\Ashkra::icon($item->type === 'cash' ? 'banknote' : 'landmark', 15) }}</span>{{ $item->name }}</h4>
                    <strong>{{ \App\Utilities\Ashkra::money(\App\Utilities\DisplayScale::format($item->balance_formatted)) }}</strong>
                    <small>فعال</small>
                </a>
            @endforeach
        </div>
    @else
    <ul class="text-sm space-y-3 my-3">
        @foreach($accounts as $item)
            <li class="flex justify-between">
                {{ $item->name }}

                <span class="font-medium">
                    {{ \App\Utilities\DisplayScale::format($item->balance_formatted) }}
                </span>
            </li>
        @endforeach
    </ul>
    @endif
</div>
