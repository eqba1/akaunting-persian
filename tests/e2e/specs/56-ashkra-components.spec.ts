import { test, expect } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures } from '../support/fixtures';

// The kit: 46px fields with a 12px radius, pill buttons, and none of the old purple or lime.
const OLD = ['rgb(85, 88, 139)', 'rgb(109, 162, 82)', 'rgb(110, 161, 82)', 'rgb(65, 125, 244)'];

test('forms, lists and settings use the design kit controls', async ({ page }) => {
    await login(page, fixtures().users.alpha_admin.email);
    const base = `/${fixtures().companies.alpha.id}`;

    for (const path of ['/sales/invoices/create', '/banking/transactions/create?type=income', '/sales/customers/create',
        '/settings/company', '/settings/schedule', '/sales/invoices', '/common/reports', '/banking/transfers', '/cheques/cheques']) {
        await page.goto(base + path);
        await expect(page.locator('#main-body')).toBeVisible();
        const bad = await page.evaluate((old) => [...document.querySelectorAll('.main-content button, .main-content a, .main-content .vpd-icon-btn')]
            .filter((el) => (el as HTMLElement).offsetWidth && old.includes(getComputedStyle(el).backgroundColor))
            .map((el) => el.outerHTML.slice(0, 120)), OLD);
        expect(bad, path).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), path).toBe(true);
    }

    await page.goto(`${base}/sales/customers/create`);
    await expect(page.locator('input[name=name]')).toHaveCSS('border-top-left-radius', '12px');
    await expect(page.locator('input[name=name]')).toHaveCSS('height', '46px');
});

test('sign-in fits a phone', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 740 });
    await page.goto('/auth/login');
    await expect(page.getByPlaceholder('ایمیل')).toBeInViewport();
    await expect(page.locator('form button[type=submit]')).toBeInViewport();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});
