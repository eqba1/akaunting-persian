import { expect, Page, test } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures } from '../support/fixtures';

/**
 * Phase 8: random, never-repeating invoice numbers (modules/InvoiceNumbers).
 * The numbers are proposed by the server; the test only relies on their shape and on the rules:
 * random proposals, a saved number is reserved, a deleted invoice's number is refused.
 */
test.describe.configure({ mode: 'serial' });

const alpha = () => fixtures().companies.alpha.id;
const createPath = () => `/${alpha()}/sales/invoices/create`;
const settingsPath = () => `/${alpha()}/invoice-numbers/settings`;

const USED_ERROR = 'این شماره فاکتور قبلاً استفاده شده است';

async function proposedNumber(page: Page): Promise<string> {
    await page.goto(createPath());
    const input = page.locator('input[name="document_number"]');
    await expect(input).toBeVisible();

    return input.inputValue();
}

/** Fills customer and one line exactly like the Phase 0 invoice spec, then saves. */
async function fillInvoice(page: Page): Promise<void> {
    await page.locator('button:has(.text-add-contact)').click();
    await page.locator('ul div', { hasText: /^مشتری آلفا$/ }).click();
    await expect(page.getByText('customer@alpha.e2e.test').first()).toBeVisible();

    await page.getByRole('button', { name: 'افزودن کالا' }).filter({ hasNot: page.locator('.text-add-contact') }).click();
    await page.getByText('خدمات مشاوره', { exact: true }).last().click();
    await expect(page.getByRole('row', { name: /جمع کل 1,000,000ریال/ })).toBeVisible();
}

async function setMode(page: Page, random: boolean): Promise<void> {
    await page.goto(settingsPath());
    const form = page.getByTestId('invoice-numbers-settings');
    const checkbox = form.getByLabel('شماره فاکتورها تصادفی باشند');

    if ((await checkbox.isChecked()) !== random) {
        await checkbox.setChecked(random);
    }

    await Promise.all([page.waitForLoadState('load'), form.getByTestId('settings-save').click()]);
    await expect(page.getByTestId('flash-messages')).toContainText('تنظیمات شماره فاکتور ذخیره شد.');
}

test.beforeEach(async ({ page }) => {
    await login(page, fixtures().users.alpha_admin.email);
});

test('the form proposes a random number with the invoice prefix, different on each visit', async ({ page }) => {
    const proposals = new Set<string>();

    for (let i = 0; i < 3; i++) {
        proposals.add(await proposedNumber(page));
    }

    expect(proposals.size).toBe(3);

    for (const number of proposals) {
        expect(number).toMatch(/^INV-\d{8}$/);
    }
});

test('a saved number is never accepted again, not even after the invoice is deleted', async ({ page }) => {
    const number = await proposedNumber(page);
    await fillInvoice(page);

    await Promise.all([
        page.waitForURL(/\/sales\/invoices\/\d+$/, { timeout: 60_000 }),
        page.getByRole('button', { name: 'ذخیره کردن' }).click(),
    ]);
    await expect(page.locator('body')).toContainText(number);
    const invoiceUrl = page.url();

    await page.goto(settingsPath());
    const reservedBefore = await page.getByTestId('reserved-count').innerText();

    // Delete it through the invoice page's "more" menu and the confirmation dialog.
    await page.goto(invoiceUrl);
    await page.locator('button[data-dropdown-toggle="show-more-actions-invoice"]').click();
    await page.locator('#show-more-actions-invoice').getByRole('button', { name: 'حذف' }).click();
    await page.locator('#dynamic-delete-component').getByRole('button', { name: 'حذف' }).click();
    await page.waitForURL((url) => url.href !== invoiceUrl, { timeout: 30_000 });

    // The number stays reserved after deletion.
    await page.goto(settingsPath());
    await expect(page.getByTestId('reserved-count')).toHaveText(reservedBefore);

    // Typing the deleted invoice's number into a new invoice is refused on the number field.
    await page.goto(createPath());
    await page.locator('input[name="document_number"]').fill(number);
    await fillInvoice(page);
    await page.getByRole('button', { name: 'ذخیره کردن' }).click();

    await expect(page.getByText(USED_ERROR).first()).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`${createPath()}$`));

    await page.goto(`/${alpha()}/sales/invoices?list_records=all&search=${encodeURIComponent(number)}`);
    await expect(page.locator('body')).not.toContainText(number);
});

test('switching to sequential numbers and back', async ({ page }) => {
    await setMode(page, false);
    expect(await proposedNumber(page)).toMatch(/^INV-\d{5}$/);

    await setMode(page, true);
    expect(await proposedNumber(page)).toMatch(/^INV-\d{8}$/);
});
