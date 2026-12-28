<?php

namespace Tests\Support\E2E;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Two-factor state of one user as JSON, for assertions. Prints facts about secrets, never the secrets. */
class UserSecurityCommand extends Command
{
    protected $signature = 'e2e:user-security {email}';

    protected $description = 'Dump two-factor state without secrets (e2e only)';

    public function handle(): int
    {
        $user = DB::table('users')->where('email', $this->argument('email'))->whereNull('deleted_at')->first(['id', 'remember_token']);

        if (! $user) {
            $this->error('no such user');

            return self::FAILURE;
        }

        $row = DB::table('user_two_factor')->where('user_id', $user->id)->first();
        $plain = null;

        if ($row && $row->secret) {
            $plain = Crypt::decryptString($row->secret);
        }

        $this->line(json_encode([
            'user_id' => $user->id,
            'enabled' => (bool) ($row && $row->confirmed_at && $row->secret),
            'secret_encrypted_at_rest' => $row && $row->secret ? ! str_contains($row->secret, $plain) : null,
            'pending' => (bool) ($row && $row->pending_secret),
            'last_used_step' => $row->last_used_step ?? null,
            'sessions_revoked_at' => $row->sessions_revoked_at ?? null,
            'recovery_codes_unused' => DB::table('user_two_factor_recovery_codes')->where('user_id', $user->id)->whereNull('used_at')->count(),
            'recovery_codes_used' => DB::table('user_two_factor_recovery_codes')->where('user_id', $user->id)->whereNotNull('used_at')->count(),
            'remember_token_fingerprint' => $user->remember_token ? substr(hash('sha256', $user->remember_token), 0, 12) : null,
            'events' => DB::table('user_security_events')->where('user_id', $user->id)->orderBy('id')->get(['event', 'actor', 'detail']),
        ]));

        return self::SUCCESS;
    }
}
