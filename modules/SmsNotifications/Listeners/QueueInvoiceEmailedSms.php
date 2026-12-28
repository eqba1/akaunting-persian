<?php

namespace Modules\SmsNotifications\Listeners;

use App\Events\Document\DocumentSent as Event;
use Modules\SmsNotifications\Services\Outbox;
use Throwable;

/**
 * Emailing an invoice also marks it sent. The outbox keeps one "invoice sent" SMS per invoice,
 * so marking and emailing (or emailing twice) never text the customer twice.
 */
class QueueInvoiceEmailedSms
{
    public function handle(Event $event): void
    {
        try {
            app(Outbox::class)->queueInvoiceSent($event->document);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
