{{-- Payment options and customer payment requests sit between "Create" and "Send". --}}
@push('create_end')
    @include('sales.invoices.partials.payment-options', ['invoice' => $invoice])
    @include('sales.invoices.partials.cash-payment', ['invoice' => $invoice])
    @include('sales.invoices.partials.payment-requests', ['invoice' => $invoice])
@endpush

<x-layouts.admin>
    <x-slot name="title">
        {{ setting('invoice.title', trans_choice('general.invoices', 1)) . ': ' . $invoice->document_number }}
    </x-slot>

    <x-slot name="status">
        <x-show.status status="{{ $invoice->status }}" background-color="bg-{{ $invoice->status_label }}" text-color="text-text-{{ $invoice->status_label }}" />
    </x-slot>

    <x-slot name="buttons">
        <x-documents.show.buttons type="invoice" :document="$invoice" />
    </x-slot>

    <x-slot name="moreButtons">
        <x-documents.show.more-buttons type="invoice" :document="$invoice" />
    </x-slot>

    <x-slot name="content">
        <x-documents.show.content type="invoice" :document="$invoice" hide-receive hide-make-payment hide-schedule hide-children />
    </x-slot>

    @push('stylesheet')
        <link rel="stylesheet" href="{{ asset('public/css/print.css?v=' . version('short') . '-2') }}" type="text/css">
        <link rel="stylesheet" href="{{ asset('public/css/document-preview.css?v=' . version('short')) }}" type="text/css">
    @endpush

    @push('scripts_end')
        <script type="text/javascript">
            // Scale the A4 sheet to the width of its column (never above 100%).
            (function () {
                function fit() {
                    document.querySelectorAll('[data-document-preview]').forEach(function (frame) {
                        var page = frame.querySelector('[data-document-preview-page]');

                        if (! page) {
                            return;
                        }

                        var style = getComputedStyle(frame);
                        var inner = frame.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
                        var scale = Math.min(1, inner / page.offsetWidth);

                        page.style.transform = 'scale(' + scale + ')';
                        frame.style.height = (page.offsetHeight * scale + parseFloat(style.paddingTop) + parseFloat(style.paddingBottom)) + 'px';
                    });
                }

                window.addEventListener('load', fit);
                window.addEventListener('resize', fit);
                document.addEventListener('DOMContentLoaded', fit);
                setTimeout(fit, 500);
            })();
        </script>
    @endpush

    <x-documents.script type="invoice" :document="$invoice" />
</x-layouts.admin>
