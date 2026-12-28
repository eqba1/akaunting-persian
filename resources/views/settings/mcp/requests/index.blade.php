<x-layouts.admin>
    <x-slot name="title">{{ trans('mcp.request_log') }}</x-slot>

    <x-slot name="favorite"
        title="{{ trans('mcp.request_log') }}"
        icon="hub"
        route="mcp-requests.index"
    ></x-slot>

    <x-slot name="buttons">
        @can('read-settings-mcp')
            <x-link href="{{ route('settings.mcp.edit') }}" id="mcp-requests-settings">
                {{ trans_choice('general.settings', 2) }}
            </x-link>
        @endcan
    </x-slot>

    <x-slot name="content">
        <div class="flex flex-wrap items-center gap-2 my-5" id="mcp-requests-filters">
            <x-link href="{{ route('mcp-requests.index') }}" override="class" class="px-3 py-1 rounded-full text-sm border border-gray-200 hover:bg-lilac-100 {{ request('search') ? '' : 'bg-lilac-100' }}">
                {{ trans('mcp.all') }} ({{ (int) $counts->sum() }})
            </x-link>

            @foreach (['success', 'rejected', 'error'] as $status)
                <x-link href="{{ route('mcp-requests.index', ['search' => 'status:' . $status]) }}" override="class" class="px-3 py-1 rounded-full text-sm border border-gray-200 hover:bg-lilac-100 {{ request('search') === 'status:' . $status ? 'bg-lilac-100' : '' }}">
                    {{ trans('mcp.statuses.' . $status) }} ({{ (int) ($counts[$status] ?? 0) }})
                </x-link>
            @endforeach
        </div>

        @if ($requests->count() || request()->get('search', false))
            <x-index.container>
                <x-index.search search-string="App\Models\Common\McpRequest" />

                <x-table>
                    <x-table.thead>
                        <x-table.tr>
                            <x-table.th class="w-3/12">
                                <x-slot name="first">
                                    <x-sortablelink column="created_at" title="{{ trans('general.date') }}" />
                                </x-slot>
                                <x-slot name="second">
                                    {{ trans('mcp.client') }}
                                </x-slot>
                            </x-table.th>

                            <x-table.th class="w-3/12">
                                <x-slot name="first">
                                    <x-sortablelink column="tool" title="{{ trans('mcp.action') }}" />
                                </x-slot>
                                <x-slot name="second">
                                    {{ trans_choice('api_keys.api_keys', 1) }}
                                </x-slot>
                            </x-table.th>

                            <x-table.th class="w-4/12" hidden-mobile>
                                <x-slot name="first">
                                    <x-sortablelink column="status" title="{{ trans_choice('general.statuses', 1) }}" />
                                </x-slot>
                                <x-slot name="second">
                                    {{ trans('mcp.message') }}
                                </x-slot>
                            </x-table.th>

                            <x-table.th class="w-2/12" kind="right">
                                <x-sortablelink column="duration_ms" title="{{ trans('mcp.duration') }}" />
                            </x-table.th>
                        </x-table.tr>
                    </x-table.thead>

                    <x-table.tbody>
                        @foreach ($requests as $item)
                            <x-table.tr href="{{ route('mcp-requests.show', $item->id) }}">
                                <x-table.td class="w-3/12">
                                    <x-slot name="first">
                                        <x-date :date="$item->created_at" format="{{ company_date_format() }} H:i:s" />
                                    </x-slot>
                                    <x-slot name="second">
                                        {{ $item->client_name ?: ($item->ip ?: '-') }}
                                    </x-slot>
                                </x-table.td>

                                <x-table.td class="w-3/12">
                                    <x-slot name="first" class="font-bold truncate" override="class">
                                        <span dir="ltr">{{ $item->action ?: '-' }}</span>
                                    </x-slot>
                                    <x-slot name="second">
                                        {{ $item->api_key_id ? $item->api_key->name : '-' }}
                                    </x-slot>
                                </x-table.td>

                                <x-table.td class="w-4/12" hidden-mobile>
                                    <x-slot name="first">
                                        @include('settings.mcp.partials.status', ['status' => $item->status])
                                    </x-slot>
                                    <x-slot name="second" class="truncate">
                                        {{ $item->reason_label ?: \Illuminate\Support\Str::limit((string) $item->message, 80) }}
                                    </x-slot>
                                </x-table.td>

                                <x-table.td class="w-2/12" kind="right">
                                    <span dir="ltr">{{ $item->duration_ms !== null ? $item->duration_ms . ' ms' : '-' }}</span>
                                </x-table.td>
                            </x-table.tr>
                        @endforeach
                    </x-table.tbody>
                </x-table>

                <x-pagination :items="$requests" />
            </x-index.container>
        @else
            <div class="rounded-lg border border-gray-200 p-4 my-5 text-sm text-gray-700">{{ trans('mcp.no_requests') }}</div>
        @endif

        <div class="text-xs text-gray-700 my-4">{{ trans('mcp.retention', ['days' => (int) config('mcp.log_retention_days', 90)]) }}</div>
    </x-slot>

    <x-script folder="settings" file="settings" />
</x-layouts.admin>
