<?php

namespace Modules\SmsNotifications\Console;

use App\Models\Common\Company;
use Illuminate\Console\Command;
use Modules\SmsNotifications\Services\DueCalendar;
use Modules\SmsNotifications\Services\Outbox;
use Throwable;

final class ManagerDue extends Command
{
    protected $signature = 'sms-notifications:manager-due {--company=} {--dry-run}';
    protected $description = 'Remind the configured manager of unpaid bills and issued cheques due tomorrow in Tehran';

    public function handle(DueCalendar $calendar, Outbox $outbox): int
    {
        $companyId = $this->option('company');
        if ($companyId !== null && (! ctype_digit($companyId) || (int) $companyId < 1)) {
            return self::INVALID;
        }
        $companies = Company::enabled()->when($companyId, fn ($q) => $q->whereKey($companyId));
        $previous = config('laravel-model-caching.enabled');
        config(['laravel-model-caching.enabled' => false]);
        $failures = 0;

        try {
            foreach ($companies->cursor() as $company) {
                try {
                    $company->makeCurrent(true);
                    $phone = $calendar->recipient();
                    $dry = $this->option('dry-run');
                    if (! $dry && ! $phone) {
                        continue;
                    }

                    $entries = $calendar->tomorrow();
                    $this->line(sprintf('company=%d due=%d ready=%d', $company->id, $entries->count(), (int) (bool) $phone));
                    if ($dry) {
                        continue;
                    }
                    foreach ($entries as $entry) {
                        try {
                            $outbox->queueManagerDue($entry['key'], $phone);
                        } catch (Throwable $e) {
                            ++$failures;
                            $this->error('Failed to queue reminder for company ' . $company->id . ' (' . get_class($e) . ')');
                        }
                    }
                } catch (Throwable $e) {
                    ++$failures;
                    $this->error('Could not check company ' . $company->id . ' (' . get_class($e) . ')');
                } finally {
                    Company::forgetCurrent();
                }
            }
        } finally {
            config(['laravel-model-caching.enabled' => $previous]);
        }

        return $failures ? self::FAILURE : self::SUCCESS;
    }
}
