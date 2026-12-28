<?php

namespace Modules\Cheques\Models;

use App\Abstracts\Model;

class VoucherDocument extends Model
{
    protected $table = 'cheque_voucher_documents';

    protected $fillable = ['company_id', 'voucher_id', 'document_id', 'amount', 'created_from', 'created_by'];

    public function voucher()
    {
        return $this->belongsTo(Voucher::class, 'voucher_id');
    }

    public function document()
    {
        return $this->belongsTo('App\Models\Document\Document')->withDefault(['document_number' => trans('general.na')]);
    }
}
