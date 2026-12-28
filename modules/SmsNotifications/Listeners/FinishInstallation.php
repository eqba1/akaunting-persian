<?php

namespace Modules\SmsNotifications\Listeners;

use App\Events\Module\Installed as Event;
use App\Traits\Permissions;
use Modules\SmsNotifications\Support\SmsSettings;

class FinishInstallation
{
    use Permissions;

    public $alias = 'sms-notifications';

    public function handle(Event $event): void
    {
        if ($event->alias != $this->alias) {
            return;
        }

        $this->attachPermissionsToAdminRoles([
            $this->alias . '-settings' => 'r,u',
            $this->alias . '-messages' => 'r,u',
        ]);

        // Installed switched off; nothing is sent until a key is saved and SMS is enabled.
        $defaults = [
            'sms-notifications.enabled' => '0',
            'sms-notifications.mode' => SmsSettings::mockAvailable() ? SmsSettings::MODE_MOCK : SmsSettings::MODE_LIVE,
            'sms-notifications.events.invoice_sent' => '1',
            'sms-notifications.events.payment_received' => '1',
        ];

        foreach ($defaults as $key => $value) {
            if (setting($key) === null) {
                setting()->set($key, $value);
            }
        }

        setting()->save();
    }
}
