import { expect, Page, test } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures } from '../support/fixtures';
import { inspect } from '../support/stack';

/**
 * The admin, portal, signed, preview and sign-in pages name Akaunting, as its license requires, carry no
 * Akaunting sign-up or product promotion, and load nothing from akaunting.com.
 */

const PHRASES = [
    'همین حالا فاکتور خود را بسازید',
    'رایگان شروع کنید',
];

/** Collects every request the page makes to an akaunting.com host (images, scripts, API calls). */
function watchAkauntingHosts(page: Page): string[] {
    const hits: string[] = [];

    page.on('request', (request) => {
        const host = new URL(request.url()).hostname;

        if (host === 'akaunting.com' || host.endsWith('.akaunting.com')) {
            hits.push(request.url());
        }
    });

    return hits;
}

async function expectNoPromotion(page: Page, label: string): Promise<void> {
    await page.waitForLoadState('load');

    const text = await page.locator('body').innerText();

    for (const phrase of PHRASES) {
        expect(text, `${label}: "${phrase}"`).not.toContain(phrase);
    }

    await expect(page.getByTestId('attribution').first(), `${label}: attribution`).toContainText('Akaunting');

    await expect(page.locator('img[src*="akaunting.com"]'), `${label}: images from akaunting.com`).toHaveCount(0);
}

function openInvoice() {
    const f = fixtures();

    return [f.invoices.alpha_long, f.invoices.alpha_irt, f.invoices.alpha_sent_c, f.invoices.alpha_sent_d, f.invoices.alpha_sent]
        .find((candidate) => !['paid', 'cancelled'].includes(inspect(candidate.id).invoice.status));
}

test.describe('Akaunting is named, not promoted', () => {
    test('sign-in page', async ({ page }) => {
        const hits = watchAkauntingHosts(page);

        await page.goto('/auth/login');
        await expectNoPromotion(page, 'sign-in');

        expect(hits).toEqual([]);
    });

    test('admin dashboard, invoice and customer preview; the version stays in the admin footer', async ({ page }) => {
        const f = fixtures();
        const hits = watchAkauntingHosts(page);

        await login(page, f.users.alpha_admin.email);
        await page.goto(`/${f.companies.alpha.id}`);
        await expectNoPromotion(page, 'admin dashboard');
        await expect(page.locator('footer')).toContainText('نسخه');

        await page.goto(f.invoices.alpha_sent.admin_url);
        await expectNoPromotion(page, 'admin invoice');

        // The admin invoice page has no link to the preview; the preview route is opened directly.
        const previewResponse = await page.goto(`/${f.companies.alpha.id}/preview/invoices/${f.invoices.alpha_sent.id}`);
        expect(previewResponse?.status()).toBe(200);
        await expectNoPromotion(page, 'preview invoice');

        expect(hits).toEqual([]);
    });

    test('signed invoice page', async ({ page }) => {
        const hits = watchAkauntingHosts(page);

        await page.goto(fixtures().invoices.alpha_sent.signed_url);
        await expectNoPromotion(page, 'signed invoice');

        expect(hits).toEqual([]);
    });

    test('portal lists with nothing in them are neutral', async ({ page }) => {
        const f = fixtures();
        const hits = watchAkauntingHosts(page);

        await login(page, f.users.alpha_customer2.email);

        await page.goto(`/${f.companies.alpha.id}/portal/invoices`);
        await expectNoPromotion(page, 'portal invoices');
        await expect(page.getByText('هنوز فاکتوری برای شما صادر نشده است.')).toBeVisible();

        await page.goto(`/${f.companies.alpha.id}/portal/payments`);
        await expectNoPromotion(page, 'portal payments');
        await expect(page.getByText('هنوز پرداختی ثبت نشده است.')).toBeVisible();

        expect(hits).toEqual([]);
    });
});
