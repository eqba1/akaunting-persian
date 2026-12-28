<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * AuthenticateOnceWithDynamicApi — Dispatcher
 *
 * Detects credential type from the Authorization header and delegates
 * to the appropriate dedicated middleware:
 *
 *   Authorization: Bearer <token>  →  AuthenticateOnceWithOAuth::handle()
 *   Authorization: Basic <base64>  →  AuthenticateOnceWithBasicAuth::handle()
 *   (no header)                    →  401
 *
 * Auth logic lives in the dedicated classes — extend/fix them independently.
 */
class AuthenticateOnceWithDynamicApi
{
    public function __construct(
        private readonly AuthenticateOnceWithOAuth $oauthMiddleware,
        private readonly AuthenticateOnceWithBasicAuth $basicMiddleware,
        private readonly AuthenticateWithApiKey $apiKeyMiddleware,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $shouldLog = (bool) config('oauth.verbose_log', false) || ! app()->environment('production');

        // ── Company-scoped API key ────────────────────────────────────────────
        // Checked first: a key is recognisable on its own (X-API-Key, or a
        // Bearer token in the ak_ format) and must not be shadowed by the
        // OAuth-disabled shortcut below.
        if (AuthenticateWithApiKey::secretFrom($request) !== null) {
            return $this->apiKeyMiddleware->handle($request, $next);
        }

        // ── Basic auth, when the company has not turned it off ────────────────
        if (! $this->basicAuthIsAllowed()) {
            return response()->json([
                'message' => 'Invalid credentials.',
                'status_code' => 401,
            ], 401);
        }

        // Skip if OAuth module is disabled to avoid unnecessary processing; delegate to Basic Auth directly since it's simpler and more likely to be used without OAuth.
        if (! config('oauth.enabled', false)) {
            if ($shouldLog) {
                Log::debug('OAuth Dispatcher: OAuth disabled, using basic auth', [
                    'path' => $request->path(),
                    'method' => $request->method(),
                ]);
            }

            return $this->basicMiddleware->handle($request, function (Request $req) use ($next) {
                $req->attributes->set('auth_method', 'basic');

                return $next($req);
            });
        }

        $authorization = (string) $request->header('Authorization', '');

        if ($shouldLog) {
            Log::debug('OAuth Dispatcher: Authorization header detected', [
                'path' => $request->path(),
                'method' => $request->method(),
                'authorization_type' => preg_match('/^\s*(\w+)\s+/i', $authorization, $m) === 1 ? strtolower($m[1]) : 'none',
                'has_header' => $authorization !== '' ? 'yes' : 'no',
            ]);
        }

        // ── Bearer token → delegate to OAuth middleware ───────────────────────
        if (preg_match('/^\s*Bearer\s+/i', $authorization) === 1) {
            return $this->oauthMiddleware->handle($request, function (Request $req) use ($next) {
                $req->attributes->set('auth_method', 'oauth');

                return $next($req);
            });
        }

        // ── Basic credentials → delegate to Basic Auth middleware ─────────────
        if (preg_match('/^\s*Basic\s+/i', $authorization) === 1) {
            return $this->basicMiddleware->handle($request, function (Request $req) use ($next) {
                $req->attributes->set('auth_method', 'basic');

                return $next($req);
            });
        }

        // ── No Authorization header → 401 ─────────────────────────────────────
        $realm = config('app.name', 'Akaunting');

        return response()->json([
            'message'           => 'Unauthenticated.',
            'error'             => 'invalid_client',
            'error_description' => 'Authentication required. Use an API key or HTTP Basic credentials.',
        ], 401, [
            'WWW-Authenticate' => sprintf('Bearer realm="%s", Basic realm="%s"', $realm, $realm),
        ]);
    }

    /**
     * Whether email + password may still authenticate API requests.
     *
     * Basic credentials reach every company the user belongs to, so an install
     * that has moved to company-scoped keys can switch it off. Defaults to on,
     * which keeps existing integrations working.
     */
    protected function basicAuthIsAllowed(): bool
    {
        if (! function_exists('setting')) {
            return true;
        }

        try {
            return (bool) setting('api.basic_auth', true);
        } catch (\Throwable $e) {
            return true;
        }
    }
}
