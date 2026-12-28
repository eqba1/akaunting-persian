<x-layouts.admin>
    <x-slot name="title">{{ trans('general.title.new', ['type' => trans('cheques::general.voucher_types.' . $type)]) }}</x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')
        @include('cheques::partials.errors')

        @php
            $receipt = $type === 'receipt';
            $old_docs = collect(old('documents', []))->keyBy('document_id');
        @endphp

        {{-- Step 1: counterparty and currency (reloads the page with their open documents) --}}
        <form method="GET" action="{{ route('cheques.vouchers.create') }}" class="chq-card chq-noprint" id="voucher-load">
            <input type="hidden" name="type" value="{{ $type }}">
            <div class="chq-grid">
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.contact') }} <span class="req">*</span></label>
                    <select name="contact_id" class="chq-input" onchange="this.form.submit()">
                        <option value="">—</option>
                        @foreach ($contacts as $item)
                            <option value="{{ $item->id }}" @selected($contact && $contact->id == $item->id)>{{ $item->name }} ({{ trans_choice('general.' . $item->type . 's', 1) }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.currency_code') }} <span class="req">*</span></label>
                    <select name="currency_code" class="chq-input" onchange="this.form.submit()">
                        @foreach ($currencies as $code => $name)
                            <option value="{{ $code }}" @selected($currency_code == $code)>{{ $name }} ({{ $code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="chq-field" style="align-self:end">
                    <button type="submit" class="chq-btn">{{ trans('cheques::general.buttons.load') }}</button>
                </div>
            </div>
        </form>

        @if (! $contact)
            <div class="chq-card"><p class="chq-muted">{{ trans('cheques::general.labels.select_contact_first') }}</p></div>
        @else
        <form method="POST" action="{{ route('cheques.vouchers.store') }}" id="voucher-form">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <input type="hidden" name="contact_id" value="{{ $contact->id }}">
            <input type="hidden" name="currency_code" value="{{ $currency_code }}">

            {{-- R-01 --}}
            <div class="chq-card">
                <h3>{{ trans('cheques::general.voucher_types.' . $type) }} — {{ $contact->name }}</h3>
                <div class="chq-grid">
                    <div class="chq-field">
                        <label>{{ trans('cheques::general.fields.type') }} <span class="req">*</span></label>
                        <select name="kind" class="chq-input">
                            @foreach (trans('cheques::general.voucher_kinds.' . $type) as $key => $label)
                                <option value="{{ $key }}" @selected(old('kind') == $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="chq-field">
                        <label>{{ trans('cheques::general.fields.voucher_number') }}</label>
                        <input type="text" name="number" class="chq-input" value="{{ old('number', $number) }}">
                    </div>
                    <div class="chq-field">
                        <label>{{ trans('cheques::general.fields.date') }} <span class="req">*</span></label>
                        <input type="text" name="paid_at" class="chq-input chq-jdate" autocomplete="off" value="{{ company_date_input(old('paid_at', now())) }}" required>
                    </div>
                    <div class="chq-field">
                        <label>{{ trans('cheques::general.fields.cash_box') }} <span class="req">*</span></label>
                        <select name="account_id" class="chq-input" required>
                            @foreach ($cash_boxes as $id => $name)
                                <option value="{{ $id }}" @selected(old('account_id', setting('default.account')) == $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="chq-field">
                        <label>{{ trans('cheques::general.fields.currency_rate') }}</label>
                        <input type="number" step="any" min="0" name="currency_rate" id="currency_rate" class="chq-input" value="{{ old('currency_rate', currency($currency_code)->getRate()) }}" {{ $currency_code == default_currency() ? 'readonly' : '' }}>
                    </div>
                    <div class="chq-field" style="grid-column: 1 / -1">
                        <label>{{ trans('cheques::general.fields.description') }}</label>
                        <textarea name="description" class="chq-input">{{ old('description') }}</textarea>
                    </div>
                </div>
            </div>

            {{-- R-02 --}}
            <div class="chq-card">
                <h3>{{ trans('cheques::general.fields.documents') }}</h3>
                @if ($documents->isEmpty())
                    <p class="chq-muted">{{ trans('cheques::general.labels.no_records') }} — {{ trans('cheques::general.labels.unallocated') }}</p>
                @else
                    <div class="chq-table-wrap">
                        <table class="chq-table">
                            <thead>
                                <tr>
                                    <th></th>
                                    <th>{{ trans_choice('general.numbers', 1) }}</th>
                                    <th>{{ trans('invoices.due_date') }}</th>
                                    <th class="chq-num">{{ trans('general.amount') }}</th>
                                    <th class="chq-num">{{ trans('cheques::general.fields.open_amount') }}</th>
                                    <th>{{ trans('cheques::general.fields.allocate') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($documents as $i => $document)
                                    @php $checked = $old_docs->has($document->id) || (! old('documents') && request('document_id') == $document->id); @endphp
                                    <tr>
                                        <td><input type="checkbox" name="documents[{{ $i }}][document_id]" value="{{ $document->id }}" @checked($checked)></td>
                                        <td>{{ $document->document_number }}</td>
                                        <td>{{ company_date($document->due_at) }}</td>
                                        <td class="chq-num"><x-money :amount="$document->amount" :currency="$document->currency_code" /></td>
                                        <td class="chq-num"><x-money :amount="$document->open_amount" :currency="$document->currency_code" /></td>
                                        <td><input type="number" step="any" min="0" max="{{ $document->open_amount }}" name="documents[{{ $i }}][amount]" class="chq-input" value="{{ $old_docs[$document->id]['amount'] ?? '' }}" placeholder="{{ $document->open_amount }}"></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <p class="chq-muted" style="margin-top:10px">{{ trans('cheques::general.labels.allocation_hint') }}</p>
            </div>

            {{-- R-03 / R-04 : cheques --}}
            @if ($receipt)
                <div class="chq-card">
                    <h3>{{ trans('cheques::general.labels.cheque_tab') }}</h3>
                    <div class="chq-table-wrap">
                        <table class="chq-table" id="cheque-rows">
                            <thead>
                                <tr>
                                    <th>{{ trans('cheques::general.fields.number') }} *</th>
                                    <th>{{ trans('cheques::general.fields.sayad_id') }}</th>
                                    <th>{{ trans('cheques::general.fields.amount') }} *</th>
                                    <th>{{ trans('cheques::general.fields.due_at') }} *</th>
                                    <th>{{ trans('cheques::general.fields.bank_name') }}</th>
                                    <th>{{ trans('cheques::general.fields.branch_code') }}</th>
                                    <th>{{ trans('cheques::general.fields.branch_name') }}</th>
                                    <th>{{ trans('cheques::general.fields.bank_account_number') }}</th>
                                    <th>{{ trans('cheques::general.fields.description') }}</th>
                                    <th>{{ trans('cheques::general.fields.owner_name') }}</th>
                                    <th>{{ trans('cheques::general.fields.sayad_registered') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach (old('cheques', []) as $i => $row)
                                    @include('cheques::vouchers.partials.cheque_row', ['i' => $i, 'row' => $row])
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <template id="cheque-row-template">
                        @include('cheques::vouchers.partials.cheque_row', ['i' => '__i__', 'row' => []])
                    </template>
                    <div class="chq-actions" style="margin-top:10px">
                        <button type="button" class="chq-btn chq-btn-sm" onclick="chqAddRow('cheque-rows', 'cheque-row-template')">+ {{ trans('cheques::general.buttons.add_cheque') }}</button>
                    </div>
                </div>
            @else
                {{-- P-02: our own cheques --}}
                <div class="chq-card">
                    <h3>{{ trans('cheques::general.labels.issued_tab') }}</h3>
                    @if ($leaves->isEmpty())
                        <p class="chq-muted">{{ trans('cheques::general.labels.no_leaves') }}</p>
                    @else
                        <div class="chq-table-wrap">
                            <table class="chq-table" id="issued-rows">
                                <thead>
                                    <tr>
                                        <th>{{ trans('cheques::general.fields.leaf') }} *</th>
                                        <th>{{ trans('cheques::general.fields.amount') }} *</th>
                                        <th>{{ trans('cheques::general.fields.due_at') }} *</th>
                                        <th>{{ trans('cheques::general.fields.sayad_id') }}</th>
                                        <th>{{ trans('cheques::general.fields.description') }}</th>
                                        <th>{{ trans('cheques::general.fields.sayad_registered') }}</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach (old('issued_cheques', []) as $i => $row)
                                        @include('cheques::vouchers.partials.issued_row', ['i' => $i, 'row' => $row])
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <template id="issued-row-template">
                            @include('cheques::vouchers.partials.issued_row', ['i' => '__i__', 'row' => []])
                        </template>
                        <div class="chq-actions" style="margin-top:10px">
                            <button type="button" class="chq-btn chq-btn-sm" onclick="chqAddRow('issued-rows', 'issued-row-template')">+ {{ trans('cheques::general.buttons.add_cheque') }}</button>
                        </div>
                    @endif
                </div>

                {{-- C-04: spend received cheques --}}
                <div class="chq-card">
                    <h3>{{ trans('cheques::general.labels.spent_tab') }}</h3>
                    @if ($in_hand->isEmpty())
                        <p class="chq-muted">{{ trans('cheques::general.labels.no_in_hand') }}</p>
                    @else
                        <div class="chq-table-wrap">
                            <table class="chq-table">
                                <thead>
                                    <tr>
                                        <th></th>
                                        <th>{{ trans('cheques::general.fields.number') }}</th>
                                        <th>{{ trans('cheques::general.fields.sayad_id') }}</th>
                                        <th class="chq-num">{{ trans('cheques::general.fields.amount') }}</th>
                                        <th>{{ trans('cheques::general.fields.due_at') }}</th>
                                        <th>{{ trans('cheques::general.fields.bank_name') }}</th>
                                        <th>{{ trans('cheques::general.fields.contact') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($in_hand as $cheque)
                                        <tr>
                                            <td><input type="checkbox" name="spent_cheque_ids[]" value="{{ $cheque->id }}" data-amount="{{ $cheque->amount }}" class="chq-spent" @checked(in_array($cheque->id, old('spent_cheque_ids', [])))></td>
                                            <td>{{ $cheque->number }}</td>
                                            <td>{{ $cheque->sayad_id }}</td>
                                            <td class="chq-num"><x-money :amount="$cheque->amount" :currency="$cheque->currency_code" /></td>
                                            <td>{{ company_date($cheque->due_at) }}</td>
                                            <td>{{ $cheque->bank_name }}</td>
                                            <td>{{ $cheque->contact->name }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif

            {{-- R-03 : cash & transfer --}}
            <div class="chq-card">
                <h3>{{ trans('cheques::general.labels.transfer_tab') }} / {{ trans('cheques::general.methods.cash') }}</h3>
                <div class="chq-grid">
                    <div class="chq-field">
                        <label>{{ trans('cheques::general.fields.cash_amount') }}</label>
                        <input type="number" step="any" min="0" name="cash_amount" class="chq-input chq-sum" value="{{ old('cash_amount') }}">
                    </div>
                    <div class="chq-field">
                        <label>{{ trans('cheques::general.fields.transfer_amount') }}</label>
                        <input type="number" step="any" min="0" name="transfer_amount" class="chq-input chq-sum" value="{{ old('transfer_amount') }}">
                    </div>
                    <div class="chq-field">
                        <label>{{ trans('cheques::general.fields.transfer_account') }}</label>
                        <select name="transfer_account_id" class="chq-input">
                            <option value="">—</option>
                            @foreach ($banks as $id => $name)
                                <option value="{{ $id }}" @selected(old('transfer_account_id') == $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="chq-field">
                        <label>{{ trans('cheques::general.fields.transfer_reference') }}</label>
                        <input type="text" name="transfer_reference" class="chq-input" value="{{ old('transfer_reference') }}">
                    </div>
                </div>
            </div>

            {{-- R-05 --}}
            <div class="chq-card">
                <div class="chq-summary">
                    <div>{{ trans('cheques::general.fields.total') }}<strong id="sum-total">0</strong></div>
                    <div>
                        <label for="discount">{{ trans('cheques::general.fields.discount') }}</label>
                        <input type="number" step="any" min="0" name="discount" id="discount" class="chq-input chq-sum" value="{{ old('discount') }}">
                    </div>
                    <div>{{ trans('cheques::general.fields.' . ($receipt ? 'received_total' : 'paid_total')) }}<strong id="sum-paid">0</strong></div>
                    <div>{{ trans('cheques::general.fields.total_default') }} ({{ default_currency() }})<strong id="sum-default">0</strong></div>
                </div>
            </div>

            <div class="chq-actions">
                <button type="submit" class="chq-btn chq-btn-primary">{{ trans('cheques::general.buttons.save') }}</button>
                <a href="{{ route('cheques.vouchers.index', ['type' => $type]) }}" class="chq-btn">{{ trans('general.cancel') }}</a>
            </div>
        </form>
        @endif
    </x-slot>

    @push('scripts_end')
        <script type="text/javascript">
            var chqRowIndex = 1000;

            function chqAddRow(tableId, templateId) {
                var html = document.getElementById(templateId).innerHTML.replace(/__i__/g, chqRowIndex++);
                var body = document.querySelector('#' + tableId + ' tbody');
                body.insertAdjacentHTML('beforeend', html);
                chqTotals();
            }

            function chqRemoveRow(button) {
                button.closest('tr').remove();
                chqTotals();
            }

            function chqTotals() {
                var form = document.getElementById('voucher-form');
                if (! form) {
                    return;
                }

                var sum = 0;
                form.querySelectorAll('.chq-sum, .chq-row-amount').forEach(function (input) {
                    if (input.id !== 'discount') {
                        sum += parseFloat(input.value) || 0;
                    }
                });
                form.querySelectorAll('.chq-spent:checked').forEach(function (input) {
                    sum += parseFloat(input.dataset.amount) || 0;
                });

                var discount = parseFloat(document.getElementById('discount').value) || 0;
                var rate = parseFloat(document.getElementById('currency_rate').value) || 1;
                var total = sum + discount;

                document.getElementById('sum-total').textContent = total.toLocaleString();
                document.getElementById('sum-paid').textContent = sum.toLocaleString();
                document.getElementById('sum-default').textContent = (total / rate).toLocaleString();
            }

            document.addEventListener('input', chqTotals);
            document.addEventListener('change', chqTotals);
            document.addEventListener('DOMContentLoaded', function () {
                if (document.querySelector('#cheque-rows tbody') && ! document.querySelector('#cheque-rows tbody tr')) {
                    chqAddRow('cheque-rows', 'cheque-row-template');
                }
                chqTotals();
            });
        </script>
    @endpush
</x-layouts.admin>
