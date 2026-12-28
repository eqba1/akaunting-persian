import { test, expect } from '@playwright/test';
import { fixtures } from '../support/fixtures';
import { login } from '../support/auth';

test('Persian money has a spaced unit on the left and preserves the numeric model', async ({ page }, info) => {
    const f = fixtures();
    await login(page, f.users.alpha_admin.email);
    // Edit only in the browser; do not save or alter any financial record.
    await page.goto(`/${f.companies.alpha.id}/sales/invoices/${f.invoices.alpha_irt.id}/edit`);
    const price = page.locator('#items input.input-money:not([disabled])').first();
    await expect(price).toBeVisible();
    await price.click();
    await price.press('ControlOrMeta+A');
    await price.press('Backspace');
    await price.pressSequentially('79900000');
    await price.press('Tab');
    await expect(price).toHaveValue('تومان\u00a0\u200e79,900,000');
    await expect(price).toHaveAttribute('dir', 'ltr');
    await expect(price).toHaveCSS('direction', 'ltr');
    await page.screenshot({ path: info.outputPath('toman-input.png'), fullPage: true });
    // Replace the transport itself: capture FormData without a network request or a DB write.
    await page.evaluate(() => {
        (window as any).axios.defaults.adapter = (config: any) => {
            (window as any).__testedPrice = config.data.get('items[0][price]');
            return Promise.reject({ response: { status: 422, data: { message: 'Test: transport disabled', errors: {} } } });
        };
    });
    await page.getByRole('button', { name: 'ذخیره کردن' }).click();
    await expect.poll(() => page.evaluate(() => (window as any).__testedPrice)).toBe('79900000');
    await page.goto(`/${f.companies.alpha.id}/auth/two-factor`);
    await expect(page.locator('body')).toContainText('Google Authenticator');
});
