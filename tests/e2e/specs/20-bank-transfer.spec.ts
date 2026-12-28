import { expect, Page, test } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures, latinDigits } from '../support/fixtures';
import { markPaid, openPaymentTab, persianDigits, PNG, sheba } from '../support/payments';
import { inspect } from '../support/stack';

/**
 * Phase 2 — card to card. Serial: the first test configures the method through the admin UI.
 * Ledger effects are asserted in MySQL through e2e:inspect, not only on screen.
 */
test.describe.configure({ mode: 'serial' });
test.use({ permissions: ['clipboard-read', 'clipboard-write'] });

const CARD = '6037991234567893';
const SHEBA = sheba('0120000000004567891234');
const TITLE = 'کارت به کارت';

async function declare(page: Page, url: string, fields: { amount?: string; reference?: string; receipt?: boolean } = {}): Promise<void> {
    await openPaymentTab(page, url, 'bank-transfer.card', '[data-testid="bank-transfer-form"]');
    const form = page.locator('[data-testid="bank-transfer-form"]:visible');

    if (fields.amount !== undefined) {
        await form.getByLabel('مبلغ واریزی').fill(fields.amount);
    }
    await form.getByLabel('شماره پیگیری').fill(fields.reference ?? '445566');
    if (fields.receipt !== false) {
        await form.getByLabel('تصویر رسید').setInputFiles({ name: 'receipt.png', mimeType: 'image/png', buffer: PNG });
    }

    await Promise.all([page.waitForLoadState('load'), form.getByTestId('bank-transfer-submit').click()]);
}

async function openSubmission(page: Page, invoiceId: number): Promise<string> {
    const f = fixtures();
    const uuid = inspect(invoiceId).submissions.filter((s) => s.status === 'pending').at(-1)?.uuid as string;
    expect(uuid).toBeTruthy();
    await page.goto(`/${f.companies.alpha.id}/bank-transfer/submissions/${uuid}`);
    return uuid;
}

test('admin enables card to card, adds an account typed with Persian digits and gets a server-side Sheba error', async ({ page }) => {
    const f = fixtures();
    await login(page, f.users.alpha_admin.email);

    await page.goto(`/${f.companies.alpha.id}/bank-transfer/settings`);
    await page.getByLabel('فعال باشد').check();
    await page.getByLabel('عنوان نمایشی برای مشتری').fill(TITLE);
    await page.getByTestId('bt-settings-save').click();
    await expect(page.getByLabel('فعال باشد')).toBeChecked();

    await page.goto(`/${f.companies.alpha.id}/bank-transfer/accounts/create`);
    await page.getByLabel('نام صاحب حساب').fill('شرکت آلفا');
    await page.getByLabel('نام بانک').fill('ملت');
    await page.getByLabel('شماره کارت').fill('۶۰۳۷-۹۹۱۲-۳۴۵۶-۷۸۹۳');
    const broken = SHEBA.slice(0, 25) + String((Number(SHEBA[25]) + 1) % 10);
    await page.getByLabel('شماره شبا').fill(broken);
    await page.getByTestId('bt-account-save').click();
    await expect(page.getByTestId('bt-account-errors')).toContainText('شبا');

    await page.getByLabel('شماره شبا').fill(persianDigits(SHEBA.replace(/(.{4})/g, '$1 ')));
    await page.getByLabel('شماره کارت').fill('۶۰۳۷-۹۹۱۲-۳۴۵۶-۷۸۹۳');
    await page.getByTestId('bt-account-save').click();

    const row = page.getByTestId('bt-account-row');
    await expect(row).toHaveCount(1);
    await expect(row).toContainText('6037 9912 3456 7893');
    await expect(row).toContainText(SHEBA.slice(0, 4));
});

test('customer sees card to card and copies the card number', async ({ page }) => {
    const invoice = fixtures().invoices.alpha_bank_a;
    await page.goto(invoice.signed_url);

    await expect(page.locator('[id="tabs-payment-method-bank-transfer.card-tab"]')).toHaveText(TITLE);

    await openPaymentTab(page, invoice.signed_url, 'bank-transfer.card', '[data-testid="bank-transfer-form"]');
    const card = page.locator('[data-testid="bank-transfer-payment"]:visible');
    expect(latinDigits(await card.getByTestId('bank-transfer-balance').innerText())).toContain('900000');
    await expect(card.getByTestId('bank-transfer-card')).toHaveText('6037 9912 3456 7893');

    await card.getByTestId('bank-transfer-copy-card').click();
    await expect(card.getByTestId('bank-transfer-copy-card').getByRole('status')).toBeVisible();
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(CARD);

    await card.getByTestId('bank-transfer-copy-sheba').click();
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(SHEBA);
});

test('a declared payment stays pending and leaves the balance due', async ({ page }) => {
    const invoice = fixtures().invoices.alpha_bank_a;

    await declare(page, invoice.signed_url, { amount: '۳۰۰٬۰۰۰' });
    await expect(page.getByText('در انتظار بررسی است').first()).toBeVisible();

    const db = inspect(invoice.id);
    expect(db.submissions).toHaveLength(1);
    expect(db.submissions[0].status).toBe('pending');
    expect(Number(db.submissions[0].amount)).toBe(300000);
    expect(db.submissions[0].receipt_mime).toBe('image/png');
    expect(db.transactions).toHaveLength(0);
    expect(['sent', 'viewed']).toContain(db.invoice.status);

    await openPaymentTab(page, invoice.signed_url, 'bank-transfer.card', '[data-testid="bank-transfer-form"]');
    const card = page.locator('[data-testid="bank-transfer-payment"]:visible');
    expect(latinDigits(await card.getByTestId('bank-transfer-balance').innerText())).toContain('900000');
    await expect(card.getByTestId('bank-transfer-submission').first()).toHaveAttribute('data-status', 'pending');
});

test('admin approves with the receipt in view; a repeated approval records nothing', async ({ page }) => {
    const f = fixtures();
    const invoice = f.invoices.alpha_bank_a;
    await login(page, f.users.alpha_admin.email);

    await page.goto(`/${f.companies.alpha.id}/bank-transfer/submissions`);
    await expect(page.getByTestId('bt-submission-row')).toHaveCount(1);
    const uuid = await openSubmission(page, invoice.id);

    const receipt = await page.request.get(await page.getByTestId('bt-admin-receipt').getAttribute('href') as string);
    expect(receipt.status()).toBe(200);
    expect(receipt.headers()['content-type']).toBe('image/png');

    const approveAction = await page.locator('form:has([data-testid="bt-approve"])').getAttribute('action') as string;
    await page.getByTestId('bt-approve').click();
    await expect(page.getByText('پرداخت تأیید و در حسابداری ثبت شد').first()).toBeVisible();
    await expect(page.getByTestId('bt-submission')).toHaveAttribute('data-status', 'approved');

    let db = inspect(invoice.id);
    expect(db.transactions).toHaveLength(1);
    expect(Number(db.transactions[0].amount)).toBe(300000);
    expect(db.transactions[0].payment_method).toBe('bank-transfer.card');
    expect(db.invoice.status).toBe('partial');
    expect(db.submissions[0].reviewed_by).toBe(f.users.alpha_admin.id);

    // Replaying the approval (double submit, stale tab).
    const token = await page.evaluate(() => (window as any).Laravel.csrfToken);
    const replay = await page.request.post(approveAction, { form: { _method: 'PATCH', _token: token, note: '' }, maxRedirects: 0 });
    expect(replay.status()).toBe(302);
    db = inspect(invoice.id);
    expect(db.transactions).toHaveLength(1);

    const history = page.getByTestId('bt-history-row');
    await page.goto(`/${f.companies.alpha.id}/bank-transfer/submissions/${uuid}`);
    await expect(history).toHaveCount(2);
    await expect(history.nth(1)).toHaveAttribute('data-event', 'approved');
    await expect(history.nth(1)).toContainText('مدیر آلفا');
});

test('a rejected declaration shows the reason to the customer and records nothing', async ({ page, browser }) => {
    const f = fixtures();
    const invoice = f.invoices.alpha_bank_a;

    const customer = await browser.newPage();
    await declare(customer, invoice.signed_url, { amount: '200000', reference: '778899' });
    await expect(customer.getByText('در انتظار بررسی است').first()).toBeVisible();

    await login(page, f.users.alpha_admin.email);
    await openSubmission(page, invoice.id);
    await page.getByLabel('علت رد (برای مشتری نمایش داده می‌شود)').fill('رسید ارسالی خوانا نیست');
    await page.getByTestId('bt-reject').click();
    await expect(page.getByTestId('bt-submission')).toHaveAttribute('data-status', 'rejected');

    const db = inspect(invoice.id);
    expect(db.submissions.map((s) => s.status)).toEqual(['approved', 'rejected']);
    expect(db.transactions).toHaveLength(1);

    await openPaymentTab(customer, invoice.signed_url, 'bank-transfer.card', '[data-testid="bank-transfer-form"]');
    const rejected = customer.locator('[data-testid="bank-transfer-submission"][data-status="rejected"]:visible');
    await expect(rejected).toContainText('رسید ارسالی خوانا نیست');
    await customer.close();
});

test('the server refuses a declaration above the balance', async ({ page }) => {
    const invoice = fixtures().invoices.alpha_bank_a;

    await declare(page, invoice.signed_url, { amount: '99999999', receipt: false });
    await expect(page.getByText('بیشتر از مانده فاکتور').first()).toBeVisible();
    expect(inspect(invoice.id).submissions).toHaveLength(2);
});

test('a payment recorded by the admin that settles the invoice first makes approval of a pending declaration refuse', async ({ page, browser }) => {
    const f = fixtures();
    const invoice = f.invoices.alpha_bank_b;

    const customer = await browser.newPage();
    await declare(customer, invoice.signed_url);
    await customer.close();

    await login(page, f.users.alpha_admin.email);
    markPaid(invoice.id);

    let db = inspect(invoice.id);
    expect(db.invoice.status).toBe('paid');
    expect(db.transactions).toHaveLength(1);

    await openSubmission(page, invoice.id);
    await page.getByTestId('bt-approve').click();
    await expect(page.getByText('تأیید انجام نشد').first()).toBeVisible();

    db = inspect(invoice.id);
    expect(db.submissions[0].status).toBe('pending');
    expect(db.transactions).toHaveLength(1);
    expect(db.submission_events.map((e) => e.event)).toEqual(['submitted', 'approve_refused']);
});

test('five reviewers approving the same declaration at once record one transaction', async ({ page, browser }) => {
    const f = fixtures();
    const invoice = f.invoices.alpha_bank_c;

    const customer = await browser.newPage();
    await declare(customer, invoice.signed_url);
    await customer.close();

    await login(page, f.users.alpha_admin.email);
    await openSubmission(page, invoice.id);
    const action = await page.locator('form:has([data-testid="bt-approve"])').getAttribute('action') as string;
    const token = await page.evaluate(() => (window as any).Laravel.csrfToken);

    const responses = await Promise.all(Array.from({ length: 5 }, () =>
        page.request.post(action, { form: { _method: 'PATCH', _token: token, note: '' }, maxRedirects: 0 })));
    responses.forEach((r) => expect(r.status()).toBe(302));

    const db = inspect(invoice.id);
    expect(db.transactions).toHaveLength(1);
    expect(db.invoice.status).toBe('paid');
    expect(db.submissions[0].status).toBe('approved');
    expect(db.submission_events.filter((e) => e.event === 'approved')).toHaveLength(1);
});

test('receipts are visible to the owner and reviewers only', async ({ page, request }) => {
    const f = fixtures();
    const invoice = f.invoices.alpha_bank_a;
    const submission = inspect(invoice.id).submissions[0];
    const portalReceipt = `/${f.companies.alpha.id}/portal/bank-transfer/submissions/${submission.uuid}/receipt`;

    // Another customer of the same company.
    await login(page, f.users.alpha_customer2.email);
    expect((await page.request.get(portalReceipt, { maxRedirects: 0 })).status()).toBe(403);

    // The owner.
    await page.context().clearCookies();
    await login(page, f.users.alpha_customer.email);
    const own = await page.request.get(portalReceipt);
    expect(own.status()).toBe(200);
    expect(own.headers()['content-type']).toBe('image/png');

    // A guest guessing the signed URL, or reusing a signature for another submission.
    expect((await request.get(`/${f.companies.alpha.id}/signed/bank-transfer/submissions/${submission.uuid}/receipt`, { maxRedirects: 0 })).status()).toBe(403);

    // Another company's administrator.
    await page.context().clearCookies();
    await login(page, f.users.beta_admin.email);
    const foreign = await page.request.get(`/${f.companies.beta.id}/bank-transfer/submissions/${submission.uuid}/receipt`, { maxRedirects: 0 });
    expect(foreign.headers()['content-type'] ?? '').not.toContain('image/');
    const detail = await page.request.get(`/${f.companies.beta.id}/bank-transfer/submissions/${submission.uuid}`);
    expect(await detail.text()).not.toContain('445566');
});
