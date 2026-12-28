{{-- Badge for a request log status. $status: success | rejected | error --}}
@php
    $classes = [
        'success' => 'bg-green-100 text-green-700',
        'rejected' => 'bg-orange-100 text-orange-700',
        'error' => 'bg-red-100 text-red-700',
    ][$status] ?? 'bg-gray-100 text-gray-700';
@endphp
<span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium {{ $classes }}">{{ trans('mcp.statuses.' . $status) }}</span>
