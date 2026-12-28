@props([
    'title',
    'narrow' => false,
])

{{--
    Stand-alone layout for the public (signed) invoice link and its payment result page:
    a centred card on the brand background on desktop, full screen on phones.
    Keeps the #app root, notifications and stacks of x-layouts.signed so payment modules and
    resources/assets/js/views/portal/apps.js work unchanged.
--}}
{{-- Pushed before the head renders its stacks. --}}
@push('stylesheet')
    <link rel="stylesheet" href="{{ asset('public/css/signed-invoice.css?v=' . version('short')) }}" type="text/css">
@endpush

@push('scripts')
    <script type="text/javascript">
        // The Global mixin shows flash_notification on every mount, and the payment cards loaded into the
        // page are components with that mixin: each would show the same message again. Let it be read once.
        (function () {
            if (! window.flash_notification || ! window.flash_notification.forEach) {
                return;
            }

            var items = window.flash_notification;
            var shown = false;

            window.flash_notification = {
                forEach: function (callback) {
                    if (shown) {
                        return;
                    }

                    shown = true;
                    items.forEach(callback);
                },
            };
        })();
    </script>
@endpush

<!DOCTYPE html>
<html dir="{{ language()->direction() }}" lang="{{ app()->getLocale() }}">
    <x-layouts.signed.head>
        <x-slot name="title">
            {!! $title !!}
        </x-slot>
    </x-layouts.signed.head>

    <body class="si-body">
        @stack('body_start')

        @isset($banner)
            {!! $banner !!}
        @endisset

        <main @class(['si-card', 'si-card--narrow' => $narrow])>
            <x-layouts.signed.content>
                <livewire:notification.browser />

                {!! $slot !!}
            </x-layouts.signed.content>

            <x-attribution class="si-no-print py-6 text-center" />
        </main>

        @stack('body_end')

        <x-layouts.signed.scripts />
    </body>
</html>
