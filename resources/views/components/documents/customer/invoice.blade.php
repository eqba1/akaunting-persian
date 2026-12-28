@props([
    'invoice',
    'paymentMethods' => [],
    'mode' => 'signed',
    'textDocumentTransaction' => 'documents.portal_transaction',
])

@php
    $status = $invoice->status;
    $due = (float) $invoice->amount_due;
    // Same rule as the rest of the portal: every status except paid and cancelled may be paid while
    // something is due. Each payment module still validates the invoice on the server.
    $payable = ! in_array($status, ['paid', 'cancelled'], true) && $due > 0;
    $offerPayment = $payable && ! empty($paymentMethods);
    $overdue = $payable && $invoice->due_at && $invoice->due_at->lt(\App\Utilities\Date::today());
    $statusKey = $overdue ? 'overdue' : $status;
    $handler = $mode === 'portal' ? 'onChangePaymentMethod' : 'onChangePaymentMethodSigned';
    $itemCount = $invoice->items->count();
@endphp

{{--
    Shared customer view of an invoice (portal, signed link, admin preview).
    The payment tab ids, the hidden "portal" form and the dynamic component are the contract with
    resources/assets/js/views/portal/apps.js and must keep their names.
--}}
<div class="ci-page" data-testid="customer-invoice" data-status="{{ $status }}" data-payable="{{ $offerPayment ? '1' : '0' }}">
    <div class="ci-aside">
        <section class="ci-summary" aria-labelledby="ci-summary-title" data-testid="ci-summary">
            <div class="ci-summary__head">
                <p class="ci-eyebrow">{{ trans('customer_invoice.invoice') }}</p>
                <h2 id="ci-summary-title" class="ci-number"><bdi dir="ltr">{{ $invoice->document_number }}</bdi></h2>
                <span class="ci-status ci-status--{{ $statusKey }}" data-testid="ci-status">{{ trans('customer_invoice.statuses.' . $statusKey) }}</span>
            </div>

            <p class="ci-parties">
                {{ trans('customer_invoice.from_to', ['company' => setting('company.name'), 'customer' => $invoice->contact_name]) }}
            </p>

            <dl class="ci-figures">
                <div class="ci-figure ci-figure--due">
                    <dt>{{ trans('customer_invoice.amount_due') }}</dt>
                    <dd data-testid="ci-amount-due"><x-money :amount="$due" :currency="$invoice->currency_code" /></dd>
                </div>
                <div class="ci-figure">
                    <dt>{{ trans('customer_invoice.due_at') }}</dt>
                    <dd data-testid="ci-due-at" @class(['ci-overdue-text' => $overdue])><x-date :date="$invoice->due_at" /></dd>
                </div>
                <div class="ci-figure">
                    <dt>{{ trans('customer_invoice.issued_at') }}</dt>
                    <dd><x-date :date="$invoice->issued_at" /></dd>
                </div>
                <div class="ci-figure">
                    <dt>{{ trans('customer_invoice.total') }}</dt>
                    <dd data-testid="ci-total"><x-money :amount="$invoice->amount" :currency="$invoice->currency_code" /></dd>
                </div>
                <div class="ci-figure">
                    <dt>{{ trans('customer_invoice.paid') }}</dt>
                    <dd data-testid="ci-paid"><x-money :amount="$invoice->paid" :currency="$invoice->currency_code" /></dd>
                </div>
            </dl>

            @if ($status === 'draft')
                <p class="ci-note ci-note--muted" role="status" data-testid="ci-note">{{ trans('customer_invoice.notes.draft') }}</p>
            @endif

            @if ($offerPayment)
                <a href="#ci-payment" class="ci-cta ci-no-print" data-testid="ci-pay-cta">{{ trans('customer_invoice.pay_now') }}</a>
            @elseif ($status === 'paid')
                <p class="ci-note ci-note--success" role="status" data-testid="ci-note">{{ trans('customer_invoice.notes.paid') }}</p>
            @elseif ($status === 'cancelled')
                <p class="ci-note ci-note--muted" role="status" data-testid="ci-note">{{ trans('customer_invoice.notes.cancelled') }}</p>
            @elseif ($payable)
                <p class="ci-note ci-note--muted" role="status" data-testid="ci-note">{{ trans('customer_invoice.notes.no_methods') }}</p>
            @endif
        </section>

        @if ($offerPayment)
            <section id="ci-payment" class="ci-payment ci-no-print" aria-labelledby="ci-payment-title" tabindex="-1" data-testid="ci-payment">
                <h2 id="ci-payment-title" class="ci-section-title">{{ trans('customer_invoice.payment_methods') }}</h2>

                <div class="tabs w-full" x-data="{ active: '{{ array_key_first($paymentMethods) }}' }">
                    <div role="tablist" class="ci-tabs" aria-labelledby="ci-payment-title">
                        @foreach ($paymentMethods as $key => $name)
                            @stack('invoice_{{ $key }}_tab_start')
                            <button
                                type="button"
                                role="tab"
                                id="tabs-payment-method-{{ $key }}-tab"
                                aria-controls="tabs-payment-method-{{ $key }}"
                                class="ci-tab tabs-link"
                                x-on:click="active = '{{ $key }}'"
                                x-bind:aria-selected="active === '{{ $key }}' ? 'true' : 'false'"
                                x-bind:class="active === '{{ $key }}' ? 'ci-tab--active active-tabs' : ''"
                                @click="{{ $handler }}('{{ $key }}', true)"
                            >{{ $name }}</button>
                            @stack('invoice_{{ $key }}_tab_end')
                        @endforeach
                    </div>

                    @foreach ($paymentMethods as $key => $name)
                        @stack('invoice_{{ $key }}_content_start')
                        <div
                            role="tabpanel"
                            id="tabs-payment-method-{{ $key }}"
                            aria-labelledby="tabs-payment-method-{{ $key }}-tab"
                            x-bind:class="active !== '{{ $key }}' ? 'hidden' : 'block'"
                            class="my-3"
                        >
                            <component v-bind:is="method_show_html" @interface="onRedirectConfirm"></component>
                        </div>
                        @stack('invoice_{{ $key }}_content_end')
                    @endforeach

                    <x-form id="portal">
                        <x-form.group.payment-method
                            id="payment-method"
                            :selected="array_key_first($paymentMethods)"
                            not-required
                            form-group-class="invisible h-0 overflow-hidden"
                            placeholder="{{ trans('general.form.select.field', ['field' => trans_choice('general.payment_methods', 1)]) }}"
                            change="{{ $handler }}"
                        />

                        <x-form.input.hidden name="document_id" :value="$invoice->id" v-model="form.document_id" />
                    </x-form>
                </div>
            </section>
        @endif
    </div>

    <details class="ci-details" data-testid="ci-details" data-print-open>
        <summary class="ci-details__summary" data-testid="ci-details-toggle">
            <span>{{ trans('customer_invoice.details') }}</span>
            <span class="ci-details__hint">{{ trans('customer_invoice.items_count', ['count' => $itemCount]) }}</span>
        </summary>

        <div class="ci-details__body">
            @if ($invoice->transactions->count())
                <h3 class="ci-section-title">{{ trans('invoices.payments_received') }}</h3>
                <ul class="ci-payments-list" data-testid="ci-payments">
                    @foreach ($invoice->transactions as $transaction)
                        @php
                            $paymentUrl = match ($mode) {
                                'portal' => route('portal.payments.show', $transaction->id),
                                'preview' => route('preview.payments.show', $transaction->id),
                                default => \Illuminate\Support\Facades\URL::signedRoute('signed.payments.show', [$transaction->id]),
                            };
                        @endphp
                        <li>
                            <a href="{{ $paymentUrl }}" class="underline"><x-date :date="$transaction->paid_at" /></a>
                            — {!! trans($textDocumentTransaction, [
                                'amount' => '<span class="font-medium">' . e(money($transaction->amount, $transaction->currency_code)) . '</span>',
                                'payment_method' => '<span class="font-medium">' . e($transaction->payment_method_title) . '</span>',
                                'account' => '<span class="font-medium">' . e($transaction->account->name) . '</span>',
                            ]) !!}
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="ci-document-scroll" data-testid="ci-document" role="region" aria-label="{{ trans('customer_invoice.details') }}" tabindex="0">
                <x-documents.show.template
                    type="invoice"
                    :document="$invoice"
                />
            </div>
        </div>
    </details>
</div>

@push('stylesheet')
    <link rel="stylesheet" href="{{ asset('public/css/customer-invoice.css?v=' . version('short') . '-2') }}" type="text/css">
@endpush

@push('scripts_start')
    <script type="text/javascript">
        // Printing from the browser shows the invoice lines even when the details section is closed.
        (function () {
            var opened = [];
            window.addEventListener('beforeprint', function () {
                document.querySelectorAll('details[data-print-open]').forEach(function (details) {
                    if (! details.open) {
                        details.open = true;
                        opened.push(details);
                    }
                });
            });
            window.addEventListener('afterprint', function () {
                opened.forEach(function (details) { details.open = false; });
                opened = [];
            });
        })();
    </script>
@endpush
