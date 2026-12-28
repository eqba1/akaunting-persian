import { test, expect } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures } from '../support/fixtures';

test('cash-flow totals use readable cards without sacrificing chart width', async ({ page }, info) => {
    await login(page, fixtures().users.alpha_admin.email);
    const summary = page.getByTestId('cashflow-summary');
    await expect(summary).toBeVisible();
    const original = await summary.innerText();
    for (const width of [1366, 1024, 861]) {
        await page.setViewportSize({ width, height: 900 });
        await page.reload();
        await expect(page.locator('.cashflow-chart .apexcharts-canvas')).toBeVisible();
        await expect.poll(async () => {
            const container = await page.locator('.cashflow-chart').boundingBox();
            const canvas = await page.locator('.cashflow-chart .apexcharts-canvas').boundingBox();
            return canvas!.width <= container!.width + 2;
        }).toBe(true);
        await summary.scrollIntoViewIfNeeded();
        const cards = summary.locator('.cashflow-card');
        await expect(cards).toHaveCount(3);
        for (const card of await cards.all()) {
            await expect(card).toBeInViewport();
            await expect(card).toHaveCSS('border-top-width', '1px');
            const overflow = await card.evaluate(el => el.scrollWidth > el.clientWidth + 1);
            expect(overflow).toBe(false);
        }
        expect(await summary.innerText()).toBe(original);
        const chart = page.locator('.cashflow-chart').first();
        const chartBox = await chart.boundingBox();
        const summaryBox = await summary.boundingBox();
        expect(Math.abs(chartBox!.width - summaryBox!.width)).toBeLessThan(2);
        await page.screenshot({ path: info.outputPath(`cashflow-${width}.png`), fullPage: true });
    }
});
