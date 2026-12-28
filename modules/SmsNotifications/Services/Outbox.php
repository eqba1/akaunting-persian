<?php

namespace Modules\SmsNotifications\Services;

use App\Models\Banking\Transaction;
use App\Models\Document\Document;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Modules\SmsNotifications\Contracts\SendsPatterns;
use Modules\SmsNotifications\Drivers\ProviderRegistry;
use Modules\SmsNotifications\Jobs\SendMessage;
use Modules\SmsNotifications\Models\Message;
use Modules\SmsNotifications\Support\IranianMobile;
use Modules\SmsNotifications\Support\SendResult;
use Modules\SmsNotifications\Support\SmsSettings;
use Modules\SmsNotifications\Support\StatusResult;

/**
 * Every SMS goes through here: queue once per business event, send under a row lock, and learn the
 * outcome from the provider instead of sending again blindly.
 *
 *  pending ─send─▶ sending ─▶ sent ─refresh─▶ delivered | undelivered
 *                         ├─▶ refused      (the provider answered with an error; retry is manual)
 *                         └─▶ unknown ─refresh─▶ sent (found by localid) | pending (not found: resend, same localid)
 *                                              └─▶ needs_review (beyond the provider's localid lookback)
 */
class Outbox
{
    /** Resends of an unknown message that the provider says it never received. */
    public const MAX_ATTEMPTS = 3;

    /** A message stuck in "sending" longer than this is treated like an unknown send. */
    public const SENDING_STALE_MINUTES = 5;

    /** Before asking about an unknown send, give the provider this long to register it. */
    public const LOOKUP_DELAY_SECONDS = 60;

    public function __construct(protected ProviderRegistry $providers)
    {
    }

    public function queueManagerDue(string $key, string $phone): void
    {
        // company_id + dedupe_key is UNIQUE. firstOrCreate also covers concurrent scheduler runs.
        $message = Message::firstOrCreate(['company_id' => company_id(), 'dedupe_key' => $key], [
            'event' => Message::EVENT_MANAGER_DUE,
            'provider' => SmsSettings::current()->provider(),
            'receptor' => $phone,
            'message' => '',
            'status' => Message::PENDING,
        ]);

        // A dispatcher crash can leave a pending row. The row lock in send() claims it exactly once.
        if ($message->status === Message::PENDING) {
            SendMessage::dispatch((int) $message->company_id, (int) $message->id);
        }
    }

    public function queueInvoiceSent(Document $invoice): ?Message
    {
        // "Your invoice is ready, pay here" makes no sense for an invoice that is already settled or void
        // (emailing a paid invoice again, for example).
        if (in_array($invoice->status, ['paid', 'cancelled'], true)) {
            return null;
        }

        return $this->queue(Message::EVENT_INVOICE_SENT, 'invoice_sent:' . $invoice->id, $invoice, null);
    }

    public function queuePaymentReceived(Document $invoice, Transaction $transaction): ?Message
    {
        return $this->queue(Message::EVENT_PAYMENT_RECEIVED, 'payment_received:' . $transaction->id, $invoice, $transaction);
    }

    /**
     * A customer's payment declaration (cheque, bank transfer, card-to-card, expected cash) was
     * submitted, approved or rejected.
     *
     * @param  string  $stage  submitted | approved | rejected
     * @param  string  $key  the request's own id ("request:12", "card:7"), so each stage is sent once
     */
    public function queuePaymentRequest(Document $invoice, string $stage, string $method, string $amount, string $currency_code, string $key, ?string $reason = null): ?Message
    {
        $event = match ($stage) {
            'submitted' => Message::EVENT_PAYMENT_REQUEST_SUBMITTED,
            'approved' => Message::EVENT_PAYMENT_REQUEST_APPROVED,
            'rejected' => Message::EVENT_PAYMENT_REQUEST_REJECTED,
            default => null,
        };

        if ($event === null) {
            return null;
        }

        return $this->queue($event, $event . ':' . $key, $invoice, null, [
            '{method}' => $method,
            '{request_amount}' => money($amount, $currency_code)->format(),
            '{reason}' => (string) $reason,
        ]);
    }

    public function queueInvoiceCancelled(Document $invoice): ?Message
    {
        return $this->queue(Message::EVENT_INVOICE_CANCELLED, 'invoice_cancelled:' . $invoice->id, $invoice, null);
    }

    /**
     * A test message typed by an administrator, sent immediately.
     */
    public function sendTest(string $receptor, string $text, ?int $user_id): Message
    {
        $settings = SmsSettings::current();

        $message = Message::create([
            'company_id' => company_id(),
            'event' => Message::EVENT_TEST,
            'provider' => $settings->provider(),
            'receptor' => $receptor,
            'message' => $this->limit($text),
            'status' => Message::PENDING,
            'created_by' => $user_id,
        ]);

        return $this->send($message);
    }

    public function send(Message $message): Message
    {
        $claimed = DB::transaction(function () use ($message) {
            $row = Message::whereKey($message->getKey())->lockForUpdate()->first();

            if (! $row || $row->status !== Message::PENDING) {
                return null;
            }

            if ($row->event === Message::EVENT_MANAGER_DUE) {
                $text = app(DueCalendar::class)->textFor($row->dedupe_key, $row->receptor, $row->provider);
                if ($text === null) {
                    $row->forceFill(['status' => Message::SKIPPED, 'skip_reason' => 'stale_due'])->save();

                    return null;
                }
                $row->message = $this->limit($text);
            }

            $row->forceFill([
                'status' => Message::SENDING,
                'attempts' => $row->attempts + 1,
                'last_attempt_at' => now(),
            ])->save();

            return $row;
        });

        if (! $claimed) {
            return $message->fresh() ?? $message;
        }

        $settings = SmsSettings::current();
        // The key of the service the message was queued for, even if the setting changed since.
        $credentials = $settings->credentials($claimed->provider);

        if (! $credentials || ! $this->providers->has($claimed->provider)) {
            $claimed->forceFill(['status' => Message::REFUSED, 'last_code' => null, 'last_error' => 'not_configured'])->save();

            return $claimed;
        }

        // The provider call happens outside the lock; "sending" keeps every other worker away.
        $provider = $this->providers->get($claimed->provider);

        $result = $claimed->pattern_code && $provider instanceof SendsPatterns
            ? $provider->sendPattern($credentials, (string) $claimed->receptor, $claimed->pattern_code, (array) $claimed->pattern_values, (int) $claimed->id, $settings->sender())
            : $provider->send($credentials, (string) $claimed->receptor, $claimed->message, (int) $claimed->id, $settings->sender());

        $this->applySend($claimed, $result);

        return $claimed;
    }

    /**
     * Ask the provider what happened to an open message.
     */
    public function refresh(Message $message): Message
    {
        $credentials = SmsSettings::current()->credentials($message->provider);

        if (! $credentials || ! $this->providers->has($message->provider)) {
            return $message;
        }

        $provider = $this->providers->get($message->provider);

        if ($message->status === Message::SENT && $message->provider_message_id) {
            $status = $provider->status($credentials, [$message->provider_message_id])[$message->provider_message_id] ?? null;

            $message->checked_at = now();

            if ($status && $status->state !== StatusResult::NOT_FOUND) {
                $this->applyStatus($message, $status);
            }

            $message->save();

            return $message;
        }

        $stale_sending = $message->status === Message::SENDING
            && $message->last_attempt_at
            && $message->last_attempt_at->lt(now()->subMinutes(self::SENDING_STALE_MINUTES));

        if ($message->status !== Message::UNKNOWN && ! $stale_sending) {
            return $message;
        }

        // A service that cannot find a send by our id: the SMS may have left, so a person decides.
        if (! $provider->findsByLocalId()) {
            $message->forceFill(['status' => Message::NEEDS_REVIEW, 'checked_at' => now()])->save();

            return $message;
        }

        $lookback = (int) config('sms-notifications.kavenegar.localid_lookback_hours', 12);

        if (! $message->last_attempt_at || $message->last_attempt_at->lt(now()->subHours($lookback))) {
            $message->forceFill(['status' => Message::NEEDS_REVIEW, 'checked_at' => now()])->save();

            return $message;
        }

        if ($message->last_attempt_at->gt(now()->subSeconds(self::LOOKUP_DELAY_SECONDS))) {
            return $message;
        }

        $status = $provider->statusByLocalId($credentials, [(int) $message->id])[(string) $message->id] ?? null;

        $message->checked_at = now();

        if ($status === null) {
            // No usable answer: stay unknown and ask again later.
            $message->save();

            return $message;
        }

        if ($status->state !== StatusResult::NOT_FOUND) {
            $message->forceFill([
                'status' => Message::SENT,
                'provider_message_id' => $status->message_id ?? $message->provider_message_id,
                'sent_at' => $message->sent_at ?? $message->last_attempt_at,
                'last_error' => null,
            ]);
            $this->applyStatus($message, $status);
            $message->save();

            return $message;
        }

        // The provider never received it. Sending again is safe: the localid is the same, and the
        // provider does not send a localid it already has.
        if ($message->attempts >= self::MAX_ATTEMPTS) {
            $message->forceFill(['status' => Message::NEEDS_REVIEW])->save();

            return $message;
        }

        $message->forceFill(['status' => Message::PENDING])->save();

        return $this->send($message);
    }

    /**
     * Try a refused message again (after fixing the key, credit or sender line).
     */
    public function retry(Message $message): Message
    {
        $updated = Message::whereKey($message->getKey())
            ->where('status', Message::REFUSED)
            ->whereNotNull('receptor')
            ->update(['status' => Message::PENDING]);

        return $updated ? $this->send($message->fresh()) : $message;
    }

    protected function queue(string $event, string $dedupe_key, Document $invoice, ?Transaction $transaction, array $extra = []): ?Message
    {
        $settings = SmsSettings::current();

        if (! $this->moduleEnabledFor((int) $invoice->company_id) || ! $settings->usable() || ! $settings->eventEnabled($event) || $invoice->type !== Document::INVOICE_TYPE) {
            return null;
        }

        if ($existing = Message::where('dedupe_key', $dedupe_key)->first()) {
            return $existing;
        }

        $receptor = IranianMobile::normalize($invoice->contact_phone ?: optional($invoice->contact)->phone);

        $template = $settings->template($event);
        $values = $this->values($invoice, $transaction, $extra);

        // Through an IPPanel pattern: the variables are the placeholders this event's text uses,
        // under the same names ({customer} → %customer%). Values are fixed now, like the text.
        $pattern = $settings->patternCode($event);
        $pattern_values = $pattern ? $this->patternValues($template, $values) : null;

        try {
            // A savepoint, so a duplicate key does not break an enclosing transaction.
            $message = DB::transaction(fn () => Message::create([
                'company_id' => $invoice->company_id,
                'event' => $event,
                'dedupe_key' => $dedupe_key,
                'document_id' => $invoice->id,
                'transaction_id' => $transaction?->id,
                'contact_id' => $invoice->contact_id,
                'provider' => $settings->provider(),
                'receptor' => $receptor,
                'message' => $this->limit(strtr($template, $values)),
                'pattern_code' => $pattern,
                'pattern_values' => $pattern_values,
                'status' => $receptor ? Message::PENDING : Message::SKIPPED,
                'skip_reason' => $receptor ? null : 'invalid_receptor',
                'created_by' => user()?->id,
            ]));
        } catch (QueryException $e) {
            // The same event was queued concurrently; that message wins.
            return Message::where('dedupe_key', $dedupe_key)->first();
        }

        if ($message->status === Message::PENDING) {
            SendMessage::dispatch((int) $message->company_id, (int) $message->id);
        }

        return $message;
    }

    /**
     * Listeners run whether or not the company has the module enabled. module_is_enabled() cannot
     * decide it here: the module activator reports every module as enabled in console processes
     * (queue workers, scheduled reconcile commands). The company's modules row is what disabling changes.
     */
    protected function moduleEnabledFor(int $company_id): bool
    {
        return DB::table('modules')
            ->where('company_id', $company_id)
            ->where('alias', 'sms-notifications')
            ->where('enabled', 1)
            ->exists();
    }

    public function render(string $template, Document $invoice, ?Transaction $transaction = null, array $extra = []): string
    {
        return strtr($template, $this->values($invoice, $transaction, $extra));
    }

    /**
     * Placeholder => value for a message about this invoice.
     *
     * @return array<string, string>
     */
    public function values(Document $invoice, ?Transaction $transaction = null, array $extra = []): array
    {
        return $extra + [
            '{company}' => (string) setting('company.name'),
            '{customer}' => (string) $invoice->contact_name,
            '{invoice_number}' => (string) $invoice->document_number,
            '{amount}' => money($invoice->amount, $invoice->currency_code)->format(),
            '{due_date}' => company_date($invoice->due_at),
            '{link}' => URL::signedRoute('signed.invoices.show', ['company_id' => $invoice->company_id, 'invoice' => $invoice->id]),
            '{paid_amount}' => $transaction ? money($transaction->amount, $transaction->currency_code)->format() : '',
            // Only payment-request messages fill these; elsewhere they stay empty.
            '{method}' => '',
            '{request_amount}' => '',
            '{reason}' => '',
        ];
    }

    /**
     * The pattern variables: every placeholder the text uses, by name without braces.
     *
     * @return array<string, string>
     */
    public function patternValues(string $template, array $values): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $template, $matches);

        $variables = [];

        foreach (array_unique($matches[1]) as $name) {
            if (array_key_exists('{' . $name . '}', $values)) {
                $variables[$name] = (string) $values['{' . $name . '}'];
            }
        }

        return $variables;
    }

    protected function limit(string $text): string
    {
        return mb_substr(trim($text), 0, (int) config('sms-notifications.max_message_length', 1800));
    }

    protected function applySend(Message $message, SendResult $result): void
    {
        if ($result->outcome === SendResult::ACCEPTED) {
            $message->forceFill([
                'status' => Message::SENT,
                'provider_message_id' => $result->message_id,
                'provider_status' => $result->status,
                'cost' => $result->cost,
                'last_code' => $result->code,
                'last_error' => null,
                'sent_at' => now(),
            ]);

            if ($result->status !== null) {
                $this->applyStatus($message, StatusResult::fromKavenegar($result->status, $result->message_id));
            }

            $message->save();

            return;
        }

        $message->forceFill([
            'status' => $result->outcome === SendResult::REFUSED ? Message::REFUSED : Message::UNKNOWN,
            'last_code' => $result->code,
            'last_error' => $result->reason,
        ])->save();
    }

    protected function applyStatus(Message $message, StatusResult $status): void
    {
        $message->provider_status = $status->code;

        if ($status->state === StatusResult::DELIVERED) {
            $message->status = Message::DELIVERED;
            $message->delivered_at = $message->delivered_at ?? now();
        } elseif (in_array($status->state, [StatusResult::FAILED, StatusResult::UNDELIVERED, StatusResult::CANCELLED, StatusResult::BLOCKED], true)) {
            $message->status = Message::UNDELIVERED;
        } else {
            $message->status = Message::SENT;
        }
    }
}
