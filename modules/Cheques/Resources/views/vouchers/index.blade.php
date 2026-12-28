<x-layouts.admin>
    <x-slot name="title">{{ trans('cheques::general.menu.' . ($type === 'receipt' ? 'receipts' : 'payments')) }}</x-slot>

    <x-slot name="buttons">
        @can('create-cheques-vouchers')
            <a href="{{ route('cheques.vouchers.create', ['type' => $type]) }}" class="chq-btn chq-btn-primary">
                {{ trans('cheques::general.buttons.' . ($type === 'receipt' ? 'new_receipt' : 'new_payment')) }}
            </a>
        @endcan
    </x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')

        <div class="chq-tabs">
            <a href="{{ route('cheques.vouchers.index', ['type' => 'receipt']) }}" class="{{ $type === 'receipt' ? 'active' : '' }}">{{ trans('cheques::general.menu.receipts') }}</a>
            <a href="{{ route('cheques.vouchers.index', ['type' => 'payment']) }}" class="{{ $type === 'payment' ? 'active' : '' }}">{{ trans('cheques::general.menu.payments') }}</a>
        </div>

        <div class="chq-card chq-table-wrap">
            <table class="chq-table">
                <thead>
                    <tr>
                        <th>{{ trans('cheques::general.fields.voucher_number') }}</th>
                        <th>{{ trans('cheques::general.fields.date') }}</th>
                        <th>{{ trans('cheques::general.fields.type') }}</th>
                        <th>{{ trans('cheques::general.fields.contact') }}</th>
                        <th>{{ trans('cheques::general.fields.cash_box') }}</th>
                        <th class="chq-num">{{ trans('cheques::general.fields.total') }}</th>
                        <th>{{ trans('cheques::general.fields.description') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($vouchers as $voucher)
                        <tr>
                            <td><a href="{{ route('cheques.vouchers.show', $voucher->id) }}" style="color:#55588b;font-weight:600">{{ $voucher->number }}</a></td>
                            <td>{{ company_date($voucher->paid_at) }}</td>
                            <td>{{ $voucher->kind ? trans('cheques::general.voucher_kinds.' . $voucher->type . '.' . $voucher->kind) : '' }}</td>
                            <td>{{ $voucher->contact->name }}</td>
                            <td>{{ $voucher->account->name }}</td>
                            <td class="chq-num"><x-money :amount="$voucher->total" :currency="$voucher->currency_code" /></td>
                            <td>{{ \Illuminate\Support\Str::limit($voucher->description, 60) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="chq-muted">{{ trans('cheques::general.labels.no_records') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $vouchers->links() }}
    </x-slot>
</x-layouts.admin>
