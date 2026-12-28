<?php

namespace Modules\SmsNotifications\Models;

use App\Models\Document\Document;
use App\Traits\Tenants;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Modules\SmsNotifications\Support\IranianMobile;

/**
 * One outgoing SMS. Not App\Abstracts\Model: never soft-deleted or cached, because sending reads it
 * under a row lock. The Tenants trait scopes every query to the current company.
 */
class Message extends Eloquent
{
    use Tenants;

    public const PENDING = 'pending';
    public const SENDING = 'sending';
    public const SENT = 'sent';
    public const DELIVERED = 'delivered';
    public const UNDELIVERED = 'undelivered';
    public const REFUSED = 'refused';
    public const UNKNOWN = 'unknown';
    public const NEEDS_REVIEW = 'needs_review';
    public const SKIPPED = 'skipped';

    public const EVENT_INVOICE_SENT = 'invoice_sent';
    public const EVENT_PAYMENT_RECEIVED = 'payment_received';
    public const EVENT_PAYMENT_REQUEST_SUBMITTED = 'payment_request_submitted';
    public const EVENT_PAYMENT_REQUEST_APPROVED = 'payment_request_approved';
    public const EVENT_PAYMENT_REQUEST_REJECTED = 'payment_request_rejected';
    public const EVENT_INVOICE_CANCELLED = 'invoice_cancelled';
    public const EVENT_MANAGER_DUE = 'manager_due';
    public const EVENT_TEST = 'test';

    /** Messages whose outcome can still change by asking the provider. */
    public const OPEN = [self::SENDING, self::SENT, self::UNKNOWN];

    protected $table = 'sms_notification_messages';

    protected $fillable = [
        'company_id', 'event', 'dedupe_key', 'document_id', 'transaction_id', 'contact_id', 'provider', 'receptor',
        'message', 'status', 'skip_reason', 'provider_message_id', 'provider_status', 'last_code', 'last_error',
        'cost', 'attempts', 'last_attempt_at', 'sent_at', 'delivered_at', 'checked_at', 'created_by',
        'pattern_code', 'pattern_values',
    ];

    protected $casts = [
        'provider_status' => 'integer',
        'last_code' => 'integer',
        'cost' => 'integer',
        'attempts' => 'integer',
        'last_attempt_at' => 'datetime',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'checked_at' => 'datetime',
        'pattern_values' => 'array',
    ];

    public function document()
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function maskedReceptor(): string
    {
        return $this->receptor ? IranianMobile::mask($this->receptor) : '—';
    }
}
