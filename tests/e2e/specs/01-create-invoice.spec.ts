import { expect, test } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures, latinDigits } from '../support/fixtures';

test('admin creates an invoice through the form and sees it in the list', async ({ page }) => {
    const f = fixtures();
    await login(page, f.users.alpha_admin.email);

    await page.goto(`/${f.companies.alpha.id}/sales/invoices/create`);
    await expect(page.getByPlaceholder('واردکردن تاریخ فاکتور')).toBeVisible();

    // The server proposes the next number; capture it to find the invoice afterwards.
    const number = await page.locator('input[name="document_number"]').inputValue();
    expect(number).not.toBe('');

    // Customer: open the contact picker and choose the fixture customer.
    await page.locator('button:has(.text-add-contact)').click();
    await page.locator('ul div', { hasText: /^مشتری آلفا$/ }).click();
    await expect(page.getByText('customer@alpha.e2e.test').first()).toBeVisible();

    // Item: add a line and pick the fixture item (price 1,000,000 Rial).
    await page.getByRole('button', { name: 'افزودن کالا' }).filter({ hasNot: page.locator('.text-add-contact') }).click();
    await page.getByText('خدمات مشاوره', { exact: true }).last().click();
    await expect(page.getByRole('row', { name: /خدمات مشاوره 1 ریال\s+\u200e?1,000,000 ریال\s+\u200e?1,000,000/ }).first()).toBeVisible();
    await expect(page.getByRole('row', { name: /جمع کل ریال\s+\u200e?1,000,000/ })).toBeVisible();

    await Promise.all([
        page.waitForURL(/\/sales\/invoices\/\d+$/, { timeout: 60_000 }),
        page.getByRole('button', { name: 'ذخیره کردن' }).click(),
    ]);

    const body = page.locator('body');
    await expect(body).toContainText(number);
    expect(latinDigits(await body.innerText())).toContain('1000000');

    // A new invoice is a draft; the default list tab shows only unpaid documents.
    await page.goto(`/${f.companies.alpha.id}/sales/invoices?list_records=all`);
    await expect(page.locator('body')).toContainText(number);
});
