<?php

namespace Modules\Cheques\Models;

use App\Abstracts\Model;

class IntermediateAccount extends Model
{
    public const RECEIVABLE = 'receivable';       // اسناد دریافتنی (نزد صندوق)
    public const IN_COLLECTION = 'in_collection'; // اسناد در جریان وصول
    public const PROTESTED = 'protested';         // اسناد واخواستی
    public const PAYABLE = 'payable';             // اسناد پرداختنی

    public const ROLES = [self::RECEIVABLE, self::IN_COLLECTION, self::PROTESTED, self::PAYABLE];

    protected $table = 'cheque_intermediate_accounts';

    protected $fillable = ['company_id', 'role', 'currency_code', 'account_id', 'created_from', 'created_by'];

    public function account()
    {
        return $this->belongsTo('App\Models\Banking\Account');
    }
}
