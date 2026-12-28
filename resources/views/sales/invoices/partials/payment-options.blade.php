@php
    $allowed = \App\Utilities\InvoicePaymentOptions::allowed($invoice);
    $available = \App\Utilities\InvoicePaymentOptions::available();
    $decided = $allowed !== null;
    $locked = in_array($invoice->status, ['paid', 'cancelled'], true);
@endphp

{{-- Which of the five payment options the customer gets on this invoice. Saving (even with nothing
     ticked) is what unlocks sending a draft. --}}
<x-show.accordion type="payment_options" :open="! $decided && ! $locked" data-testid="invoice-payment-options">
    <x-slot name="head">
        <x-show.accordion.head
            title="{{ trans('invoice_payments.admin.title') }}"
            description="{{ $decided
                ? (count($allowed) ? implode('، ', array_map(fn ($option) => trans('invoice_payments.options.' . $option), $allowed)) : trans('invoice_payments.admin.none'))
                : trans('invoice_payments.admin.description') }}"
        />
    </x-slot>

    <x-slot name="body">
        @if (! $decided && $invoice->status === 'draft')
            <p class="mb-3 rounded-lg bg-orange-100 px-3 py-2 text-sm text-orange-700" role="status" data-testid="invoice-payment-options-undecided">
                {{ trans('invoice_payments.admin.undecided') }}
            </p>
        @endif

        @if ($locked)
            <p class="text-sm text-gray-600">{{ trans('invoice_payments.admin.locked') }}</p>
        @else
            @can('update-sales-invoices')
                <form method="POST" action="{{ route('invoices.payment-options.update', $invoice->id) }}" class="space-y-2" data-testid="invoice-payment-options-form">
                    @csrf
                    @method('PATCH')

                    @foreach (\App\Utilities\InvoicePaymentOptions::ALL as $option)
                        @php $enabled = in_array($option, $available, true); @endphp
                        <label @class(['flex items-center gap-2 text-sm', 'text-gray-400' => ! $enabled])>
                            <input
                                type="checkbox"
                                name="payment_options[]"
                                value="{{ $option }}"
                                class="rounded border-gray-300 text-purple focus:ring-purple"
                                @checked($decided ? in_array($option, $allowed, true) : false)
                                @disabled(! $enabled && ! ($decided && in_array($option, $allowed, true)))
                            >
                            <span class="font-medium text-black">{{ trans('invoice_payments.options.' . $option) }}</span>
                            <span class="text-xs text-gray-500">— {{ trans('invoice_payments.hints.' . $option) }}</span>
                            @unless ($enabled)
                                <span class="text-xs text-gray-500">({{ trans('invoice_payments.admin.unavailable') }})</span>
                            @endunless
                        </label>
                    @endforeach

                    <button type="submit" class="mt-2 px-3 py-1.5 rounded-lg text-sm font-medium bg-purple text-white hover:bg-purple-700" data-testid="invoice-payment-options-save">
                        {{ trans('invoice_payments.admin.save') }}
                    </button>
                </form>
            @endcan
        @endif
    </x-slot>
</x-show.accordion>
