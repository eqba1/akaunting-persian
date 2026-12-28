<?php

namespace Tests\Feature\Auth;

use App\Jobs\Common\CreateContact;
use App\Models\Auth\SecurityEvent;
use App\Models\Auth\TwoFactorAuthentication;
use App\Models\Auth\TwoFactorRecoveryCode;
use App\Models\Common\Contact;
use App\Utilities\Date;
use App\Utilities\TwoFactor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use PragmaRX\Google2FA\Google2FA;
use Tests\Feature\FeatureTestCase;

class TwoFactorTest extends FeatureTestCase
{
    protected const PASSWORD = '123456';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        // Controlled clock: 10 seconds into a 30-second step.
        Date::setTestNow(Date::createFromTimestamp(intdiv(1789300000, 30) * 30 + 10));
    }

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    /** RFC 6238 TOTP (SHA1, 6 digits, 30 s), written independently of the library the application uses. */
    public static function totp(string $secret, int $timestamp): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';

        foreach (str_split(strtoupper(preg_replace('/\s+/', '', $secret))) as $char) {
            $bits .= str_pad(decbin(strpos($alphabet, $char)), 5, '0', STR_PAD_LEFT);
        }

        $key = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $key .= chr(bindec($byte));
            }
        }

        $hash = hash_hmac('sha1', pack('N*', 0) . pack('N*', intdiv($timestamp, 30)), $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $value = ((ord($hash[$offset]) & 0x7f) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    protected function service(): TwoFactor
    {
        return app(TwoFactor::class);
    }

    /** @return array{0: string, 1: array<int, string>} secret and recovery codes */
    protected function enable($user = null): array
    {
        $user ??= $this->user;
        $secret = $this->service()->beginSetup($user);
        $codes = $this->service()->confirmSetup($user, self::totp($secret, Date::now()->getTimestamp()));

        $this->assertNotNull($codes);

        // The confirming code's step is spent; move to the next step for sign-in codes.
        $this->travel(30)->seconds();

        return [$secret, $codes];
    }

    protected function code(string $secret): string
    {
        return self::totp($secret, Date::now()->getTimestamp());
    }

    protected function signOut(): void
    {
        auth()->logout();
        $this->flushSession();
        app()->forgetInstance(TwoFactor::class);
    }

    protected function passwordStep($user = null, bool $remember = false)
    {
        $user ??= $this->user;

        return $this->post(route('login.store'), ['email' => $user->email, 'password' => self::PASSWORD, 'remember' => $remember ? '1' : null]);
    }

    // ----------------------------------------------------------------- engine

    public function testReferenceImplementationMatchesRfcVectorAndTheEngine(): void
    {
        // RFC 6238 Appendix B, SHA1 seed "12345678901234567890" at T = 59 s → 94287082 (8 digits).
        $seed = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', self::totp($seed, 59));
        $this->assertSame('287082', (string) (new Google2FA())->oathTotp($seed, intdiv(59, 30)));
    }

    // ------------------------------------------------------------------ setup

    public function testSetupStoresEncryptedSecretRendersLocalQrAndShowsRecoveryCodesOnce(): void
    {
        $this->loginAs()->post(route('two-factor.enable'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertNull(TwoFactorAuthentication::where('user_id', $this->user->id)->first());

        $this->loginAs()->post(route('two-factor.enable'), ['password' => self::PASSWORD])->assertRedirect(route('two-factor.show'));

        $secret = $this->service()->pendingSecret($this->user);
        $raw = DB::table('user_two_factor')->where('user_id', $this->user->id)->value('pending_secret');
        $this->assertStringNotContainsString($secret, $raw);

        $page = $this->loginAs()->get(route('two-factor.show'))->assertOk();
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $page->assertSee('<svg', false)->assertSee(trim(chunk_split($secret, 4, ' ')));
        Http::assertNothingSent();

        $this->loginAs()->post(route('two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($this->service()->isEnabled($this->user));

        $this->loginAs()->post(route('two-factor.confirm'), ['code' => $this->code($secret)])->assertRedirect(route('two-factor.show'));
        app()->forgetInstance(TwoFactor::class);
        $this->assertTrue($this->service()->isEnabled($this->user));

        $first = $this->loginAs()->get(route('two-factor.show'))->assertOk();
        preg_match_all('/data-testid="two-factor-recovery-code">([A-Z2-9]{5}-[A-Z2-9]{5})</', $first->getContent(), $shown);
        $this->assertCount(8, $shown[1]);
        // The admin layout has its own SVG icons: check that the QR code itself is gone.
        $first->assertDontSee($secret)->assertDontSee('data-testid="two-factor-qr"', false);

        $this->loginAs()->get(route('two-factor.show'))->assertOk()->assertDontSee($shown[1][0]);

        $stored = DB::table('user_two_factor')->where('user_id', $this->user->id)->value('secret');
        $this->assertStringNotContainsString($secret, $stored);
        foreach (DB::table('user_two_factor_recovery_codes')->pluck('code_hash') as $hash) {
            $this->assertStringNotContainsString(str_replace('-', '', $shown[1][0]), $hash);
        }

        $this->assertTrue(SecurityEvent::where('user_id', $this->user->id)->where('event', 'enabled')->exists());
    }

    public function testUnconfirmedSetupExpires(): void
    {
        $secret = $this->service()->beginSetup($this->user);

        $this->travel(16)->minutes();

        $this->loginAs()->post(route('two-factor.confirm'), ['code' => $this->code($secret)])->assertSessionHasErrors('code');
        $this->assertFalse($this->service()->isEnabled($this->user));
    }

    // ------------------------------------------------------------------ login

    public function testPasswordAloneDoesNotAuthenticateOrRemember(): void
    {
        $this->enable();

        $response = $this->passwordStep(null, true)->assertOk()->assertJson(['redirect' => route('login.two-factor')]);

        $this->assertGuest();
        $response->assertCookieMissing(auth()->guard()->getRecallerName());

        // The redirect of an unauthenticated request is produced by the exception handler.
        $this->withExceptionHandling();
        $this->get(route('dashboard', ['company_id' => company_id()]))->assertRedirect(route('login'));
    }

    public function testValidCodeCompletesLoginAndHonoursRemember(): void
    {
        [$secret] = $this->enable();

        $this->passwordStep(null, true);

        $response = $this->post(route('login.two-factor.store'), ['code' => $this->code($secret)]);

        $response->assertRedirect()->assertCookie(auth()->guard()->getRecallerName());
        $this->assertAuthenticatedAs($this->user);
        $this->assertIsInt(session(TwoFactor::SESSION_AUTHENTICATED_AT));
    }

    public function testWrongExpiredAndReusedCodesAreRefused(): void
    {
        [$secret] = $this->enable();

        $this->passwordStep();
        $this->post(route('login.two-factor.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->travel(6)->minutes();
        $this->post(route('login.two-factor.store'), ['code' => $this->code($secret)])->assertRedirect(route('login'));
        $this->assertGuest();

        $this->passwordStep();
        $code = $this->code($secret);
        $this->post(route('login.two-factor.store'), ['code' => $code])->assertRedirect();
        $this->assertAuthenticatedAs($this->user);

        $this->signOut();
        $this->passwordStep();
        $this->post(route('login.two-factor.store'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->travel(30)->seconds();
        $this->post(route('login.two-factor.store'), ['code' => $this->code($secret)])->assertRedirect();
        $this->assertAuthenticatedAs($this->user);
    }

    public function testAttemptsPerChallengeAndPerAccountAreLimited(): void
    {
        [$secret] = $this->enable();

        $this->passwordStep();
        for ($i = 0; $i < 4; $i++) {
            $this->post(route('login.two-factor.store'), ['code' => '000000'])->assertRedirect(route('login.two-factor'));
        }
        $this->post(route('login.two-factor.store'), ['code' => '000000'])->assertRedirect(route('login'));
        $this->get(route('login.two-factor'))->assertRedirect(route('login'));

        // Five more failures on a new challenge reach the account lock (10).
        $this->passwordStep();
        for ($i = 0; $i < 4; $i++) {
            $this->post(route('login.two-factor.store'), ['code' => '000000']);
        }
        $this->passwordStep();
        $this->post(route('login.two-factor.store'), ['code' => '000000']);
        $this->post(route('login.two-factor.store'), ['code' => $this->code($secret)])
            ->assertSessionHasErrors(['code' => trans('two_factor.errors.locked', ['seconds' => 600])]);
        $this->assertGuest();
    }

    public function testRecoveryCodeWorksExactlyOnce(): void
    {
        [, $codes] = $this->enable();

        $this->passwordStep();
        $this->post(route('login.two-factor.store'), ['recovery_code' => strtolower($codes[0])])->assertRedirect();
        $this->assertAuthenticatedAs($this->user);
        $this->assertSame(7, $this->service()->remainingRecoveryCodes($this->user));

        $this->signOut();
        $this->passwordStep();
        $this->post(route('login.two-factor.store'), ['recovery_code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function testEnablingEndsOtherSessionsButKeepsTheConfirmingOne(): void
    {
        $before = Date::now()->getTimestamp() - 60;

        $this->loginAs()->post(route('two-factor.enable'), ['password' => self::PASSWORD]);
        $secret = $this->service()->pendingSecret($this->user);
        $this->loginAs()->post(route('two-factor.confirm'), ['code' => $this->code($secret)]);

        // The confirming session stays valid.
        $this->loginAs()->get(route('two-factor.show'))->assertOk();

        // Another device, authenticated before, is signed out.
        $this->loginAs()->withSession([TwoFactor::SESSION_AUTHENTICATED_AT => $before])->get(route('dashboard', ['company_id' => company_id()]))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function testSessionRevocationDoesNotDependOnTheRequestTimezone(): void
    {
        // Akaunting applies the company timezone only after identifying the company, so the check that ends
        // old sessions can run in a different timezone than the request that revoked them.
        $original = date_default_timezone_get();

        try {
            date_default_timezone_set('Asia/Tehran');
            $this->loginAs()->post(route('two-factor.enable'), ['password' => self::PASSWORD]);
            $secret = $this->service()->pendingSecret($this->user);
            $this->loginAs()->post(route('two-factor.confirm'), ['code' => $this->code($secret)])->assertRedirect(route('two-factor.show'));
            $authenticated_at = session(TwoFactor::SESSION_AUTHENTICATED_AT);

            date_default_timezone_set('UTC');
            app()->forgetInstance(TwoFactor::class);

            $this->assertTrue($this->service()->sessionIsValid($this->user, app('session.store')));
            $this->assertSame($authenticated_at, session(TwoFactor::SESSION_AUTHENTICATED_AT));

            date_default_timezone_set('America/Los_Angeles');
            $this->loginAs()->get(route('two-factor.show'))->assertOk()->assertSee('data-testid="two-factor-recovery-code"', false);
        } finally {
            date_default_timezone_set($original);
        }
    }

    public function testPasswordResetStillRequiresTheSecondFactorAndEndsOtherSessions(): void
    {
        [$secret] = $this->enable();
        $old_remember = DB::table('users')->where('id', $this->user->id)->value('remember_token');

        $token = Password::broker()->createToken($this->user);

        $this->post(route('reset.store'), [
            'token' => $token,
            'email' => $this->user->email,
            'password' => 'N3w-password!',
            'password_confirmation' => 'N3w-password!',
        ])->assertOk()->assertJson(['redirect' => route('login.two-factor')]);

        $this->assertGuest();
        $this->assertNotSame($old_remember, DB::table('users')->where('id', $this->user->id)->value('remember_token'));
        $this->assertTrue($this->service()->isEnabled($this->user->fresh()));
        $this->assertTrue(SecurityEvent::where('user_id', $this->user->id)->where('event', 'password_reset')->exists());

        $this->post(route('login.two-factor.store'), ['code' => $this->code($secret)])->assertRedirect();
        $this->assertAuthenticatedAs($this->user);
    }

    public function testCustomersUseTwoFactorFromThePortal(): void
    {
        $customer = Contact::customer()->first()->user;

        $this->loginAs($customer)->get(route('portal.two-factor.show'))->assertOk();
        $this->loginAs($customer)->post(route('portal.two-factor.enable'), ['password' => self::PASSWORD])->assertRedirect(route('portal.two-factor.show'));
        $secret = $this->service()->pendingSecret($customer);
        $this->loginAs($customer)->post(route('portal.two-factor.confirm'), ['code' => $this->code($secret)])->assertRedirect(route('portal.two-factor.show'));

        $this->signOut();
        $this->travel(30)->seconds();

        $this->passwordStep($customer)->assertJson(['redirect' => route('login.two-factor')]);
        $this->post(route('login.two-factor.store'), ['code' => $this->code($secret)])
            ->assertRedirect(route('portal.dashboard', ['company_id' => company_id()]));
    }

    public function testApiBasicAuthIsRefusedForTwoFactorAccounts(): void
    {
        $this->withExceptionHandling();

        $headers = ['Authorization' => 'Basic ' . base64_encode($this->user->email . ':' . self::PASSWORD)];

        $this->withHeaders($headers)->getJson(route('api.ping'))->assertJsonMissing(['error' => 'two_factor_required']);

        $this->enable();
        auth()->forgetGuards();

        $this->withHeaders($headers)->getJson(route('api.ping'))->assertStatus(401)->assertJson(['error' => 'two_factor_required']);
    }

    public function testDisablingNeedsPasswordAndCodeAndRegeneratingReplacesCodes(): void
    {
        [$secret, $codes] = $this->enable();
        $this->loginAs()->withSession([TwoFactor::SESSION_AUTHENTICATED_AT => Date::now()->getTimestamp()]);

        $this->loginAs()->post(route('two-factor.regenerate'), ['password' => self::PASSWORD, 'code' => $this->code($secret)])->assertRedirect(route('two-factor.show'));
        $this->travel(30)->seconds();

        $this->loginAs()->delete(route('two-factor.disable'), ['password' => 'wrong', 'code' => $this->code($secret)])->assertSessionHasErrors('password');
        $this->loginAs()->delete(route('two-factor.disable'), ['password' => self::PASSWORD, 'code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertTrue($this->service()->isEnabled($this->user));

        $this->loginAs()->delete(route('two-factor.disable'), ['password' => self::PASSWORD, 'code' => $this->code($secret)])->assertRedirect(route('two-factor.show'));
        app()->forgetInstance(TwoFactor::class);
        $this->assertFalse($this->service()->isEnabled($this->user));
        $this->assertSame(0, TwoFactorRecoveryCode::where('user_id', $this->user->id)->count());
    }

    // --------------------------------------------------------- emergency command

    public function testEmergencyCommandRequiresATargetAndConfirmation(): void
    {
        [$secret] = $this->enable();

        $this->artisan('security:2fa-disable')->assertExitCode(2);
        $this->artisan('security:2fa-disable', ['--user' => 'nobody@example.test'])->assertExitCode(1);

        $this->artisan('security:2fa-disable', ['--user' => $this->user->email])
            ->expectsOutputToContain($this->user->email)
            ->expectsConfirmation('Disable two-factor authentication for ' . $this->user->email . ' (#' . $this->user->id . ')?', 'no')
            ->assertExitCode(1);

        $this->artisan('security:2fa-disable', ['--user' => (string) $this->user->id, '--no-interaction' => true])
            ->expectsOutputToContain('Re-run with --force')
            ->assertExitCode(1);

        app()->forgetInstance(TwoFactor::class);
        $this->assertTrue($this->service()->isEnabled($this->user));
    }

    public function testEmergencyCommandDisablesRevokesAndAuditsWithoutPrintingSecrets(): void
    {
        [$secret] = $this->enable();
        $old_remember = DB::table('users')->where('id', $this->user->id)->value('remember_token');
        $session_before = Date::now()->getTimestamp() - 5;

        $this->travel(1)->seconds();

        $this->artisan('security:2fa-disable', ['--user' => $this->user->email, '--force' => true, '--reason' => 'lost phone'])
            ->expectsOutputToContain('Two-factor authentication disabled for ' . $this->user->email)
            ->doesntExpectOutputToContain($secret)
            ->assertExitCode(0);

        app()->forgetInstance(TwoFactor::class);
        $this->assertFalse($this->service()->isEnabled($this->user));
        $this->assertSame(0, TwoFactorRecoveryCode::where('user_id', $this->user->id)->count());
        $this->assertNotSame($old_remember, DB::table('users')->where('id', $this->user->id)->value('remember_token'));

        $event = SecurityEvent::where('user_id', $this->user->id)->where('event', 'emergency_disabled')->firstOrFail();
        $this->assertSame('cli', $event->actor);
        $this->assertStringContainsString('lost phone', $event->detail);

        // An existing session ends; the password alone signs in again.
        $this->loginAs()->withSession([TwoFactor::SESSION_AUTHENTICATED_AT => $session_before])->get(route('dashboard', ['company_id' => company_id()]))->assertRedirect(route('login'));
        $this->signOut();
        $this->passwordStep()->assertJsonMissing(['redirect' => route('login.two-factor')]);
        $this->assertAuthenticatedAs($this->user);

        $this->artisan('security:2fa-disable', ['--user' => $this->user->email, '--force' => true])
            ->expectsOutputToContain('Nothing changed')
            ->assertExitCode(0);
    }

    public function testSecondCustomerCannotReachAnotherUsersSettings(): void
    {
        $this->enable();

        $other = $this->dispatch(new CreateContact([
            'type' => 'customer', 'name' => 'Other', 'email' => 'other-2fa@example.test', 'currency_code' => 'USD',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'company_id' => company_id(), 'enabled' => '1', 'create_user' => 'true',
        ]))->user;

        $this->loginAs($other)->get(route('portal.two-factor.show'))->assertOk()->assertSee('data-enabled="0"', false);
        $this->loginAs($other)->delete(route('portal.two-factor.disable'), ['password' => self::PASSWORD, 'code' => '123456']);

        app()->forgetInstance(TwoFactor::class);
        $this->assertTrue($this->service()->isEnabled($this->user));
    }
}
