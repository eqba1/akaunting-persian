<?php

namespace Modules\Cheques\Models;

use App\Abstracts\Model;

class BankDetail extends Model
{
    public const KIND_BANK = 'bank';
    public const KIND_CASH = 'cash';

    protected $table = 'cheque_bank_details';

    protected $fillable = [
        'company_id', 'account_id', 'kind', 'account_type', 'branch_name', 'branch_code', 'iban', 'card_number',
        'opened_at', 'holder_name', 'holder_national_id', 'show_on_invoice', 'blocked_amount', 'print_template',
        'created_from', 'created_by',
    ];

    protected $casts = [
        'blocked_amount' => 'double',
        'show_on_invoice' => 'boolean',
        'opened_at' => 'date',
        'deleted_at' => 'datetime',
    ];

    public function account()
    {
        return $this->belongsTo('App\Models\Banking\Account')->withDefault(['name' => trans('general.na')]);
    }

    public static function kindOf($account_id): string
    {
        return static::where('account_id', $account_id)->value('kind') ?: self::KIND_BANK;
    }
}
