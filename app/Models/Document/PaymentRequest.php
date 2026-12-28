<?php

namespace App\Models\Document;

use App\Traits\Tenants;
use Illuminate\Database\Eloquent\Model as Eloquent;

/**
 * A customer's declaration that they paid an invoice by cash, cheque or bank transfer.
 *
 * Only an approval by a user who may update invoices writes the ledger. Not cached and not
 * soft-deleted, because the review reads it under a row lock.
 */
class PaymentRequest extends Eloquent
{
    use Tenants;

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $table = 'document_payment_requests';

    protected $fillable = [
        'uuid', 'company_id', 'document_id', 'contact_id', 'option', 'payment_method', 'status', 'amount',
        'currency_code', 'details', 'origin', 'transaction_id', 'voucher_id', 'reviewed_by', 'reviewed_at',
        'review_note', 'created_from', 'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:4',
        'details' => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function document()
    {
        return $this->belongsTo(Document::class, 'document_id')->withoutGlobalScopes();
    }

    public function reviewer()
    {
        return $this->belongsTo(user_model_class(), 'reviewed_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', self::PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }
}
