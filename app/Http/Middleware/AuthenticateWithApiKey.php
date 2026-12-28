<?php

namespace App\Http\Middleware;

use App\Models\Auth\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Authenticate a request with a company-scoped API key.
 *
 * The key is accepted either as `X-API-Key: ak_…` or as
 * `Authorization: Bearer ak_…`. It authenticates the request as the key's user
 * and pins it to the key's company — see IdentifyCompany, which refuses any
 * request that asks for a different one.
 */
class AuthenticateWithApiKey
{
    /**
     * Request attribute holding the company a verified key belongs to.
     */
    public const COMPANY_ATTRIBUTE = 'api_key_company_id';

    public function handle(Request $request, Closure $next): mixed
    {
        $secret = static::secretFrom($request);

        if ($secret === null) {
            return $this->unauthorized();
        }

        $prefix = ApiKey::prefixFor($secret);

        if ($prefix === null) {
            return $this->unauthorized();
        }

        // The key identifies its own company, so the tenant scope cannot be
        // applied here -- there is no current company until the key says so.
        $key = ApiKey::withoutGlobalScopes()->where('prefix', $prefix)->first();

        if (! $key instanceof ApiKey) {
            return $this->unauthorized();
        }

        // Constant-time comparison, so a wrong key cannot be found by timing.
        if (! hash_equals($key->token, ApiKey::hash($secret))) {
            return $this->unauthorized();
        }

        if (! $key->isUsable()) {
            return $this->unauthorized();
        }

        $user = $key->user;

        if (empty($user) || ! $user->enabled) {
            return $this->unauthorized();
        }

        // Stateless, matching how Basic auth behaves on the API.
        Auth::onceUsingId($user->id);

        $request->attributes->set(static::COMPANY_ATTRIBUTE, $key->company_id);
        $request->attributes->set('api_key', $key);
        $request->attributes->set('auth_method', 'api_key');

        $key->touchLastUsed();

        return $next($request);
    }

    /**
     * Pull an API key secret out of a request, if it carries one.
     *
     * Recognises `X-API-Key` and a Bearer token in our own `ak_` format. A
     * Bearer token in any other format is left for the OAuth middleware.
     */
    public static function secretFrom(Request $request): ?string
    {
        $header = trim((string) $request->header('X-API-Key', ''));

        if ($header !== '') {
            return $header;
        }

        $bearer = trim((string) $request->bearerToken());

        return static::looksLikeApiKey($bearer) ? $bearer : null;
    }

    public static function looksLikeApiKey(?string $value): bool
    {
        return ! empty($value) && preg_match('/^ak_\d+_/', $value) === 1;
    }

    /**
     * A single response for every failure, so a caller cannot tell an unknown
     * key from a disabled, expired or revoked one.
     */
    protected function unauthorized()
    {
        return response()->json([
            'message' => 'Invalid credentials.',
            'status_code' => 401,
        ], 401);
    }
}
