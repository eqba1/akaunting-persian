<?php

namespace App\Models\Auth;

use Illuminate\Database\Eloquent\Model;

/**
 * Per-user TOTP state. Not company-scoped and not model-cached: it is read while logging in,
 * before any company is identified, and updated atomically to block code reuse.
 */
class TwoFactorAuthentication extends Model
{
    protected $table = 'user_two_factor';

    protected $fillable = [
        'user_id', 'secret', 'confirmed_at', 'pending_secret', 'pending_created_at', 'last_used_step', 'sessions_revoked_at',
    ];

    // Secrets are encrypted with APP_KEY at rest and never serialised.
    protected $casts = [
        'secret' => 'encrypted',
        'pending_secret' => 'encrypted',
        'confirmed_at' => 'datetime',
        // Unix seconds (see migration): compared across requests that run in different timezones.
        'pending_created_at' => 'integer',
        'sessions_revoked_at' => 'integer',
        'last_used_step' => 'integer',
    ];

    protected $hidden = ['secret', 'pending_secret'];

    public function isEnabled(): bool
    {
        return $this->confirmed_at !== null && ! empty($this->secret);
    }
}
