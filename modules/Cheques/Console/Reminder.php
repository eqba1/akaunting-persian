<?php

namespace Modules\Cheques\Console;

use App\Models\Common\Company;
use Illuminate\Console\Command;
use Modules\Cheques\Notifications\ChequesDue;
use Modules\Cheques\Support\Due;

/**
 * M-07: daily reminder of cheques reaching their due date.
 */
class Reminder extends Command
{
    protected $signature = 'reminder:cheque';

    protected $description = 'Send reminders for cheques reaching their due date';

    public function handle()
    {
        config(['laravel-model-caching.enabled' => false]);

        foreach (Company::enabled()->cursor() as $company) {
            $company->makeCurrent();

            if (! module_is_enabled('cheques')) {
                continue;
            }

            $days = (int) setting('cheques.reminder_days', 3);
            $cheques = Due::upcoming($days)->get();

            if ($cheques->isEmpty()) {
                continue;
            }

            foreach ($company->users as $user) {
                if (! $user->can('read-cheques-cheques')) {
                    continue;
                }

                $user->notify(new ChequesDue($cheques, $days));
            }

            $this->info($company->name . ': ' . $cheques->count() . ' cheque(s) due within ' . $days . ' day(s).');
        }

        Company::forgetCurrent();
    }
}
