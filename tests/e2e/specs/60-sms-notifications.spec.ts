import { APIRequestContext, Browser, expect, Page, test } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures } from '../support/fixtures';
import { markPaid } from '../support/payments';
import { artisan, clearServerClock, inspect, mockRequests, mockScenario, mockSms, setServerClock, smsState } from '../support/stack';

/**
 * Phase 6: customer SMS through the Kavenegar mock (tests/e2e/mock/router.php). No real SMS is sent:
 * the application's Kavenegar host is the mock only because APP_ENV=e2e allows the test host.
 * Keys starting with "e2e-valid-" are accepted by the mock; any other key gets API error 403.
 */
test.describe.configure({ mode: 'serial' });

const KEY = `e2e-valid-${Date.now().toString(36)}-sms-key`;
const WRONG_KEY = 'e2e-wrong-key-0123456789';

const alpha = () => fixtures().companies.alpha.id;
const settingsPath = () => `/${alpha()}/sms-notifications/settings`;
const messagesPath = () => `/${alpha()}/sms-notifications/messages`;

async function saveSettings(page: Page, apiKey: string): Promise<void> {
    await page.goto(settingsPath());
    const form = page.getByTestId('sms-settings');
    const enabled = form.getByLabel('ارسال پیامک فعال باشد');

    if (!(await enabled.isChecked())) {
        await enabled.check();
    }

    await form.getByLabel('کلید API کاوه‌نگار').fill(apiKey);
    await form.getByLabel('شماره خط ارسال').fill('۱۰۰۰۴۳۴۶');
    await Promise.all([page.waitForLoadState('load'), form.getByTestId('settings-save').click()]);
    await expect(page.getByTestId('flash-messages')).toContainText('تنظیمات پیامک ذخیره شد.');
}

async function sendTest(page: Page, receptor: string, text = ''): Promise<void> {
    await page.goto(settingsPath());
    const form = page.getByTestId('sms-test');
    await form.getByLabel('شماره موبایل گیرنده').fill(receptor);

    if (text) {
        await form.getByLabel('متن (اختیاری)').fill(text);
    }

    await Promise.all([page.waitForURL(new RegExp(`${settingsPath()}$`)), form.getByTestId('test-send').click()]);
    await page.waitForLoadState('load');
}

function row(page: Page, id: number) {
    return page.locator(`[data-testid="sms-row"][data-id="${id}"]`);
}

async function lastMessageId(): Promise<number> {
    const messages = smsState(alpha()).messages;

    return messages[messages.length - 1].id;
}

async function kavenegar(request: APIRequestContext, send: string, status = 1): Promise<void> {
    await mockScenario(request, { kavenegar: { send, status } });
}

test.beforeEach(async ({ page, request }) => {
    await kavenegar(request, 'ok', 1);
    await login(page, fixtures().users.alpha_admin.email);
});

test.afterAll(() => {
    clearServerClock();
});

test('the administrator can switch delivery mode without sending a message', async ({ page }) => {
    await page.goto(settingsPath());
    const form = page.getByTestId('sms-settings');
    const live = form.getByLabel('ارسال واقعی از کاوه‌نگار');
    const mock = form.getByLabel('شبیه‌سازی محلی (Mock)');

    await expect(live).toBeEnabled();
    await expect(mock).toBeEnabled();

    try {
        await live.check();
        await Promise.all([page.waitForLoadState('load'), form.getByTestId('settings-save').click()]);
        await expect(page.getByTestId('sms-current-mode')).toContainText('ارسال واقعی');
        await expect(page.getByTestId('flash-messages')).toContainText('تنظیمات پیامک ذخیره شد.');
    } finally {
        await page.goto(settingsPath());
        const restore = page.getByTestId('sms-settings');
        await restore.getByLabel('شبیه‌سازی محلی (Mock)').check();
        await Promise.all([page.waitForLoadState('load'), restore.getByTestId('settings-save').click()]);
    }

    await expect(page.getByTestId('sms-current-mode')).toContainText('شبیه‌سازی');
});

test('settings: the key is stored encrypted, shown masked and never sent back', async ({ page }, testInfo) => {
    const bodies: Array<Promise<string>> = [];
    page.on('response', (response) => {
        if (/html|json|javascript/.test(response.headers()['content-type'] ?? '')) {
            bodies.push(response.text().catch(() => ''));
        }
    });

    await saveSettings(page, KEY);

    await expect(page.getByTestId('api-key-stored')).toContainText(`••••••••${KEY.slice(-4)}`);
    await expect(page.getByLabel('کلید API کاوه‌نگار')).toHaveValue('');

    await page.reload();
    await page.screenshot({ path: testInfo.outputPath('sms-settings.png'), fullPage: true });
    await page.goto(messagesPath());

    const texts = await Promise.all(bodies);
    expect(texts.length).toBeGreaterThan(2);
    expect(texts.filter((t) => t.includes(KEY))).toEqual([]);

    const state = smsState(alpha(), KEY);
    expect(state.key_stored).toBe(true);
    expect(state.key_encrypted_at_rest).toBe(true);
    expect(state.plain_key_in_settings).toBe(false);
});

test('a wrong key is refused by the service and the reason is shown', async ({ page, request }) => {
    await saveSettings(page, WRONG_KEY);
    await sendTest(page, '09121234567');

    await expect(page.getByTestId('flash-messages').getByRole('alert')).toContainText('کلید API معتبر نیست');

    const id = await lastMessageId();
    const refused = smsState(alpha()).messages.find((m) => m.id === id)!;
    expect(refused.status).toBe('refused');
    expect(refused.last_code).toBe(403);

    // The mock only stores a fingerprint of the key it received.
    const recorded = await mockRequests(request, 'kavenegar');
    expect(JSON.stringify(recorded)).not.toContain(WRONG_KEY);
    expect(recorded[recorded.length - 1].key_fp).toBeTruthy();

    await saveSettings(page, KEY);
});

test('test SMS: Persian digits and +98 are normalised; an invalid number is refused before sending', async ({ page, request }) => {
    const before = (await mockSms(request)).length;

    await sendTest(page, '+۹۸ ۹۱۲ ۱۲۳ ۴۵۶۷', 'پیام آزمایشی E2E');
    await expect(page.getByTestId('flash-messages')).toContainText('0912•••4567');
    await expect(page.getByTestId('flash-messages')).toContainText('تحویل سرویس شد');

    const sms = await mockSms(request);
    expect(sms).toHaveLength(before + 1);
    expect(sms[sms.length - 1].receptor).toBe('09121234567');
    expect(sms[sms.length - 1].message).toBe('پیام آزمایشی E2E');
    expect(sms[sms.length - 1].localid).toBe(String(await lastMessageId()));

    await sendTest(page, '021-1234 5678');
    await expect(page.getByTestId('settings-errors')).toContainText('شماره موبایل ایران معتبر نیست');
    expect(await mockSms(request)).toHaveLength(before + 1);
});

test('marking an invoice sent texts the customer once, with a link that opens the invoice', async ({ page, request, browser }) => {
    const invoice = fixtures().invoices.alpha_draft;
    const before = (await mockSms(request)).length;

    await page.goto(invoice.admin_url);
    const markSent = page.locator(`a[href$="/invoices/${invoice.id}/sent"]`).first();
    await expect(markSent).toBeVisible();
    await Promise.all([page.waitForLoadState('load'), markSent.click()]);

    await expect.poll(async () => (await mockSms(request)).length).toBe(before + 1);

    const sms = (await mockSms(request))[before];
    expect(sms.receptor).toBe('09121234567');
    expect(sms.message).toContain(invoice.number);

    const link = sms.message.match(/https?:\/\/\S+signature=[0-9a-f]+/)?.[0];
    expect(link, sms.message).toBeTruthy();

    // Marking it sent again sends nothing.
    await page.goto(`${invoice.admin_url}/sent`);
    await page.waitForLoadState('load');
    expect(await mockSms(request)).toHaveLength(before + 1);

    const messages = smsState(alpha()).messages.filter((m) => m.event === 'invoice_sent' && m.document_id === invoice.id);
    expect(messages).toHaveLength(1);
    expect(messages[0].status).toBe('sent');

    // The customer opens the link without logging in.
    const customer = await browser.newContext({ locale: 'fa-IR', timezoneId: 'Asia/Tehran' });
    try {
        const customerPage = await customer.newPage();
        const response = await customerPage.goto(link!);
        expect(response?.status()).toBe(200);
        await expect(customerPage.getByTestId('ci-summary')).toContainText(invoice.number);
    } finally {
        await customer.close();
    }
});

test('a recorded payment texts the customer; delivery is read back from the service', async ({ page, request }) => {
    const invoice = fixtures().invoices.alpha_draft;

    markPaid(invoice.id);

    const payment = smsState(alpha()).messages.find((m) => m.event === 'payment_received' && m.document_id === invoice.id);
    expect(payment?.status).toBe('sent');

    const sms = await mockSms(request);
    expect(sms.filter((s) => s.localid === String(payment!.id))).toHaveLength(1);

    await kavenegar(request, 'ok', 10);
    await page.goto(messagesPath());
    await expect(row(page, payment!.id)).toHaveAttribute('data-status', 'sent');
    await Promise.all([page.waitForLoadState('load'), row(page, payment!.id).getByTestId('sms-refresh').click()]);
    await expect(row(page, payment!.id)).toHaveAttribute('data-status', 'delivered');
    await expect(row(page, payment!.id).getByTestId('sms-status')).toHaveText('به گیرنده رسید');
});

test('a lost response is resolved by the local id: the customer gets exactly one SMS', async ({ page, request }) => {
    // 1) Kavenegar sent the message, but the response never arrived in time.
    await kavenegar(request, 'lost:6');
    const before = (await mockSms(request)).length;

    await sendTest(page, '09121234567', 'پاسخ گم‌شده');
    await expect(page.getByTestId('flash-messages')).toContainText('نتیجه نامعلوم');
    const lost = await lastMessageId();
    expect(await mockSms(request)).toHaveLength(before + 1);

    await kavenegar(request, 'ok', 4);

    // Right away, the service is not asked yet.
    await page.goto(messagesPath());
    await Promise.all([page.waitForLoadState('load'), row(page, lost).getByTestId('sms-refresh').click()]);
    await expect(row(page, lost)).toHaveAttribute('data-status', 'unknown');

    setServerClock(Math.floor(Date.now() / 1000) + 120);
    try {
        await page.goto(messagesPath());
        await Promise.all([page.waitForLoadState('load'), row(page, lost).getByTestId('sms-refresh').click()]);
        await expect(row(page, lost)).toHaveAttribute('data-status', 'sent');
    } finally {
        clearServerClock();
    }

    const afterLost = await mockSms(request);
    expect(afterLost.filter((s) => s.localid === String(lost))).toHaveLength(1);
    expect((await mockRequests(request, 'kavenegar')).some((r) => r.endpoint === 'sms/statuslocalmessageid' && String(r.payload.localid) === String(lost))).toBe(true);

    // 2) The request never reached Kavenegar: it is sent again, once, with the same local id.
    await kavenegar(request, 'timeout:6');
    await sendTest(page, '09121234567', 'درخواست نرسیده');
    const neverReceived = await lastMessageId();
    expect((await mockSms(request)).filter((s) => s.localid === String(neverReceived))).toHaveLength(0);

    await kavenegar(request, 'ok', 1);
    setServerClock(Math.floor(Date.now() / 1000) + 120);
    try {
        await page.goto(messagesPath());
        await Promise.all([page.waitForLoadState('load'), row(page, neverReceived).getByTestId('sms-refresh').click()]);
        await expect(row(page, neverReceived)).toHaveAttribute('data-status', 'sent');
    } finally {
        clearServerClock();
    }

    expect((await mockSms(request)).filter((s) => s.localid === String(neverReceived))).toHaveLength(1);
    expect(smsState(alpha()).messages.find((m) => m.id === neverReceived)?.attempts).toBe(2);
});

test('insufficient credit is refused, and the message is sent after retrying', async ({ page, request }, testInfo) => {
    await kavenegar(request, 'error:418');

    // The earlier tests used up this minute's test-message allowance (5 per minute per user).
    setServerClock(Math.floor(Date.now() / 1000) + 300);
    try {
        await sendTest(page, '09121234567', 'اعتبار');
    } finally {
        clearServerClock();
    }
    await expect(page.getByTestId('flash-messages').getByRole('alert')).toContainText('اعتبار حساب کاوه‌نگار کافی نیست');

    const id = await lastMessageId();
    await page.goto(messagesPath());
    await expect(row(page, id)).toHaveAttribute('data-status', 'refused');
    await expect(row(page, id).getByTestId('sms-detail')).toHaveText('اعتبار حساب کاوه‌نگار کافی نیست.');

    await kavenegar(request, 'ok', 1);
    await Promise.all([page.waitForLoadState('load'), row(page, id).getByTestId('sms-retry').click()]);
    await expect(row(page, id)).toHaveAttribute('data-status', 'sent');
    await page.screenshot({ path: testInfo.outputPath('sms-messages.png'), fullPage: true });

    expect((await mockSms(request)).filter((s) => s.localid === String(id))).toHaveLength(1);
});

test('another company sees neither the key nor the messages and cannot act on them', async ({ browser, request }) => {
    const f = fixtures();
    const state = smsState(alpha());
    const target = state.messages[state.messages.length - 1];
    const requestsBefore = (await mockRequests(request, 'kavenegar')).length;

    const context = await browser.newContext({ locale: 'fa-IR', timezoneId: 'Asia/Tehran' });
    try {
        const page = await context.newPage();
        await login(page, f.users.beta_admin.email);

        const beta = f.companies.beta.id;
        await page.goto(`/${beta}/sms-notifications/settings`);
        await expect(page.getByTestId('api-key-stored')).toHaveText('هنوز کلیدی ذخیره نشده است.');
        expect(await page.content()).not.toContain(KEY.slice(-4) + '<');

        await page.goto(`/${beta}/sms-notifications/messages`);
        await expect(page.getByTestId('sms-empty')).toBeVisible();

        // Acting on alpha's message through beta's URL, and through alpha's URL.
        const token = await page.evaluate(() => (window as any).Laravel.csrfToken);
        for (const url of [`/${beta}/sms-notifications/messages/${target.id}/retry`, `/${alpha()}/sms-notifications/messages/${target.id}/refresh`]) {
            const status = await page.evaluate(async ({ url, token }) => {
                const response = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' }, body: '_method=PATCH', redirect: 'manual' });
                return response.status;
            }, { url, token });
            // Refused either way: 401 (not a member of that company), 403, 404, or a redirect. What matters is checked below.
            expect([0, 302, 401, 403, 404], url).toContain(status);
        }

        const alphaPage = await page.goto(`/${alpha()}/sms-notifications/messages`);
        expect(alphaPage?.url()).not.toContain(`/${alpha()}/sms-notifications/messages`);
    } finally {
        await context.close();
    }

    const after = smsState(alpha()).messages.find((m) => m.id === target.id)!;
    expect(after.attempts).toBe(target.attempts);
    expect(after.status).toBe(target.status);
    expect((await mockRequests(request, 'kavenegar')).length).toBe(requestsBefore);
});

test('a user without SMS permissions cannot open the pages or send', async ({ browser, request }) => {
    const f = fixtures();
    const before = (await mockSms(request)).length;

    const context = await browser.newContext({ locale: 'fa-IR', timezoneId: 'Asia/Tehran' });
    try {
        const page = await context.newPage();
        await login(page, f.users.alpha_restricted.email);

        for (const path of [settingsPath(), messagesPath()]) {
            const response = await page.goto(path);
            expect(response?.status(), path).toBe(403);
        }

        await page.goto(`/${alpha()}`);
        const token = await page.evaluate(() => (window as any).Laravel.csrfToken);
        const status = await page.evaluate(async ({ url, token }) => {
            const response = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'receptor=09121234567', redirect: 'manual' });
            return response.status;
        }, { url: `${settingsPath()}/test`, token });
        expect(status).toBe(403);
    } finally {
        await context.close();
    }

    expect(await mockSms(request)).toHaveLength(before);
});

test('disabling the module stops new SMS and keeps the outbox', async ({ page, request }) => {
    // An invoice still open after the earlier specs (paid or cancelled invoices are never announced).
    const f = fixtures();
    const invoice = [f.invoices.alpha_long, f.invoices.alpha_irt, f.invoices.alpha_sent_c, f.invoices.alpha_sent_d, f.invoices.alpha_sent]
        .find((candidate) => !['paid', 'cancelled'].includes(inspect(candidate.id).invoice.status));
    expect(invoice, 'an unpaid alpha invoice').toBeTruthy();
    const outbox = smsState(alpha()).messages.length;
    const before = (await mockSms(request)).length;

    artisan('module:disable', 'sms-notifications', String(alpha()), 'fa-IR');
    try {
        await page.goto(`${invoice!.admin_url}/sent`);
        await page.waitForLoadState('load');

        expect(await mockSms(request)).toHaveLength(before);
        expect(smsState(alpha()).messages).toHaveLength(outbox);
    } finally {
        artisan('module:enable', 'sms-notifications', String(alpha()), 'fa-IR');
    }

    // Enabled again: the next invoice is texted.
    await page.goto(`${invoice.admin_url}/sent`);
    await page.waitForLoadState('load');
    await expect.poll(async () => (await mockSms(request)).length).toBe(before + 1);
    expect(smsState(alpha()).messages).toHaveLength(outbox + 1);
});

test('test messages are limited to five per minute, with a readable message', async ({ page, request }) => {
    // A fresh window, far from the earlier tests' sends.
    setServerClock(Math.floor(Date.now() / 1000) + 900);
    try {
        const before = (await mockSms(request)).length;

        for (let i = 1; i <= 5; i++) {
            await sendTest(page, '09121234567', `محدودیت ${i}`);
            await expect(page.getByTestId('flash-messages')).toContainText('تحویل سرویس شد');
        }

        await sendTest(page, '09121234567', 'محدودیت ۶');
        await expect(page.getByTestId('settings-errors')).toContainText('تعداد پیامک‌های آزمایشی از حد مجاز');
        expect(await mockSms(request)).toHaveLength(before + 5);
    } finally {
        clearServerClock();
        // The limiter counts live in the application cache; do not let them reach later specs.
        artisan('cache:clear');
    }
});
