import { test, expect } from '@playwright/test';
import { fixtures } from '../support/fixtures';
import { login } from '../support/auth';

test('API key list opens internal Persian documentation on desktop and mobile', async ({ page }, info) => {
    const f = fixtures();
    await login(page, f.users.alpha_admin.email);
    await page.goto(`/${f.companies.alpha.id}/settings/api-keys`);
    await page.getByRole('link', { name: 'مستندات API', exact: true }).click();
    await expect(page).toHaveURL(/\/settings\/api-keys\/documentation$/);
    const docs = page.getByTestId('api-documentation');
    await expect(docs).toContainText('X-API-Key');
    await expect(docs).toContainText('/api/ping');
    await expect(docs).toContainText('/api/documents');
    await expect(docs).not.toContainText(/ak_\d+_[a-zA-Z0-9]{20}/);
    for (const width of [1366, 900]) {
        await page.setViewportSize({ width, height: 900 });
        await page.reload();
        await expect(page.getByRole('link', { name: 'بازگشت به کلیدهای API' })).toBeVisible();
        expect(await docs.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
        await page.screenshot({ path: info.outputPath(`api-docs-${width}.png`), fullPage: true });
    }
    await page.getByRole('link', { name: 'بازگشت به کلیدهای API' }).click();
    await expect(page).toHaveURL(/\/settings\/api-keys$/);
});
