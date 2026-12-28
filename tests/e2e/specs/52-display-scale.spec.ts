import { test, expect } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures } from '../support/fixtures';

test('display scale is shared by dashboard and reports without changing exact totals', async ({ page }, info) => {
    await login(page, fixtures().users.alpha_admin.email);
    const control = page.locator('select[name="scale"]');
    const menu = page.getByTestId('display-scale').locator('summary');
    const original = await control.inputValue();
    const exact = (await page.locator('#tooltip-cashflow-incoming').textContent())?.trim();
    try {
        await menu.click();
        await control.selectOption('1000000');
        await page.getByTestId('display-scale').getByRole('button', { name: 'اعمال' }).click();
        await expect(control).toHaveValue('1000000');
        await expect(page.getByTestId('cashflow-scale')).toContainText('میلیون');
        await expect(page.getByTestId('cashflow-incoming')).toContainText('میلیون');
        expect((await page.locator('#tooltip-cashflow-incoming').textContent())?.trim()).toBe(exact);
        await expect(page.locator('.cashflow-chart .apexcharts-canvas')).toBeVisible();
        const labels = page.locator('.cashflow-chart .apexcharts-yaxis-texts-g');
        await expect(labels).not.toContainText('40,000,000');
        await page.waitForTimeout(1200); // ApexCharts animation completes before visual capture.
        await page.screenshot({ path: info.outputPath('million-desktop.png'), fullPage: true });
        await page.setViewportSize({ width: 900, height: 900 });
        await page.reload();
        await expect(control).toHaveValue('1000000');
        await page.screenshot({ path: info.outputPath('million-narrow.png'), fullPage: true });
        await page.goto(`/${fixtures().companies.alpha.id}/common/reports/1`);
        await expect(page.getByTestId('report-display-scale').first()).toContainText('میلیون');
        await expect(page.locator('body')).toContainText(/میلیون.*تومان/);
        await page.screenshot({ path: info.outputPath('million-report.png'), fullPage: true });
    } finally {
        await page.goto(`/${fixtures().companies.alpha.id}`);
        await menu.click();
        await control.selectOption(original);
        await page.getByTestId('display-scale').getByRole('button', { name: 'اعمال' }).click();
        await expect(control).toHaveValue(original);
    }
});
