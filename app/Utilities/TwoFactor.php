<?php

namespace App\Utilities;

use App\Models\Auth\SecurityEvent;
use App\Models\Auth\TwoFactorAuthentication;
use App\Models\Auth\TwoFactorRecoveryCode;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP two-factor authentication (RFC 6238: HMAC-SHA1, 6 digits, 30 s), compatible with Google Authenticator.
 *
 * Guarantees:
 *  - secrets are encrypted at rest (model cast) and never logged or sent anywhere; the QR code is rendered
 *    locally as SVG;
 *  - a code is accepted at most once: the matched time step is stored and the update is conditional, so a
 *    replayed or concurrently submitted code fails;
 *  - recovery codes are stored as one-way hashes and consumed with a conditional update;
 *  - enabling, disabling, emergency disabling and password resets set `sessions_revoked_at` and rotate the
 *    remember-me token, which ends every other session and remembered device (EnsureSessionIsCurrent).
 */
class TwoFactor
{
    public const SESSION_CHALLENGE = 'two_factor.challenge';

    public const SESSION_AUTHENTICATED_AT = 'auth.authenticated_at';

    public const SESSION_RECOVERY_CODES = 'two_factor.recovery_codes';

    protected const PERIOD = 30;

    protected const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** @var array<int, TwoFactorAuthentication|null> per-request cache */
    protected array $records = [];

    public function __construct(protected Google2FA $engine)
    {
    }

    // ----------------------------------------------------------------- state

    public function record($user): ?TwoFactorAuthentication
    {
        if (! $user) {
            return null;
        }

        return $this->records[$user->id] ??= TwoFactorAuthentication::where('user_id', $user->id)->first();
    }

    public function isEnabled($user): bool
    {
        return (bool) $this->record($user)?->isEnabled();
    }

    public function remainingRecoveryCodes($user): int
    {
        return TwoFactorRecoveryCode::where('user_id', $user->id)->whereNull('used_at')->count();
    }

    public function now(): int
    {
        return Date::now()->getTimestamp();
    }

    // ----------------------------------------------------------------- setup

    public function beginSetup($user): string
    {
        $secret = $this->engine->generateSecretKey(32);

        $record = $this->record($user) ?? new TwoFactorAuthentication(['user_id' => $user->id]);
        $record->pending_secret = $secret;
        $record->pending_created_at = $this->now();
        $record->save();

        $this->records[$user->id] = $record;

        $this->audit($user, 'setup_started');

        return $secret;
    }

    public function pendingSecret($user): ?string
    {
        $record = $this->record($user);

        if (! $record || empty($record->pending_secret) || ! $record->pending_created_at) {
            return null;
        }

        if ($record->pending_created_at + config('two-factor.setup_minutes') * 60 < $this->now()) {
            return null;
        }

        return $record->pending_secret;
    }

    public function cancelSetup($user): void
    {
        if ($record = $this->record($user)) {
            $record->forceFill(['pending_secret' => null, 'pending_created_at' => null])->save();
        }
    }

    public function otpauthUrl($user, string $secret): string
    {
        $issuer = (string) config('two-factor.issuer');

        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $user->email) . '?' . http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => 6,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** SVG rendered in-process; the secret never leaves the server except to the account owner's page. */
    public function qrSvg(string $url): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd()));

        return $writer->writeString($url);
    }

    /**
     * @return array<int, string>|null plaintext recovery codes (shown once), or null when the code is wrong/expired
     */
    public function confirmSetup($user, string $code): ?array
    {
        return DB::transaction(function () use ($user, $code) {
            unset($this->records[$user->id]);

            $record = TwoFactorAuthentication::where('user_id', $user->id)->lockForUpdate()->first();
            $this->records[$user->id] = $record;

            $secret = $this->pendingSecret($user);

            if ($secret === null) {
                return null;
            }

            $step = $this->matchingStep($secret, $code, null);

            if ($step === null) {
                return null;
            }

            $record->forceFill([
                'secret' => $secret,
                'confirmed_at' => Date::now(),
                'pending_secret' => null,
                'pending_created_at' => null,
                'last_used_step' => $step,
                'sessions_revoked_at' => $this->now(),
            ])->save();

            $codes = $this->replaceRecoveryCodes($user);

            $this->rotateRememberToken($user);

            $this->audit($user, 'enabled');

            return $codes;
        });
    }

    // ------------------------------------------------------------ verification

    public function verifyCode($user, string $code): bool
    {
        unset($this->records[$user->id]);

        $record = $this->record($user);

        if (! $record || ! $record->isEnabled()) {
            return false;
        }

        $step = $this->matchingStep($record->secret, $code, $record->last_used_step);

        if ($step === null) {
            return false;
        }

        // Conditional update: a replayed or concurrently submitted code for the same or an older step loses.
        $claimed = TwoFactorAuthentication::whereKey($record->id)
            ->where(fn ($query) => $query->whereNull('last_used_step')->orWhere('last_used_step', '<', $step))
            ->update(['last_used_step' => $step, 'updated_at' => Date::now()]);

        unset($this->records[$user->id]);

        return $claimed === 1;
    }

    public function useRecoveryCode($user, string $code): bool
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', Jalali::toLatinDigits($code)) ?? '');

        if (strlen($normalized) !== 10 || ! $this->isEnabled($user)) {
            return false;
        }

        foreach (TwoFactorRecoveryCode::where('user_id', $user->id)->whereNull('used_at')->get() as $candidate) {
            if (! Hash::check($normalized, $candidate->code_hash)) {
                continue;
            }

            $claimed = TwoFactorRecoveryCode::whereKey($candidate->id)->whereNull('used_at')->update(['used_at' => Date::now()]);

            if ($claimed === 1) {
                $this->audit($user, 'recovery_code_used');

                return true;
            }

            return false;
        }

        return false;
    }

    /** @return array<int, string> */
    public function regenerateRecoveryCodes($user): array
    {
        return DB::transaction(function () use ($user) {
            $codes = $this->replaceRecoveryCodes($user);

            $this->audit($user, 'recovery_codes_regenerated');

            return $codes;
        });
    }

    // ------------------------------------------------------------ disabling

    /** @return array{was_enabled: bool, recovery_codes_deleted: int} */
    public function disable($user, string $actor, ?string $detail = null): array
    {
        return DB::transaction(function () use ($user, $actor, $detail) {
            unset($this->records[$user->id]);

            $record = TwoFactorAuthentication::where('user_id', $user->id)->lockForUpdate()->first();
            $was_enabled = (bool) $record?->isEnabled();

            $deleted = TwoFactorRecoveryCode::where('user_id', $user->id)->delete();

            $record ??= new TwoFactorAuthentication(['user_id' => $user->id]);
            $record->forceFill([
                'secret' => null,
                'confirmed_at' => null,
                'pending_secret' => null,
                'pending_created_at' => null,
                'last_used_step' => null,
                'sessions_revoked_at' => $this->now(),
            ])->save();

            $this->records[$user->id] = $record;

            $this->rotateRememberToken($user);

            $this->audit($user, $actor === 'cli' ? 'emergency_disabled' : 'disabled', $actor, $detail);

            return ['was_enabled' => $was_enabled, 'recovery_codes_deleted' => $deleted];
        });
    }

    /** Ends every session of the user that was authenticated before now. */
    public function revokeSessions($user, string $event, string $actor = 'web'): void
    {
        $record = $this->record($user) ?? new TwoFactorAuthentication(['user_id' => $user->id]);
        $record->sessions_revoked_at = $this->now();
        $record->save();

        $this->records[$user->id] = $record;

        $this->rotateRememberToken($user);

        $this->audit($user, $event, $actor);
    }

    // --------------------------------------------------------------- sessions

    public function markAuthenticated(Session $session): void
    {
        $session->put(self::SESSION_AUTHENTICATED_AT, $this->now());
    }

    public function sessionIsValid($user, Session $session): bool
    {
        $revoked = $this->record($user)?->sessions_revoked_at;

        if (! $revoked) {
            return true;
        }

        $authenticated_at = $session->get(self::SESSION_AUTHENTICATED_AT);

        return is_int($authenticated_at) && $authenticated_at >= $revoked;
    }

    public function startChallenge(Session $session, $user, bool $remember): void
    {
        $session->put(self::SESSION_CHALLENGE, [
            'user_id' => $user->id,
            'remember' => $remember,
            'started_at' => $this->now(),
            'attempts' => 0,
            // A password change while the challenge is open invalidates it.
            'password' => hash('sha256', (string) $user->getAuthPassword()),
        ]);
    }

    /** @return array{user: mixed, remember: bool, attempts: int}|null */
    public function pendingChallenge(Session $session): ?array
    {
        $challenge = $session->get(self::SESSION_CHALLENGE);

        if (! is_array($challenge) || empty($challenge['user_id'])) {
            return null;
        }

        $expired = $challenge['started_at'] + config('two-factor.challenge_minutes') * 60 < $this->now();
        $user = $expired ? null : user_model_class()::find($challenge['user_id']);

        if (! $user || ! $user->enabled || ! hash_equals($challenge['password'], hash('sha256', (string) $user->getAuthPassword())) || ! $this->isEnabled($user)) {
            $this->clearChallenge($session);

            return null;
        }

        return ['user' => $user, 'remember' => (bool) $challenge['remember'], 'attempts' => (int) $challenge['attempts']];
    }

    public function recordFailedChallenge(Session $session): int
    {
        $challenge = $session->get(self::SESSION_CHALLENGE, []);
        $challenge['attempts'] = ($challenge['attempts'] ?? 0) + 1;
        $session->put(self::SESSION_CHALLENGE, $challenge);

        return $challenge['attempts'];
    }

    public function clearChallenge(Session $session): void
    {
        $session->forget(self::SESSION_CHALLENGE);
    }

    /** Recovery codes travel to the next page encrypted in the session and are removed when shown. */
    public function flashRecoveryCodes(Session $session, array $codes): void
    {
        $session->put(self::SESSION_RECOVERY_CODES, Crypt::encrypt($codes));
    }

    public function pullRecoveryCodes(Session $session): ?array
    {
        $payload = $session->pull(self::SESSION_RECOVERY_CODES);

        return $payload ? Crypt::decrypt($payload) : null;
    }

    public function audit($user, string $event, string $actor = 'web', ?string $detail = null): void
    {
        $request = app()->runningInConsole() ? null : request();

        SecurityEvent::create([
            'user_id' => $user->id,
            'event' => $event,
            'actor' => $actor,
            'detail' => $detail !== null ? mb_substr($detail, 0, 191) : null,
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 191) : null,
            'created_at' => Date::now(),
        ]);
    }

    // -------------------------------------------------------------- internals

    /** The time step the code belongs to, within the drift window and newer than $last_used. */
    protected function matchingStep(string $secret, string $code, ?int $last_used): ?int
    {
        $code = preg_replace('/\s+/', '', Jalali::toLatinDigits($code)) ?? '';

        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }

        $current = intdiv($this->now(), self::PERIOD);
        $window = (int) config('two-factor.window', 1);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $step = $current + $offset;

            if ($step < 0 || ($last_used !== null && $step <= $last_used)) {
                continue;
            }

            if (hash_equals((string) $this->engine->oathTotp($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** @return array<int, string> */
    protected function replaceRecoveryCodes($user): array
    {
        TwoFactorRecoveryCode::where('user_id', $user->id)->delete();

        $codes = [];
        $alphabet = self::RECOVERY_ALPHABET;
        $max = strlen($alphabet) - 1;

        while (count($codes) < (int) config('two-factor.recovery_codes', 8)) {
            $raw = '';

            for ($i = 0; $i < 10; $i++) {
                $raw .= $alphabet[random_int(0, $max)];
            }

            $codes[$raw] = substr($raw, 0, 5) . '-' . substr($raw, 5);
        }

        foreach (array_keys($codes) as $raw) {
            TwoFactorRecoveryCode::create(['user_id' => $user->id, 'code_hash' => Hash::make($raw)]);
        }

        return array_values($codes);
    }

    /** Invalidates remember-me cookies on every device (without touching updated_at or model events). */
    protected function rotateRememberToken($user): void
    {
        $token = Str::random(60);

        DB::table('users')->where('id', $user->id)->update(['remember_token' => $token]);

        $user->setRememberToken($token);
    }
}
