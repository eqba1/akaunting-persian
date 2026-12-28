<x-layouts.admin>
    <x-slot name="title">{{ trans_choice('mcp.requests', 1) }} #{{ $item->id }}</x-slot>

    <x-slot name="buttons">
        <x-link href="{{ route('mcp-requests.index') }}" id="mcp-request-back">
            {{ trans('mcp.request_log') }}
        </x-link>
    </x-slot>

    <x-slot name="content">
        @php
            $rows = [
                trans('general.date') => company_date($item->created_at) . ' ' . $item->created_at->format('H:i:s'),
                trans('mcp.action') => $item->action ?: '-',
                trans('mcp.reason') => $item->reason_label ?: '-',
                trans_choice('api_keys.api_keys', 1) => $item->api_key_id ? $item->api_key->name . ' (' . $item->api_key->prefix . ')' : '-',
                trans_choice('general.users', 1) => $item->user_id ? $item->user->name : '-',
                trans('mcp.client') => trim(($item->client_name ?? '') . ' ' . ($item->client_version ?? '')) ?: '-',
                trans('mcp.session') => $item->session_id ?: '-',
                trans('mcp.http_status') => $item->http_status ?: '-',
                trans('mcp.duration') => $item->duration_ms !== null ? $item->duration_ms . ' ms' : '-',
                trans('mcp.subject') => $item->subject_type ? class_basename($item->subject_type) . ' #' . $item->subject_id : '-',
                trans('mcp.ip') => $item->ip ?: '-',
                trans('mcp.user_agent') => $item->user_agent ?: '-',
            ];
        @endphp

        <div class="my-5 flex items-center gap-3">
            @include('settings.mcp.partials.status', ['status' => $item->status])

            @if ($item->subject_type === \App\Models\Document\Document::class && $item->subject_id)
                <x-link href="{{ route('invoices.show', $item->subject_id) }}" override="class" class="text-sm text-purple hover:underline">
                    {{ trans_choice('general.invoices', 1) }} #{{ $item->subject_id }}
                </x-link>
            @elseif ($item->subject_type === \App\Models\Common\Contact::class && $item->subject_id)
                <x-link href="{{ route('customers.show', $item->subject_id) }}" override="class" class="text-sm text-purple hover:underline">
                    {{ trans_choice('general.customers', 1) }} #{{ $item->subject_id }}
                </x-link>
            @endif
        </div>

        <div class="grid sm:grid-cols-2 gap-x-8 gap-y-3 text-sm">
            @foreach ($rows as $label => $value)
                <div class="flex justify-between gap-4 border-b border-gray-200 pb-2">
                    <span class="text-gray-700">{{ $label }}</span>
                    <span class="font-medium break-all" dir="auto">{{ $value }}</span>
                </div>
            @endforeach
        </div>

        @foreach (['message' => 'mcp.message', 'arguments' => 'mcp.arguments', 'response' => 'mcp.response'] as $column => $label)
            @if (! empty($item->{$column}))
                <div class="mt-8">
                    <div class="text-sm font-medium mb-2">{{ trans($label) }}</div>
                    <pre dir="ltr" class="text-xs font-mono bg-gray-50 border border-gray-200 rounded-lg p-4 overflow-x-auto whitespace-pre-wrap break-all text-left">{{ $column === 'message' ? $item->message : $item->pretty($column) }}</pre>
                </div>
            @endif
        @endforeach
    </x-slot>

    <x-script folder="settings" file="settings" />
</x-layouts.admin>
