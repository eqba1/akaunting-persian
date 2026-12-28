<x-layouts.admin>
    <x-slot name="title">{{ trans('sms-notifications::general.settings.title') }}</x-slot>

    <x-slot name="content">
        @include('sms-notifications::partials.flash')
        @if (user()->can('update-sms-notifications-settings') && user()->can('read-purchases-bills') && (! module_is_enabled('cheques') || user()->can('read-cheques-cheques')))
            <a class="as-act as-primary" href="{{ route('sms-notifications.calendar.rule.edit') }}" data-testid="manager-due-link">تنظیم پیامک سررسید مدیر</a>
        @endif

        @if ($errors->any())
            <div role="alert" class="rounded-lg bg-red-100 text-red-700 p-3 text-sm my-4" data-testid="settings-errors">
                <ul class="list-disc ltr:ml-5 rtl:mr-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('sms-notifications.settings.update') }}" class="max-w-2xl my-8 space-y-6" data-testid="sms-settings" novalidate>
            @csrf

            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-purple-50 px-4 py-3">
                <p class="text-sm text-gray-700">{{ trans('sms-notifications::general.settings.templates_hint') }}</p>
                <a href="{{ route('sms-notifications.templates.edit') }}" class="px-3 py-1.5 rounded-lg bg-purple text-white text-sm font-medium" data-testid="templates-link">{{ trans('sms-notifications::general.templates_page.title') }}</a>
            </div>

            {{-- One key per service is kept, so switching services never loses the other key. --}}
            <fieldset class="rounded-lg border border-light-gray p-4 space-y-3" data-testid="sms-provider">
                <legend class="px-2 text-sm font-medium">{{ trans('sms-notifications::general.settings.provider_label') }}</legend>

                @foreach (\Modules\SmsNotifications\Support\SmsSettings::PROVIDERS as $provider)
                    <label class="flex items-start gap-3 cursor-pointer">
                        <input type="radio" name="provider" value="{{ $provider }}" class="mt-1" @checked(old('provider', $settings->provider()) === $provider)>
                        <span>
                            <strong class="block text-sm">{{ trans('sms-notifications::general.providers.' . $provider) }}</strong>
                            <span class="block text-xs text-gray-500 mt-1">{{ trans('sms-notifications::general.providers.' . $provider . '_hint') }}</span>
                        </span>
                    </label>
                @endforeach
            </fieldset>

            <fieldset class="rounded-lg border border-light-gray p-4 space-y-3" data-testid="sms-mode">
                <legend class="px-2 text-sm font-medium">{{ trans('sms-notifications::general.settings.mode') }}</legend>

                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="radio" name="mode" value="live" class="mt-1" @checked(old('mode', $settings->mode()) === 'live')>
                    <span>
                        <strong class="block text-sm">{{ trans('sms-notifications::general.settings.mode_live') }}</strong>
                        <span class="block text-xs text-red-600 mt-1">{{ trans('sms-notifications::general.settings.mode_live_hint') }}</span>
                    </span>
                </label>

                <label class="flex items-start gap-3 {{ $settings::mockAvailable() ? 'cursor-pointer' : 'opacity-60' }}">
                    <input type="radio" name="mode" value="mock" class="mt-1" @checked(old('mode', $settings->mode()) === 'mock') @disabled(! $settings::mockAvailable())>
                    <span>
                        <strong class="block text-sm">{{ trans('sms-notifications::general.settings.mode_mock') }}</strong>
                        <span class="block text-xs text-green-700 mt-1">{{ trans($settings::mockAvailable() ? 'sms-notifications::general.settings.mode_mock_hint' : 'sms-notifications::general.settings.mode_mock_unavailable') }}</span>
                    </span>
                </label>
            </fieldset>

            <div class="flex items-center gap-2">
                <input type="hidden" name="enabled" value="0">
                <input id="sms-enabled" type="checkbox" name="enabled" value="1" class="rounded" @checked(old('enabled', $settings->enabled()))>
                <label for="sms-enabled" class="text-sm font-medium">{{ trans('sms-notifications::general.settings.enabled') }}</label>
            </div>

            @foreach (['kavenegar' => 'api_key', 'ippanel' => 'ippanel_api_key'] as $provider => $field)
                <div data-testid="api-key-{{ $provider }}">
                    <label for="sms-{{ $field }}" class="block text-sm font-medium mb-1">{{ trans('sms-notifications::general.settings.' . $field) }}</label>
                    {{-- Never filled back: neither the stored key nor a rejected submission is echoed. --}}
                    <input id="sms-{{ $field }}" name="{{ $field }}" type="password" dir="ltr" autocomplete="off" spellcheck="false" value="" aria-describedby="sms-{{ $field }}-hint" class="w-full rounded-lg border border-light-gray text-sm px-3 py-2 font-mono">
                    <p id="sms-{{ $field }}-hint" class="text-xs text-gray-500 mt-1">{{ trans('sms-notifications::general.settings.' . $field . '_hint') }}</p>
                    <p class="text-xs mt-1" @if ($provider === 'kavenegar') data-testid="api-key-stored" @endif>
                        @if ($settings->masked($provider))
                            {{ trans('sms-notifications::general.settings.api_key_stored', ['masked' => $settings->masked($provider)]) }}
                        @else
                            {{ trans('sms-notifications::general.settings.api_key_none') }}
                        @endif
                    </p>
                </div>
            @endforeach

            <div>
                <label for="sms-sender" class="block text-sm font-medium mb-1">{{ trans('sms-notifications::general.settings.sender') }}</label>
                <input id="sms-sender" name="sender" type="text" dir="ltr" inputmode="numeric" value="{{ old('sender', $settings->sender()) }}" aria-describedby="sms-sender-hint" class="w-full rounded-lg border border-light-gray text-sm px-3 py-2">
                <p id="sms-sender-hint" class="text-xs text-gray-500 mt-1">{{ trans('sms-notifications::general.settings.sender_hint') }}</p>
            </div>

            <div class="flex items-center gap-4">
                <button type="submit" class="px-6 py-2 rounded-lg bg-green text-white text-sm font-medium hover:bg-green-700" data-testid="settings-save">{{ trans('sms-notifications::general.settings.save') }}</button>
                <a href="{{ route('sms-notifications.messages.index') }}" class="text-sm text-purple" data-testid="messages-link">{{ trans('sms-notifications::general.settings.messages_link') }}</a>
            </div>
        </form>

        <form method="POST" action="{{ route('sms-notifications.settings.test') }}" class="max-w-2xl my-8 space-y-4 border-t pt-6" data-testid="sms-test" novalidate>
            @csrf

            <h2 class="text-base font-medium">{{ trans('sms-notifications::general.settings.test_title') }}</h2>
            <p class="text-xs font-medium {{ $settings->mode() === 'live' ? 'text-red-600' : 'text-green-700' }}" data-testid="sms-current-mode">
                {{ trans('sms-notifications::general.settings.current_mode_' . $settings->mode()) }}
            </p>
            <p class="text-xs text-gray-500">{{ trans($settings->mode() === 'live' ? 'sms-notifications::general.settings.test_hint' : 'sms-notifications::general.settings.test_hint_mock') }}</p>

            <div>
                <label for="sms-test-receptor" class="block text-sm font-medium mb-1">{{ trans('sms-notifications::general.settings.test_receptor') }}</label>
                <input id="sms-test-receptor" name="receptor" type="tel" dir="ltr" inputmode="tel" autocomplete="off" value="" placeholder="09121234567" class="w-full rounded-lg border border-light-gray text-sm px-3 py-2">
            </div>

            <div>
                <label for="sms-test-message" class="block text-sm font-medium mb-1">{{ trans('sms-notifications::general.settings.test_message') }}</label>
                <textarea id="sms-test-message" name="message" rows="2" maxlength="500" class="w-full rounded-lg border border-light-gray text-sm px-3 py-2">{{ old('message') }}</textarea>
            </div>

            <button type="submit" class="px-6 py-2 rounded-lg bg-purple text-white text-sm font-medium" data-testid="test-send">{{ trans('sms-notifications::general.settings.test_send') }}</button>
        </form>
    </x-slot>
</x-layouts.admin>
