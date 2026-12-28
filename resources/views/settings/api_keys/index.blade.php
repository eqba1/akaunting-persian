<x-layouts.admin>
    <x-slot name="title">
        {{ trans_choice('api_keys.api_keys', 2) }}
    </x-slot>

    <x-slot name="buttons">

        @can('create-settings-api-keys')
            <x-link href="{{ route('api-keys.create') }}" kind="primary" id="index-more-actions-new-api-key">
                {{ trans('general.title.new', ['type' => trans_choice('api_keys.api_keys', 1)]) }}
            </x-link>
        @endcan
    </x-slot>

    <x-slot name="content">
        <div class="mb-6">
        <x-link href="{{ route('api-keys.documentation') }}" id="api-documentation-link">
            {{ trans('api_keys.documentation') }}
        </x-link>
        </div>
        {{--
            A freshly minted secret is flashed by the controller and shown here
            once. It is stored only as a hash, so this is the single moment it
            can ever be read.
        --}}
        @if (session()->has(\App\Http\Controllers\Settings\ApiKeys::NEW_SECRET_KEY))
            <div class="bg-green-100 border border-green-500 rounded-lg p-4 mb-6">
                <div class="font-medium text-green-800 mb-1">
                    {{ trans('api_keys.secret.title') }}
                </div>

                <div class="text-sm text-green-700 mb-3">
                    {{ trans('api_keys.secret.warning') }}
                </div>

                <code class="block bg-white border border-green-300 rounded p-3 text-sm break-all select-all" dir="ltr">
                    {{ session()->get(\App\Http\Controllers\Settings\ApiKeys::NEW_SECRET_KEY) }}
                </code>

                <div class="text-sm text-green-700 mt-3">
                    {{ trans('api_keys.usage.description') }}
                    <code class="mx-1" dir="ltr">X-API-Key</code>
                    <code class="mx-1" dir="ltr">Authorization: Bearer</code>
                </div>
            </div>
        @endif

        @if ($api_keys->count() || request()->get('search', false))
            <x-index.container>
                <x-table>
                    <x-table.thead>
                        <x-table.tr>
                            <x-table.th class="w-3/12">
                                <x-sortablelink column="name" title="{{ trans('api_keys.name') }}" />
                            </x-table.th>

                            <x-table.th class="w-3/12" kind="right">
                                {{ trans('api_keys.user') }}
                            </x-table.th>

                            <x-table.th class="w-2/12" hidden-mobile>
                                <x-sortablelink column="prefix" title="{{ trans('api_keys.prefix') }}" />
                            </x-table.th>

                            <x-table.th class="w-2/12" hidden-mobile>
                                <x-sortablelink column="last_used_at" title="{{ trans('api_keys.last_used') }}" />
                            </x-table.th>

                            <x-table.th class="w-2/12" kind="right">
                                <x-sortablelink column="expires_at" title="{{ trans('api_keys.expires_at') }}" />
                            </x-table.th>
                        </x-table.tr>
                    </x-table.thead>

                    <x-table.tbody>
                        @foreach($api_keys as $item)
                            <x-table.tr href="{{ route('api-keys.edit', $item->id) }}">
                                <x-table.td class="w-3/12">
                                    <x-slot name="first" class="flex" override="class">
                                        {{ $item->name }}

                                        @if (! $item->enabled)
                                            <x-index.disable text="{{ trans_choice('api_keys.api_keys', 1) }}" />
                                        @elseif ($item->isExpired())
                                            <x-index.disable text="{{ trans('api_keys.expired') }}" />
                                        @endif
                                    </x-slot>
                                </x-table.td>

                                <x-table.td class="w-3/12" kind="right">
                                    {{ $item->user?->name }}
                                </x-table.td>

                                <x-table.td class="w-2/12" hidden-mobile>
                                    <x-slot name="first">
                                        <code dir="ltr">{{ $item->prefix }}…</code>
                                    </x-slot>
                                    <x-slot name="second">
                                        {{ trans('api_keys.mcp_scope') }}: {{ trans('api_keys.mcp_scopes.' . ($item->mcp_scope ?: 'none')) }}
                                    </x-slot>
                                </x-table.td>

                                <x-table.td class="w-2/12" hidden-mobile>
                                    @if ($item->last_used_at)
                                        <x-date :date="$item->last_used_at" />
                                    @else
                                        {{ trans('api_keys.never_used') }}
                                    @endif
                                </x-table.td>

                                <x-table.td class="w-2/12" kind="right">
                                    @if ($item->expires_at)
                                        <x-date :date="$item->expires_at" />
                                    @else
                                        {{ trans('api_keys.never_expires') }}
                                    @endif
                                </x-table.td>

                                <x-table.td kind="action">
                                    <x-table.actions :model="$item" />
                                </x-table.td>
                            </x-table.tr>
                        @endforeach
                    </x-table.tbody>
                </x-table>

                <x-pagination :items="$api_keys" />
            </x-index.container>
        @else
            {{--
                `page` feeds the create route, so it must use the hyphen form.
                Title and description are passed explicitly rather than adding
                api-key strings to the shared general.php.
            --}}
            <x-empty-page
                group="settings"
                page="api-keys"
                title="{{ trans_choice('api_keys.api_keys', 2) }}"
                description="{{ trans('api_keys.description') }}"
                permission-create="create-settings-api-keys"
                hide-button-import
                hide-docs-description
            />
        @endif
    </x-slot>

    <x-script folder="settings" file="api-keys" />
</x-layouts.admin>
