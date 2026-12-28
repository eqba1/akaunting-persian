import { existsSync, statSync } from 'node:fs';
import { expect, Locator, Page, test } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures, latinDigits } from '../support/fixtures';
import { openPaymentTab } from '../support/payments';
import { pdfText, renderFirstPage } from '../support/pdf';

/**
 * Phase 4 — customer invoice page (portal and signed link). Relies on the payment methods configured by the
 * card-to-card spec earlier in the same run (global setup resets the data before every run).
 */
const WIDTHS = [
    { name: 'mobile-360', width: 360, height: 780 },
    { name: 'mobile-390', width: 390, height: 844 },
    { name: 'tablet-768', width: 768, height: 1024 },
    { name: 'desktop-1366', width: 1366, height: 900 },
];

/** The element is visible and is the topmost element at its own centre (not covered by anything). */
async function expectClickable(page: Page, locator: Locator): Promise<void> {
    await locator.scrollIntoViewIfNeeded();
    await expect(locator).toBeVisible();
    const covered = await locator.evaluate((el) => {
        const r = el.getBoundingClientRect();
        const top = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
        return !(top && (top === el || el.contains(top)));
    });
    expect(covered, 'element is covered by another element').toBe(false);
}

async function expectNoPageOverflow(page: Page): Promise<void> {
    const { scroll, inner, offenders } = await page.evaluate(() => {
        const inner = window.innerWidth;
        const visible = (el: Element): boolean => {
            for (let node: Element | null = el; node; node = node.parentElement) {
                const style = getComputedStyle(node);
                // Off-canvas drawers, tooltips and the page-load bar are fixed or hidden by design.
                if (style.position === 'fixed' || style.visibility === 'hidden' || style.display === 'none' || style.opacity === '0') return false;
            }
            return true;
        };
        const offenders = [...document.querySelectorAll('body *')]
            .filter((el) => {
                if (el.closest('.si-table-wrap, .ci-document-scroll')) return false; // wide tables scroll inside their own box
                const r = el.getBoundingClientRect();
                return r.width > 0 && r.height > 0 && (r.right > inner + 1 || r.left < -1) && visible(el);
            })
            .slice(0, 5)
            .map((el) => `${el.tagName.toLowerCase()}.${String(el.className).slice(0, 60)}`);
        return { scroll: document.documentElement.scrollWidth, inner, offenders };
    });
    expect(scroll, 'the page itself scrolls horizontally').toBeLessThanOrEqual(inner);
    expect(offenders, 'visible elements outside the viewport').toEqual([]);
}

for (const viewport of WIDTHS) {
    test.describe(`customer invoice at ${viewport.name}`, () => {
        test.use({ viewport: { width: viewport.width, height: viewport.height } });

        test('long Persian text and 25 lines: essentials first, no page overflow, lines listed, payment works', async ({ page }, info) => {
            const invoice = fixtures().invoices.alpha_long;
            await page.goto(invoice.signed_url);

            const summary = page.getByTestId('ci-summary');
            await expect(summary).toContainText(invoice.number);
            await expect(page.getByTestId('ci-status')).toHaveText('در انتظار پرداخت');
            expect(latinDigits(await page.getByTestId('ci-total').innerText())).toMatch(/\d{6,}/);
            await expect(page.getByTestId('ci-due-at')).toBeVisible();
            await expect(summary).toContainText('پیشگامان صنعت ساختمان');

            // The first payment method and the amount are within the first screen on every width.
            const method = page.locator('[id="tabs-payment-method-bank-transfer.card-tab"]');
            const methodBox = await method.boundingBox();
            expect(methodBox && methodBox.y + methodBox.height).toBeLessThanOrEqual(viewport.height + (viewport.width < 768 ? 260 : 0));
            await expectClickable(page, method);
            await expectNoPageOverflow(page);
            await page.screenshot({ path: info.outputPath(`${viewport.name}-first-screen.png`) });

            // The invoice lines and totals are listed on the page.
            await expect(page.getByTestId('ci-details')).toBeVisible();
            await expect(page.getByTestId('ci-document')).toContainText('ردیف 25');
            await expectNoPageOverflow(page);
            await page.screenshot({ path: info.outputPath(`${viewport.name}-details.png`), fullPage: true });

            // The payment method is reachable and usable at this width.
            await openPaymentTab(page, invoice.signed_url, 'bank-transfer.card', '[data-testid="bank-transfer-form"]');
            await expectClickable(page, page.locator('[data-testid="bank-transfer-submit"]:visible'));
            await expectClickable(page, page.locator('[data-testid="bank-transfer-copy-card"]:visible'));
            await expectNoPageOverflow(page);
            await page.screenshot({ path: info.outputPath(`${viewport.name}-payments.png`), fullPage: true });
        });
    });
}

test('tabs are real buttons reachable and operable with the keyboard', async ({ page }) => {
    const invoice = fixtures().invoices.alpha_long;
    await page.goto(invoice.signed_url);

    const card = page.locator('[id="tabs-payment-method-bank-transfer.card-tab"]');
    await expect(card).toHaveJSProperty('tagName', 'BUTTON');
    await card.focus();
    await page.keyboard.press('Enter');
    await expect(card).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator('[data-testid="bank-transfer-form"]:visible')).toBeVisible();

    // Every visible form control in the payment cards has an accessible name.
    const unnamed = await page.locator('#ci-payment input:visible, #ci-payment select:visible, #ci-payment button:visible').evaluateAll((els) =>
        els.filter((el) => {
            const label = (el as HTMLInputElement).labels?.[0]?.innerText || el.getAttribute('aria-label') || (el as HTMLElement).innerText;
            return !(label && label.trim());
        }).length);
    expect(unnamed).toBe(0);
});

test('paid and cancelled invoices offer no payment action', async ({ page }) => {
    const f = fixtures();

    for (const [key, status, note] of [['alpha_paid', 'paid', 'به‌طور کامل پرداخت شده'], ['alpha_cancelled', 'cancelled', 'لغو شده']] as const) {
        await page.goto(f.invoices[key].signed_url);
        await expect(page.getByTestId('customer-invoice')).toHaveAttribute('data-status', status);
        await expect(page.getByTestId('ci-pay-cta')).toHaveCount(0);
        await expect(page.getByTestId('ci-payment')).toHaveCount(0);
        await expect(page.locator('[id^="tabs-payment-method-"]')).toHaveCount(0);
        await expect(page.getByTestId('ci-note')).toContainText(note);
    }
});

test('the portal shows the same page to the logged-in customer', async ({ page }) => {
    const f = fixtures();
    await login(page, f.users.alpha_long_customer.email);
    await page.goto(f.invoices.alpha_long.portal_url);
    await expect(page.getByTestId('customer-invoice')).toHaveAttribute('data-payable', '1');
    await expectClickable(page, page.getByTestId('ci-pay-cta'));
    await expectNoPageOverflow(page);
});

test('printing hides interactive controls and shows the lines', async ({ page }, info) => {
    const invoice = fixtures().invoices.alpha_long;
    await page.goto(invoice.signed_url);
    await page.evaluate(() => window.dispatchEvent(new Event('beforeprint')));
    await page.emulateMedia({ media: 'print' });

    await expect(page.getByTestId('ci-payment')).toBeHidden();
    await expect(page.getByTestId('si-discount')).toBeHidden();
    await expect(page.getByTestId('ci-document')).toBeVisible();
    await expect(page.getByTestId('ci-document')).toContainText('ردیف 25');

    const pdf = await page.pdf({ format: 'A4' });
    expect(pdf.byteLength).toBeGreaterThan(10_000);
    await page.screenshot({ path: info.outputPath('print-media.png'), fullPage: true });
});

test('the downloadable PDF renders the invoice legibly', async ({ request }, info) => {
    const f = fixtures();
    const invoice = f.invoices.alpha_long;

    const response = await request.get(invoice.signed_pdf_url);
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('application/pdf');
    const bytes = await response.body();

    const { pages, text } = await pdfText(bytes);
    expect(pages).toBeGreaterThanOrEqual(1);
    expect(text).toContain(invoice.number);
    expect(latinDigits(text)).toContain('125000'); // line 25 price 100,000 + 25,000
    // Persian letters come out as text (not as missing glyphs), in either logical or visual order.
    const sample = 'ردیف';
    expect(text.includes(sample) || text.includes([...sample].reverse().join('')), 'Persian text extractable from PDF').toBe(true);

    const png = renderFirstPage(bytes, info.outputPath('pdf-page-1.png'));
    expect(existsSync(png) && statSync(png).size).toBeGreaterThan(5_000);
});
