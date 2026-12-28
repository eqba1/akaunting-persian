import { test, expect } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures } from '../support/fixtures';

test('Persian settings, reports and sidebar version on wide and narrow desktops', async ({ page }, info) => {
    const f = fixtures();
    await login(page, f.users.alpha_admin.email);
    const base = `/${f.companies.alpha.id}`;
    for (const path of ['/settings/default', '/common/reports', '/sales/invoices', '/auth/users', '/common/companies']) {
        await page.goto(base + path);
        await expect(page.locator('body')).not.toContainText(/Income Summary|Expense Summary|Income vs Expense|Profit & Loss|Tax Summary|reports\.balance_sheet|demo\.reports\.|Iranian Toman|Double-Entry|Learn more/);
        const version = page.getByTestId('sidebar-version');
        await expect(version).toHaveCount(1);
        await expect(version).toContainText('۳.۲.۲');
        await expect(page.locator('.js-menu').getByTestId('sidebar-version')).toBeVisible();
        const box = await version.boundingBox();
        expect(box!.y).toBeGreaterThan(600);
        await page.screenshot({ path: info.outputPath(path.replaceAll('/', '-') + '.png'), fullPage: true });
    }
    await page.goto(base + '/common/reports');
    await expect(page.locator('body')).toContainText('خلاصه درآمد');
    await expect(page.locator('body')).toContainText('ترازنامه');
    await expect(page.locator('.js-menu')).toContainText('کالاها');
    await expect(page.locator('.js-menu')).not.toContainText('موارد');
    await page.setViewportSize({ width: 900, height: 844 });
    await expect(page.locator('.js-menu').getByTestId('sidebar-version')).toBeVisible();
    await expect(page.locator('.js-menu')).toBeInViewport({ ratio: 1 });
    await expect(page.getByTestId('sidebar-version')).toBeInViewport({ ratio: 1 });
    await page.screenshot({ path: info.outputPath('sidebar-narrow.png'), fullPage: true });
});

test('the Apps marketplace and every visible link to it are disabled', async ({ page }, info) => {
    const f = fixtures();
    await login(page, f.users.alpha_admin.email);
    const base = `/${f.companies.alpha.id}`;

    await page.goto(`${base}/dashboard`);
    await expect(page.locator('a[href*="/apps"]')).toHaveCount(0);
    await expect(page.locator('.js-menu')).not.toContainText('برنامه‌ها');

    const blocked = await page.request.get(`${base}/apps/home`);
    expect(blocked.status()).toBe(404);

    await page.goto(`${base}/wizard/finish`);
    await expect(page.locator('a[href*="/apps"]')).toHaveCount(0);
    await expect(page.locator('body')).not.toContainText('برنامه‌های توصیه شده');
    await page.screenshot({ path: info.outputPath('apps-marketplace-disabled.png'), fullPage: true });
});
