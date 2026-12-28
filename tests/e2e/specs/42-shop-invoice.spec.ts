import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { fixtures } from '../support/fixtures';
import { login } from '../support/auth';
import { pdfText, renderFirstPage } from '../support/pdf';

// Never resets the database. Restore the exact original per-invoice template even on failure.
function template(id: number, value?: string | null): string | null {
    const update = value === undefined ? '' : `$d->template=${value === null ? 'null' : "'" + value.replace(/'/g, "\\'") + "'"};$d->save();`;
    const code = `require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$d=App\\Models\\Document\\Document::withoutGlobalScopes()->findOrFail(${id});$old=$d->template;${update}echo json_encode($old);`;
    return JSON.parse(execFileSync('docker', ['exec', '-w', '/app', 'akaunting-e2e-app-1', 'php', '-r', code], { timeout: 20000 }).toString());
}

for (const key of ['alpha_sent', 'alpha_long'] as const) {
test(`shop invoice ${key}: browser, print and PDF keep buyer, accounting totals and signatures`, async ({ page }, info) => {
    const f = fixtures();
    const invoice = f.invoices[key];
    const original = template(invoice.id, 'shop');
    try {
        await login(page, f.users.alpha_admin.email);
        await page.goto(`/${f.companies.alpha.id}/sales/invoices/${invoice.id}/print`);
        const sheet = page.getByTestId('shop-invoice');
        await expect(sheet).toBeVisible();
        await expect(sheet.getByTestId('shop-document-title')).toHaveText('فاکتور');
        for (const heading of await sheet.locator('.shop-items th').all()) {
            await expect(heading).toHaveCSS('text-align', 'right');
        }
        await expect(sheet.getByTestId('shop-buyer')).toHaveCount(1);
        await expect(sheet).toContainText('امضای خریدار');
        await expect(sheet).toContainText('امضای فروشنده');
        await expect(sheet).not.toContainText('اسناد دریافتی');
        await page.screenshot({ path: info.outputPath('shop-print.png'), fullPage: true });
        const response = await page.request.get(`/${f.companies.alpha.id}/sales/invoices/${invoice.id}/pdf`, { timeout: 60000 });
        expect(response.status()).toBe(200);
        const bytes = await response.body();
        writeFileSync(info.outputPath('shop.pdf'), bytes);
        const pdf = await pdfText(bytes);
        expect(pdf.text).toContain('امضای خریدار');
        expect(pdf.text).toContain('امضای فروشنده');
        expect(pdf.text).toContain('شرکت آلفا');
        expect(pdf.text).not.toContain('اسناد دریافتی');
        renderFirstPage(bytes, info.outputPath('shop-pdf.png'));
        const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs');
        const rendered = await pdfjs.getDocument({ data: new Uint8Array(bytes), isEvalSupported: false }).promise;
        for (let n = 1; n <= rendered.numPages; n++) {
            const content = await (await rendered.getPage(n)).getTextContent();
            expect(content.items.some((i: any) => i.str?.normalize('NFKC').includes('شرکت آلفا') && i.transform[5] < 60)).toBe(true);
        }
        await page.goto(invoice.signed_url);
        await expect(page.getByTestId('ci-details')).toBeVisible();
        await page.goto(`/${f.companies.alpha.id}/settings/invoice`);
        await expect(page.locator('input[name="template"][value="shop"]')).toBeVisible();
        await page.locator('input[name="template"][value="shop"]').check();
        await expect(page.locator('input[name="template"][value="shop"]')).toBeChecked();
    } finally {
        template(invoice.id, original);
    }
});

}
