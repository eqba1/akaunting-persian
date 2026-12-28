import { expect, Page } from '@playwright/test';
import { artisan, inspect } from './stack';

/** Opens a payment method tab on a portal or signed invoice page and waits for its card. */
export async function openPaymentTab(page: Page, url: string, code: string, ready: string): Promise<void> {
    await page.goto(url);
    const tab = page.locator(`[id="tabs-payment-method-${code}-tab"]`);
    await expect(tab).toBeVisible();
    await tab.click();
    await expect(page.locator(`${ready}:visible`).first()).toBeVisible();
}

/** Records payment of an invoice's whole balance on the server (tests/Support/E2E/PayCommand.php). */
export function markPaid(invoiceId: number): void {
    artisan('e2e:pay', String(invoiceId));
    expect(inspect(invoiceId).invoice.status).toBe('paid');
}

/** Builds a checksum-valid Iranian Sheba (ISO 13616) for a 22-digit BBAN. */
export function sheba(bban: string): string {
    const check = 98n - (BigInt(`${bban}182700`) % 97n);
    return `IR${check.toString().padStart(2, '0')}${bban}`;
}

export function persianDigits(value: string): string {
    return value.replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
}

/** A real 1×1 PNG, so the server's content-type detection sees an image. */
export const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');
