<?php

namespace Modules\SmsNotifications\Listeners;

use App\Events\Document\DocumentMarkedSent as Event;
use Modules\SmsNotifications\Services\Outbox;
use Throwable;

class QueueInvoiceMarkedSentSms
{
    public function handle(Event $event): void
    {
        try {
            app(Outbox::class)->queueInvoiceSent($event->document);
        } catch (Throwable $e) {
            // An SMS problem must never stop an invoice from being sent.
            report($e);
        }
    }
}
