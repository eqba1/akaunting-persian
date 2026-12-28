import { expect, test } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures, latinDigits } from '../support/fixtures';

/**
 * Phase 0 baseline: the flows every later phase depends on, against the real
 * Laravel app, MySQL and a fresh fixed dataset.
 */
test.describe('baseline', () => {
    test('admin logs in and sees the Jalali RTL dashboard', async ({ page }) => {
        const f = fixtures();
        await login(page, f.users.alpha_admin.email);

        await expect(page).toHaveURL(new RegExp(`/${f.companies.alpha.id}(/|$)`));
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expect(page.locator('html')).toHaveAttribute('lang', /fa/);
        await expect(page).toHaveTitle(/داشبورد/);
        await expect(page.getByRole('navigation').getByText(f.companies.alpha.name).first()).toBeVisible();
        // The default range is the Jalali fiscal year 1405 rendered with Persian digits
        // (Phase 5 moved it from the old picker's input to the range picker's trigger).
        await expect(page.getByTestId('date-range-value')).toHaveText('۱۴۰۵/۰۱/۰۱ ~ ۱۴۰۵/۱۲/۲۹');
    });

    test('wrong password is rejected without revealing why', async ({ page }) => {
        const f = fixtures();
        await page.goto('/auth/login');
        await page.getByPlaceholder('ایمیل').fill(f.users.alpha_admin.email);
        await page.getByPlaceholder('گذرواژه').fill('not-the-password');
        const response = page.waitForResponse((r) => r.url().includes('/auth/login') && r.request().method() === 'POST');
        await page.locator('form button[type="submit"]').click();
        const json = await (await response).json();
        expect(json.success).toBe(false);
        await expect(page).toHaveURL(/\/auth\/login/);
    });

    test('customer opens an invoice from its signed link without logging in', async ({ page }) => {
        const invoice = fixtures().invoices.alpha_sent;
        const response = await page.goto(invoice.signed_url);
        expect(response?.status()).toBe(200);
        await expect(page.locator('body')).toContainText(invoice.number);
        expect(latinDigits(await page.locator('body').innerText())).toContain('2000000');
    });

    test('a tampered signature is refused', async ({ page }) => {
        const invoice = fixtures().invoices.alpha_sent;
        const response = await page.goto(invoice.signed_url.replace(/signature=[0-9a-f]{4}/, 'signature=0000'));
        expect(response?.status()).toBe(403);
        await expect(page.locator('body')).not.toContainText(invoice.number);
    });

    test('customer sees own invoice in the portal', async ({ page }) => {
        const f = fixtures();
        await login(page, f.users.alpha_customer.email);
        await expect(page).toHaveURL(new RegExp(`/${f.companies.alpha.id}/portal`));

        const response = await page.goto(f.invoices.alpha_partial.portal_url);
        expect(response?.status()).toBe(200);
        await expect(page.locator('body')).toContainText(f.invoices.alpha_partial.number);
    });
});

test.describe('company isolation', () => {
    test('admin of company alpha cannot open company beta invoice', async ({ page }) => {
        const f = fixtures();
        const beta = f.invoices.beta_sent;
        await login(page, f.users.alpha_admin.email);

        // Positive control: own invoice is reachable in the same session.
        expect((await page.goto(f.invoices.alpha_sent.admin_url))?.status()).toBe(200);

        // Beta's invoice under beta's company prefix: not a company of this user.
        await page.goto(beta.admin_url);
        await expect(page.locator('body')).not.toContainText('5,432,100');
        await expect(page.locator('body')).not.toContainText('مشتری بتا');
        expect(latinDigits(await page.locator('body').innerText())).not.toContain('5432100');
        expect(page.url()).not.toBe(beta.admin_url);

        // Beta's invoice id under alpha's prefix: the company scope hides the record and the
        // exception handler redirects to alpha's own invoice list with a warning.
        await page.goto(`/${f.companies.alpha.id}/sales/invoices/${beta.id}`);
        await expect(page).toHaveURL(new RegExp(`/${f.companies.alpha.id}/sales/invoices$`));
        await expect(page.getByRole('alert').first()).toBeVisible();
        expect(latinDigits(await page.locator('body').innerText())).not.toContain('5432100');
    });

    test('customer of alpha cannot reach beta invoice in the portal', async ({ page }) => {
        const f = fixtures();
        const beta = f.invoices.beta_sent;
        await login(page, f.users.alpha_customer.email);

        await page.goto(`/${f.companies.alpha.id}/portal/invoices/${beta.id}`);
        await expect(page).toHaveURL(new RegExp(`/${f.companies.alpha.id}/portal/invoices$`));
        await expect(page.getByRole('alert').first()).toBeVisible();
        expect(latinDigits(await page.locator('body').innerText())).not.toContain('5432100');

        await page.goto(beta.portal_url);
        expect(page.url()).not.toBe(beta.portal_url);
        expect(latinDigits(await page.locator('body').innerText())).not.toContain('5432100');
    });

    test('a signed link cannot be moved to another company or invoice', async ({ page }) => {
        const f = fixtures();
        const beta = f.invoices.beta_sent;

        // Beta's signature presented for alpha's company prefix.
        const moved = await page.goto(beta.signed_url.replace(`/${beta.company_id}/signed/`, `/${f.companies.alpha.id}/signed/`));
        expect(moved?.status()).toBe(403);

        // Alpha's signature reused for beta's invoice id.
        const alpha = f.invoices.alpha_sent;
        const swapped = await page.goto(alpha.signed_url.replace(`/invoices/${alpha.id}?`, `/invoices/${beta.id}?`));
        expect(swapped?.status()).toBe(403);
        expect(latinDigits(await page.locator('body').innerText())).not.toContain('5432100');
    });

    test('restricted user can read invoices but cannot open the create form', async ({ page }) => {
        const f = fixtures();
        await login(page, f.users.alpha_restricted.email);

        expect((await page.goto(f.invoices.alpha_sent.admin_url))?.status()).toBe(200);
        const create = await page.goto(`/${f.companies.alpha.id}/sales/invoices/create`);
        expect(create?.status()).toBe(403);
    });
});
