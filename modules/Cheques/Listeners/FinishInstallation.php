<?php

namespace Modules\Cheques\Listeners;

use App\Events\Module\Installed as Event;
use App\Traits\Permissions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Modules\Cheques\Support\Categories;
use Modules\Cheques\Support\IntermediateAccounts;
use Modules\Cheques\Support\PaymentMethods;

class FinishInstallation
{
    use Permissions;

    public $alias = 'cheques';

    public function handle(Event $event)
    {
        if ($event->alias != $this->alias) {
            return;
        }

        // The core listener migrates too and their order is not guaranteed. Only migrate
        // when the tables are missing: re-running it on an existing install fails with
        // "table already exists" and would stop the permissions below from being created.
        if (! Schema::hasTable('cheques')) {
            Artisan::call('module:migrate', ['alias' => $this->alias, '--force' => true]);
        }

        $this->updatePermissions();

        IntermediateAccounts::ensureDefaults();
        Categories::salesDiscount();
        Categories::purchaseDiscount();
        PaymentMethods::ensureCheque();

        if (setting('cheques.reminder_days') === null) {
            setting()->set('cheques.reminder_days', 3);
            setting()->save();
        }
    }

    /**
     * U-01: separate permissions per area.
     */
    protected function updatePermissions()
    {
        // c=create, r=read, u=update, d=delete
        $this->attachPermissionsToAdminRoles([
            $this->alias . '-process' => 'r',
            $this->alias . '-vouchers' => 'c,r,d',
            $this->alias . '-cheques' => 'r,u',
            $this->alias . '-cheque-books' => 'c,r,u,d',
            $this->alias . '-bank-details' => 'r,u',
            $this->alias . '-overview' => 'r',
        ]);
    }
}
