@php
    $isNew = ! $account->exists;

    // One form field: label, input, the rule under it, and the server error in place.
    // $rule is checked in the browser as well (script below) and mirrors Http/Requests/BankDetail.
    $field = function (string $name, string $label, string $input, ?string $hint = null, bool $required = false) use ($errors) {
        $error = $errors->first($name);

        return '<div class="chq-field" data-field="' . e($name) . '">'
            . '<label for="bd-' . e($name) . '">' . e($label) . ($required ? ' <span class="req">*</span>' : '') . '</label>'
            . $input
            . ($hint ? '<p class="chq-hint">' . e($hint) . '</p>' : '')
            . '<p class="chq-field-error" data-error-for="' . e($name) . '" role="alert"' . ($error ? '' : ' hidden') . '>' . e($error) . '</p>'
            . '</div>';
    };

    $text = function (string $name, $value, string $rule = '', array $attributes = []) use ($errors) {
        $class = trim('chq-input ' . ($attributes['class'] ?? '') . ($errors->has($name) ? ' chq-input--invalid' : ''));
        unset($attributes['class']);

        $attrs = '';

        foreach ($attributes as $key => $attribute) {
            $attrs .= ' ' . $key . '="' . e($attribute) . '"';
        }

        return '<input type="text" id="bd-' . e($name) . '" name="' . e($name) . '" value="' . e($value) . '"'
            . ' class="' . e($class) . '"'
            . ($rule ? ' data-rule="' . e($rule) . '"' : '') . $attrs . '>';
    };
@endphp

{{-- Pushed before the layout renders its script stacks. --}}
@push('scripts_end')
    <script type="text/javascript">
        // Live checks for the bank account form; the same rules run on the server (Modules\Cheques\Support\BankRules).
        // Listeners sit on the document because the admin page is re-rendered by Vue after load.
        (function () {
            var messages = @json(trans('cheques::general.validation'));

            function digits(value) {
                return String(value || '')
                    .replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
                    .replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); })
                    .replace(/[\s\-_]/g, '');
            }

            function nationalIdValid(id) {
                if (! /^\d{10}$/.test(id) || /^(\d)\1{9}$/.test(id)) { return false; }
                var sum = 0;
                for (var i = 0; i < 9; i++) { sum += Number(id[i]) * (10 - i); }
                var r = sum % 11, check = Number(id[9]);
                return r < 2 ? check === r : check === 11 - r;
            }

            function shebaValid(sheba) {
                var numeric = sheba.slice(4) + '1827' + sheba.slice(2, 4), rest = 0;
                for (var i = 0; i < numeric.length; i++) { rest = (rest * 10 + Number(numeric[i])) % 97; }
                return rest === 1;
            }

            function cardValid(card) {
                var sum = 0;
                for (var i = 0; i < 16; i++) {
                    var d = Number(card[i]);
                    if (i % 2 === 0) { d *= 2; if (d > 9) { d -= 9; } }
                    sum += d;
                }
                return sum % 10 === 0;
            }

            // Returns the message for the first failing rule, or '' when the value is fine.
            function check(input) {
                var rules = (input.getAttribute('data-rule') || '').split(' ').filter(Boolean);
                var raw = String(input.value || '').trim();
                var value = digits(raw);
                var form = input.closest('form');

                for (var i = 0; i < rules.length; i++) {
                    switch (rules[i]) {
                        case 'required':
                            if (raw === '') { return messages.required; }
                            break;
                        case 'holder':
                            var shown = form && form.querySelector('[data-show-on-invoice]');
                            if (raw === '' && shown && shown.checked) { return messages.holder_required; }
                            break;
                        case 'digits':
                            if (value !== '' && ! /^\d+$/.test(value)) { return messages.digits_only; }
                            break;
                        case 'number':
                            if (value !== '' && isNaN(Number(value))) { return messages.number; }
                            break;
                        case 'national_id':
                            if (value === '') { break; }
                            if (! /^\d{10}$/.test(value)) { return messages.national_id_format; }
                            if (! nationalIdValid(value)) { return messages.national_id_checksum; }
                            break;
                        case 'sheba':
                            if (value === '') { break; }
                            var sheba = value.toUpperCase();
                            if (/^\d{24}$/.test(sheba)) { sheba = 'IR' + sheba; }
                            if (! /^IR\d{24}$/.test(sheba)) { return messages.sheba_format; }
                            if (! shebaValid(sheba)) { return messages.sheba_checksum; }
                            break;
                        case 'card':
                            if (value === '') { break; }
                            if (! /^\d{16}$/.test(value)) { return messages.card_format; }
                            if (! cardValid(value)) { return messages.card_checksum; }
                            break;
                        case 'date':
                            if (value !== '' && ! /^\d{4}[\/-]\d{1,2}[\/-]\d{1,2}$/.test(value)) { return messages.date; }
                            break;
                    }
                }

                return '';
            }

            function show(input, message) {
                var box = input.closest('[data-field]');
                var error = box && box.querySelector('[data-error-for]');

                input.classList.toggle('chq-input--invalid', message !== '');
                input.setAttribute('aria-invalid', message !== '' ? 'true' : 'false');

                if (error) {
                    error.textContent = message;
                    error.hidden = message === '';
                }
            }

            function validate(input) {
                var message = check(input);
                show(input, message);
                return message === '';
            }

            // Expected lengths: the check runs as soon as the value is complete, before leaving the field.
            var complete = { national_id: 10, card: 16, sheba: 24 };

            document.addEventListener('input', function (event) {
                var input = event.target;

                if (! input.closest || ! input.closest('[data-bank-details-form]')) { return; }

                if (input.matches('[data-show-on-invoice]')) {
                    var holder = input.form.querySelector('[name="holder_name"]');
                    if (holder && holder.dataset.touched) { validate(holder); }
                    return;
                }

                if (! input.hasAttribute('data-rule')) { return; }

                var rule = input.getAttribute('data-rule');
                var length = digits(input.value).replace(/^IR/i, '').length;

                if (input.dataset.touched || (complete[rule] && length >= complete[rule])) {
                    input.dataset.touched = '1';
                    validate(input);
                }
            });

            document.addEventListener('change', function (event) {
                if (event.target.matches && event.target.matches('[data-show-on-invoice]')) {
                    var holder = event.target.form.querySelector('[name="holder_name"]');
                    if (holder) { holder.dataset.touched = '1'; validate(holder); }
                }
            });

            document.addEventListener('focusout', function (event) {
                var input = event.target;

                if (! input.closest || ! input.closest('[data-bank-details-form]') || ! input.hasAttribute('data-rule')) { return; }

                input.dataset.touched = '1';
                validate(input);
            });

            document.addEventListener('submit', function (event) {
                var form = event.target;

                if (! form.matches || ! form.matches('[data-bank-details-form]')) { return; }

                var first = null;

                form.querySelectorAll('[data-rule]').forEach(function (input) {
                    input.dataset.touched = '1';
                    if (! validate(input) && ! first) { first = input; }
                });

                if (first) {
                    event.preventDefault();
                    first.focus();
                }
            }, true);
        })();
    </script>
@endpush

<x-layouts.admin>
    <x-slot name="title">{{ $isNew ? trans('cheques::general.buttons.new_bank_account') : $account->name }}</x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')

        @if ($errors->any())
            <div class="chq-errors" role="alert">{{ trans('cheques::general.validation.summary', ['count' => count($errors->all())]) }}</div>
        @endif

        @unless ($isNew)
            <div class="chq-card">
                <div class="chq-kv">
                    <div><span>{{ trans('general.name') }}</span>{{ $account->name }}</div>
                    <div><span>{{ trans('cheques::general.fields.bank_account_number') }}</span>{{ $account->number }}</div>
                    <div><span>{{ trans('cheques::general.fields.bank_name') }}</span>{{ $account->bank_name }}</div>
                    <div><span>{{ trans('cheques::general.fields.currency_code') }}</span>{{ $account->currency_code }}</div>
                    <div><span>{{ trans('accounts.opening_balance') }}</span>{{ money($account->opening_balance, $account->currency_code)->format() }}</div>
                </div>
                <p class="chq-muted" style="margin-top:10px"><a href="{{ route('accounts.edit', $account->id) }}" style="color:#55588b">{{ trans('cheques::general.buttons.edit') }} {{ trans_choice('general.accounts', 1) }}</a></p>
            </div>
        @endunless

        <form method="POST" action="{{ $isNew ? route('cheques.bank-details.store') : route('cheques.bank-details.update', $account->id) }}" class="chq-card" data-bank-details-form novalidate>
            @csrf

            @if ($isNew)
                {{-- A new Akaunting bank account, created together with its bank details. --}}
                <div class="chq-grid" style="margin-bottom:14px">
                    {!! $field('name', trans('general.name'), $text('name', old('name'), 'required', ['maxlength' => 191]), trans('cheques::general.hints.name'), true) !!}
                    {!! $field('number', trans('cheques::general.fields.bank_account_number'), $text('number', old('number'), 'required digits', ['dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 30]), trans('cheques::general.hints.number'), true) !!}
                    {!! $field('bank_name', trans('cheques::general.fields.bank_name'), $text('bank_name', old('bank_name'), '', ['maxlength' => 191])) !!}
                    @php
                        $currencyOptions = '';
                        foreach ($currencies as $code => $name) {
                            $currencyOptions .= '<option value="' . e($code) . '"' . (old('currency_code', $account->currency_code) == $code ? ' selected' : '') . '>' . e($name) . '</option>';
                        }
                    @endphp
                    {!! $field('currency_code', trans('cheques::general.fields.currency_code'), '<select id="bd-currency_code" name="currency_code" class="chq-input" data-rule="required">' . $currencyOptions . '</select>', null, true) !!}
                    {!! $field('opening_balance', trans('accounts.opening_balance'), $text('opening_balance', old('opening_balance', 0), 'number', ['dir' => 'ltr', 'inputmode' => 'decimal']), trans('cheques::general.hints.amount')) !!}
                </div>
            @else
                @method('PATCH')
            @endif

            <div class="chq-grid">
                @php
                    $kindOptions = '';
                    foreach (['bank', 'cash'] as $kind) {
                        $kindOptions .= '<option value="' . $kind . '"' . (old('kind', $detail->kind) == $kind ? ' selected' : '') . '>' . e(trans('cheques::general.kinds.' . $kind)) . '</option>';
                    }

                    $typeOptions = '<option value="">—</option>';
                    foreach (trans('cheques::general.account_types') as $key => $label) {
                        $typeOptions .= '<option value="' . e($key) . '"' . (old('account_type', $detail->account_type) == $key ? ' selected' : '') . '>' . e($label) . '</option>';
                    }

                    $templateOptions = '<option value="">—</option><option value="default"' . (old('print_template', $detail->print_template) == 'default' ? ' selected' : '') . '>' . e(trans('general.default')) . '</option>';
                @endphp

                {!! $field('kind', trans('cheques::general.fields.kind'), '<select id="bd-kind" name="kind" class="chq-input">' . $kindOptions . '</select>', null, true) !!}
                {!! $field('account_type', trans('cheques::general.fields.account_type'), '<select id="bd-account_type" name="account_type" class="chq-input">' . $typeOptions . '</select>') !!}
                {!! $field('branch_name', trans('cheques::general.fields.branch_name'), $text('branch_name', old('branch_name', $detail->branch_name), '', ['maxlength' => 191])) !!}
                {!! $field('branch_code', trans('cheques::general.fields.branch_code'), $text('branch_code', old('branch_code', $detail->branch_code), 'digits', ['dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 50])) !!}
                {!! $field('iban', trans('cheques::general.fields.iban'), $text('iban', old('iban', $detail->iban), 'sheba', ['dir' => 'ltr', 'placeholder' => 'IR000000000000000000000000', 'maxlength' => 34]), trans('cheques::general.hints.iban')) !!}
                {!! $field('card_number', trans('cheques::general.fields.card_number'), $text('card_number', old('card_number', $detail->card_number), 'card', ['dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 19]), trans('cheques::general.hints.card_number')) !!}
                {!! $field('opened_at', trans('cheques::general.fields.opened_at'), $text('opened_at', company_date_input(old('opened_at', $detail->opened_at)), 'date', ['dir' => 'ltr', 'autocomplete' => 'off', 'class' => 'chq-jdate']), trans('cheques::general.hints.opened_at')) !!}
                {!! $field('holder_name', trans('cheques::general.fields.holder_name'), $text('holder_name', old('holder_name', $detail->holder_name), 'holder', ['maxlength' => 191]), trans('cheques::general.hints.holder_name')) !!}
                {!! $field('holder_national_id', trans('cheques::general.fields.holder_national_id'), $text('holder_national_id', old('holder_national_id', $detail->holder_national_id), 'national_id', ['dir' => 'ltr', 'inputmode' => 'numeric', 'maxlength' => 10]), trans('cheques::general.hints.holder_national_id')) !!}
                {!! $field('blocked_amount', trans('cheques::general.fields.blocked_amount'), $text('blocked_amount', old('blocked_amount', $detail->blocked_amount), 'number', ['dir' => 'ltr', 'inputmode' => 'decimal']), trans('cheques::general.hints.amount')) !!}
                {!! $field('print_template', trans('cheques::general.fields.print_template'), '<select id="bd-print_template" name="print_template" class="chq-input">' . $templateOptions . '</select>') !!}
            </div>

            <label class="chq-field" style="flex-direction:row;align-items:center;gap:8px;margin-top:14px;display:flex">
                <input type="hidden" name="show_on_invoice" value="0">
                <input type="checkbox" name="show_on_invoice" value="1" data-show-on-invoice @checked(old('show_on_invoice', $detail->show_on_invoice))>
                <span>{{ trans('cheques::general.fields.show_on_invoice') }}</span>
            </label>
            <p class="chq-muted">{{ trans('cheques::general.labels.show_on_invoice_hint') }}</p>

            <div class="chq-actions" style="margin-top:14px">
                <button type="submit" class="chq-btn chq-btn-primary">{{ trans('cheques::general.buttons.save') }}</button>
                <a href="{{ route('cheques.bank-details.index') }}" class="chq-btn">{{ trans('general.cancel') }}</a>
            </div>
        </form>
    </x-slot>
</x-layouts.admin>
