<?php

namespace Modules\Cheques\Models;

use App\Abstracts\Model;

class Operation extends Model
{
    protected $table = 'cheque_operations';

    protected $fillable = [
        'company_id', 'cheque_id', 'type', 'number', 'from_status', 'to_status', 'operated_at', 'account_id',
        'contact_id', 'voucher_id', 'transfer_id', 'description', 'created_from', 'created_by',
    ];

    protected $casts = [
        'operated_at' => 'date',
        'deleted_at' => 'datetime',
    ];

    public function cheque()
    {
        return $this->belongsTo(Cheque::class, 'cheque_id');
    }

    public function account()
    {
        return $this->belongsTo('App\Models\Banking\Account')->withDefault(['name' => '']);
    }

    public function contact()
    {
        return $this->belongsTo('App\Models\Common\Contact')->withDefault(['name' => '']);
    }

    public function voucher()
    {
        return $this->belongsTo(Voucher::class, 'voucher_id');
    }

    public function transfer()
    {
        return $this->belongsTo('App\Models\Banking\Transfer');
    }
}
