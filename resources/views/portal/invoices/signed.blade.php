@push('scripts_start')
    <script type="text/javascript">
        var payment_action_path = {!! json_encode($payment_actions) !!};
    </script>
@endpush

<x-script folder="portal" file="apps" />

<x-layouts.signed-invoice>
    <x-slot name="title">
        {{ setting('invoice.title', trans_choice('general.invoices', 1)) . ': ' . $invoice->document_number }}
    </x-slot>

    <x-documents.customer.signed-invoice
        :invoice="$invoice"
        :payment-methods="$payment_methods"
        :text-document-transaction="$text_document_transaction"
        :pdf-action="$pdf_action"
        :print-action="$print_action"
    />
</x-layouts.signed-invoice>
