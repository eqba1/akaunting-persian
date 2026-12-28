<?php

namespace Modules\SmsNotifications\Console;

use App\Models\Common\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\SmsNotifications\Models\Message;
use Modules\SmsNotifications\Services\Outbox;

/**
 * Asks the provider about messages whose outcome is not final: delivery reports for sent messages,
 * and sends whose response was lost. Safe to run repeatedly (e.g. from the scheduler). Prints ids and
 * states only, never numbers, texts or keys.
 */
class Reconcile extends Command
{
    protected $signature = 'sms-notifications:reconcile {--company= : Only this company id}';

    protected $description = 'Refresh the state of open SMS messages from the provider';

    /** Per company per run, oldest first. */
    protected const BATCH = 500;

    public function handle(): int
    {
        $companies = DB::table('modules')
            ->where('alias', 'sms-notifications')
            ->where('enabled', 1)
            ->when($this->option('company'), fn ($q, $id) => $q->where('company_id', (int) $id))
            ->pluck('company_id');

        $outbox = app(Outbox::class);

        foreach ($companies as $company_id) {
            $company = Company::find($company_id);

            if (! $company) {
                continue;
            }

            $company->makeCurrent();

            foreach (Message::whereIn('status', Message::OPEN)->orderBy('id')->limit(self::BATCH)->get() as $message) {
                $before = $message->status;
                $after = $outbox->refresh($message);

                $this->line(sprintf('company=%d message=%d %s -> %s', $company_id, $message->id, $before, $after->status));
            }
        }

        return self::SUCCESS;
    }
}
