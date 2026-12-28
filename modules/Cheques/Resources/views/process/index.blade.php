<x-layouts.admin>
    <x-slot name="title">{{ trans('cheques::general.process.title') }}</x-slot>

    <x-slot name="buttons">
        @can('create-cheques-vouchers')
            <a href="{{ route('cheques.vouchers.create', ['type' => 'receipt']) }}" class="chq-btn chq-btn-primary">{{ trans('cheques::general.buttons.new_receipt') }}</a>
            <a href="{{ route('cheques.vouchers.create', ['type' => 'payment']) }}" class="chq-btn">{{ trans('cheques::general.buttons.new_payment') }}</a>
        @endcan
    </x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')

        @php
            $count = fn ($direction, $status) => $counts[$direction . '.' . $status] ?? 0;
            $list = fn ($direction, $status) => route('cheques.cheques.index', ['direction' => $direction, 'status' => $status]);
        @endphp

        <div class="chq-card">
            <h3>{{ trans('cheques::general.process.sources') }}</h3>
            <div class="chq-flow">
                <a class="chq-step" href="{{ route('cheques.bank-details.index') }}">{{ trans('cheques::general.kinds.bank') }}</a>
                <a class="chq-step" href="{{ route('cheques.bank-details.index') }}">{{ trans('cheques::general.kinds.cash') }}</a>
                <a class="chq-step" href="{{ route('cheques.cheque-books.index') }}">{{ trans_choice('cheques::general.books', 2) }}</a>
                <a class="chq-step" href="{{ route('cheques.overview') }}">{{ trans('cheques::general.menu.overview') }}</a>
            </div>
        </div>

        <div class="chq-card">
            <h3>{{ trans('cheques::general.process.receive') }}</h3>
            <div class="chq-flow">
                <div>
                    <a class="chq-step" href="{{ route('cheques.vouchers.create', ['type' => 'receipt']) }}">{{ trans('cheques::general.buttons.new_receipt') }}</a>
                </div>
                <div>
                    <a class="chq-step" href="{{ $list('received', 'in_hand') }}">{{ trans('cheques::general.operations.deposit') }}<small>{{ trans('cheques::general.statuses.received.in_hand') }}: {{ $count('received', 'in_hand') }}</small></a>
                    <div class="chq-arrow">&#8595;</div>
                    <a class="chq-step" href="{{ $list('received', 'deposited') }}">{{ trans('cheques::general.operations.clear') }} / {{ trans('cheques::general.operations.bounce') }}<small>{{ trans('cheques::general.statuses.received.deposited') }}: {{ $count('received', 'deposited') }}</small></a>
                </div>
                <div>
                    <a class="chq-step" href="{{ $list('received', 'in_hand') }}">{{ trans('cheques::general.operations.cash') }}<small>{{ trans('cheques::general.statuses.received.in_hand') }}: {{ $count('received', 'in_hand') }}</small></a>
                </div>
                <div>
                    <a class="chq-step" href="{{ route('cheques.vouchers.create', ['type' => 'payment']) }}">{{ trans('cheques::general.operations.spend') }}<small>{{ trans('cheques::general.statuses.received.in_hand') }}: {{ $count('received', 'in_hand') }}</small></a>
                    <div class="chq-arrow">&#8595;</div>
                    <a class="chq-step" href="{{ $list('received', 'spent') }}">{{ trans('cheques::general.operations.return_from_spend') }}<small>{{ trans('cheques::general.statuses.received.spent') }}: {{ $count('received', 'spent') }}</small></a>
                </div>
                <div>
                    <a class="chq-step" href="{{ $list('received', 'bounced') }}">{{ trans('cheques::general.operations.refund') }}<small>{{ trans('cheques::general.statuses.received.bounced') }}: {{ $count('received', 'bounced') }}</small></a>
                </div>
            </div>
        </div>

        <div class="chq-card">
            <h3>{{ trans('cheques::general.process.pay') }}</h3>
            <div class="chq-flow">
                <div>
                    <a class="chq-step" href="{{ route('cheques.vouchers.create', ['type' => 'payment']) }}">{{ trans('cheques::general.buttons.new_payment') }}</a>
                </div>
                <div>
                    <a class="chq-step" href="{{ $list('issued', 'outstanding') }}">{{ trans('cheques::general.operations.clear_issued') }}<small>{{ trans('cheques::general.statuses.issued.outstanding') }}: {{ $count('issued', 'outstanding') }}</small></a>
                </div>
                <div>
                    <a class="chq-step" href="{{ $list('issued', 'outstanding') }}">{{ trans('cheques::general.operations.refund_issued') }}<small>{{ trans('cheques::general.statuses.issued.outstanding') }}: {{ $count('issued', 'outstanding') }}</small></a>
                </div>
            </div>
            <p class="chq-muted" style="margin-top:12px">{{ trans('cheques::general.process.hint') }}</p>
        </div>
    </x-slot>
</x-layouts.admin>
