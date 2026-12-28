<?php

namespace Modules\SmsNotifications\Support;

/**
 * Outcome of one send request.
 *
 *  accepted  the service took the message (status says how far it got)
 *  refused   the service answered with an error: nothing was sent, retrying unchanged will not help
 *  unknown   no usable answer (timeout, connection, server error): the message may have been sent
 */
final class SendResult
{
    public const ACCEPTED = 'accepted';

    public const REFUSED = 'refused';

    public const UNKNOWN = 'unknown';

    public function __construct(
        public readonly string $outcome,
        public readonly ?int $code = null,
        public readonly ?string $message_id = null,
        public readonly ?int $status = null,
        public readonly ?int $cost = null,
        public readonly ?string $reason = null,
    ) {
    }

    public function accepted(): bool
    {
        return $this->outcome === self::ACCEPTED;
    }
}
