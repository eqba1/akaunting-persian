<?php

namespace App\Http\Controllers\Auth;

use App\Abstracts\Http\Controller;
use App\Http\Controllers\Auth\Concerns\RedirectsAfterLogin;
use App\Http\Requests\Auth\Login as Request;
use App\Utilities\TwoFactor;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Failed;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Support\Facades\Log;

class Login extends Controller
{
    use AuthenticatesUsers, RedirectsAfterLogin;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest', ['except' => 'destroy']);
    }

    public function create()
    {
        return view('auth.login.create');
    }

    public function store(Request $request)
    {
        $credentials = $request->only('email', 'password');
        $remember = (bool) $request->get('remember', false);
        $guard = config('auth.defaults.guard');
        $provider = auth()->guard()->getProvider();

        // Credentials are checked without logging in: an account with two-factor authentication must not
        // hold an authenticated session, remember-me cookie or Login event before the second step.
        event(new Attempting($guard, $credentials, $remember));

        $user = $provider->retrieveByCredentials($credentials);

        if (! $user || ! $provider->validateCredentials($user, $credentials)) {
            event(new Failed($guard, $user, $credentials));

            return $this->respondLoginFailed();
        }

        // Check if user is enabled
        if (! $user->enabled) {
            // Security (CWE-204): avoid distinct error messages that would
            // allow valid email enumeration. Log the real reason server-side
            // for administrators/auditing without leaking it to the client.
            Log::info('Login denied: account disabled', [
                'email' => $request->email,
            ]);

            return $this->respondLoginFailed();
        }

        $company = $this->firstEnabledCompany($user);

        // Logout if no company assigned
        if (! $company) {
            // Security (CWE-204): do not expose "no company" message to the
            // client; log it server-side instead.
            Log::info('Login denied: no company assigned', [
                'email' => $request->email,
            ]);

            return $this->respondLoginFailed();
        }

        $two_factor = app(TwoFactor::class);

        if ($two_factor->isEnabled($user)) {
            // New session id for the password-verified but not yet authenticated state.
            $request->session()->regenerate();

            $two_factor->startChallenge($request->session(), $user, $remember);

            return response()->json([
                'status' => null,
                'success' => true,
                'error' => false,
                'message' => '',
                'data' => null,
                'redirect' => route('login.two-factor'),
            ]);
        }

        auth()->login($user, $remember);

        $two_factor->markAuthenticated($request->session());

        return response()->json([
            'status' => null,
            'success' => true,
            'error' => false,
            'message' => trans('auth.login_redirect'),
            'data' => null,
            'redirect' => $this->loginRedirectUrl($user, $company),
        ]);
    }

    /**
     * Build the generic failed-login JSON response.
     *
     * Security (CWE-204): every rejected login returns the same message and
     * response shape so an unauthenticated attacker cannot distinguish
     * "email does not exist" from "disabled" or "no company" and enumerate
     * valid registered email addresses.
     */
    protected function respondLoginFailed()
    {
        return response()->json([
            'status' => null,
            'success' => false,
            'error' => true,
            'message' => trans('auth.failed'),
            'data' => null,
            'redirect' => null,
        ]);
    }

    public function destroy()
    {
        $this->logout();

        return redirect()->route('login');
    }

    public function logout()
    {
        auth()->logout();

        // Session destroy is required if stored in database
        if (config('session.driver') == 'database') {
            $request = app('Illuminate\Http\Request');

            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->getHandler()->destroy($request->session()->getId());
        }
    }
}
