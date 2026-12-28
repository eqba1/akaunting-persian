<div class="max-w-2xl my-6 space-y-6 text-sm" data-testid="two-factor-panel" data-enabled="{{ $enabled ? '1' : '0' }}">
    @include('auth.two-factor._flash')

    <p>{{ trans('two_factor.description') }}</p>

    <p class="font-medium" data-testid="two-factor-status">
        @if ($enabled)
            {{ trans('two_factor.status_enabled', ['date' => company_date($confirmed_at)]) }} —
            {{ trans('two_factor.recovery_remaining', ['count' => $remaining]) }}
        @else
            {{ trans('two_factor.status_disabled') }}
        @endif
    </p>

    @if ($recovery_codes)
        <section class="rounded-lg border border-orange-300 bg-orange-50 p-4" aria-labelledby="tf-recovery-title" data-testid="two-factor-recovery-codes">
            <h2 id="tf-recovery-title" class="font-semibold mb-2">{{ trans('two_factor.recovery_title') }}</h2>
            <p class="mb-3">{{ trans('two_factor.recovery_help') }}</p>
            <ul class="grid grid-cols-2 gap-2 font-mono" dir="ltr">
                @foreach ($recovery_codes as $code)
                    <li data-testid="two-factor-recovery-code">{{ $code }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($errors->any())
        <div role="alert" class="rounded-lg bg-red-100 text-red-800 px-3 py-2" data-testid="two-factor-errors">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    @if ($enabled)
        <form method="POST" action="{{ route($prefix . '.regenerate') }}" class="space-y-3 rounded-lg border p-4">
            @csrf
            <h2 class="font-semibold">{{ trans('two_factor.regenerate') }}</h2>
            <label class="block"><span class="block mb-1">{{ trans('two_factor.password') }}</span>
                <input name="password" type="password" required autocomplete="current-password" class="w-full rounded-lg border border-light-gray px-3 py-2"></label>
            <label class="block"><span class="block mb-1">{{ trans('two_factor.code') }}</span>
                <input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required dir="ltr" class="w-40 rounded-lg border border-light-gray px-3 py-2"></label>
            <button type="submit" class="px-4 py-2 rounded-lg bg-purple text-white" data-testid="two-factor-regenerate">{{ trans('two_factor.regenerate') }}</button>
        </form>

        <form method="POST" action="{{ route($prefix . '.disable') }}" class="space-y-3 rounded-lg border border-red-200 p-4">
            @csrf
            @method('DELETE')
            <h2 class="font-semibold">{{ trans('two_factor.disable') }}</h2>
            <label class="block"><span class="block mb-1">{{ trans('two_factor.password') }}</span>
                <input name="password" type="password" required autocomplete="current-password" class="w-full rounded-lg border border-light-gray px-3 py-2"></label>
            <label class="block"><span class="block mb-1">{{ trans('two_factor.code_or_recovery') }}</span>
                <input name="code" type="text" autocomplete="one-time-code" maxlength="12" required dir="ltr" class="w-48 rounded-lg border border-light-gray px-3 py-2"></label>
            <button type="submit" class="px-4 py-2 rounded-lg bg-red text-white" data-testid="two-factor-disable">{{ trans('two_factor.disable') }}</button>
        </form>
    @elseif ($pending)
        <section class="space-y-3 rounded-lg border p-4" data-testid="two-factor-setup">
            <p>{{ trans('two_factor.scan') }}</p>
            <div class="inline-block rounded bg-white p-2" role="img" aria-label="{{ trans('two_factor.scan') }}" data-testid="two-factor-qr">{!! $qr !!}</div>
            <p>{{ trans('two_factor.manual_key') }}</p>
            <p class="font-mono text-base break-all select-all" dir="ltr" data-testid="two-factor-manual-key">{{ $manual_key }}</p>
            <p class="text-xs text-gray-500">{{ trans('two_factor.setup_expires', ['minutes' => config('two-factor.setup_minutes')]) }}</p>

            <form method="POST" action="{{ route($prefix . '.confirm') }}" class="space-y-3">
                @csrf
                <label class="block"><span class="block mb-1">{{ trans('two_factor.code') }}</span>
                    <input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus dir="ltr" class="w-40 rounded-lg border border-light-gray px-3 py-2"></label>
                <button type="submit" class="px-4 py-2 rounded-lg bg-green text-white" data-testid="two-factor-confirm">{{ trans('two_factor.confirm') }}</button>
            </form>

            <form method="POST" action="{{ route($prefix . '.cancel') }}">
                @csrf
                <button type="submit" class="text-gray-600 underline">{{ trans('two_factor.cancel_setup') }}</button>
            </form>
        </section>
    @else
        <form method="POST" action="{{ route($prefix . '.enable') }}" class="space-y-3 rounded-lg border p-4">
            @csrf
            <label class="block"><span class="block mb-1">{{ trans('two_factor.password') }}</span>
                <input name="password" type="password" required autocomplete="current-password" class="w-full rounded-lg border border-light-gray px-3 py-2"></label>
            <button type="submit" class="px-4 py-2 rounded-lg bg-green text-white" data-testid="two-factor-enable">{{ trans('two_factor.enable') }}</button>
        </form>
    @endif
</div>
