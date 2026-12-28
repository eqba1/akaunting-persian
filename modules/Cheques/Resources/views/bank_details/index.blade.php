<x-layouts.admin>
    <x-slot name="title">{{ trans('cheques::general.menu.bank_details') }}</x-slot>

    <x-slot name="buttons">
        @can('create-banking-accounts')
            @can('update-cheques-bank-details')
                <a href="{{ route('cheques.bank-details.create') }}" class="chq-btn chq-btn-primary" data-testid="bank-details-new">{{ trans('cheques::general.buttons.new_bank_account') }}</a>
            @endcan
        @endcan
    </x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')

        <div class="chq-card chq-table-wrap">
            <table class="chq-table">
                <thead>
                    <tr>
                        <th>{{ trans('general.name') }}</th>
                        <th>{{ trans('cheques::general.fields.kind') }}</th>
                        <th>{{ trans('cheques::general.fields.bank_account_number') }}</th>
                        <th>{{ trans('cheques::general.fields.account_type') }}</th>
                        <th>{{ trans('cheques::general.fields.branch_name') }}</th>
                        <th>{{ trans('cheques::general.fields.iban') }}</th>
                        <th>{{ trans('cheques::general.fields.currency_code') }}</th>
                        <th>{{ trans('cheques::general.fields.show_on_invoice') }}</th>
                        <th class="chq-num">{{ trans('cheques::general.fields.blocked_amount') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($accounts as $account)
                        @php $detail = $details[$account->id] ?? null; @endphp
                        <tr>
                            <td>{{ $account->name }}</td>
                            <td>{{ trans('cheques::general.kinds.' . ($detail->kind ?? 'bank')) }}</td>
                            <td>{{ $account->number }}</td>
                            <td>{{ $detail && $detail->account_type ? trans('cheques::general.account_types.' . $detail->account_type) : '' }}</td>
                            <td>{{ $detail->branch_name ?? '' }}</td>
                            <td style="direction:ltr">{{ $detail->iban ?? '' }}</td>
                            <td>{{ $account->currency_code }}</td>
                            <td>{{ $detail && $detail->show_on_invoice ? '✓' : '' }}</td>
                            <td class="chq-num">{{ $detail ? money($detail->blocked_amount, $account->currency_code)->format() : '' }}</td>
                            <td>
                                @can('update-cheques-bank-details')
                                    <a href="{{ route('cheques.bank-details.edit', $account->id) }}" class="chq-btn chq-btn-sm">{{ trans('cheques::general.buttons.edit') }}</a>
                                @endcan
                                @if (! $detail)
                                    <span class="chq-muted">{{ trans('cheques::general.labels.not_set') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-slot>
</x-layouts.admin>
