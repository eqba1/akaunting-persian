<?php

namespace Modules\Cheques\Models;

use App\Abstracts\Model;
use App\Utilities\Date;

class Cheque extends Model
{
    public const RECEIVED = 'received';
    public const ISSUED = 'issued';

    // Statuses
    public const IN_HAND = 'in_hand';       // نزد صندوق
    public const DEPOSITED = 'deposited';   // واگذار به بانک
    public const CLEARED = 'cleared';       // وصول شده / پاس شده
    public const BOUNCED = 'bounced';       // واخواست شده
    public const CASHED = 'cashed';         // نقد شده
    public const SPENT = 'spent';           // خرج شده
    public const REFUNDED = 'refunded';     // مسترد شده
    public const OUTSTANDING = 'outstanding'; // صادر شده (چک پرداختی در جریان)

    // Operations
    public const OP_RECEIVE = 'receive';
    public const OP_DEPOSIT = 'deposit';
    public const OP_CLEAR = 'clear';
    public const OP_BOUNCE = 'bounce';
    public const OP_CASH = 'cash';
    public const OP_SPEND = 'spend';
    public const OP_RETURN_FROM_SPEND = 'return_from_spend';
    public const OP_REFUND = 'refund';
    public const OP_ISSUE = 'issue';
    public const OP_CLEAR_ISSUED = 'clear_issued';
    public const OP_REFUND_ISSUED = 'refund_issued';

    /**
     * C-10: operation => [direction, allowed from statuses, resulting status]
     */
    public const TRANSITIONS = [
        self::OP_RECEIVE            => [self::RECEIVED, [null], self::IN_HAND],
        self::OP_DEPOSIT            => [self::RECEIVED, [self::IN_HAND, self::BOUNCED], self::DEPOSITED],
        self::OP_CLEAR              => [self::RECEIVED, [self::DEPOSITED], self::CLEARED],
        self::OP_BOUNCE             => [self::RECEIVED, [self::DEPOSITED], self::BOUNCED],
        self::OP_CASH               => [self::RECEIVED, [self::IN_HAND], self::CASHED],
        self::OP_SPEND              => [self::RECEIVED, [self::IN_HAND], self::SPENT],
        self::OP_RETURN_FROM_SPEND  => [self::RECEIVED, [self::SPENT], self::IN_HAND],
        self::OP_REFUND             => [self::RECEIVED, [self::IN_HAND, self::BOUNCED], self::REFUNDED],
        self::OP_ISSUE              => [self::ISSUED, [null], self::OUTSTANDING],
        self::OP_CLEAR_ISSUED       => [self::ISSUED, [self::OUTSTANDING], self::CLEARED],
        self::OP_REFUND_ISSUED      => [self::ISSUED, [self::OUTSTANDING], self::REFUNDED],
    ];

    /** Operations started from the cheque page (the others come from vouchers). */
    public const MANUAL_OPERATIONS = [
        self::OP_DEPOSIT, self::OP_CLEAR, self::OP_BOUNCE, self::OP_CASH, self::OP_RETURN_FROM_SPEND,
        self::OP_REFUND, self::OP_CLEAR_ISSUED, self::OP_REFUND_ISSUED,
    ];

    /** Operations that need a target bank / cash box account. */
    public const OPERATIONS_WITH_ACCOUNT = [self::OP_DEPOSIT, self::OP_CASH];

    /** Operations that are booked as a single transfer and can be undone (A-03). */
    public const UNDOABLE_OPERATIONS = [self::OP_DEPOSIT, self::OP_CLEAR, self::OP_BOUNCE, self::OP_CASH, self::OP_CLEAR_ISSUED];

    public const RECEIVED_STATUSES = [self::IN_HAND, self::DEPOSITED, self::CLEARED, self::BOUNCED, self::CASHED, self::SPENT, self::REFUNDED];

    public const ISSUED_STATUSES = [self::OUTSTANDING, self::CLEARED, self::REFUNDED];

    protected $table = 'cheques';

    protected $fillable = [
        'company_id', 'direction', 'status', 'number', 'sayad_id', 'amount', 'currency_code', 'currency_rate', 'due_at',
        'bank_name', 'branch_code', 'branch_name', 'bank_account_number', 'owner_name', 'contact_id', 'holder_contact_id',
        'location_account_id', 'leaf_id', 'voucher_id', 'sayad_registered', 'sayad_confirmed', 'description',
        'created_from', 'created_by',
    ];

    protected $casts = [
        'amount' => 'double',
        'currency_rate' => 'double',
        'due_at' => 'date',
        'sayad_registered' => 'boolean',
        'sayad_confirmed' => 'boolean',
        'deleted_at' => 'datetime',
    ];

    public $sortable = ['number', 'sayad_id', 'amount', 'due_at', 'status', 'bank_name'];

    public function contact()
    {
        return $this->belongsTo('App\Models\Common\Contact')->withDefault(['name' => trans('general.na')]);
    }

    public function holder()
    {
        return $this->belongsTo('App\Models\Common\Contact', 'holder_contact_id')->withDefault(['name' => '']);
    }

    public function location()
    {
        return $this->belongsTo('App\Models\Banking\Account', 'location_account_id')->withDefault(['name' => '']);
    }

    public function leaf()
    {
        return $this->belongsTo(ChequeLeaf::class, 'leaf_id');
    }

    public function voucher()
    {
        return $this->belongsTo(Voucher::class, 'voucher_id');
    }

    public function operations()
    {
        return $this->hasMany(Operation::class, 'cheque_id')->orderBy('id');
    }

    public function voucher_transactions()
    {
        return $this->hasMany(VoucherTransaction::class, 'cheque_id');
    }

    public function scopeReceived($query)
    {
        return $query->where('direction', self::RECEIVED);
    }

    public function scopeIssued($query)
    {
        return $query->where('direction', self::ISSUED);
    }

    public function isReceived(): bool
    {
        return $this->direction === self::RECEIVED;
    }

    public function canApply(string $operation): bool
    {
        if (! isset(self::TRANSITIONS[$operation])) {
            return false;
        }

        [$direction, $from] = self::TRANSITIONS[$operation];

        return $direction === $this->direction && in_array($this->status, $from, true);
    }

    /** @return string[] manual operations valid for the current status */
    public function getAvailableOperationsAttribute(): array
    {
        return array_values(array_filter(self::MANUAL_OPERATIONS, fn ($op) => $this->canApply($op)));
    }

    public function getLastOperationAttribute(): ?Operation
    {
        return Operation::where('cheque_id', $this->id)->orderByDesc('id')->first();
    }

    public function canUndoLastOperation(): bool
    {
        $last = $this->last_operation;

        return $last && in_array($last->type, self::UNDOABLE_OPERATIONS, true);
    }

    public function getIsOverdueAttribute(): bool
    {
        $open = $this->isReceived()
            ? in_array($this->status, [self::IN_HAND, self::DEPOSITED], true)
            : $this->status === self::OUTSTANDING;

        return $open && $this->due_at && $this->due_at->lt(Date::today());
    }
}
