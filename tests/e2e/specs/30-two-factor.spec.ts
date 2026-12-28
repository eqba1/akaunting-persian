import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { Browser, expect, Page, test } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures } from '../support/fixtures';
import { artisan, clearServerClock, setServerClock, userSecurity } from '../support/stack';
import { totp } from '../support/totp';

/**
 * Phase 3 — Google Authenticator (TOTP). The server clock is frozen per step, and codes are computed here
 * with an independent RFC 6238 implementation from the key the setup page shows.
 */
test.describe.configure({ mode: 'serial' });

// Aligned to a 30-second step, five seconds in. It starts ten minutes before real time: the steps below go
// up to T0 + 9 min 5 s, and the emergency step stores sessions_revoked_at at that frozen moment. Were it
// ahead of real time, every later sign-in of this user would be refused until real time caught up (seen in
// Phase 5, whose specs run after this one). Ten minutes back stays well inside the 120-minute session lifetime.
const T0 = Math.floor((Date.now() / 1000 - 10 * 60) / 30) * 30 + 5;

const state: { secret: string; recovery: string[] } = { secret: '', recovery: [] };

async function passwordStep(page: Page, email: string): Promise<void> {
    await login(page, email);
    await expect(page).toHaveURL(/\/auth\/two-factor$/);
}

async function submitCode(page: Page, code: string): Promise<void> {
    await page.getByTestId('two-factor-code').fill(code);
    await Promise.all([page.waitForLoadState('load'), page.getByTestId('two-factor-submit').click()]);
}

async function freshPage(browser: Browser): Promise<Page> {
    const context = await browser.newContext({ locale: 'fa-IR', timezoneId: 'Asia/Tehran' });
    return context.newPage();
}

test.afterAll(() => {
    clearServerClock();
});

test('admin enables two-factor with a locally rendered QR code and receives one-time recovery codes', async ({ page }) => {
    const f = fixtures();
    // Every request the browser makes, so we can prove the secret never leaves the application.
    const requests: Array<{ url: string; body: string }> = [];
    page.on('request', (r) => requests.push({ url: r.url(), body: r.postData() ?? '' }));

    setServerClock(T0);
    await login(page, f.users.alpha_admin.email);
    await page.goto(`/${f.companies.alpha.id}/auth/two-factor`);
    await expect(page.getByTestId('two-factor-status')).toHaveText('غیرفعال');

    await page.getByLabel('گذرواژه فعلی').fill('wrong-password');
    await page.getByTestId('two-factor-enable').click();
    await expect(page.getByTestId('two-factor-errors')).toContainText('گذرواژه نادرست است');

    await page.getByLabel('گذرواژه فعلی').fill(f.password);
    await page.getByTestId('two-factor-enable').click();
    await expect(page.getByTestId('two-factor-qr').locator('svg')).toBeVisible();
    state.secret = (await page.getByTestId('two-factor-manual-key').innerText()).replace(/\s+/g, '');
    expect(state.secret).toMatch(/^[A-Z2-7]{32}$/);

    await page.getByLabel('کد ۶ رقمی').fill(totp(state.secret, T0));
    await page.getByTestId('two-factor-confirm').click();

    const codes = page.getByTestId('two-factor-recovery-code');
    await expect(codes).toHaveCount(8);
    state.recovery = await codes.allInnerTexts();
    await expect(page.getByTestId('two-factor-panel')).toHaveAttribute('data-enabled', '1');

    // Shown once; the secret is never on the page again.
    await page.reload();
    await expect(page.getByTestId('two-factor-recovery-code')).toHaveCount(0);
    expect(await page.content()).not.toContain(state.secret);

    // The QR code is inline SVG (no image fetched from anywhere), and no request to another host carries
    // the secret. (The admin dashboard itself loads a promotional image from assets.akaunting.com; that
    // request is unrelated and is handled in the footer/promotions phase.)
    await expect(page.getByTestId('two-factor-qr').locator('img')).toHaveCount(0);
    const external = requests.filter((r) => !new URL(r.url).host.startsWith('localhost'));
    expect(external.filter((r) => r.url.includes(state.secret) || r.body.includes(state.secret))).toEqual([]);
    expect(external.map((r) => new URL(r.url).host).filter((h) => /qr|chart\.googleapis/i.test(h))).toEqual([]);

    const db = userSecurity(f.users.alpha_admin.email);
    expect(db.enabled).toBe(true);
    expect(db.secret_encrypted_at_rest).toBe(true);
    expect(db.recovery_codes_unused).toBe(8);
});

test('the password alone opens nothing and sets no remember-me cookie', async ({ browser }) => {
    const f = fixtures();
    const page = await freshPage(browser);
    setServerClock(T0 + 30);

    await page.goto('/auth/login');
    await page.getByPlaceholder('ایمیل').fill(f.users.alpha_admin.email);
    await page.getByPlaceholder('گذرواژه').fill(f.password);
    await page.getByText('مرا به خاطر بسپار').click();
    await Promise.all([page.waitForURL(/\/auth\/two-factor$/), page.locator('form button[type="submit"]').click()]);

    expect((await page.context().cookies()).some((c) => c.name.startsWith('remember_web'))).toBe(false);

    await page.goto(`/${f.companies.alpha.id}`);
    await expect(page).toHaveURL(/\/auth\/login/);
    await page.context().close();
});

test('wrong and expired codes are refused', async ({ browser }) => {
    const f = fixtures();
    const page = await freshPage(browser);
    setServerClock(T0 + 60);

    await passwordStep(page, f.users.alpha_admin.email);
    const wrong = totp(state.secret, T0 + 60) === '000000' ? '111111' : '000000';
    await submitCode(page, wrong);
    await expect(page.getByTestId('two-factor-errors')).toContainText('کد نادرست یا منقضی است');
    await expect(page).toHaveURL(/\/auth\/two-factor$/);

    // Six minutes later the pending sign-in has expired, even with a correct code.
    setServerClock(T0 + 60 + 6 * 60);
    await submitCode(page, totp(state.secret, T0 + 60 + 6 * 60));
    await expect(page).toHaveURL(/\/auth\/login/);
    await page.context().close();
});

test('a valid code signs in and the same code cannot be used again', async ({ browser }) => {
    const f = fixtures();
    const at = T0 + 7 * 60;
    setServerClock(at);

    const first = await freshPage(browser);
    await passwordStep(first, f.users.alpha_admin.email);
    await submitCode(first, totp(state.secret, at));
    await expect(first).toHaveURL(new RegExp(`/${f.companies.alpha.id}(/|$)`));
    await expect(first).toHaveTitle(/داشبورد/);

    const replay = await freshPage(browser);
    await passwordStep(replay, f.users.alpha_admin.email);
    await submitCode(replay, totp(state.secret, at));
    await expect(replay.getByTestId('two-factor-errors')).toContainText('کد نادرست یا منقضی است');

    setServerClock(at + 30);
    await submitCode(replay, totp(state.secret, at + 30));
    await expect(replay).toHaveTitle(/داشبورد/);

    await first.context().close();
    await replay.context().close();
});

test('a recovery code works exactly once', async ({ browser }) => {
    const f = fixtures();
    setServerClock(T0 + 8 * 60);

    const page = await freshPage(browser);
    await passwordStep(page, f.users.alpha_admin.email);
    await page.getByText('دسترسی به برنامه ندارم').click();
    await page.getByTestId('two-factor-recovery-input').fill(state.recovery[0]);
    await Promise.all([page.waitForLoadState('load'), page.getByTestId('two-factor-recovery-submit').click()]);
    await expect(page).toHaveTitle(/داشبورد/);

    const again = await freshPage(browser);
    await passwordStep(again, f.users.alpha_admin.email);
    await again.getByText('دسترسی به برنامه ندارم').click();
    await again.getByTestId('two-factor-recovery-input').fill(state.recovery[0]);
    await Promise.all([again.waitForLoadState('load'), again.getByTestId('two-factor-recovery-submit').click()]);
    await expect(again.getByTestId('two-factor-errors')).toBeVisible();

    expect(userSecurity(f.users.alpha_admin.email).recovery_codes_unused).toBe(7);
    await page.context().close();
    await again.context().close();
});

test('the emergency command needs --force, prints no secret, ends sessions and restores password sign-in', async ({ browser }) => {
    const f = fixtures();
    const email = f.users.alpha_admin.email;
    setServerClock(T0 + 9 * 60);

    // A device that is signed in before the command runs.
    const existing = await freshPage(browser);
    await passwordStep(existing, email);
    await submitCode(existing, totp(state.secret, T0 + 9 * 60));
    await expect(existing).toHaveTitle(/داشبورد/);

    // Non-interactive without --force: refused, nothing changes.
    let refused: { status?: number; stdout?: string } = {};
    try {
        artisan('security:2fa-disable', `--user=${email}`);
    } catch (e) {
        refused = e as { status?: number; stdout?: string };
    }
    expect(refused.status).toBe(1);
    expect(String(refused.stdout)).toContain('Re-run with --force');
    expect(userSecurity(email).enabled).toBe(true);

    setServerClock(T0 + 9 * 60 + 5);
    const output = artisan('security:2fa-disable', `--user=${email}`, '--force', '--reason=lost phone');
    expect(output).toContain(email);
    expect(output).toContain('Two-factor authentication disabled');
    expect(output).not.toContain(state.secret);
    state.recovery.forEach((code) => expect(output).not.toContain(code));

    const db = userSecurity(email);
    expect(db.enabled).toBe(false);
    expect(db.recovery_codes_unused).toBe(0);
    const audit = db.events.find((e) => e.event === 'emergency_disabled');
    expect(audit?.actor).toBe('cli');
    expect(audit?.detail).toContain('lost phone');

    // The previously signed-in device is signed out.
    await existing.goto(`/${f.companies.alpha.id}`);
    await expect(existing).toHaveURL(/\/auth\/login/);

    // The password alone signs in again.
    const fresh = await freshPage(browser);
    await login(fresh, email);
    await expect(fresh).toHaveTitle(/داشبورد/);

    await existing.context().close();
    await fresh.context().close();
});
