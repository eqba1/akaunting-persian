<?php

namespace App\Models\Auth;

use Illuminate\Database\Eloquent\Model;

class TwoFactorRecoveryCode extends Model
{
    protected $table = 'user_two_factor_recovery_codes';

    protected $fillable = ['user_id', 'code_hash', 'used_at'];

    protected $casts = [
        'used_at' => 'datetime',
    ];

    protected $hidden = ['code_hash'];
}
