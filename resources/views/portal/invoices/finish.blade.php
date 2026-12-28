@if ($layout == 'signed')
@php
    $transaction = $invoice->transactions->sortByDesc('paid_at')->first();
    $invoiceUrl = \Illuminate\Support\Facades\URL::signedRoute('signed.invoices.show', [$invoice->id]);
    $logo = \App\Utilities\CompanyLogo::dataUri();
@endphp
<x-layouts.signed-invoice narrow>
    <x-slot name="title">{{ trans('portal.payment_received') }}</x-slot>

    {{-- No sign-up promotion; the buttons stay on signed URLs so a guest never lands on a login page. --}}
    <div class="si-result" data-testid="signed-finish">
        <header class="si-result__head">
            <h1 class="si-result__title">{{ trans('customer_invoice.signed.title', ['number' => '']) }}<bdi dir="ltr">{{ $invoice->document_number }}</bdi></h1>
            @if ($transaction)
                <span class="si-result__time"><strong><x-date :date="$transaction->paid_at" /></strong></span>
            @endif
        </header>

        <div class="si-result__brand">
            @if ($logo)
                <img src="{{ $logo }}" alt="{{ setting('company.name') }}">
            @endif
            <span class="si-brand__name">{{ setting('company.name') }}</span>
        </div>

        <p class="si-alert si-alert--success" role="status">
            <span class="material-icons" aria-hidden="true">check_circle</span>
            <span>{{ trans('portal.payment_received') }}</span>
        </p>

        @if ($transaction)
            <table class="si-kv">
                <tbody>
                    <tr>
                        <th scope="row">{{ trans_choice('general.payment_methods', 1) }}</th>
                        <td>{{ $transaction->payment_method_title }}</td>
                    </tr>
                    <tr>
                        <th scope="row">{{ trans('customer_invoice.signed.amount') }}</th>
                        <td><x-money :amount="$transaction->amount" :currency="$transaction->currency_code" /></td>
                    </tr>
                    <tr>
                        <th scope="row">{{ trans_choice('general.customers', 1) }}</th>
                        <td>{{ $invoice->contact_name }}</td>
                    </tr>
                    @if ($transaction->reference)
                        <tr>
                            <th scope="row">{{ trans('general.reference') }}</th>
                            <td><bdi dir="ltr">{{ $transaction->reference }}</bdi></td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endif

        <div class="si-result__actions">
            <a href="{{ \Illuminate\Support\Facades\URL::signedRoute('signed.invoices.pdf', [$invoice->id]) }}" class="si-btn si-btn--outline">
                <span class="material-icons" aria-hidden="true">download</span>{{ trans('customer_invoice.signed.download') }}
            </a>
            <a href="{{ $invoiceUrl }}" class="si-btn si-btn--primary">
                <span class="material-icons" aria-hidden="true">description</span>{{ trans('customer_invoice.signed.view_invoice') }}
            </a>
        </div>
    </div>
</x-layouts.signed-invoice>
@else
    <x-layouts.portal>
        <x-slot name="title">
            {{ trans('portal.payment_received') }}
        </x-slot>

        <x-slot name="buttons">
            <x-layouts.portal.finish.buttons :invoice="$invoice" />
        </x-slot>

        <x-slot name="content">
            <x-layouts.portal.finish.content :invoice="$invoice" />
        </x-slot>
    </x-layouts.portal>
@endif
