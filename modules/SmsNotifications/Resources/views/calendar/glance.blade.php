{{-- Sidebar card: tomorrow's payables. --}}
@canany(['read-purchases-bills', 'read-cheques-cheques'])
    @php $soon = app(\Modules\SmsNotifications\Services\DueCalendar::class)->tomorrowFor(user()); @endphp
    <div class="as-hint" data-testid="due-glance" data-count="{{ $soon->count() }}">
        <h3>{{ \App\Utilities\Ashkra::icon('calendar-clock') }} سررسید فردا</h3>
        <p>
            @if ($soon->isEmpty())
                فردا بدهی بازی ندارید.
            @else
                {{ \App\Utilities\Jalali::toPersianDigits((string) $soon->count()) }} بدهی به مبلغ {{ \Modules\SmsNotifications\Services\DueCalendar::total($soon) }}
            @endif
        </p>
        <a class="as-act as-white" href="{{ route('sms-notifications.calendar') }}">{{ \App\Utilities\Ashkra::icon('arrow-left') }} مشاهدهٔ تقویم</a>
    </div>
    @if ($soon->isNotEmpty())
        <script>
            // The same count, next to the calendar menu item.
            document.querySelector('.js-main-menu a[href="{{ route('sms-notifications.calendar') }}"]')
                ?.insertAdjacentHTML('beforeend', '<em class="as-count">{{ \App\Utilities\Jalali::toPersianDigits((string) $soon->count()) }}</em>');
        </script>
    @endif
@endcanany
