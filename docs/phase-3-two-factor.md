# Phase 3 — Google Authenticator (TOTP two-factor authentication)

TOTP per RFC 6238 (HMAC-SHA1, 6 digits, 30-second step) — what Google Authenticator computes. Not
"sign in with Google" and not SMS. Two-factor settings belong to the **user**, not a company.

## 1. Why this is core, not a module

Modules are enabled per company and are loaded only after a company is identified. Sign-in happens
before any company is known, and a user can belong to several companies, so a per-company module
could not guard the login consistently. The feature is therefore a small set of core classes with
narrow hooks into the existing login, reset, registration and API Basic-auth paths.

## 2. What was added / changed

| Piece | Where |
|---|---|
| TOTP engine, setup, verification with replay guard, recovery codes, session revocation, audit | `app/Utilities/TwoFactor.php` |
| Tables `user_two_factor`, `user_two_factor_recovery_codes`, `user_security_events` | `database/migrations/2026_09_15_000000_core_two_factor.php`, `app/Models/Auth/*` |
| Settings | `config/two-factor.php` (window 1 step, challenge 5 min, 5 attempts per challenge, lock after 10 failures for 600 s, setup 15 min, 8 recovery codes) |
| Login no longer calls `auth()->attempt()` | `app/Http/Controllers/Auth/Login.php` |
| Second step page | `app/Http/Controllers/Auth/TwoFactorChallenge.php`, `resources/views/auth/two-factor/challenge.blade.php`, `routes/guest.php` |
| User settings (admin and portal) | `app/Http/Controllers/Auth/TwoFactorSettings.php`, `resources/views/auth/two-factor/{admin,portal,_panel}.blade.php`, `routes/admin.php`, `routes/portal.php`, profile menu (`ShowInProfile`) |
| Ends sessions older than the last security change | `app/Http/Middleware/EnsureSessionIsCurrent.php` (alias `auth.session.current` in `admin`, `wizard`, `portal`, `preview`, `common`) |
| Password reset / invitation registration | `Auth/Reset.php`, `Auth/Register.php` |
| API Basic auth refused for 2FA accounts | `app/Http/Middleware/AuthenticateOnceWithBasicAuth.php` |
| Emergency command | `app/Console/Commands/TwoFactorDisable.php` |
| Dependencies | `pragmarx/google2fa` ^8.0 (secret generation, HOTP), `bacon/bacon-qr-code` ^3.0 (local SVG QR) |

## 3. Sign-in flow

```
POST /auth/login (email, password, remember)
  Attempting event → provider->retrieveByCredentials + validateCredentials   (no login yet)
  wrong → Failed event (firewall) → generic failure
  disabled / no company → generic failure (unchanged behaviour, CWE-204)
  2FA enabled?
    no  → auth()->login(remember) → session marked authenticated → landing page
    yes → session()->regenerate() → pending challenge {user, remember, started_at, attempts, sha256(password hash)}
          → JSON redirect /auth/two-factor        (no auth, no remember-me cookie, no Login event)
POST /auth/two-factor (code | recovery_code)
  pending missing / older than 5 min / password changed / user disabled / 2FA off → back to login
  account locked (10 failures / 600 s) → refused even with a correct code
  TOTP: steps now−1..now+1, step must be > last_used_step, then conditional UPDATE … WHERE last_used_step < step
  recovery: bcrypt hash match, then UPDATE … WHERE used_at IS NULL
  failure → Failed event, audit, attempts+1 (5 → pending cleared, password again)
  success → auth()->login(remember) (session id migrated) → marked authenticated → customer portal or landing page
```

## 4. Sessions, remember-me and other devices

| Event | Effect |
|---|---|
| Enable (confirm) | `sessions_revoked_at = now`, remember token rotated; the confirming session is marked authenticated, all others end at their next request |
| Disable (password + code or recovery code) | same |
| Emergency command | same, actor `cli` |
| Password reset | same, for every user (with or without 2FA); 2FA users must still pass the second step |
| Remember-me cookie | only issued after both factors; a cookie login counts as fresh authentication because every change above rotates the token |

`sessions_revoked_at` and `pending_created_at` are **Unix seconds**, see §7.

## 5. Behaviour decisions (tested)

| Case | Behaviour |
|---|---|
| Customers | may enable 2FA in the portal (`/{company}/portal/two-factor`); challenge then redirects to the portal |
| Password reset of a 2FA account | resets the password, keeps 2FA, signs out other sessions, sends to the second step |
| Invitation registration | new users have no 2FA; session marked authenticated |
| API Basic auth | refused with `401 {"error":"two_factor_required"}` for 2FA accounts; API keys unaffected |
| Logout | unchanged (existing `Login::destroy`) |
| Secret exposure | encrypted at rest; shown **only** to the account owner on the setup page (QR + manual key, `Cache-Control: no-store`) until confirmed; never in logs, API responses, audit rows or command output |
| Recovery codes | shown once after confirm/regenerate (carried encrypted in the session for one page), stored as bcrypt hashes |

## 6. Emergency access

```bash
php artisan security:2fa-disable --user=<id-or-email> --reason="lost phone"
```

Prints the target (id, name, e-mail, enabled, company ids, 2FA status, unused recovery codes) — never the
secret — and asks for confirmation. Non-interactive runs require `--force`:

```bash
php artisan security:2fa-disable --user=<id-or-email> --force --reason="lost phone"
```

Exit codes: `0` done or nothing to do, `1` not found / declined / non-interactive without `--force`,
`2` missing `--user`. Effects: secret, pending setup and recovery codes removed, sessions and remember-me
tokens revoked, audit event `emergency_disabled` with `actor=cli` and `detail=os-user=…; reason=…`.

## 7. Defect found by the browser test and fixed

After enabling 2FA the browser was immediately signed out. The database showed a successful enable, but
`sessions_revoked_at` was saved as a local Asia/Tehran time. Akaunting switches PHP's timezone to the
company timezone only after identifying the company (`App\Utilities\Overrider`), and the session check runs
before that, so the same string was read as UTC — 3 h 30 min in the future — and the current session looked
older than the revocation. PHPUnit could not see it because the timezone never changes between requests there.

Fix: comparison times are stored as Unix seconds. Regression test:
`TwoFactorTest::testSessionRevocationDoesNotDependOnTheRequestTimezone` (writes in Asia/Tehran, checks in UTC
and America/Los_Angeles).

### Second defect found by the browser test

`security:2fa-disable` without `--force`, run through `docker compose exec -T` (no terminal), printed the
prompt, read end-of-file, and reported "Aborted. Nothing changed." with exit 1. Nothing was changed, but an
unattended run got a misleading "declined" instead of the documented refusal, and input piped into the
process could have answered the prompt. Symfony considers a process interactive unless `--no-interaction` is
passed, regardless of whether STDIN is a terminal (`stream_isatty(STDIN)` was `false`, `posix` loaded).

Fix: the command only prompts when its input stream is a terminal (Artisan's test harness, which answers
prompts itself, keeps prompting); otherwise it refuses with "Re-run with --force".

## 8. Activation and rollback

```bash
composer install --no-dev
```

```bash
php artisan migrate --force
```

Nothing is enabled for anyone until a user starts setup. Rollback: revert the code and run
`php artisan migrate:rollback --step=1`, which drops the TOTP tables (keeps `user_security_events`);
every account then signs in with the password alone. A single locked-out user: use §6.

## 9. Tests run and actual results

### PHPUnit (SQLite, controlled clock via `Date::setTestNow`)

```bash
docker run --rm -v "$PWD":/app -w /app akaunting-php:8.2 timeout 580 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage --filter 'TwoFactorTest|Auth\\UsersTest|ApiKeyTest'
```

| Run | Result |
|---|---|
| 1 | 34 tests: 1 failure (Laravel adds `no-cache, must-revalidate` beside `no-store`; test asserted the exact header), 1 error (`route('dashboard')` without `company_id` after sign-out) — test-side |
| 2 | 1 failure (asserted "no `<svg`" on a page whose layout has SVG icons), 1 error (guest redirect is produced by the exception handler, which `FeatureTestCase` disables) — test-side |
| 3 | **OK — 34 tests, 187 assertions** |
| 4 (Unix-seconds fix + timezone regression test) | **OK — 50 tests, 235 assertions** (filter also matched other `Auth` tests) |
| 5 (`TwoFactorTest` after the terminal-detection fix) | **OK — 17 tests, 170 assertions** |

`tests/Feature/Auth/TwoFactorTest.php` includes an independent RFC 6238 implementation checked against the RFC
Appendix B vector (T = 59 s → `287082`) and against the engine.

### Browser E2E (Chromium, MySQL 8.0, server clock frozen per step)

```bash
tests/e2e/node_modules/.bin/playwright test --config="$PWD/tests/e2e/playwright.config.ts" --global-timeout=590000
```

| Spec `30-two-factor` | Result |
|---|---|
| enable: wrong password refused; QR is inline SVG; key read from the page; code computed in Node (RFC 6238); 8 recovery codes shown once; secret not on the page after reload; no request to another host carries the secret; DB: enabled, encrypted at rest, 8 unused codes | passed |
| password alone → second-step page; no `remember_web_*` cookie; dashboard redirects to login | passed |
| wrong code refused; after 6 minutes a correct code is refused and the user is sent back to login | passed |
| valid code signs in; the same code in another browser is refused; next step's code accepted | passed |
| recovery code signs in once; reuse refused; 7 unused codes left | passed |
| emergency command: without `--force` and without a terminal → exit 1, "Re-run with --force", still enabled; with `--force` → output has the target and no secret or recovery codes; DB disabled, 0 codes, audit `emergency_disabled` by `cli` with reason; an already signed-in browser is signed out; password alone signs in | passed |

Earlier runs failed for: the timezone defect (§7), an over-broad "only localhost requests" assertion (the
dashboard loads a promotional image from `assets.akaunting.com`, unrelated to the QR code — noted for Phase 7),
and the terminal-detection defect (second part of §7). A run started while another command changed the shell's
working directory found no tests; Playwright is now always invoked with absolute paths.

Full suite run: **36 passed (2.7 min)** — Phase 0 (10), Phase 1 (11), Phase 2 (9), Phase 3 (6).
Reports: `storage/app/test-reports/phase3/e2e/`.

### Full PHPUnit suite

```bash
docker run --rm -v "$PWD":/app -w /app akaunting-php:8.2 timeout 2700 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage
```

**OK — 404 tests, 2276 assertions** (12:16; 387 before this phase). Log: `storage/app/test-reports/phase3/full.log`.

**Phase 3 exit criteria met:** targeted PHPUnit, real-browser E2E (36/36 including Phases 0–2) and the full suite pass.
