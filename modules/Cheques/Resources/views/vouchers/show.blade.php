<x-layouts.admin>
    <x-slot name="title">{{ trans('cheques::general.voucher_types.' . $voucher->type) }} {{ $voucher->number }}</x-slot>

    <x-slot name="buttons">
        <a href="{{ route('cheques.vouchers.index', ['type' => $voucher->type]) }}" class="chq-btn">{{ trans('cheques::general.buttons.back') }}</a>
        <button type="button" class="chq-btn" onclick="window.print()">{{ trans('cheques::general.buttons.print') }}</button>
        @can('delete-cheques-vouchers')
            <form method="POST" action="{{ route('cheques.vouchers.destroy', $voucher->id) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(trans('cheques::general.buttons.delete') . ' ' . $voucher->number . '?') }})" style="display:inline">
                @csrf
                @method('DELETE')
                <button type="submit" class="chq-btn chq-btn-danger">{{ trans('cheques::general.buttons.delete') }}</button>
            </form>
        @endcan
    </x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')

        <div class="chq-card">
            <div class="chq-kv">
                <div><span>{{ trans('cheques::general.fields.type') }}</span>{{ $voucher->kind ? trans('cheques::general.voucher_kinds.' . $voucher->type . '.' . $voucher->kind) : trans('cheques::general.voucher_types.' . $voucher->type) }}</div>
                <div><span>{{ trans('cheques::general.fields.contact') }}</span>{{ $voucher->contact->name }}</div>
                <div><span>{{ trans('cheques::general.fields.voucher_number') }}</span>{{ $voucher->number }}</div>
                <div><span>{{ trans('cheques::general.fields.date') }}</span>{{ company_date($voucher->paid_at) }}</div>
                <div><span>{{ trans('cheques::general.fields.cash_box') }}</span>{{ $voucher->account->name }}</div>
                <div><span>{{ trans('cheques::general.fields.currency_code') }}</span>{{ $voucher->currency_code }} ({{ $voucher->currency_rate }})</div>
                <div><span>{{ trans('cheques::general.fields.cash_amount') }}</span><x-money :amount="$voucher->cash_amount" :currency="$voucher->currency_code" /></div>
                <div><span>{{ trans('cheques::general.fields.transfer_amount') }}</span><x-money :amount="$voucher->transfer_amount" :currency="$voucher->currency_code" />@if ($voucher->transfer_amount > 0) — {{ $voucher->transfer_account->name }} {{ $voucher->transfer_reference }}@endif</div>
                <div style="grid-column:1/-1"><span>{{ trans('cheques::general.fields.description') }}</span>{{ $voucher->description }}</div>
            </div>
        </div>

        @if ($voucher->cheques->count())
            <div class="chq-card chq-table-wrap">
                <h3>{{ $voucher->isReceipt() ? trans('cheques::general.labels.cheque_tab') : trans('cheques::general.labels.issued_tab') }}</h3>
                <table class="chq-table">
                    <thead>
                        <tr>
                            <th>{{ trans('cheques::general.fields.number') }}</th>
                            <th>{{ trans('cheques::general.fields.sayad_id') }}</th>
                            <th class="chq-num">{{ trans('cheques::general.fields.amount') }}</th>
                            <th>{{ trans('cheques::general.fields.due_at') }}</th>
                            <th>{{ trans('cheques::general.fields.bank_name') }}</th>
                            <th>{{ trans('cheques::general.fields.branch_code') }}</th>
                            <th>{{ trans('cheques::general.fields.branch_name') }}</th>
                            <th>{{ trans('cheques::general.fields.bank_account_number') }}</th>
                            <th>{{ trans('cheques::general.fields.description') }}</th>
                            <th>{{ trans('cheques::general.fields.owner_name') }}</th>
                            <th>{{ trans('cheques::general.fields.status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($voucher->cheques as $cheque)
                            <tr>
                                <td><a href="{{ route('cheques.cheques.show', $cheque->id) }}" style="color:#55588b;font-weight:600">{{ $cheque->number }}</a></td>
                                <td>{{ $cheque->sayad_id }}</td>
                                <td class="chq-num"><x-money :amount="$cheque->amount" :currency="$cheque->currency_code" /></td>
                                <td>{{ company_date($cheque->due_at) }}</td>
                                <td>{{ $cheque->bank_name }}</td>
                                <td>{{ $cheque->branch_code }}</td>
                                <td>{{ $cheque->branch_name }}</td>
                                <td>{{ $cheque->bank_account_number }}</td>
                                <td>{{ $cheque->description }}</td>
                                <td>{{ $cheque->owner_name }}</td>
                                <td>@include('cheques::partials.status', ['cheque' => $cheque])</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr><td colspan="2">{{ trans('cheques::general.labels.sum') }} ({{ $voucher->cheques->count() }})</td><td class="chq-num"><x-money :amount="$voucher->cheques->sum('amount')" :currency="$voucher->currency_code" /></td><td colspan="8"></td></tr>
                    </tfoot>
                </table>
            </div>
        @endif

        @if ($spent->count())
            <div class="chq-card chq-table-wrap">
                <h3>{{ trans('cheques::general.labels.spent_tab') }}</h3>
                <table class="chq-table">
                    <thead>
                        <tr>
                            <th>{{ trans('cheques::general.fields.number') }}</th>
                            <th class="chq-num">{{ trans('cheques::general.fields.amount') }}</th>
                            <th>{{ trans('cheques::general.fields.due_at') }}</th>
                            <th>{{ trans('cheques::general.fields.status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($spent as $cheque)
                            <tr>
                                <td><a href="{{ route('cheques.cheques.show', $cheque->id) }}" style="color:#55588b;font-weight:600">{{ $cheque->number }}</a></td>
                                <td class="chq-num"><x-money :amount="$cheque->amount" :currency="$cheque->currency_code" /></td>
                                <td>{{ company_date($cheque->due_at) }}</td>
                                <td>@include('cheques::partials.status', ['cheque' => $cheque])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        {{-- R-06: related documents --}}
        <div class="chq-card chq-table-wrap">
            <h3>{{ trans('cheques::general.labels.related') }}</h3>
            <table class="chq-table">
                <thead>
                    <tr>
                        <th>{{ trans_choice('general.transactions', 1) }}</th>
                        <th>{{ trans('cheques::general.labels.method') }}</th>
                        <th>{{ trans('cheques::general.fields.account') }}</th>
                        <th>{{ trans('cheques::general.fields.documents') }}</th>
                        <th>{{ trans_choice('cheques::general.cheques', 1) }}</th>
                        <th class="chq-num">{{ trans('cheques::general.fields.amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($voucher->voucher_transactions as $link)
                        <tr>
                            <td>
                                @if ($link->transaction)
                                    <a href="{{ route('transactions.show', $link->transaction->id) }}" style="color:#55588b">{{ $link->transaction->number }}</a>
                                    <span class="chq-muted">({{ trans_choice('general.' . (str_contains($link->transaction->type, 'income') ? 'incomes' : 'expenses'), 1) }})</span>
                                @endif
                            </td>
                            <td>{{ trans('cheques::general.methods.' . $link->method) }}</td>
                            <td>{{ $link->transaction?->account?->name }}</td>
                            <td>
                                @if ($link->document)
                                    <a href="{{ route($link->document->type === 'invoice' ? 'invoices.show' : 'bills.show', $link->document->id) }}" style="color:#55588b">{{ $link->document->document_number }}</a>
                                @else
                                    <span class="chq-muted">{{ $link->method === 'discount' ? '' : trans('cheques::general.labels.unallocated') }}</span>
                                @endif
                            </td>
                            <td>{{ $link->cheque?->number }}</td>
                            <td class="chq-num">@if ($link->transaction)<x-money :amount="$link->transaction->amount" :currency="$link->transaction->currency_code" />@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="chq-card">
            <div class="chq-summary">
                <div>{{ trans('cheques::general.fields.total') }}<strong><x-money :amount="$voucher->total" :currency="$voucher->currency_code" /></strong></div>
                <div>{{ trans('cheques::general.fields.discount') }}<strong><x-money :amount="$voucher->discount" :currency="$voucher->currency_code" /></strong></div>
                <div>{{ trans('cheques::general.fields.' . ($voucher->isReceipt() ? 'received_total' : 'paid_total')) }}<strong><x-money :amount="$voucher->total - $voucher->discount" :currency="$voucher->currency_code" /></strong></div>
                <div>{{ trans('cheques::general.fields.total_default') }}<strong><x-money :amount="$voucher->total / ($voucher->currency_rate ?: 1)" :currency="default_currency()" /></strong></div>
            </div>
            <p class="chq-muted" style="margin-top:12px">
                {{ trans('cheques::general.labels.status_booked') }}
                @if ($voucher->allocations->count())
                    — {{ trans('cheques::general.labels.for_documents', ['documents' => $voucher->allocations->map(fn ($a) => $a->document->document_number)->implode('، ')]) }}
                @endif
            </p>
        </div>
    </x-slot>
</x-layouts.admin>
