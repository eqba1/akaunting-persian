@props([
    'invoice',
    'paymentMethods' => [],
    'mode' => 'signed',
    'textDocumentTransaction' => 'documents.portal_transaction',
    'pdfAction' => null,
    'printAction' => null,
])

@php
    $status = $invoice->status;
    $due = (float) $invoice->amount_due;
    // Same rule as x-documents.customer.invoice: every status except paid and cancelled may be paid
    // while something is due. Each payment module still validates the invoice on the server.
    $payable = ! in_array($status, ['paid', 'cancelled'], true) && $due > 0;
    $offerPayment = $payable && ! empty($paymentMethods);
    $overdue = $payable && $invoice->due_at && $invoice->due_at->lt(\App\Utilities\Date::today());
    $statusKey = $overdue ? 'overdue' : $status;
    $statusTone = match ($statusKey) {
        'paid' => 'success',
        'partial' => 'warning',
        'draft', 'cancelled' => 'muted',
        default => 'danger',
    };
    $logo = \App\Utilities\CompanyLogo::dataUri();
    // Methods arrive in option order (App\Utilities\InvoicePaymentOptions::methodsFor).
    $groups = \App\Utilities\InvoicePaymentOptions::group($paymentMethods);
    $paymentMethods = array_merge(...array_values($groups ?: [[]]));
    $firstOption = array_key_first($groups);
    $firstMethod = array_key_first($paymentMethods);
    $pendingRequest = $payable ? $invoice->pending_payment_request : null;

    // A card-to-card report waiting for review is shown the same way (it lives in its own module).
    if ($payable && ! $pendingRequest && module_is_enabled('bank-transfer')) {
        $card = \Modules\BankTransfer\Models\Submission::where('document_id', $invoice->id)->where('status', 'pending')->latest('id')->first();

        $pendingRequest = $card ? new \App\Models\Document\PaymentRequest([
            'option' => 'receipt', 'amount' => $card->amount, 'currency_code' => $card->currency_code, 'origin' => $card->origin,
        ]) : null;
    }

    // A declared payment (cheque, transfer, card-to-card, expected cash) waiting for the seller.
    if ($pendingRequest) {
        $statusKey = 'pending_review';
        $statusTone = 'warning';
    }

    // Crypto payment and discount codes are not ready yet: their boxes stay in the code, hidden,
    // until a later phase turns this on.
    $showUpcomingFeatures = false;
@endphp

{{--
    Public (signed link) view of an invoice, also used by the admin preview (mode="preview"). The payment tab ids, the hidden "portal" form and the
    dynamic component are the contract with resources/assets/js/views/portal/apps.js and must keep
    their names. The discount, crypto and cancel boxes are visual only for now.
--}}
<div class="si-page" data-testid="customer-invoice" data-status="{{ $status }}" data-payable="{{ $offerPayment ? '1' : '0' }}">
    <div class="si-top" data-testid="ci-summary">
        <header class="si-header">
            <div>
                <h1 class="si-title">
                    <span class="material-icons si-title__icon" aria-hidden="true">description</span>
                    <span>{{ trans('customer_invoice.signed.title', ['number' => '']) }}<bdi dir="ltr">{{ $invoice->document_number }}</bdi></span>
                </h1>
                <p class="si-customer">{{ trans('customer_invoice.from_to', ['company' => setting('company.name'), 'customer' => $invoice->contact_name]) }}</p>
            </div>

            <div class="si-brand">
                <div class="si-brand__text">
                    <span class="si-brand__name">{{ setting('company.name') }}</span>
                    @if (setting('company.tax_number'))
                        <span class="si-brand__sub">{{ trans('general.tax_number') }}: {{ setting('company.tax_number') }}</span>
                    @endif
                </div>
                @if ($logo)
                    <img class="si-brand__logo" src="{{ $logo }}" alt="{{ setting('company.name') }}">
                @endif
            </div>
        </header>

        @if ($pdfAction || $printAction)
            <div class="si-tools si-no-print">
                @if ($pdfAction)
                    <a href="{{ $pdfAction }}" class="si-tool" data-testid="si-download">
                        <span class="material-icons" aria-hidden="true">download</span>{{ trans('customer_invoice.signed.download') }}
                    </a>
                @endif
                @if ($printAction)
                    <a href="{{ $printAction }}" target="_blank" class="si-tool" data-testid="si-print">
                        <span class="material-icons" aria-hidden="true">print</span>{{ trans('customer_invoice.signed.print') }}
                    </a>
                @endif
            </div>
        @endif

        <dl class="si-stats">
            <div class="si-stat">
                <dt><span class="material-icons" aria-hidden="true">event</span>{{ trans('customer_invoice.signed.created_at') }}</dt>
                <dd><x-date :date="$invoice->issued_at" /></dd>
            </div>
            <div class="si-stat">
                <dt><span class="material-icons" aria-hidden="true">event_available</span>{{ trans('customer_invoice.signed.due_at') }}</dt>
                <dd data-testid="ci-due-at" @class(['si-text-danger' => $overdue])><x-date :date="$invoice->due_at" /></dd>
            </div>
            <div class="si-stat">
                <dt><span class="material-icons" aria-hidden="true">info</span>{{ trans('customer_invoice.signed.status') }}</dt>
                <dd><span class="si-pill si-pill--{{ $statusTone }} ci-status--{{ $statusKey }}" data-testid="ci-status">{{ trans('customer_invoice.statuses.' . $statusKey) }}</span></dd>
            </div>
            <div class="si-stat si-stat--amount">
                <dt><span class="material-icons" aria-hidden="true">payments</span>{{ trans('customer_invoice.signed.amount') }}</dt>
                {{-- The invoice total stays after payment (the status says it is paid); a partly paid
                     invoice also shows what is left. --}}
                <dd data-testid="ci-total"><x-money :amount="$invoice->amount" :currency="$invoice->currency_code" /></dd>
                @if ((float) $invoice->paid > 0 && $due > 0)
                    <dd class="si-stat__due" data-testid="ci-amount-due">{{ trans('customer_invoice.signed.remaining') }}: <x-money :amount="$due" :currency="$invoice->currency_code" /></dd>
                @endif
            </div>
        </dl>
    </div>

    @if ($pendingRequest)
        <p class="si-note si-note--pending si-no-print" role="status" data-testid="ci-pending-request">
            {{ trans($pendingRequest->origin === 'admin' ? 'invoice_payments.customer.pending_admin' : 'invoice_payments.customer.pending', [
                'method' => trans('invoice_payments.options.' . $pendingRequest->option),
                'amount' => money($pendingRequest->amount, $pendingRequest->currency_code),
            ]) }}
        </p>
    @endif

    @if ($offerPayment)
        @php $optionOrder = array_flip(array_keys($groups)); @endphp
        {{-- Desktop: the first option is open. Phones: an accordion, all closed until the customer picks one;
             picking the open one again closes it, and the card opens right under its option. --}}
        <section
            id="ci-payment"
            class="si-box si-pay si-no-print"
            data-testid="ci-payment"
            x-data="{
                mobile: () => window.matchMedia('(max-width: 767px)').matches,
                option: window.matchMedia('(max-width: 767px)').matches ? '' : '{{ $firstOption }}',
                active: '{{ $firstMethod }}',
                order: {{ json_encode($optionOrder) }},
            }"
        >
            {{-- One entry per payment option the admin allowed. An option with a single method is its own tab;
                 with several its methods are listed as tiles next to it. --}}
            <nav class="si-pay__menu" role="tablist" aria-label="{{ trans('customer_invoice.payment_methods') }}">
                @foreach ($groups as $option => $methods)
                    @php
                        $only = array_key_first($methods);
                        $single = count($methods) === 1;
                        $label = trans('invoice_payments.options.' . $option);
                        // A single method with its own title is named under its option.
                        $named = $single && ! in_array($option, \App\Utilities\InvoicePaymentOptions::MANUAL, true) && trim($methods[$only]) !== $label;
                        $hint = $named ? $methods[$only] : trans('invoice_payments.hints.' . $option);
                    @endphp
                    @if ($single)
                        @stack('invoice_{{ $only }}_tab_start')
                    @endif
                    <button
                        type="button"
                        role="tab"
                        @if ($single) id="tabs-payment-method-{{ $only }}-tab" @endif
                        aria-controls="si-gateway-panel"
                        data-option="{{ $option }}"
                        class="si-pay__menu-item tabs-link"
                        style="order: {{ $optionOrder[$option] * 2 }}"
                        x-on:click="option = (option === '{{ $option }}' && mobile()) ? '' : '{{ $option }}'; active = '{{ $only }}'"
                        x-bind:aria-selected="option === '{{ $option }}' ? 'true' : 'false'"
                        x-bind:aria-expanded="option === '{{ $option }}' ? 'true' : 'false'"
                        x-bind:class="option === '{{ $option }}' ? 'si-pay__menu-item--active active-tabs' : ''"
                        @click="onChangePaymentMethodSigned('{{ $only }}', true)"
                    >
                        <span class="material-icons" aria-hidden="true">{{ \App\Utilities\InvoicePaymentOptions::ICONS[$option] }}</span>
                        <span class="si-pay__menu-text">
                            <span class="si-pay__menu-label">{{ $label }}</span>
                            <span class="si-pay__menu-hint">{{ $hint }}</span>
                        </span>
                        <span class="material-icons si-pay__chevron" aria-hidden="true" x-bind:class="option === '{{ $option }}' ? 'si-rotate' : ''">expand_more</span>
                    </button>
                    @if ($single)
                        @stack('invoice_{{ $only }}_tab_end')
                    @endif
                @endforeach
            </nav>

            <div class="si-pay__body" x-bind:class="{ 'si-pay__body--open': option !== '' }" x-bind:style="option !== '' ? 'order: ' + (order[option] * 2 + 1) : ''">
                <h2 id="ci-payment-title" class="si-pay__title">
                    @foreach ($groups as $option => $methods)
                        <span x-show="option === '{{ $option }}'" @if ($option !== $firstOption) style="display: none" @endif>{{ trans('invoice_payments.options.' . $option) }}</span>
                    @endforeach
                </h2>

                <div class="tabs">
                    @foreach ($groups as $option => $methods)
                        @if (count($methods) > 1)
                            <div role="tablist" class="si-gateways" aria-labelledby="ci-payment-title" x-show="option === '{{ $option }}'" @if ($option !== $firstOption) style="display: none" @endif>
                                @foreach ($methods as $key => $name)
                                    @stack('invoice_{{ $key }}_tab_start')
                                    <button
                                        type="button"
                                        role="tab"
                                        id="tabs-payment-method-{{ $key }}-tab"
                                        aria-controls="si-gateway-panel"
                                        class="si-gateway tabs-link"
                                        x-on:click="active = '{{ $key }}'"
                                        x-bind:aria-selected="active === '{{ $key }}' ? 'true' : 'false'"
                                        x-bind:class="active === '{{ $key }}' ? 'si-gateway--active active-tabs' : ''"
                                        @click="onChangePaymentMethodSigned('{{ $key }}', true)"
                                    >
                                        <span class="material-icons si-gateway__icon" aria-hidden="true">{{ \App\Utilities\InvoicePaymentOptions::ICONS[$option] }}</span>
                                        <span class="si-gateway__name">{{ $name }}</span>
                                    </button>
                                    @stack('invoice_{{ $key }}_tab_end')
                                @endforeach
                            </div>
                        @endif
                    @endforeach

                    @foreach ($paymentMethods as $key => $name)
                        @stack('invoice_{{ $key }}_content_start')
                    @endforeach

                    <div role="tabpanel" id="si-gateway-panel" class="si-gateway-panel">
                        <component v-bind:is="method_show_html" @interface="onRedirectConfirm"></component>
                    </div>

                    @foreach ($paymentMethods as $key => $name)
                        @stack('invoice_{{ $key }}_content_end')
                    @endforeach

                    {{-- Hidden method select: loads the first card on mount (apps.js). Its options are this
                         invoice's methods, so the default is always one the customer may use. --}}
                    <x-form id="portal">
                        <x-form.group.select
                            name="payment_method"
                            id="payment-method"
                            label="{!! trans_choice('general.payment_methods', 1) !!}"
                            :options="$paymentMethods"
                            :selected="$firstMethod"
                            not-required
                            form-group-class="invisible h-0 overflow-hidden"
                            placeholder="{{ trans('general.form.select.field', ['field' => trans_choice('general.payment_methods', 1)]) }}"
                            change="onChangePaymentMethodSigned"
                        />

                        <x-form.input.hidden name="document_id" :value="$invoice->id" v-model="form.document_id" />
                    </x-form>
                </div>
            </div>
        </section>

        @if ($showUpcomingFeatures)
        <section class="si-box si-box--info si-crypto si-no-print" data-testid="si-crypto" aria-disabled="true">
            <div class="si-crypto__head">
                <span class="si-crypto__coins" aria-hidden="true"><span class="si-coin si-coin--btc">₿</span><span class="si-coin si-coin--usdt">₮</span></span>
                <button type="button" class="si-btn si-btn--primary" disabled>
                    {{ trans('customer_invoice.signed.crypto_title') }}
                    <span class="si-soon si-soon--light">{{ trans('customer_invoice.signed.soon') }}</span>
                </button>
            </div>
            <p class="si-muted">{{ trans('customer_invoice.signed.crypto_text') }}</p>
        </section>

        <section class="si-box si-discount si-no-print" data-testid="si-discount" aria-disabled="true">
            <h2 class="si-box__title">{{ trans('customer_invoice.signed.discount_title') }} <span class="si-soon">{{ trans('customer_invoice.signed.soon') }}</span></h2>
            <p class="si-muted">{{ trans('customer_invoice.signed.discount_text') }}</p>
            <div class="si-discount__row">
                <input type="text" class="si-input" placeholder="{{ trans('customer_invoice.signed.discount_placeholder') }}" aria-label="{{ trans('customer_invoice.signed.discount_placeholder') }}" disabled>
                <button type="button" class="si-btn si-btn--primary" disabled>{{ trans('customer_invoice.signed.discount_apply') }}</button>
            </div>
        </section>
        @endif
    @else
        @php
            $note = match (true) {
                $status === 'draft' => 'draft',
                $status === 'paid' => 'paid',
                $status === 'cancelled' => 'cancelled',
                $payable => 'no_methods',
                default => null,
            };
        @endphp

        @if ($note)
            <p @class(['si-note', 'si-note--success' => $note === 'paid']) role="status" data-testid="ci-note">{{ trans('customer_invoice.notes.' . $note) }}</p>
        @endif
    @endif

    <section class="si-box si-items" data-testid="ci-details" aria-labelledby="si-items-title">
        <h2 id="si-items-title" class="si-items__title">
            <span class="material-icons" aria-hidden="true">receipt_long</span>{{ trans('customer_invoice.signed.items_title') }}
        </h2>

        <div class="si-table-wrap">
            <table class="si-table" data-testid="ci-document">
                <thead>
                    <tr>
                        <th scope="col"><span class="material-icons" aria-hidden="true">description</span>{{ trans('customer_invoice.signed.description') }}</th>
                        <th scope="col" class="si-qty">{{ trans('customer_invoice.signed.quantity') }}</th>
                        <th scope="col" class="si-num"><span class="material-icons" aria-hidden="true">payments</span>{{ trans('customer_invoice.signed.price') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoice->items as $item)
                        <tr class="si-table__item">
                            <td>
                                <span class="si-item-name">{{ $item->name }}</span>
                                @if (! empty($item->description))
                                    <span class="si-item-desc"><x-nl2br :value="\Illuminate\Support\Str::limit($item->description, 500)" /></span>
                                @endif
                            </td>
                            @php
                                $quantity = rtrim(rtrim(number_format((float) $item->quantity, 4, '.', ''), '0'), '.');
                            @endphp
                            <td class="si-qty" data-testid="ci-item-quantity">{{ use_persian_digits() ? \App\Utilities\Jalali::toPersianDigits($quantity) : $quantity }}</td>
                            <td class="si-num"><x-money :amount="$item->total" :currency="$invoice->currency_code" /></td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    @foreach ($invoice->totals_sorted as $total)
                        @continue($total->code === 'item_discount')
                        <tr @class(['si-total', 'si-total--sub' => $total->code === 'sub_total', 'si-total--tax' => $total->code === 'tax', 'si-total--grand' => $total->code === 'total'])>
                            <th scope="row" colspan="2">{{ trans($total->title) }}</th>
                            <td class="si-num"><x-money :amount="$total->amount" :currency="$invoice->currency_code" /></td>
                        </tr>
                    @endforeach

                    @if ((float) $invoice->paid > 0)
                        <tr class="si-total">
                            <th scope="row" colspan="2">{{ trans('customer_invoice.signed.paid') }}</th>
                            <td class="si-num" data-testid="ci-paid">- <x-money :amount="$invoice->paid" :currency="$invoice->currency_code" /></td>
                        </tr>
                        <tr class="si-total si-total--grand">
                            <th scope="row" colspan="2">{{ trans('customer_invoice.signed.amount_due') }}</th>
                            <td class="si-num"><x-money :amount="$due" :currency="$invoice->currency_code" /></td>
                        </tr>
                    @endif
                </tfoot>
            </table>
        </div>

        @if ($invoice->transactions->count())
            <div class="si-payments">
                <h3 class="si-box__title">{{ trans('customer_invoice.signed.payments') }}</h3>
                <ul data-testid="ci-payments">
                    @foreach ($invoice->transactions as $transaction)
                        <li>
                            <a href="{{ $mode === 'preview' ? route('preview.payments.show', $transaction->id) : \Illuminate\Support\Facades\URL::signedRoute('signed.payments.show', [$transaction->id]) }}"><x-date :date="$transaction->paid_at" /></a>
                            — {!! trans($textDocumentTransaction, [
                                'amount' => '<strong>' . e(money($transaction->amount, $transaction->currency_code)) . '</strong>',
                                'payment_method' => '<strong>' . e($transaction->payment_method_title) . '</strong>',
                                'account' => '<strong>' . e($transaction->account->name) . '</strong>',
                            ]) !!}
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (! empty($invoice->notes))
            <div class="si-notes"><x-nl2br :value="$invoice->notes" /></div>
        @endif
    </section>

    @if ($mode !== 'preview' && app(\App\Utilities\PaymentRequests::class)->customerMayCancel($invoice))
        {{-- The button opens a confirmation popup; only the popup's button sends the form. --}}
        <section class="si-box si-box--warning si-cancel si-no-print" data-testid="si-cancel" x-data="{ confirming: false }" x-on:keydown.escape.window="confirming = false">
            <div class="si-cancel__row">
                <div class="si-cancel__text">
                    <h2 class="si-box__title"><span class="material-icons" aria-hidden="true">warning</span>{{ trans('customer_invoice.signed.cancel_title') }}</h2>
                    <p>{{ trans('customer_invoice.signed.cancel_text') }}</p>
                </div>

                <button type="button" class="si-btn si-btn--danger" data-testid="si-cancel-start" x-on:click="confirming = true" aria-haspopup="dialog">
                    <span class="material-icons" aria-hidden="true">close</span>{{ trans('customer_invoice.signed.cancel_button') }}
                </button>
            </div>

            <div class="si-modal" data-testid="si-cancel-modal" x-show="confirming" style="display: none" x-on:click.self="confirming = false">
                <form method="POST" action="{{ \Illuminate\Support\Facades\URL::signedRoute('signed.invoices.cancel', [$invoice->id]) }}" class="si-modal__dialog" data-testid="si-cancel-form" role="alertdialog" aria-modal="true" aria-labelledby="si-cancel-title" aria-describedby="si-cancel-question">
                    @csrf
                    <span class="material-icons si-modal__icon" aria-hidden="true">warning</span>
                    <h3 id="si-cancel-title" class="si-modal__title">{{ trans('customer_invoice.signed.cancel_title') }}</h3>
                    <p id="si-cancel-question" class="si-modal__text">{{ trans('customer_invoice.signed.cancel_confirm', ['number' => $invoice->document_number]) }}</p>
                    <div class="si-modal__actions">
                        <button type="button" class="si-btn si-btn--outline" x-on:click="confirming = false">{{ trans('customer_invoice.signed.cancel_no') }}</button>
                        <button type="submit" class="si-btn si-btn--danger" data-testid="si-cancel-confirm">{{ trans('customer_invoice.signed.cancel_yes') }}</button>
                    </div>
                </form>
            </div>
        </section>
    @endif

    @if (! user())
        <div class="si-back si-no-print">
            <a href="{{ route('portal.dashboard') }}" class="si-btn si-btn--outline">
                <span class="material-icons" aria-hidden="true">arrow_back</span>{{ trans('customer_invoice.signed.back') }}
            </a>
        </div>
    @endif
</div>
