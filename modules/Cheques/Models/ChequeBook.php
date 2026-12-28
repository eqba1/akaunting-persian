<?php

namespace Modules\Cheques\Models;

use App\Abstracts\Model;

class ChequeBook extends Model
{
    protected $table = 'cheque_books';

    protected $fillable = [
        'company_id', 'account_id', 'serial_start', 'leaves_count', 'received_at', 'description', 'created_from', 'created_by',
    ];

    protected $casts = [
        'received_at' => 'date',
        'leaves_count' => 'integer',
        'deleted_at' => 'datetime',
    ];

    public $sortable = ['received_at', 'serial_start'];

    public function account()
    {
        return $this->belongsTo('App\Models\Banking\Account')->withDefault(['name' => trans('general.na')]);
    }

    public function leaves()
    {
        return $this->hasMany(ChequeLeaf::class, 'book_id')->orderBy('serial_number');
    }

    public function getSerialEndAttribute(): string
    {
        return ChequeLeaf::serialAt($this->serial_start, $this->leaves_count - 1);
    }
}
