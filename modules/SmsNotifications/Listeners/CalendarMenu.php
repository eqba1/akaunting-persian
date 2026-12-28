<?php

namespace Modules\SmsNotifications\Listeners;

use App\Events\Menu\AdminCreated;
use App\Traits\Permissions;

class CalendarMenu
{
    use Permissions;

    public function handle(AdminCreated $event): void
    {
        // Listeners are registered even when the company has switched the module off.
        if (! module_is_enabled('sms-notifications')) {
            return;
        }

        $label = 'تقویم سررسیدها';

        if ($this->canAccessMenuItem($label, ['read-purchases-bills', 'read-cheques-cheques', 'read-sales-invoices'])) {
            $event->menu->route('sms-notifications.calendar', $label, [], 57, ['icon' => 'event']);
        }
    }
}
