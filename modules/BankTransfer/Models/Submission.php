<?php

namespace Modules\BankTransfer\Models;

use App\Models\Document\Document;
use App\Traits\Tenants;
use Illuminate\Database\Eloquent\Model as Eloquent;

/**
 * A customer's declaration that they transferred money. It never touches the ledger:
 * only an approval by an authorised user creates a transaction.
 * Not cached and not soft-deleted, because review reads it under a row lock.
 */
class Submission extends Eloquent
{
    use Tenants;

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $table = 'bank_transfer_submissions';

    protected $fillable = [
        'uuid', 'company_id', 'document_id', 'contact_id', 'bank_account_id', 'account_snapshot', 'origin', 'status',
        'amount', 'currency_code', 'paid_at', 'payer_name', 'reference', 'payer_card_last4', 'receipt_path',
        'receipt_mime', 'receipt_size', 'receipt_text', 'transaction_id', 'reviewed_by', 'reviewed_at', 'review_note',
        'created_from', 'created_by',
    ];

    protected $casts = [
        'account_snapshot' => 'array',
        'amount' => 'decimal:4',
        'paid_at' => 'date',
        'reviewed_at' => 'datetime',
        'receipt_size' => 'integer',
    ];

    public function document()
    {
        return $this->belongsTo(Document::class, 'document_id')->withoutGlobalScopes();
    }

    public function events()
    {
        return $this->hasMany(SubmissionEvent::class, 'submission_id')->orderBy('id');
    }

    public function reviewer()
    {
        return $this->belongsTo(user_model_class(), 'reviewed_by');
    }

    public function record(string $event, ?string $note = null): void
    {
        SubmissionEvent::create([
            'company_id' => $this->company_id,
            'submission_id' => $this->id,
            'event' => $event,
            'user_id' => auth()->id(),
            'note' => $note !== null ? mb_substr($note, 0, 500) : null,
            'created_at' => now(),
        ]);
    }
}
