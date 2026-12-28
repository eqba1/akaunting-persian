<?php

namespace Modules\SmsNotifications\Listeners;

use App\Events\Banking\DocumentTransactionCreated as Event;
use App\Models\Document\Document;
use Modules\SmsNotifications\Services\Outbox;
use Throwable;

/**
 * Raised for every payment recorded against a document: manual payments and approved
 * card-to-card transfers. The message is committed with the payment; if the payment is rolled
 * back, so is the message, and the send job (after commit) never runs.
 */
class QueuePaymentReceivedSms
{
    public function handle(Event $event): void
    {
        if ($event->document->type !== Document::INVOICE_TYPE || $event->transaction->type !== 'income') {
            return;
        }

        // An approved payment declaration (cheque, transfer, card-to-card, cash) is announced by its own
        // "request approved" message instead.
        if (\App\Utilities\PaymentRequests::$approving || $event->transaction->created_from === 'bank-transfer::review') {
            return;
        }

        try {
            app(Outbox::class)->queuePaymentReceived($event->document, $event->transaction);
        } catch (Throwable $e) {
            // An SMS problem must never stop a payment from being recorded.
            report($e);
        }
    }
}
