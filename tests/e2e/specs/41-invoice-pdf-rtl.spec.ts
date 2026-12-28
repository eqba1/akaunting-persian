import { expect, test } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures } from '../support/fixtures';
import { pdfText, renderFirstPage } from '../support/pdf';

/**
 * Persian text in invoice PDFs must be laid out right to left with joined letters.
 *
 * pdfjs reads glyphs in their drawn order and applies the Unicode bidi algorithm, so a correctly laid-out
 * PDF yields the words as written ("شرکت آلفا"); a PDF that draws Persian left to right yields them
 * reversed ("افلآ تکرش"), which is what customers saw.
 */
const reversed = (text: string) => [...text].reverse().join('');

const PHRASES = ['شرکت آلفا', 'صورتحساب برای', 'شماره فاکتور', 'خدمات طراحی'];

async function expectPersianLaidOut(bytes: Buffer, label: string): Promise<void> {
    expect(bytes.subarray(0, 5).toString('latin1'), `${label}: is a PDF`).toBe('%PDF-');

    const { text } = await pdfText(bytes);

    for (const phrase of PHRASES) {
        expect(text, `${label}: "${phrase}" reads right to left`).toContain(phrase);
        expect(text, `${label}: "${phrase}" is not reversed`).not.toContain(reversed(phrase));
    }

    // The Persian font is embedded, so the PDF looks the same on every device.
    expect(bytes.toString('latin1'), `${label}: Vazirmatn embedded`).toMatch(/\/FontName\s*\/[A-Z]{6}\+Vazirmatn/);
}

test('invoice PDF from the admin, the portal and the signed link lays Persian out correctly', async ({ page, request }, testInfo) => {
    const f = fixtures();
    const invoice = f.invoices.alpha_long;

    const signed = await request.get(invoice.signed_pdf_url, { timeout: 60_000 });
    expect(signed.status()).toBe(200);
    const signedBytes = await signed.body();
    await expectPersianLaidOut(signedBytes, 'signed link');
    renderFirstPage(signedBytes, testInfo.outputPath('signed-invoice-pdf.png'));

    await login(page, f.users.alpha_admin.email);
    const admin = await page.context().request.get(`/${f.companies.alpha.id}/sales/invoices/${invoice.id}/pdf`, { timeout: 60_000 });
    expect(admin.status()).toBe(200);
    await expectPersianLaidOut(await admin.body(), 'admin');

    const customer = await page.context().browser()!.newContext({ locale: 'fa-IR', timezoneId: 'Asia/Tehran', baseURL: testInfo.project.use.baseURL });
    try {
        const customerPage = await customer.newPage();
        await login(customerPage, f.users.alpha_long_customer.email);
        const portal = await customer.request.get(invoice.portal_url.replace(/\/?$/, '/pdf'), { timeout: 60_000 });
        expect(portal.status()).toBe(200);
        await expectPersianLaidOut(await portal.body(), 'portal');
    } finally {
        await customer.close();
    }
});
