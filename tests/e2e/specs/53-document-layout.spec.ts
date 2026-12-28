import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { login } from '../support/auth';
import { fixtures } from '../support/fixtures';

function template(id: number, value?: string | null): string | null {
    const update = value === undefined ? '' : `$d->template=${value === null ? 'null' : "'" + value.replace(/'/g, "\\'") + "'"};$d->save();`;
    const code = `require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$d=App\\Models\\Document\\Document::withoutGlobalScopes()->findOrFail(${id});$old=$d->template;${update}echo json_encode($old);`;
    return JSON.parse(execFileSync('docker', ['exec', '-w', '/app', 'akaunting-e2e-app-1', 'php', '-r', code], { timeout: 20000 }).toString());
}

test('admin bill keeps a usable document width and offers the shop template', async ({ page }, info) => {
    const f = fixtures();
    await login(page, f.users.alpha_admin.email);
    // Bill 20 is the user-created regression document shown in the reported failure.
    await page.goto(`/${f.companies.alpha.id}/purchases/bills/20`);
    await expect(page).toHaveURL(/\/purchases\/bills\/\d+$/);

    const document = page.locator('.print-template').first();
    await expect(document).toBeVisible();
    const metrics = await document.evaluate((element) => {
        const rows: Array<Record<string, string | number>> = [];
        let current: HTMLElement | null = element as HTMLElement;
        for (let depth = 0; current && depth < 6; depth++, current = current.parentElement) {
            const style = getComputedStyle(current);
            rows.push({
                tag: current.tagName,
                class: current.className,
                width: current.getBoundingClientRect().width,
                display: style.display,
                flex: style.flex,
                shrink: style.flexShrink,
            });
        }
        return rows;
    });
    const width = Number(metrics[0].width);
    expect(width, JSON.stringify(metrics)).toBeGreaterThanOrEqual(400);
    expect(await document.evaluate((element) => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    await page.screenshot({ path: info.outputPath('bill-desktop.png'), fullPage: true });

    const originalTemplate = template(20, 'shop');
    try {
        await page.goto(`/${f.companies.alpha.id}/purchases/bills/20/print`);
        await expect(page.getByTestId('shop-document-title')).toHaveText('صورتحساب');
    } finally {
        template(20, originalTemplate);
    }

    await page.goto(`/${f.companies.alpha.id}/purchases/bills/create`);
    await page.getByRole('heading', { name: 'پیشرفته', exact: true }).click();
    await page.locator('#form-select-template').click();
    await expect(page.getByText('فروشگاهی', { exact: true }).last()).toBeVisible();

    await page.goto(`/${f.companies.alpha.id}`);
    await expect(page.locator('.js-menu')).not.toContainText('شماره فاکتور تصادفی');
    await page.goto(`/${f.companies.alpha.id}/settings/invoice`);
    await expect(page.getByTestId('invoice-numbers-settings')).toBeVisible();
    await expect(page.getByTestId('invoice-numbers-settings')).toContainText('تعداد رقم‌ها');
    await expect(page.locator('input[name="template"][value="shop"]')).toBeVisible();
    await page.screenshot({ path: info.outputPath('invoice-settings.png'), fullPage: true });
});
