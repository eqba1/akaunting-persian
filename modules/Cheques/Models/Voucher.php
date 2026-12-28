<?php

namespace Modules\Cheques\Models;

use App\Abstracts\Model;

class Voucher extends Model
{
    public const RECEIPT = 'receipt';
    public const PAYMENT = 'payment';

    protected $table = 'cheque_vouchers';

    protected $fillable = [
        'company_id', 'type', 'kind', 'number', 'contact_id', 'paid_at', 'account_id', 'currency_code', 'currency_rate',
        'cash_amount', 'transfer_amount', 'transfer_account_id', 'transfer_reference', 'discount', 'total',
        'description', 'created_from', 'created_by',
    ];

    protected $casts = [
        'paid_at' => 'date',
        'currency_rate' => 'double',
        'cash_amount' => 'double',
        'transfer_amount' => 'double',
        'discount' => 'double',
        'total' => 'double',
        'deleted_at' => 'datetime',
    ];

    public $sortable = ['number', 'paid_at', 'total'];

    public function contact()
    {
        return $this->belongsTo('App\Models\Common\Contact')->withDefault(['name' => trans('general.na')]);
    }

    public function account()
    {
        return $this->belongsTo('App\Models\Banking\Account')->withDefault(['name' => trans('general.na')]);
    }

    public function transfer_account()
    {
        return $this->belongsTo('App\Models\Banking\Account', 'transfer_account_id')->withDefault(['name' => trans('general.na')]);
    }

    public function cheques()
    {
        return $this->hasMany(Cheque::class, 'voucher_id');
    }

    /** Received cheques spent (endorsed) through a payment voucher. */
    public function spent_cheques()
    {
        return $this->belongsToMany(Cheque::class, 'cheque_voucher_transactions', 'voucher_id', 'cheque_id')
            ->wherePivot('method', 'spent_cheque')
            ->wherePivotNull('deleted_at')
            ->distinct();
    }

    public function allocations()
    {
        return $this->hasMany(VoucherDocument::class, 'voucher_id');
    }

    public function voucher_transactions()
    {
        return $this->hasMany(VoucherTransaction::class, 'voucher_id');
    }

    public function isReceipt(): bool
    {
        return $this->type === self::RECEIPT;
    }

    public function getChequesAmountAttribute(): float
    {
        return (float) $this->total - (float) $this->cash_amount - (float) $this->transfer_amount - (float) $this->discount;
    }
}
