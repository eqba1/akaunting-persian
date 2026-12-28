<x-layouts.auth>
    <x-slot name="title">{{ trans('two_factor.challenge_title') }}</x-slot>

    <x-slot name="content">
        <div class="space-y-4 text-sm" data-testid="two-factor-challenge">
            <img src="{{ asset('public/img/akaunting-logo-green.svg') }}" class="w-16" alt="Akaunting" />

            <h1 class="text-lg">{{ trans('two_factor.challenge_title') }}</h1>

            @include('auth.two-factor._flash')

            @if ($errors->any())
                <div role="alert" class="rounded-sm bg-red-100 text-red-700 p-3 font-semibold text-xs" data-testid="two-factor-errors">
                    @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('login.two-factor.store') }}" class="space-y-4">
                @csrf
                <label class="block">
                    <span class="block mb-1">{{ trans('two_factor.challenge_help') }}</span>
                    <input name="code" type="text" inputmode="numeric" pattern="[0-9۰-۹\s]*" autocomplete="one-time-code" maxlength="7" required autofocus dir="ltr"
                        class="w-full rounded-lg border border-light-gray px-3 py-2 text-lg tracking-widest text-center" data-testid="two-factor-code">
                </label>
                <button type="submit" class="w-full rounded-lg bg-green hover:bg-green-700 text-white px-6 py-2 text-base" data-testid="two-factor-submit">{{ trans('two_factor.verify') }}</button>
            </form>

            <details class="rounded-lg border p-3">
                <summary class="cursor-pointer">{{ trans('two_factor.use_recovery') }}</summary>
                <form method="POST" action="{{ route('login.two-factor.store') }}" class="space-y-3 mt-3">
                    @csrf
                    <label class="block">
                        <span class="block mb-1">{{ trans('two_factor.recovery_code') }}</span>
                        <input name="recovery_code" type="text" autocomplete="off" maxlength="11" required dir="ltr" class="w-full rounded-lg border border-light-gray px-3 py-2 font-mono" data-testid="two-factor-recovery-input">
                    </label>
                    <button type="submit" class="w-full rounded-lg bg-purple text-white px-6 py-2" data-testid="two-factor-recovery-submit">{{ trans('two_factor.verify') }}</button>
                </form>
            </details>

            <a href="{{ route('login') }}" class="block text-black-400 hover:text-black-700">{{ trans('two_factor.back_to_login') }}</a>
        </div>
    </x-slot>
</x-layouts.auth>
