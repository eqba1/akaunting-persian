<?php

namespace App\Models\Auth;

use Illuminate\Database\Eloquent\Model;

class SecurityEvent extends Model
{
    public $timestamps = false;

    protected $table = 'user_security_events';

    protected $fillable = ['user_id', 'event', 'actor', 'detail', 'ip', 'user_agent', 'created_at'];

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
