import { test, expect } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures } from '../support/fixtures';

test('desktop shell: search, panels, calendar and reminder page', async ({ page }, info) => {
    await login(page, fixtures().users.alpha_admin.email);
    const base = `/${fixtures().companies.alpha.id}`;

    await expect(page.locator('#as-mobile')).toBeHidden();
    expect(await page.evaluate(() => getComputedStyle(document.body).fontFamily)).toContain('Vazirmatn');
    expect(await page.evaluate(async () => (await document.fonts.load('16px Vazirmatn', 'سلام')).length)).toBeGreaterThan(0);

    await page.getByRole('searchbox', { name: 'جست‌وجو در Akaunting' }).fill('مشتری');
    await expect(page.locator('.as-find-list a').first()).toContainText('مشتری');
    await page.keyboard.press('Escape');

    await page.locator('[data-open-menu="settings-menu"]').click();
    await expect(page.locator('.settings-menu')).toBeInViewport();
    await page.locator('#menu-cancel').click();

    // Each total shows its own series against the same months.
    const labels = page.locator('.cashflow-chart .apexcharts-xaxis-texts-g text');
    await expect(labels.first()).toContainText('فروردین');
    await expect(labels.last()).toContainText('اسفند');
    await page.getByTestId('cashflow-profit').click();
    await expect(page.getByTestId('cashflow-profit')).toHaveAttribute('aria-pressed', 'true');
    await expect(labels.first()).toContainText('فروردین');

    await page.goto(`${base}/sms-notifications/calendar`);
    await expect(page.locator('.as-date[aria-current=date]')).toHaveCount(1);
    await page.getByRole('link', { name: 'ماه بعد' }).click();
    await expect(page).toHaveURL(/day=/);
    await page.screenshot({ path: info.outputPath('calendar.png'), fullPage: true });

    await page.goto(`${base}/sms-notifications/calendar/manager`);
    await expect(page.locator('#manager-rule input[name=enabled]')).not.toBeChecked();
});

test('phone view only writes due dates and prints the desktop page', async ({ page }, info) => {
    await login(page, fixtures().users.alpha_admin.email);
    const phone = page.locator('#as-mobile');
    const writes: string[] = [];
    page.on('request', (r) => { if (r.method() !== 'GET') writes.push(`${r.method()} ${r.url()}`); });

    for (const width of [320, 390, 860]) {
        await page.setViewportSize({ width, height: 844 });
        await page.goto(`/${fixtures().companies.alpha.id}`);
        await expect(phone.getByText('آخرین تراکنش‌ها')).toBeVisible();
        await expect(page.locator('#panel')).toBeHidden();

        for (const name of ['تقویم', 'خلاصهٔ مالی', 'تراکنش‌ها', 'خانه']) {
            await phone.getByRole('link', { name, exact: true }).click();
            await expect(phone.locator('nav a[aria-current=page]')).toHaveAttribute('aria-label', name);
            await expect(phone.locator('form:not([action*="/compact/due"]), a[href*="/create"], a[href*="/edit"]')).toHaveCount(0);
            if (name !== 'تقویم') await expect(phone.locator('form')).toHaveCount(0);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
            await page.screenshot({ path: info.outputPath(`${width}-${name}.png`) });
        }
    }

    const number = fixtures().invoices.alpha_sent.number;
    await phone.locator('[data-search]').fill(number);
    await expect(phone.locator('.as-record')).toContainText([/مشتری/]);
    expect(writes.filter((w) => !w.includes('livewire'))).toEqual([]);

    await page.setViewportSize({ width: 794, height: 1100 });
    await page.emulateMedia({ media: 'print' });
    await expect(page.locator('#panel')).toBeVisible();
    await expect(phone).toBeHidden();
});

test('a due date is recorded and moved on a phone', async ({ page }, info) => {
    await page.setViewportSize({ width: 360, height: 740 });
    await login(page, fixtures().users.alpha_admin.email);
    const phone = page.locator('#as-mobile');
    const name = `طرف حساب ${Date.now()}`;
    await phone.getByRole('link', { name: 'تقویم', exact: true }).click();

    await phone.getByText('ثبت سررسید جدید').click();
    const add = phone.locator('.as-new form');
    await add.locator('[name=name]').fill(name);
    await add.locator('[name=amount]').pressSequentially('1500000');
    await expect(add.locator('[name=amount]')).toHaveValue('۱٬۵۰۰٬۰۰۰');
    await add.locator('[name=month]').selectOption({ label: 'مهر' });
    await add.locator('[name=date]').selectOption('31');
    await add.getByRole('button', { name: 'ثبت سررسید' }).click();
    await expect(add.getByRole('alert')).toContainText('این روز در تقویم نیست');
    await page.screenshot({ path: info.outputPath('add.png'), fullPage: true });
    await add.locator('[name=month]').selectOption({ label: 'بهمن' });
    await add.locator('[name=date]').selectOption('10');
    await add.getByRole('button', { name: 'ثبت سررسید' }).click();
    await expect(phone.getByRole('status')).toHaveText('سررسید ثبت شد.');
    await expect(phone.getByRole('heading', { name: '۱۰ بهمن' })).toBeVisible();

    const row = phone.locator('.as-record', { hasText: name });
    await expect(row).toContainText('۱٬۵۰۰٬۰۰۰ تومان');
    await row.locator('summary').click();
    await page.screenshot({ path: info.outputPath('move.png'), fullPage: true });
    await row.locator('[name=date]').selectOption('12');
    await row.getByRole('button', { name: 'تغییر سررسید' }).click();
    await expect(phone.getByRole('status')).toHaveText('تاریخ سررسید تغییر کرد.');
    await expect(phone.getByRole('heading', { name: '۱۲ بهمن' })).toBeVisible();
    await expect(phone.locator('.as-record', { hasText: name })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});
