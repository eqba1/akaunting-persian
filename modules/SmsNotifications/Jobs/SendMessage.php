<?php

namespace Modules\SmsNotifications\Jobs;

use App\Models\Common\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\SmsNotifications\Models\Message;
use Modules\SmsNotifications\Services\Outbox;

/**
 * Sends one outbox message. Carries only ids: never the key, the number or the text.
 * One try: an uncertain send is resolved by asking the provider (Outbox::refresh), not by repeating it.
 */
class SendMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $company_id, public int $message_id)
    {
        // Only once the notification's own database transaction has committed.
        $this->afterCommit = true;
    }

    public function handle(Outbox $outbox): void
    {
        $company = Company::find($this->company_id);

        if (! $company) {
            return;
        }

        $company->makeCurrent();

        $message = Message::find($this->message_id);

        if ($message) {
            $outbox->send($message);
        }
    }
}
