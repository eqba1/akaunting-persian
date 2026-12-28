<x-layouts.admin>
    <x-slot name="title">{{ trans('invoice-numbers::general.settings.title') }}</x-slot>

    <x-slot name="content">
        @include('invoice-numbers::partials.flash')

        @if ($errors->any())
            <div role="alert" class="rounded-lg bg-red-100 text-red-700 p-3 text-sm my-4" data-testid="settings-errors">
                <ul class="list-disc ltr:ml-5 rtl:mr-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('invoice-numbers.settings.update') }}" class="max-w-2xl my-8 space-y-6" data-testid="invoice-numbers-settings" novalidate>
            @csrf

            <div>
                <div class="flex items-center gap-2">
                    <input type="hidden" name="random" value="0">
                    <input id="in-random" type="checkbox" name="random" value="1" class="rounded" @checked(old('random', $settings->random()))>
                    <label for="in-random" class="text-sm font-medium">{{ trans('invoice-numbers::general.settings.random') }}</label>
                </div>
                <p class="text-xs text-gray-500 mt-1">{{ trans('invoice-numbers::general.settings.random_hint') }}</p>
            </div>

            <div>
                <label for="in-digits" class="block text-sm font-medium mb-1">{{ trans('invoice-numbers::general.settings.digits') }}</label>
                <input id="in-digits" name="digits" type="number" dir="ltr" min="{{ config('invoice-numbers.digits.min') }}" max="{{ config('invoice-numbers.digits.max') }}" value="{{ old('digits', $settings->digits()) }}" class="w-32 rounded-lg border border-light-gray text-sm px-3 py-2">
                <p class="text-xs text-gray-500 mt-1">{{ trans('invoice-numbers::general.settings.digits_hint', ['min' => config('invoice-numbers.digits.min'), 'max' => config('invoice-numbers.digits.max')]) }}</p>
            </div>

            <p class="text-sm text-gray-600" data-testid="reserved-count">{{ trans('invoice-numbers::general.settings.reserved', ['count' => $reserved]) }}</p>

            <button type="submit" class="px-6 py-2 rounded-lg bg-green text-white text-sm font-medium hover:bg-green-700" data-testid="settings-save">{{ trans('invoice-numbers::general.settings.save') }}</button>
        </form>
    </x-slot>
</x-layouts.admin>
