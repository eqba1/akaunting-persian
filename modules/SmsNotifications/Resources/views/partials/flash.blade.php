{{--
    Admin pages of this module are server-rendered without a Vue bundle, so the layout's
    JavaScript notifier never runs. Messages are shown here, read before the layout head
    clears them from the session.
--}}
@php
    $flashMessages = session('flash_notification');
@endphp

@if ($flashMessages && count($flashMessages))
    <div class="my-4 space-y-2" data-testid="flash-messages">
        @foreach ($flashMessages as $flashMessage)
            @php
                $flashLevel = $flashMessage['level'] ?? 'info';
                $flashAlert = in_array($flashLevel, ['danger', 'error', 'warning'], true);
                $flashClass = match ($flashLevel) {
                    'success' => 'bg-green-100 text-green-800',
                    'danger', 'error' => 'bg-red-100 text-red-800',
                    'warning' => 'bg-orange-100 text-orange-800',
                    default => 'bg-blue-100 text-blue-800',
                };
            @endphp
            <div role="{{ $flashAlert ? 'alert' : 'status' }}" class="rounded-lg px-3 py-2 text-sm {{ $flashClass }}">{{ $flashMessage['message'] ?? '' }}</div>
        @endforeach
    </div>
@endif
