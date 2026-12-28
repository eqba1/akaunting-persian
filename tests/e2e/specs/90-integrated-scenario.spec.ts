import { expect, Page, test } from '@playwright/test';
import { fixtures, latinDigits } from '../support/fixtures';
import { markPaid, persianDigits } from '../support/payments';
import { artisan, clearServerClock, incomeTotal, inspect, mockScenario, mockSms, setServerClock, smsState, userSecurity } from '../support/stack';
import { totp } from '../support/totp';
import { partsOf } from '../../../resources/assets/js/plugins/date-range.js';

/**
 * Final integrated scenario, one continuous story through every phase:
 * two-factor sign-in → invoice with a random number → marked sent → test SMS → the customer opens the
 * SMS link on a phone → the admin records the payment → it is in the ledger and on the dashboard for the chosen range.
 *
 * Services are the local mocks (no real payment, no real SMS). The server clock is frozen from the
 * sign-in on, so "today", TOTP steps and the payment date cannot drift apart during the run.
 */
test.describe.configure({ mode: 'serial' });

const JALALI_MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
const SMS_KEY = `e2e-valid-${Date.now().toString(36)}-integrated`;
const INVOICE_TOTAL = 1_000_000;

test.afterAll(() => {
    clearServerClock();
    // Leave the shared admin account as the other specs expect it (no second factor).
    artisan('security:2fa-disable', `--user=${fixtures().users.alpha_admin.email}`, '--force', '--reason=e2e integrated scenario cleanup');
});

async function signInWithPassword(page: Page, email: string, password: string): Promise<void> {
    await page.goto('/auth/login');
    await page.getByPlaceholder('ایمیل').fill(email);
    await page.getByPlaceholder('گذرواژه').fill(password);
    await page.locator('form button[type="submit"]').click();
}

test('2FA sign-in → random-number invoice → SMS → mobile invoice → payment → ledger and dashboard', async ({ browser, request }, testInfo) => {
    test.setTimeout(240_000);

    const f = fixtures();
    const alpha = f.companies.alpha.id;
    const email = f.users.alpha_admin.email;

    // Aligned to a 30-second step, five seconds in, a little behind real time (see 30-two-factor).
    const T0 = Math.floor((Date.now() / 1000 - 120) / 30) * 30 + 5;
    setServerClock(T0);

    const admin = await (await browser.newContext({ locale: 'fa-IR', timezoneId: 'Asia/Tehran' })).newPage();

    // ---------------------------------------------------------------- 1. two-factor sign-in
    await signInWithPassword(admin, email, f.password);
    await admin.waitForURL(new RegExp(`/${alpha}(\\?|$)`));
    await admin.goto(`/${alpha}/auth/two-factor`);
    await admin.getByLabel('گذرواژه فعلی').fill(f.password);
    await admin.getByTestId('two-factor-enable').click();
    const secret = (await admin.getByTestId('two-factor-manual-key').innerText()).replace(/\s+/g, '');
    await admin.getByLabel('کد ۶ رقمی').fill(totp(secret, T0));
    await admin.getByTestId('two-factor-confirm').click();
    await expect(admin.getByTestId('two-factor-panel')).toHaveAttribute('data-enabled', '1');
    await admin.context().close();

    // A new device: password, then the next step's authenticator code.
    const T1 = T0 + 30;
    setServerClock(T1);
    const page = await (await browser.newContext({ locale: 'fa-IR', timezoneId: 'Asia/Tehran' })).newPage();
    await signInWithPassword(page, email, f.password);
    await expect(page).toHaveURL(/\/auth\/two-factor$/);
    await page.getByTestId('two-factor-code').fill(totp(secret, T1));
    await Promise.all([page.waitForURL(new RegExp(`/${alpha}(\\?|/|$)`)), page.getByTestId('two-factor-submit').click()]);
    expect(userSecurity(email).enabled).toBe(true);

    // Services for this run: a valid SMS key.
    await mockScenario(request, { kavenegar: { send: 'ok', status: 1 } });
    await page.goto(`/${alpha}/sms-notifications/settings`);
    const smsForm = page.getByTestId('sms-settings');
    await smsForm.getByLabel('ارسال پیامک فعال باشد').setChecked(true);
    await smsForm.getByLabel('کلید API کاوه‌نگار').fill(SMS_KEY);
    await Promise.all([page.waitForLoadState('load'), smsForm.getByTestId('settings-save').click()]);
    await expect(page.getByTestId('flash-messages')).toContainText('تنظیمات پیامک ذخیره شد.');

    // ---------------------------------------------------------------- 2. invoice with a random number
    await page.goto(`/${alpha}/sales/invoices/create`);
    const number = await page.locator('input[name="document_number"]').inputValue();
    expect(number).toMatch(/^INV-\d{8}$/);

    await page.locator('button:has(.text-add-contact)').click();
    await page.locator('ul div', { hasText: /^مشتری آلفا$/ }).click();
    await page.getByRole('button', { name: 'افزودن کالا' }).filter({ hasNot: page.locator('.text-add-contact') }).click();
    await page.getByText('خدمات مشاوره', { exact: true }).last().click();
    await expect(page.getByRole('row', { name: /جمع کل 1,000,000ریال/ })).toBeVisible();
    await Promise.all([page.waitForURL(/\/sales\/invoices\/\d+$/, { timeout: 60_000 }), page.getByRole('button', { name: 'ذخیره کردن' }).click()]);
    const invoiceId = Number(page.url().match(/\/invoices\/(\d+)$/)![1]);
    expect(inspect(invoiceId).invoice.status).toBe('draft');

    // ---------------------------------------------------------------- 3. finalise: mark sent → customer SMS
    const smsBefore = (await mockSms(request)).length;
    await Promise.all([page.waitForLoadState('load'), page.locator(`a[href$="/invoices/${invoiceId}/sent"]`).first().click()]);
    await expect.poll(() => inspect(invoiceId).invoice.status).toBe('sent');

    const invoiceSms = (await mockSms(request)).slice(smsBefore).find((s) => s.message.includes(number));
    expect(invoiceSms, 'SMS with the invoice number').toBeTruthy();
    expect(invoiceSms!.receptor).toBe('09121234567');
    const link = invoiceSms!.message.match(/https?:\/\/\S+signature=[0-9a-f]+/)?.[0];
    expect(link, 'signed link in the SMS').toBeTruthy();

    // ---------------------------------------------------------------- 4. test SMS from the settings page
    await page.goto(`/${alpha}/sms-notifications/settings`);
    const testForm = page.getByTestId('sms-test');
    await testForm.getByLabel('شماره موبایل گیرنده').fill('۰۹۱۲ ۱۲۳ ۴۵۶۷');
    await testForm.getByLabel('متن (اختیاری)').fill('آزمون سناریوی یکپارچه');
    await Promise.all([page.waitForLoadState('load'), testForm.getByTestId('test-send').click()]);
    await expect(page.getByTestId('flash-messages')).toContainText('تحویل سرویس شد');
    expect((await mockSms(request)).some((s) => s.message === 'آزمون سناریوی یکپارچه' && s.receptor === '09121234567')).toBe(true);

    // ---------------------------------------------------------------- 5. the customer opens the SMS link on a phone, then the admin records the payment
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Tehran' }).format(new Date(T1 * 1000));
    const incomeBefore = incomeTotal(alpha, today, today);

    const phoneContext = await browser.newContext({ locale: 'fa-IR', timezoneId: 'Asia/Tehran', viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
    try {
        const phone = await phoneContext.newPage();
        await phone.goto(link!);
        await expect(phone.getByTestId('ci-summary')).toContainText(number);
        expect(latinDigits(await phone.getByTestId('ci-total').innerText()).replace(/[^0-9]/g, '')).toBe(String(INVOICE_TOTAL));
        expect(await phone.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
        await phone.screenshot({ path: testInfo.outputPath('phone-invoice.png'), fullPage: true });
    } finally {
        await phoneContext.close();
    }
    markPaid(invoiceId);

    // ---------------------------------------------------------------- 6. accounting
    const ledger = inspect(invoiceId);
    expect(ledger.invoice.status).toBe('paid');
    expect(ledger.paid_total).toBe(INVOICE_TOTAL);
    expect(ledger.transactions).toHaveLength(1);
    expect(Number(ledger.transactions[0].amount)).toBe(INVOICE_TOTAL);
    expect(incomeTotal(alpha, today, today)).toBe(incomeBefore + INVOICE_TOTAL);

    const payment = smsState(alpha).messages.find((m) => m.event === 'payment_received' && m.document_id === invoiceId);
    expect(payment?.status).toBe('sent');

    // ---------------------------------------------------------------- 7. dashboard: today chosen on the calendar
    const t = partsOf(today, 'jalali')!;
    const dayLabel = `${persianDigits(String(t.d))} ${JALALI_MONTHS[t.m - 1]} ${persianDigits(String(t.y))}`;

    await page.goto(`/${alpha}`);
    await page.getByTestId('date-range-trigger').click();
    const panel = page.getByTestId('date-range-panel');
    await expect(panel).toBeVisible();
    await panel.getByTestId('date-range-year').selectOption({ label: persianDigits(String(t.y)) });
    await panel.getByTestId('date-range-month').selectOption({ label: JALALI_MONTHS[t.m - 1] });
    await panel.getByRole('button', { name: dayLabel, exact: true }).click();
    await panel.getByRole('button', { name: dayLabel, exact: true }).click();
    await panel.getByTestId('date-range-apply').click();

    await expect(page).toHaveURL(new RegExp(`/${alpha}\\?start_date=${today}&end_date=${today}$`));
    await page.waitForLoadState('load');
    const incoming = Number(latinDigits((await page.locator('#tooltip-cashflow-incoming').textContent()) ?? '').replace(/[^0-9]/g, ''));
    expect(incoming).toBe(incomeTotal(alpha, today, today));
    expect(incoming).toBeGreaterThanOrEqual(INVOICE_TOTAL);
    await page.screenshot({ path: testInfo.outputPath('dashboard-today.png') });

    await page.context().close();
});
