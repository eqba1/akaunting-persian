import { test, expect } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures } from '../support/fixtures';

for (const width of [1366, 900]) {
for (const last of [ 'تیر', 'شهریور' ]) {
    test(`cashflow uses Jalali buckets: Tir to ${last} at ${width}`, async ({ page }, info) => {
        await page.setViewportSize({ width, height: 900 });
        await login(page, fixtures().users.alpha_admin.email);
        await page.getByTestId('date-range-trigger').click();
        const panel = page.getByTestId('date-range-panel');
        await panel.getByTestId('date-range-year').selectOption({ label: '۱۴۰۵' });
        await panel.getByTestId('date-range-month').selectOption({ label: 'تیر' });
        await panel.getByRole('button', { name: '۱ تیر ۱۴۰۵', exact: true }).click();
        await panel.getByTestId('date-range-month').selectOption({ label: last });
        await panel.getByRole('button', { name: `۳۱ ${last} ۱۴۰۵`, exact: true }).click();
        await panel.getByTestId('date-range-apply').click();
        await expect(page).toHaveURL(/start_date=2026-06-22/);
        await expect(page.locator('.cashflow-chart .apexcharts-canvas')).toBeVisible();
        const labels = await page.locator('.cashflow-chart .apexcharts-xaxis-texts-g text').allTextContents();
        const count = last === 'تیر' ? 1 : 3;
        expect(labels).toHaveLength(count);
        expect(labels.join(' ')).not.toContain('مهر');
        await page.screenshot({ path: info.outputPath('chart.png'), fullPage: true });
    });
}

}
