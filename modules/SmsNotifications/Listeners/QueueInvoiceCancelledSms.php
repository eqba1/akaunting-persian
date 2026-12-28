<?php

namespace Modules\SmsNotifications\Listeners;

use App\Events\Document\DocumentCancelled as Event;
use App\Models\Document\Document;
use Modules\SmsNotifications\Services\Outbox;
use Throwable;

/**
 * An invoice the customer received was cancelled (by the customer from the invoice link or by the
 * seller). A draft the customer never saw is cancelled silently.
 */
class QueueInvoiceCancelledSms
{
    public function handle(Event $event): void
    {
        $invoice = $event->document;

        if (! $invoice instanceof Document || $invoice->type !== Document::INVOICE_TYPE) {
            return;
        }

        try {
            $invoice = $invoice->fresh() ?? $invoice;

            // sent_at is the invoice's first "sent" history entry.
            if (empty($invoice->sent_at)) {
                return;
            }

            app(Outbox::class)->queueInvoiceCancelled($invoice);
        } catch (Throwable $e) {
            // An SMS problem must never stop an invoice from being cancelled.
            report($e);
        }
    }
}
