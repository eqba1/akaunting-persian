<?php

namespace Modules\InvoiceNumbers\Listeners;

use App\Events\Module\Installed as Event;
use App\Traits\Permissions;

class FinishInstallation
{
    use Permissions;

    public $alias = 'invoice-numbers';

    public function handle(Event $event): void
    {
        if ($event->alias != $this->alias) {
            return;
        }

        $this->attachPermissionsToAdminRoles([
            $this->alias . '-settings' => 'r,u',
        ]);

        // Random invoice numbers are on for every company that has the module.
        foreach (['invoice-numbers.random' => '1', 'invoice-numbers.digits' => '8'] as $key => $value) {
            if (setting($key) === null) {
                setting()->set($key, $value);
            }
        }

        setting()->save();
    }
}
