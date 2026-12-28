{{-- Plain server-rendered page (no Vue bundle): show flash messages here before the layout head clears them. --}}
@php $flashMessages = session('flash_notification'); @endphp
@if ($flashMessages && count($flashMessages))
    <div class="my-4 space-y-2" data-testid="flash-messages">
        @foreach ($flashMessages as $flashMessage)
            @php
                $level = $flashMessage['level'] ?? 'info';
                $classes = match ($level) {
                    'success' => 'bg-green-100 text-green-800',
                    'danger', 'error' => 'bg-red-100 text-red-800',
                    'warning' => 'bg-orange-100 text-orange-800',
                    default => 'bg-blue-100 text-blue-800',
                };
            @endphp
            <div role="{{ in_array($level, ['danger', 'error', 'warning'], true) ? 'alert' : 'status' }}" class="rounded-lg px-3 py-2 text-sm {{ $classes }}">{{ $flashMessage['message'] ?? '' }}</div>
        @endforeach
    </div>
@endif
