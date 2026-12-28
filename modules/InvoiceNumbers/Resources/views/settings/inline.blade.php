@if (\Modules\InvoiceNumbers\Support\InvoiceNumberSettings::moduleEnabledFor((int) company_id()))
    @can('read-invoice-numbers-settings')
        @php
            $invoiceNumberSettings = \Modules\InvoiceNumbers\Support\InvoiceNumberSettings::current();
            $reservedInvoiceNumbers = \Modules\InvoiceNumbers\Models\Reservation::count();
        @endphp

        <section class="mt-10 border-t pt-8" data-testid="invoice-numbers-settings">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <div>
                    <h2 class="font-medium text-lg">{{ trans('invoice-numbers::general.settings.title') }}</h2>
                    <p class="text-sm text-gray-500 mt-2">{{ trans('invoice-numbers::general.description') }}</p>
                </div>

                <form method="POST" action="{{ route('invoice-numbers.settings.update') }}" class="lg:col-span-2 space-y-6" novalidate>
                    @csrf

                    <div>
                        <div class="flex items-center gap-2">
                            <input type="hidden" name="random" value="0">
                            <input id="in-random" type="checkbox" name="random" value="1" class="rounded" @checked(old('random', $invoiceNumberSettings->random())) @cannot('update-invoice-numbers-settings') disabled @endcannot>
                            <label for="in-random" class="text-sm font-medium">{{ trans('invoice-numbers::general.settings.random') }}</label>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">{{ trans('invoice-numbers::general.settings.random_hint') }}</p>
                    </div>

                    <div>
                        <label for="in-digits" class="block text-sm font-medium mb-1">{{ trans('invoice-numbers::general.settings.digits') }}</label>
                        <input id="in-digits" name="digits" type="number" dir="ltr" min="{{ config('invoice-numbers.digits.min') }}" max="{{ config('invoice-numbers.digits.max') }}" value="{{ old('digits', $invoiceNumberSettings->digits()) }}" class="w-32 rounded-lg border border-light-gray text-sm px-3 py-2" @cannot('update-invoice-numbers-settings') disabled @endcannot>
                        <p class="text-xs text-gray-500 mt-1">{{ trans('invoice-numbers::general.settings.digits_hint', ['min' => config('invoice-numbers.digits.min'), 'max' => config('invoice-numbers.digits.max')]) }}</p>
                    </div>

                    <p class="text-sm text-gray-600" data-testid="reserved-count">{{ trans('invoice-numbers::general.settings.reserved', ['count' => $reservedInvoiceNumbers]) }}</p>

                    @can('update-invoice-numbers-settings')
                        <button type="submit" class="px-6 py-2 rounded-lg bg-green text-white text-sm font-medium hover:bg-green-700" data-testid="settings-save">{{ trans('invoice-numbers::general.settings.save') }}</button>
                    @endcan
                </form>
            </div>
        </section>
    @endcan
@endif
