<?php

namespace Modules\SmsNotifications\Listeners;

use App\Events\Document\PaymentRequestUpdated as Event;
use Modules\SmsNotifications\Services\Outbox;
use Throwable;

/**
 * A customer's payment declaration (cheque, bank transfer, card-to-card or expected cash) was
 * submitted, approved or rejected: text the customer.
 */
class QueuePaymentRequestSms
{
    public function handle(Event $event): void
    {
        try {
            app(Outbox::class)->queuePaymentRequest(
                $event->document,
                $event->stage,
                $event->methodLabel(),
                $event->amount,
                $event->currency_code,
                $event->key,
                $event->reason,
            );
        } catch (Throwable $e) {
            // An SMS problem must never undo the review.
            report($e);
        }
    }
}
