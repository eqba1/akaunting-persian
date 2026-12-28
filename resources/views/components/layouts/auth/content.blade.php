@stack('content_start')
<div class="as-auth-form w-full lg:w-46 h-31 flex flex-col justify-center gap-12 px-6 lg:px-24 py-24 mt-12 lg:mt-0">
    <div class="flex flex-col gap-4">
        @if (\App\Utilities\Ashkra::active())
            <div class="as-brand-mark as-auth-brand"><img src="{{ asset('public/img/akaunting-logo-green.svg') }}" class="as-brand-logo" alt="Akaunting" /><strong>Akaunting</strong></div>
        @endif

        {!! $slot !!}
    </div>
</div>
@stack('content_end')
