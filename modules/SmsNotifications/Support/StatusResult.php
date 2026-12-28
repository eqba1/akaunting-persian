<?php

namespace Modules\SmsNotifications\Support;

/**
 * State of one message at the service, mapped from Kavenegar's status codes (or IPPanel's words) (kavenegar.com/rest.html):
 * 1 queued, 2 scheduled, 4/5 sent to the operator, 6 failed, 10 delivered, 11 not delivered,
 * 13 cancelled (cost refunded; also every message in the account's debug mode), 14 blocked, 100 unknown id.
 */
final class StatusResult
{
    public const QUEUED = 'queued';

    public const SENT = 'sent';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    public const UNDELIVERED = 'undelivered';

    public const CANCELLED = 'cancelled';

    public const BLOCKED = 'blocked';

    public const NOT_FOUND = 'not_found';

    public function __construct(
        public readonly string $state,
        public readonly ?int $code = null,
        public readonly ?string $message_id = null,
    ) {
    }

    public static function fromKavenegar(?int $code, ?string $message_id = null): self
    {
        $state = match ($code) {
            1, 2 => self::QUEUED,
            4, 5 => self::SENT,
            6 => self::FAILED,
            10 => self::DELIVERED,
            11 => self::UNDELIVERED,
            13 => self::CANCELLED,
            14 => self::BLOCKED,
            100 => self::NOT_FOUND,
            // Undocumented codes: the message exists, its outcome is not known yet.
            default => self::SENT,
        };

        return new self($state, $code, $message_id);
    }

    /**
     * IPPanel reports a recipient's delivery as text. Known words are mapped; anything else means the
     * message left the service and its outcome is not known yet.
     */
    public static function fromIppanel(string $status, ?string $message_id = null): self
    {
        $state = match (strtolower(trim($status))) {
            'delivered', 'deliver', 'receive', 'received' => self::DELIVERED,
            'pending', 'queue', 'queued', 'active', 'sending', 'wait' => self::QUEUED,
            'failed', 'fail', 'discarded', 'undelivered', 'undeliver', 'not_delivered', 'expired' => self::UNDELIVERED,
            'blocked', 'blacklist', 'black_list' => self::BLOCKED,
            'canceled', 'cancelled' => self::CANCELLED,
            default => self::SENT,
        };

        return new self($state, null, $message_id);
    }

    /** No further change is expected. */
    public function isFinal(): bool
    {
        return in_array($this->state, [self::DELIVERED, self::FAILED, self::UNDELIVERED, self::CANCELLED, self::BLOCKED], true);
    }
}
