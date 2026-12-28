<x-layouts.admin>
    <x-slot name="title">{{ trans_choice('cheques::general.cheques', 1) }} {{ $cheque->number }}</x-slot>

    <x-slot name="buttons">
        <a href="{{ route('cheques.cheques.index', ['direction' => $cheque->direction]) }}" class="chq-btn">{{ trans('cheques::general.buttons.back') }}</a>
        @if (! $cheque->isReceived())
            <a href="{{ route('cheques.cheques.print-cheque', $cheque->id) }}" target="_blank" class="chq-btn">{{ trans('cheques::general.buttons.print_cheque') }}</a>
        @endif
    </x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')

        <div class="chq-card">
            <div class="chq-actions" style="margin-bottom:14px">
                @include('cheques::partials.status', ['cheque' => $cheque])
                @if ($cheque->is_overdue)
                    <span class="chq-overdue">{{ trans('cheques::general.labels.overdue') }}</span>
                @endif
            </div>
            <div class="chq-kv">
                <div><span>{{ trans('cheques::general.fields.number') }}</span>{{ $cheque->number }}</div>
                <div><span>{{ trans('cheques::general.fields.sayad_id') }}</span>{{ $cheque->sayad_id ?: '—' }}</div>
                <div><span>{{ trans('cheques::general.fields.amount') }}</span><x-money :amount="$cheque->amount" :currency="$cheque->currency_code" /></div>
                <div><span>{{ trans('cheques::general.fields.due_at') }}</span>{{ company_date($cheque->due_at) }}</div>
                <div><span>{{ trans('cheques::general.fields.bank_name') }}</span>{{ $cheque->bank_name }} {{ $cheque->branch_name }} {{ $cheque->branch_code }}</div>
                <div><span>{{ trans('cheques::general.fields.bank_account_number') }}</span>{{ $cheque->bank_account_number }}</div>
                <div><span>{{ trans('cheques::general.fields.owner_name') }}</span>{{ $cheque->owner_name }}</div>
                <div><span>{{ trans('cheques::general.fields.contact') }}</span>{{ $cheque->contact->name }}</div>
                @if ($cheque->holder_contact_id)
                    <div><span>{{ trans('cheques::general.fields.holder') }}</span>{{ $cheque->holder->name }}</div>
                @endif
                <div><span>{{ trans('cheques::general.fields.location') }}</span>{{ $cheque->location->name }}</div>
                <div><span>{{ trans('cheques::general.fields.sayad_registered') }}</span>{{ $cheque->sayad_registered ? trans('general.yes') : trans('general.no') }}</div>
                @if ($cheque->voucher)
                    <div><span>{{ trans('cheques::general.voucher_types.' . $cheque->voucher->type) }}</span><a href="{{ route('cheques.vouchers.show', $cheque->voucher_id) }}" style="color:#55588b">{{ $cheque->voucher->number }}</a></div>
                @endif
                <div style="grid-column:1/-1"><span>{{ trans('cheques::general.fields.description') }}</span>{{ $cheque->description }}</div>
            </div>
        </div>

        {{-- C-01..C-10 --}}
        @can('update-cheques-cheques')
            <div class="chq-card">
                <h3>{{ trans('cheques::general.labels.available_operations') }}</h3>
                @if (empty($cheque->available_operations))
                    <p class="chq-muted">{{ trans('cheques::general.labels.no_operations') }}</p>
                @else
                    <form method="POST" action="{{ route('cheques.cheques.operate', $cheque->id) }}" id="operation-form">
                        @csrf
                        <div class="chq-grid">
                            <div class="chq-field">
                                <label>{{ trans('cheques::general.fields.operation') }} <span class="req">*</span></label>
                                <select name="type" class="chq-input" id="operation-type" onchange="chqOperationChanged()">
                                    @foreach ($cheque->available_operations as $operation)
                                        <option value="{{ $operation }}" data-hint="{{ trans('cheques::general.operation_hints.' . $operation) }}">{{ trans('cheques::general.operations.' . $operation) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="chq-field">
                                <label>{{ trans('cheques::general.fields.date') }} <span class="req">*</span></label>
                                <input type="text" name="operated_at" class="chq-input chq-jdate" autocomplete="off" value="{{ company_date_input(now()) }}" required>
                            </div>
                            <div class="chq-field chq-hidden" id="operation-bank">
                                <label>{{ trans('cheques::general.kinds.bank') }} <span class="req">*</span></label>
                                <select name="account_id" class="chq-input" disabled>
                                    @foreach ($banks as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="chq-field chq-hidden" id="operation-account">
                                <label>{{ trans('cheques::general.fields.location') }} <span class="req">*</span></label>
                                <select name="account_id" class="chq-input" disabled>
                                    @foreach ($accounts as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="chq-field" style="grid-column:1/-1">
                                <label>{{ trans('cheques::general.fields.description') }}</label>
                                <input type="text" name="description" class="chq-input">
                            </div>
                        </div>
                        <p class="chq-muted" id="operation-hint" style="margin:10px 0"></p>
                        <button type="submit" class="chq-btn chq-btn-primary">{{ trans('cheques::general.buttons.apply') }}</button>
                    </form>
                @endif

                @if ($cheque->canUndoLastOperation())
                    <form method="POST" action="{{ route('cheques.cheques.undo', $cheque->id) }}" style="margin-top:14px" onsubmit="return confirm({{ \Illuminate\Support\Js::from(trans('cheques::general.buttons.undo') . '?') }})">
                        @csrf
                        <button type="submit" class="chq-btn chq-btn-danger">{{ trans('cheques::general.buttons.undo') }}: {{ trans('cheques::general.operations.' . $cheque->last_operation->type) }}</button>
                    </form>
                @endif
            </div>
        @endcan

        {{-- C-09 / L-06 --}}
        <div class="chq-card chq-table-wrap">
            <h3>{{ trans('cheques::general.labels.history') }}</h3>
            <table class="chq-table">
                <thead>
                    <tr>
                        <th>{{ trans('cheques::general.fields.operation_number') }}</th>
                        <th>{{ trans('cheques::general.fields.operation') }}</th>
                        <th>{{ trans('cheques::general.fields.date') }}</th>
                        <th>{{ trans('cheques::general.fields.status') }}</th>
                        <th>{{ trans('cheques::general.fields.contact') }}</th>
                        <th>{{ trans('cheques::general.fields.location') }}</th>
                        <th>{{ trans('cheques::general.fields.description') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($cheque->operations as $operation)
                        <tr>
                            <td>{{ $operation->number }}</td>
                            <td>
                                {{ trans('cheques::general.operations.' . $operation->type) }}
                                @if ($operation->voucher)
                                    — <a href="{{ route('cheques.vouchers.show', $operation->voucher_id) }}" style="color:#55588b">{{ $operation->voucher->number }}</a>
                                @endif
                                @if ($operation->transfer_id)
                                    — <a href="{{ route('transfers.show', $operation->transfer_id) }}" style="color:#55588b">{{ trans_choice('general.transfers', 1) }}</a>
                                @endif
                            </td>
                            <td>{{ company_date($operation->operated_at) }}</td>
                            <td>
                                @if ($operation->from_status)
                                    {{ trans('cheques::general.statuses.' . $cheque->direction . '.' . $operation->from_status) }} &larr;
                                @endif
                                {{ trans('cheques::general.statuses.' . $cheque->direction . '.' . $operation->to_status) }}
                            </td>
                            <td>{{ $operation->contact->name }}</td>
                            <td>{{ $operation->account->name }}</td>
                            <td>{{ $operation->description }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-slot>

    @push('scripts_end')
        <script type="text/javascript">
            function chqOperationChanged() {
                var select = document.getElementById('operation-type');
                if (! select) {
                    return;
                }

                var type = select.value;
                var bank = document.getElementById('operation-bank');
                var account = document.getElementById('operation-account');

                bank.classList.toggle('chq-hidden', type !== 'deposit');
                bank.querySelector('select').disabled = type !== 'deposit';
                account.classList.toggle('chq-hidden', type !== 'cash');
                account.querySelector('select').disabled = type !== 'cash';

                document.getElementById('operation-hint').textContent = select.options[select.selectedIndex].dataset.hint;
            }

            document.addEventListener('DOMContentLoaded', chqOperationChanged);
        </script>
    @endpush
</x-layouts.admin>
