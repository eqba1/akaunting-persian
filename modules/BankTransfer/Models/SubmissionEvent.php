<?php

namespace Modules\BankTransfer\Models;

use App\Traits\Tenants;
use Illuminate\Database\Eloquent\Model as Eloquent;

class SubmissionEvent extends Eloquent
{
    use Tenants;

    public $timestamps = false;

    protected $table = 'bank_transfer_events';

    protected $fillable = ['company_id', 'submission_id', 'event', 'user_id', 'note', 'created_at'];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(user_model_class(), 'user_id');
    }
}
