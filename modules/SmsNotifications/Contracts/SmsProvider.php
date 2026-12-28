<?php

namespace Modules\SmsNotifications\Contracts;

use Modules\SmsNotifications\Support\SendResult;
use Modules\SmsNotifications\Support\SmsCredentials;
use Modules\SmsNotifications\Support\StatusResult;

/**
 * An SMS service. The outbox, listeners and screens only talk to this contract.
 *
 * Implementations never retry on their own and never throw for service errors: a send is
 * either accepted, definitely refused, or unknown (the message may or may not have left).
 */
interface SmsProvider
{
    public function code(): string;

    /**
     * @param  int  $local_id  Our own message id; the service must refuse to send the same id twice.
     */
    public function send(SmsCredentials $credentials, string $receptor, string $message, int $local_id, ?string $sender = null): SendResult;

    /**
     * Current state of messages by the service's message ids.
     *
     * @param  array<int, string>  $message_ids
     * @return array<string, StatusResult>  keyed by message id
     */
    public function status(SmsCredentials $credentials, array $message_ids): array;

    /**
     * Whether statusByLocalId() can find a send whose answer was lost. Without it, such a message
     * goes straight to review instead of being looked up (and never sent twice).
     */
    public function findsByLocalId(): bool;

    /**
     * Current state of messages by our own ids (finds sends whose response was lost).
     *
     * @param  array<int, int>  $local_ids
     * @return array<string, StatusResult>  keyed by local id
     */
    public function statusByLocalId(SmsCredentials $credentials, array $local_ids): array;
}
