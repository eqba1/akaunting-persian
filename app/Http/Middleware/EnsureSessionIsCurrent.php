<?php

namespace App\Http\Middleware;

use App\Utilities\TwoFactor;
use Closure;
use Illuminate\Http\Request;

/**
 * Ends sessions that were authenticated before the account's last security change
 * (two-factor enabled or disabled, emergency disable, password reset).
 */
class EnsureSessionIsCurrent
{
    public function handle(Request $request, Closure $next)
    {
        if (! auth()->check() || ! $request->hasSession()) {
            return $next($request);
        }

        $user = auth()->user();
        $session = $request->session();
        $two_factor = app(TwoFactor::class);

        // Laravel restores a remembered user from the cookie without the login flow. That cookie is only issued
        // after a completed login (both factors) and every security change rotates its token, so a successful
        // cookie login counts as a fresh authentication.
        if (auth()->viaRemember() && ! $session->has(TwoFactor::SESSION_AUTHENTICATED_AT)) {
            $two_factor->markAuthenticated($session);
        }

        if ($two_factor->sessionIsValid($user, $session)) {
            return $next($request);
        }

        auth()->logout();
        $session->invalidate();
        $session->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => trans('two_factor.messages.session_revoked')], 401);
        }

        flash(trans('two_factor.messages.session_revoked'))->warning()->important();

        return redirect()->route('login');
    }
}
