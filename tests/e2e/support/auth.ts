import { expect, Page } from '@playwright/test';
import { fixtures } from './fixtures';

/** Logs in through the real login form and waits for the post-login redirect. */
export async function login(page: Page, email: string, password = fixtures().password): Promise<void> {
    await page.goto('/auth/login');
    await page.getByPlaceholder('ایمیل').fill(email);
    await page.getByPlaceholder('گذرواژه').fill(password);
    await Promise.all([
        page.waitForURL((url) => !url.pathname.startsWith('/auth/login'), { timeout: 60_000 }),
        page.locator('form button[type="submit"]').click(),
    ]);
    await expect(page).not.toHaveURL(/\/auth\/login/);
}
