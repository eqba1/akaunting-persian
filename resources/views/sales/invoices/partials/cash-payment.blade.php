@php
    $payable = in_array($invoice->status, \App\Utilities\PaymentRequests::PAYABLE_STATUSES, true) && (float) $invoice->amount_due > 0;
    $waiting = $invoice->payment_requests()->pending()->exists();
    $today = \App\Utilities\Jalali::isActive() ? \App\Utilities\Jalali::format(now(), 'Y/m/d') : now()->format('Y-m-d');
@endphp

{{-- Cash is never offered to customers: the admin records the expected payment here, and it is booked
     only when approved in "Customer payment request" once the money is in hand. --}}
@if ($payable && ! $waiting)
    @can('update-sales-invoices')
        <x-show.accordion type="cash_payment" :open="false" data-testid="invoice-cash-payment">
            <x-slot name="head">
                <x-show.accordion.head
                    title="{{ trans('invoice_payments.cash.title') }}"
                    description="{{ trans('invoice_payments.cash.description') }}"
                />
            </x-slot>

            <x-slot name="body">
                <form method="POST" action="{{ route('invoices.cash-payment.store', $invoice->id) }}" class="space-y-2 text-sm" data-testid="invoice-cash-payment-form">
                    @csrf

                    <div class="grid grid-cols-2 gap-3">
                        <label class="block">
                            <span class="block mb-1 text-gray-700">{{ trans('invoice_payments.fields.amount') }}</span>
                            <input type="text" name="amount" inputmode="decimal" dir="ltr" required value="{{ rtrim(rtrim(number_format((float) $invoice->amount_due, 4, '.', ''), '0'), '.') }}" class="w-full rounded-lg border border-light-gray px-3 py-2">
                        </label>
                        <label class="block">
                            <span class="block mb-1 text-gray-700">{{ trans('invoice_payments.cash.expected_at') }}</span>
                            <input type="text" name="paid_at" inputmode="numeric" dir="ltr" required value="{{ $today }}" class="w-full rounded-lg border border-light-gray px-3 py-2">
                        </label>
                    </div>

                    <label class="block">
                        <span class="block mb-1 text-gray-700">{{ trans('invoice_payments.fields.note') }}</span>
                        <input type="text" name="note" maxlength="500" class="w-full rounded-lg border border-light-gray px-3 py-2">
                    </label>

                    <button type="submit" class="px-3 py-1.5 rounded-lg text-sm font-medium bg-purple text-white hover:bg-purple-700" data-testid="invoice-cash-payment-submit">
                        {{ trans('invoice_payments.cash.submit') }}
                    </button>
                </form>
            </x-slot>
        </x-show.accordion>
    @endcan
@endif
