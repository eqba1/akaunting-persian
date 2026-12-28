<x-layouts.admin>
    <x-slot name="title">{{ trans('sms-notifications::general.templates_page.title') }}</x-slot>

    <x-slot name="content">
        @include('sms-notifications::partials.flash')

        @if ($errors->any())
            <div role="alert" class="rounded-lg bg-red-100 text-red-700 p-3 text-sm my-4" data-testid="templates-errors">
                <ul class="list-disc ltr:ml-5 rtl:mr-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <p class="text-sm text-gray-600 my-4 max-w-3xl">{{ trans('sms-notifications::general.templates_page.description') }}</p>

        <div class="max-w-3xl rounded-lg border border-purple-200 bg-purple-50 p-3 text-xs text-gray-700 leading-6" data-testid="pattern-help">
            <strong class="block text-sm text-purple mb-1">{{ trans('sms-notifications::general.templates_page.pattern_title') }}</strong>
            {{ trans('sms-notifications::general.templates_page.pattern_help') }}
            @if ($settings->provider() !== 'ippanel')
                <span class="block mt-1 text-orange-700">{{ trans('sms-notifications::general.templates_page.pattern_inactive') }}</span>
            @endif
        </div>

        {{-- Stored texts may contain anything an admin typed: they are shown under v-pre, since this page is compiled by Vue. --}}
        <form method="POST" action="{{ route('sms-notifications.templates.update') }}" class="max-w-3xl my-6 space-y-5" data-testid="sms-templates" novalidate>
            @csrf

            @foreach (\Modules\SmsNotifications\Support\SmsSettings::EVENTS as $event)
                <section class="rounded-lg border border-light-gray p-4 space-y-3" data-testid="template-{{ $event }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-semibold">{{ trans('sms-notifications::general.templates_page.events.' . $event) }}</h2>
                            <p class="text-xs text-gray-500 mt-1">{{ trans('sms-notifications::general.templates_page.when.' . $event) }}</p>
                        </div>

                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="events[{{ $event }}]" value="0">
                            <input type="checkbox" name="events[{{ $event }}]" value="1" class="rounded" @checked(old('events.' . $event, $settings->eventEnabled($event)))>
                            <span>{{ trans('sms-notifications::general.templates_page.send') }}</span>
                        </label>
                    </div>

                    <div v-pre>
                        <label for="sms-template-{{ $event }}" class="sr-only">{{ trans('sms-notifications::general.templates_page.events.' . $event) }}</label>
                        <textarea id="sms-template-{{ $event }}" name="templates[{{ $event }}]" rows="3" maxlength="1000" required class="w-full rounded-lg border border-light-gray text-sm px-3 py-2 leading-7">{{ old('templates.' . $event, $settings->template($event)) }}</textarea>

                        <label class="mt-3 block" data-testid="pattern-{{ $event }}">
                            <span class="block text-xs font-medium text-gray-700 mb-1">{{ trans('sms-notifications::general.templates_page.pattern') }}</span>
                            <input type="text" name="patterns[{{ $event }}]" dir="ltr" maxlength="64" value="{{ old('patterns.' . $event, setting(\Modules\SmsNotifications\Support\SmsSettings::PREFIX . 'ippanel_patterns.' . $event)) }}" placeholder="t2cfmnyo0c" class="w-full max-w-xs rounded-lg border border-light-gray text-sm px-3 py-1.5 font-mono">
                        </label>

                        <p class="text-xs text-gray-500 mt-1">
                            {{ trans('sms-notifications::general.templates_page.placeholders') }}
                            @foreach (\Modules\SmsNotifications\Support\SmsSettings::PLACEHOLDERS[$event] as $placeholder)
                                <code class="mx-0.5 rounded bg-gray-100 px-1" dir="ltr" title="{{ trans('sms-notifications::general.templates_page.placeholder_names.' . $placeholder) }}">{{ '{' . $placeholder . '}' }}</code>
                            @endforeach
                        </p>
                    </div>
                </section>
            @endforeach

            <div class="flex items-center gap-4">
                <button type="submit" class="px-6 py-2 rounded-lg bg-green text-white text-sm font-medium hover:bg-green-700" data-testid="templates-save">{{ trans('sms-notifications::general.settings.save') }}</button>
                <a href="{{ route('sms-notifications.settings.edit') }}" class="text-sm text-purple">{{ trans('sms-notifications::general.templates_page.back') }}</a>
            </div>
        </form>
    </x-slot>
</x-layouts.admin>
