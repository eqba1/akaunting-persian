<?php

namespace App\Http\Controllers\Auth;

use App\Utilities\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;

/**
 * A user manages their own two-factor authentication. Every route acts on user() only;
 * nothing here can change another account.
 */
class TwoFactorSettings extends Controller
{
    public function show(Request $request)
    {
        $user = user();
        $two_factor = app(TwoFactor::class);
        $enabled = $two_factor->isEnabled($user);
        $pending = $enabled ? null : $two_factor->pendingSecret($user);

        $data = [
            'enabled' => $enabled,
            'confirmed_at' => $two_factor->record($user)?->confirmed_at,
            'remaining' => $enabled ? $two_factor->remainingRecoveryCodes($user) : 0,
            'pending' => $pending !== null,
            'qr' => $pending ? $two_factor->qrSvg($two_factor->otpauthUrl($user, $pending)) : null,
            'manual_key' => $pending ? trim(chunk_split($pending, 4, ' ')) : null,
            'recovery_codes' => $two_factor->pullRecoveryCodes($request->session()),
            'prefix' => $this->prefix($request),
        ];

        return response()
            ->view('auth.two-factor.' . ($user->isCustomer() ? 'portal' : 'admin'), $data)
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }

    public function enable(Request $request)
    {
        $request->validate(['password' => 'required|string']);

        if ($response = $this->refuseWrongPassword($request)) {
            return $response;
        }

        $two_factor = app(TwoFactor::class);

        if (! $two_factor->isEnabled(user())) {
            $two_factor->beginSetup(user());

            flash(trans('two_factor.messages.setup_started'))->info();
        }

        return $this->back($request);
    }

    public function confirm(Request $request)
    {
        $request->validate(['code' => 'required|string|max:20']);

        $two_factor = app(TwoFactor::class);
        $user = user();

        if ($two_factor->pendingSecret($user) === null) {
            return $this->back($request)->withErrors(['code' => trans('two_factor.errors.setup_expired')]);
        }

        $codes = $two_factor->confirmSetup($user, (string) $request->input('code'));

        if ($codes === null) {
            return $this->back($request)->withErrors(['code' => trans('two_factor.errors.code')]);
        }

        // Other sessions were revoked; this one just proved both factors.
        $two_factor->markAuthenticated($request->session());
        $two_factor->flashRecoveryCodes($request->session(), $codes);

        flash(trans('two_factor.messages.enabled'))->success();

        return $this->back($request);
    }

    public function cancel(Request $request)
    {
        app(TwoFactor::class)->cancelSetup(user());

        flash(trans('two_factor.messages.setup_cancelled'))->info();

        return $this->back($request);
    }

    public function regenerate(Request $request)
    {
        $request->validate(['password' => 'required|string', 'code' => 'required|string|max:20']);

        if ($response = $this->refuseWrongPassword($request) ?? $this->refuseWrongCode($request, false)) {
            return $response;
        }

        $two_factor = app(TwoFactor::class);
        $two_factor->flashRecoveryCodes($request->session(), $two_factor->regenerateRecoveryCodes(user()));

        flash(trans('two_factor.messages.regenerated'))->success();

        return $this->back($request);
    }

    public function disable(Request $request)
    {
        $request->validate(['password' => 'required|string', 'code' => 'required|string|max:40']);

        if ($response = $this->refuseWrongPassword($request) ?? $this->refuseWrongCode($request, true)) {
            return $response;
        }

        $two_factor = app(TwoFactor::class);
        $two_factor->disable(user(), 'web');
        $two_factor->markAuthenticated($request->session());

        flash(trans('two_factor.messages.disabled'))->success();

        return $this->back($request);
    }

    protected function refuseWrongPassword(Request $request)
    {
        if (Hash::check((string) $request->input('password'), user()->getAuthPassword())) {
            return null;
        }

        app(TwoFactor::class)->audit(user(), 'password_confirmation_failed');

        return $this->back($request)->withErrors(['password' => trans('two_factor.errors.password')]);
    }

    protected function refuseWrongCode(Request $request, bool $allow_recovery)
    {
        $two_factor = app(TwoFactor::class);
        $code = (string) $request->input('code');

        $passed = $two_factor->verifyCode(user(), $code)
            || ($allow_recovery && preg_match('/[A-Za-z]/', $code) && $two_factor->useRecoveryCode(user(), $code));

        return $passed ? null : $this->back($request)->withErrors(['code' => trans('two_factor.errors.code')]);
    }

    protected function prefix(Request $request): string
    {
        return user()->isCustomer() ? 'portal.two-factor' : 'two-factor';
    }

    protected function back(Request $request)
    {
        return redirect()->route($this->prefix($request) . '.show');
    }
}
