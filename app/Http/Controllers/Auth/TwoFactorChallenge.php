<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Concerns\RedirectsAfterLogin;
use App\Utilities\TwoFactor;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;

/** The second step of signing in. Nobody is authenticated until it succeeds. */
class TwoFactorChallenge extends Controller
{
    use RedirectsAfterLogin;

    public function create(Request $request)
    {
        if (! app(TwoFactor::class)->pendingChallenge($request->session())) {
            flash(trans('two_factor.errors.challenge_expired'))->warning();

            return redirect()->route('login');
        }

        return response()
            ->view('auth.two-factor.challenge')
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request)
    {
        $request->validate([
            'code' => 'nullable|string|max:20',
            'recovery_code' => 'nullable|string|max:40',
        ]);

        $two_factor = app(TwoFactor::class);
        $session = $request->session();
        $pending = $two_factor->pendingChallenge($session);

        if (! $pending) {
            flash(trans('two_factor.errors.challenge_expired'))->warning();

            return redirect()->route('login');
        }

        $user = $pending['user'];
        $lock = 'two-factor-challenge:' . $user->id;

        if (RateLimiter::tooManyAttempts($lock, (int) config('two-factor.lock_after'))) {
            return redirect()->route('login.two-factor')->withErrors([
                'code' => trans('two_factor.errors.locked', ['seconds' => RateLimiter::availableIn($lock)]),
            ]);
        }

        $recovery = trim((string) $request->input('recovery_code', ''));

        $passed = $recovery !== ''
            ? $two_factor->useRecoveryCode($user, $recovery)
            : $two_factor->verifyCode($user, (string) $request->input('code', ''));

        if (! $passed) {
            RateLimiter::hit($lock, (int) config('two-factor.lock_seconds'));

            // Lets the firewall count second-step failures like password failures.
            event(new Failed(config('auth.defaults.guard'), $user, ['email' => $user->email]));

            $two_factor->audit($user, 'challenge_failed');

            if ($two_factor->recordFailedChallenge($session) >= (int) config('two-factor.challenge_attempts')) {
                $two_factor->clearChallenge($session);

                flash(trans('two_factor.errors.too_many_attempts'))->error();

                return redirect()->route('login');
            }

            return redirect()->route('login.two-factor')->withErrors(['code' => trans('two_factor.errors.code')]);
        }

        RateLimiter::clear($lock);
        $two_factor->clearChallenge($session);

        $company = $this->firstEnabledCompany($user);

        if (! $company) {
            flash(trans('auth.failed'))->error();

            return redirect()->route('login');
        }

        // login() migrates the session to a new id (session fixation).
        auth()->login($user, $pending['remember']);

        $two_factor->markAuthenticated($session);

        return redirect()->to($this->loginRedirectUrl($user, $company));
    }
}
