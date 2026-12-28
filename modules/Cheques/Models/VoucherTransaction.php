<?php

namespace Modules\Cheques\Models;

use App\Abstracts\Model;

class VoucherTransaction extends Model
{
    protected $table = 'cheque_voucher_transactions';

    protected $fillable = ['company_id', 'voucher_id', 'transaction_id', 'method', 'cheque_id', 'document_id', 'created_from', 'created_by'];

    public function voucher()
    {
        return $this->belongsTo(Voucher::class, 'voucher_id');
    }

    public function transaction()
    {
        return $this->belongsTo('App\Models\Banking\Transaction');
    }

    public function cheque()
    {
        return $this->belongsTo(Cheque::class, 'cheque_id');
    }

    public function document()
    {
        return $this->belongsTo('App\Models\Document\Document');
    }
}
