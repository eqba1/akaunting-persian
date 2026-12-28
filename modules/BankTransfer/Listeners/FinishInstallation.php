<?php

namespace Modules\BankTransfer\Listeners;

use App\Events\Module\Installed as Event;
use App\Traits\Permissions;

class FinishInstallation
{
    use Permissions;

    public $alias = 'bank-transfer';

    public function handle(Event $event): void
    {
        if ($event->alias != $this->alias) {
            return;
        }

        $this->attachPermissionsToAdminRoles([
            $this->alias . '-settings' => 'r,u',
            $this->alias . '-accounts' => 'c,r,u,d',
            $this->alias . '-submissions' => 'r,u',
        ]);

        foreach (['bank-transfer.enabled' => '0', 'bank-transfer.receipt_required' => '0', 'bank-transfer.order' => '2'] as $key => $value) {
            if (setting($key) === null) {
                setting()->set($key, $value);
            }
        }

        setting()->save();
    }
}
