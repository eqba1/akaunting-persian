@push('scripts_start')
    <script type="text/javascript">
        var payment_action_path = {!! json_encode($payment_actions) !!};
    </script>
@endpush

<x-script folder="portal" file="apps" />

{{-- The admin sees exactly what the customer gets from the signed link, under a preview bar. --}}
<x-layouts.signed-invoice>
    <x-slot name="title">
        {{ setting('invoice.title', trans_choice('general.invoices', 1)) . ': ' . $invoice->document_number }}
    </x-slot>

    <x-slot name="banner">
        <div class="si-preview-bar" data-testid="preview-bar">
            <div class="si-preview-bar__inner">
                <div class="si-preview-bar__text">
                    <strong>{{ trans('general.preview_mode') }}</strong>
                    <span>{{ trans('invoices.sticky.description') }}</span>
                </div>

                <a href="{{ route('invoices.show', $invoice->id) }}" class="si-btn si-btn--primary">
                    {{ trans('general.go_back', ['type' => company()->name]) }}
                </a>
            </div>
        </div>
    </x-slot>

    <x-documents.customer.signed-invoice
        :invoice="$invoice"
        :payment-methods="$payment_methods"
        mode="preview"
        :text-document-transaction="$text_document_transaction"
        :pdf-action="route('preview.invoices.pdf', $invoice->id)"
        :print-action="route('preview.invoices.print', $invoice->id)"
    />
</x-layouts.signed-invoice>
