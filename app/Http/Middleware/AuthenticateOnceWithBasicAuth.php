<?php
 
namespace App\Http\Middleware;
 
use Illuminate\Support\Facades\Auth;
 
class AuthenticateOnceWithBasicAuth
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, $next)
    {
        if ($response = Auth::onceBasic()) {
            return $response;
        }

        // A password alone must not open an account that requires a second factor; such accounts use API keys.
        if (app(\App\Utilities\TwoFactor::class)->isEnabled(Auth::user())) {
            return response()->json([
                'error' => 'two_factor_required',
                'message' => trans('two_factor.errors.basic_auth'),
            ], 401);
        }

        return $next($request);
    }
}