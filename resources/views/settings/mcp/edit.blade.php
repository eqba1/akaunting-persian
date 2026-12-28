<x-layouts.admin>
    <x-slot name="title">{{ trans('mcp.title') }}</x-slot>

    <x-slot name="buttons">
        @can('read-settings-mcp-requests')
            <x-link href="{{ route('mcp-requests.index') }}" id="mcp-view-log">
                {{ trans('mcp.view_log') }}
            </x-link>
        @endcan
    </x-slot>

    <x-slot name="content">
        <x-form.container>
            <x-form id="setting" method="PATCH" route="settings.mcp.update">
                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('general.general') }}" description="{{ trans('mcp.form_description.general') }}" />
                    </x-slot>

                    <x-slot name="body">
                        <x-form.group.toggle name="enabled" label="{{ trans('mcp.enabled') }}" :value="setting('mcp.enabled', false)" not-required form-group-class="sm:col-span-6" />

                        <div class="sm:col-span-6 grid grid-cols-2 sm:grid-cols-4 gap-4">
                            @foreach (['success', 'rejected', 'error'] as $status)
                                <a href="{{ route('mcp-requests.index', ['search' => 'status:' . $status]) }}" class="block rounded-lg border border-gray-200 p-4 hover:bg-lilac-100">
                                    <div class="text-xs text-gray-700">{{ trans('mcp.last_24_hours') }}</div>
                                    <div class="text-2xl font-bold mt-1">{{ (int) ($stats[$status] ?? 0) }}</div>
                                    <div class="mt-1">@include('settings.mcp.partials.status', ['status' => $status])</div>
                                </a>
                            @endforeach

                            <div class="rounded-lg border border-gray-200 p-4">
                                <div class="text-xs text-gray-700">{{ trans('mcp.keys_with_access') }}</div>
                                <div class="text-2xl font-bold mt-1">{{ $keys_with_access }}</div>
                                <div class="text-xs text-gray-700 mt-1">
                                    {{ trans('mcp.last_request') }}:
                                    @if ($last_request)
                                        <x-date :date="$last_request->created_at" function="diffForHumans" />
                                    @else
                                        {{ trans('mcp.never') }}
                                    @endif
                                </div>
                            </div>
                        </div>
                    </x-slot>
                </x-form.section>

                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('mcp.groups_title') }}" description="{{ trans('mcp.form_description.groups') }}" />
                    </x-slot>

                    <x-slot name="body">
                        @foreach ($groups as $group => $info)
                            <div class="sm:col-span-6 flex items-start justify-between gap-4">
                                <div>
                                    <div class="text-sm font-medium">{{ trans('mcp.groups.' . $group) }}</div>
                                    <div class="text-xs text-gray-700 mt-1" dir="ltr">{{ implode(' · ', $info['tools']) }}</div>
                                </div>

                                <x-form.group.toggle name="group_{{ $group }}" label="" :value="$info['enabled']" not-required />
                            </div>
                        @endforeach
                    </x-slot>
                </x-form.section>

                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('mcp.endpoint') }}" description="{{ trans('mcp.form_description.connect') }}" />
                    </x-slot>

                    <x-slot name="body">
                        @php $placeholder = trans('mcp.connect.key_placeholder'); @endphp

                        @include('settings.mcp.partials.snippet', ['title' => trans('mcp.endpoint'), 'code' => $endpoint])

                        @include('settings.mcp.partials.snippet', [
                            'title' => trans('mcp.connect.claude_code'),
                            'code' => 'claude mcp add --transport http akaunting ' . $endpoint . ' --header "Authorization: Bearer ' . $placeholder . '"',
                        ])

                        @include('settings.mcp.partials.snippet', [
                            'title' => trans('mcp.connect.json'),
                            'code' => json_encode(['mcpServers' => ['akaunting' => ['type' => 'http', 'url' => $endpoint, 'headers' => ['Authorization' => 'Bearer ' . $placeholder]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                        ])

                        @include('settings.mcp.partials.snippet', [
                            'title' => trans('mcp.connect.claude_desktop'),
                            'code' => json_encode(['mcpServers' => ['akaunting' => ['command' => 'npx', 'args' => ['-y', 'mcp-remote', $endpoint, '--header', 'Authorization:${AKAUNTING_AUTH}'], 'env' => ['AKAUNTING_AUTH' => 'Bearer ' . $placeholder]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                        ])

                        <div class="sm:col-span-6 text-xs text-gray-700">
                            {{ trans('mcp.connect.oauth_note') }}
                        </div>

                        @can('read-settings-api-keys')
                            <div class="sm:col-span-6">
                                <x-link href="{{ route('api-keys.index') }}" id="mcp-manage-keys">
                                    {{ trans('mcp.manage_keys') }}
                                </x-link>
                            </div>
                        @endcan
                    </x-slot>
                </x-form.section>

                @can('update-settings-mcp')
                    <x-form.section>
                        <x-slot name="foot">
                            <x-form.buttons :cancel="url()->previous()" />
                        </x-slot>
                    </x-form.section>
                @endcan

                <x-form.input.hidden name="_prefix" value="mcp" />
            </x-form>
        </x-form.container>
    </x-slot>

    <x-script folder="settings" file="settings" />
</x-layouts.admin>
