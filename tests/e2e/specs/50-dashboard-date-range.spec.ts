import { expect, Page, test } from '@playwright/test';
import { login } from '../support/auth';
import { fixtures, latinDigits } from '../support/fixtures';
import { persianDigits } from '../support/payments';
import { clearServerClock, incomeTotal, setCompanySetting, setServerClock } from '../support/stack';
import { addMonths, calendar, dayToIso, partsOf } from '../../../resources/assets/js/plugins/date-range.js';

/**
 * Phase 5: dashboard date range.
 *
 * Every range is chosen with real clicks on the calendar. Expected Gregorian
 * bounds and Jalali labels are written out by hand below; expected totals come
 * from the fixture rows (fixtures.json → dashboard_income), not from the app.
 * The cash-flow "incoming" total is read from its exact-amount tooltip.
 *
 * Calendar-click ranges lie between 2025-03-19 and 2026-03-21, where the fixture
 * rows are the only alpha income. Presets cover today's months, where invoice
 * payments (fixtures and earlier specs) also count; their reference total is
 * summed from the transactions table by e2e:income-total.
 */

type Income = { paid_at: string; amount: number };

type Step = { year: number; month: string } | 'next' | 'previous' | { day: string } | { absent: string };

type RangeCase = { name: string; steps: Step[]; start: string; end: string; shown: string };

const DEFAULT_SHOWN = '۱۴۰۵/۰۱/۰۱ ~ ۱۴۰۵/۱۲/۲۹';

const CASES: RangeCase[] = [
    {
        name: 'one day: 30 Esfand 1403 (leap year)',
        steps: [{ year: 1403, month: 'اسفند' }, { day: '۳۰ اسفند ۱۴۰۳' }, { day: '۳۰ اسفند ۱۴۰۳' }],
        start: '2025-03-20',
        end: '2025-03-20',
        shown: '۱۴۰۳/۱۲/۳۰ ~ ۱۴۰۳/۱۲/۳۰',
    },
    {
        name: 'leap Esfand into Farvardin across the year, with the month arrow',
        steps: [{ year: 1403, month: 'اسفند' }, { day: '۳۰ اسفند ۱۴۰۳' }, 'next', { day: '۱ فروردین ۱۴۰۴' }],
        start: '2025-03-20',
        end: '2025-03-21',
        shown: '۱۴۰۳/۱۲/۳۰ ~ ۱۴۰۴/۰۱/۰۱',
    },
    {
        name: 'month boundary: 31 Farvardin – 1 Ordibehesht 1404',
        steps: [{ year: 1404, month: 'فروردین' }, { day: '۳۱ فروردین ۱۴۰۴' }, 'next', { day: '۱ اردیبهشت ۱۴۰۴' }],
        start: '2025-04-20',
        end: '2025-04-21',
        shown: '۱۴۰۴/۰۱/۳۱ ~ ۱۴۰۴/۰۲/۰۱',
    },
    {
        name: 'clicked in reverse order: the range is still sent start-first',
        steps: [{ year: 1404, month: 'اردیبهشت' }, { day: '۱ اردیبهشت ۱۴۰۴' }, 'previous', { day: '۳۱ فروردین ۱۴۰۴' }],
        start: '2025-04-20',
        end: '2025-04-21',
        shown: '۱۴۰۴/۰۱/۳۱ ~ ۱۴۰۴/۰۲/۰۱',
    },
    {
        name: 'year boundary: 29 Esfand 1404 (common year) – 1 Farvardin 1405',
        steps: [{ year: 1404, month: 'اسفند' }, { absent: '۳۰ اسفند ۱۴۰۴' }, { day: '۲۹ اسفند ۱۴۰۴' }, 'next', { day: '۱ فروردین ۱۴۰۵' }],
        start: '2026-03-20',
        end: '2026-03-21',
        shown: '۱۴۰۴/۱۲/۲۹ ~ ۱۴۰۵/۰۱/۰۱',
    },
    {
        name: 'whole Farvardin 1404',
        steps: [{ year: 1404, month: 'فروردین' }, { day: '۱ فروردین ۱۴۰۴' }, { day: '۳۱ فروردین ۱۴۰۴' }],
        start: '2025-03-21',
        end: '2025-04-20',
        shown: '۱۴۰۴/۰۱/۰۱ ~ ۱۴۰۴/۰۱/۳۱',
    },
];

function dashboardPath(): string {
    return `/${fixtures().companies.alpha.id}`;
}

function expectedIncome(start: string, end: string): number {
    const rows = (fixtures() as unknown as { dashboard_income: Income[] }).dashboard_income;

    return rows.filter((r) => r.paid_at.slice(0, 10) >= start && r.paid_at.slice(0, 10) <= end).reduce((sum, r) => sum + r.amount, 0);
}

function rangeUrl(start: string, end: string): RegExp {
    return new RegExp(`${dashboardPath()}\\?start_date=${start}&end_date=${end}$`);
}

const trigger = (page: Page) => page.getByTestId('date-range-trigger');
const panel = (page: Page) => page.getByTestId('date-range-panel');
const shown = (page: Page) => page.getByTestId('date-range-value');

async function incoming(page: Page): Promise<number> {
    const text = await page.locator('#tooltip-cashflow-incoming').textContent();

    return Number(latinDigits(text ?? '').replace(/[^0-9]/g, ''));
}

async function openPicker(page: Page): Promise<void> {
    await trigger(page).click();
    await expect(panel(page)).toBeVisible();
}

async function run(page: Page, steps: Step[]): Promise<void> {
    const p = panel(page);

    for (const step of steps) {
        if (step === 'next') {
            await p.getByTestId('date-range-next-month').click();
        } else if (step === 'previous') {
            await p.getByTestId('date-range-previous-month').click();
        } else if ('year' in step) {
            await p.getByTestId('date-range-year').selectOption({ label: persianDigits(String(step.year)) });
            await p.getByTestId('date-range-month').selectOption({ label: step.month });
        } else if ('absent' in step) {
            await expect(p.getByRole('button', { name: step.absent, exact: true })).toHaveCount(0);
        } else {
            await p.getByRole('button', { name: step.day, exact: true }).click();
        }
    }
}

async function applyAndWait(page: Page, url: RegExp): Promise<void> {
    await panel(page).getByTestId('date-range-apply').click();
    await expect(page).toHaveURL(url);
    await page.waitForLoadState('load');
    await expect(trigger(page)).toBeEnabled();
}

/** Asserts every day button of the shown month is on screen and is the element that receives a click there. */
async function expectAllDaysReachable(page: Page, count: number): Promise<void> {
    const days = panel(page).locator('.adr-day');

    await expect(days).toHaveCount(count);

    for (let i = 0; i < count; i += 1) {
        await days.nth(i).scrollIntoViewIfNeeded();

        const reachable = await days.nth(i).evaluate((el) => {
            const r = el.getBoundingClientRect();
            const hit = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2);

            return r.width >= 32 && r.height >= 32 && r.right <= window.innerWidth && r.left >= 0 && !!hit && el.contains(hit);
        });

        expect(reachable, `day ${i + 1} of ${count}`).toBe(true);
    }
}

test.describe('dashboard date range', () => {
    test.beforeEach(async ({ page }) => {
        await login(page, fixtures().users.alpha_admin.email);
        await page.goto(dashboardPath());
        await expect(shown(page)).toHaveText(DEFAULT_SHOWN);
    });

    for (const c of CASES) {
        test(`range by calendar clicks — ${c.name}`, async ({ page }) => {
            await openPicker(page);
            await run(page, c.steps);

            await expect(panel(page).getByTestId('date-range-status')).toContainText(c.shown.split(' ~ ')[0]);
            await applyAndWait(page, rangeUrl(c.start, c.end));

            await expect(shown(page)).toHaveText(c.shown);
            expect(await incoming(page)).toBe(expectedIncome(c.start, c.end));

            // Refresh keeps the URL, the displayed range and the data.
            await page.reload();
            await expect(page).toHaveURL(rangeUrl(c.start, c.end));
            await expect(shown(page)).toHaveText(c.shown);
            expect(await incoming(page)).toBe(expectedIncome(c.start, c.end));
        });
    }

    for (const viewport of [{ name: 'desktop', width: 1366, height: 768 }, { name: 'narrow', width: 900, height: 844 }]) {
        test(`every day of a month is reachable — ${viewport.name}`, async ({ page }, testInfo) => {
            await page.setViewportSize({ width: viewport.width, height: viewport.height });
            await page.reload();

            await openPicker(page);

            const box = await panel(page).boundingBox();
            expect(box).not.toBeNull();
            expect(box!.x).toBeGreaterThanOrEqual(0);
            expect(box!.x + box!.width).toBeLessThanOrEqual(viewport.width + 1);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);

            if (viewport.width < 640) {
                await expect(panel(page)).toHaveClass(/adr-sheet/);
            }

            await expect(panel(page).locator('.adr-grid thead th').first()).toHaveText('ش');
            await expectAllDaysReachable(page, 31); // Farvardin 1405

            await run(page, [{ year: 1403, month: 'اسفند' }]);
            await expectAllDaysReachable(page, 30);

            await run(page, [{ year: 1404, month: 'اسفند' }]);
            await expectAllDaysReachable(page, 29);

            await page.screenshot({ path: testInfo.outputPath(`date-range-${viewport.name}.png`) });

            await run(page, [{ day: '۲۹ اسفند ۱۴۰۴' }, 'next', { day: '۱ فروردین ۱۴۰۵' }]);
            await applyAndWait(page, rangeUrl('2026-03-20', '2026-03-21'));
            expect(await incoming(page)).toBe(expectedIncome('2026-03-20', '2026-03-21'));
        });
    }

    test('one chosen day cannot be applied; cancel and Escape discard the draft', async ({ page }) => {
        const navigations: string[] = [];
        page.on('request', (r) => {
            if (r.isNavigationRequest() && r.frame() === page.mainFrame()) navigations.push(r.url());
        });

        await openPicker(page);
        await run(page, [{ day: '۱۰ فروردین ۱۴۰۵' }]);
        await expect(panel(page).getByTestId('date-range-status')).toContainText('روز پایان را انتخاب کنید');
        await expect(panel(page).getByTestId('date-range-apply')).toBeDisabled();

        await page.keyboard.press('Escape');
        await expect(panel(page)).toBeHidden();
        await expect(trigger(page)).toBeFocused();
        await expect(shown(page)).toHaveText(DEFAULT_SHOWN);

        // Reopening starts again from the range the page shows.
        await openPicker(page);
        await expect(panel(page).getByTestId('date-range-status')).toContainText('۱۴۰۵/۰۱/۰۱');
        await expect(panel(page).getByTestId('date-range-status')).toContainText('۱۴۰۵/۱۲/۲۹');

        await run(page, [{ day: '۵ فروردین ۱۴۰۵' }, { day: '۷ فروردین ۱۴۰۵' }]);
        await panel(page).getByTestId('date-range-cancel').click();
        await expect(panel(page)).toBeHidden();

        // Clicking outside the panel also cancels.
        await openPicker(page);
        await run(page, [{ day: '۵ فروردین ۱۴۰۵' }]);
        await page.mouse.click(5, 700);
        await expect(panel(page)).toBeHidden();

        await expect(page).toHaveURL(new RegExp(`${dashboardPath()}$`));
        await expect(shown(page)).toHaveText(DEFAULT_SHOWN);
        expect(navigations).toEqual([]);
    });

    test('clear shows an empty selection and returns to the default financial year', async ({ page }) => {
        await page.goto(`${dashboardPath()}?start_date=2025-03-20&end_date=2025-03-21`);
        await expect(shown(page)).toHaveText('۱۴۰۳/۱۲/۳۰ ~ ۱۴۰۴/۰۱/۰۱');

        await openPicker(page);
        await panel(page).getByTestId('date-range-clear').click();

        await expect(panel(page).getByTestId('date-range-status')).toHaveText('بدون بازه؛ سال مالی جاری نمایش داده می‌شود');
        await expect(panel(page).locator('.adr-day[aria-pressed="true"]')).toHaveCount(0);
        await expect(panel(page).getByTestId('date-range-clear')).toBeDisabled();
        await expect(panel(page).getByTestId('date-range-apply')).toBeEnabled();

        await applyAndWait(page, new RegExp(`${dashboardPath()}$`));
        await expect(shown(page)).toHaveText(DEFAULT_SHOWN);
    });

    test('presets fill the calendar, then apply', async ({ page }) => {
        const now = Math.floor(Date.now() / 1000);
        const todayIso = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Tehran' }).format(new Date(now * 1000));
        const jalali = calendar('jalali');
        const today = partsOf(todayIso, 'jalali')!;
        const previous = addMonths(today.y, today.m, -1);
        const bounds = (y: number, m: number) => ({
            start: dayToIso(jalali.toDay(y, m, 1)),
            end: dayToIso(jalali.toDay(y, m, jalali.monthLength(y, m))),
        });

        // Freeze the server at this instant so "today" cannot change during the test.
        setServerClock(now);

        try {
            await page.reload();

            const expected: Array<[string, { start: string; end: string }]> = [
                ['today', { start: todayIso, end: todayIso }],
                ['this_month', bounds(today.y, today.m)],
                ['previous_month', bounds(previous.y, previous.m)],
                ['this_year', { start: dayToIso(jalali.toDay(today.y, 1, 1)), end: dayToIso(jalali.toDay(today.y, 12, jalali.monthLength(today.y, 12))) }],
            ];

            for (const [key, range] of expected) {
                await openPicker(page);
                await panel(page).getByTestId(`date-range-preset-${key}`).click();
                await expect(panel(page).getByTestId(`date-range-preset-${key}`)).toHaveAttribute('aria-pressed', 'true');
                await expect(panel(page).locator(`.adr-day[data-date="${range.start}"]`)).toHaveAttribute('aria-pressed', 'true');

                if (key === 'this_year') {
                    // Unchanged from the default: apply just closes, nothing is requested.
                    await panel(page).getByTestId('date-range-cancel').click();
                    continue;
                }

                await applyAndWait(page, rangeUrl(range.start, range.end));
                expect(await incoming(page)).toBe(incomeTotal(fixtures().companies.alpha.id, range.start, range.end));
            }
        } finally {
            clearServerClock();
        }
    });

    test('back and forward show the range each page was loaded with', async ({ page }) => {
        await openPicker(page);
        await run(page, [{ year: 1403, month: 'اسفند' }, { day: '۳۰ اسفند ۱۴۰۳' }, 'next', { day: '۱ فروردین ۱۴۰۴' }]);
        await applyAndWait(page, rangeUrl('2025-03-20', '2025-03-21'));

        await openPicker(page);
        await run(page, [{ year: 1404, month: 'فروردین' }, { day: '۳۱ فروردین ۱۴۰۴' }, 'next', { day: '۱ اردیبهشت ۱۴۰۴' }]);
        await applyAndWait(page, rangeUrl('2025-04-20', '2025-04-21'));

        await page.goBack();
        await expect(page).toHaveURL(rangeUrl('2025-03-20', '2025-03-21'));
        await expect(shown(page)).toHaveText('۱۴۰۳/۱۲/۳۰ ~ ۱۴۰۴/۰۱/۰۱');
        await expect(trigger(page)).toBeEnabled();
        await expect(panel(page)).toBeHidden();
        expect(await incoming(page)).toBe(expectedIncome('2025-03-20', '2025-03-21'));

        await page.goBack();
        await expect(page).toHaveURL(new RegExp(`${dashboardPath()}$`));
        await expect(shown(page)).toHaveText(DEFAULT_SHOWN);

        await page.goForward();
        await page.goForward();
        await expect(page).toHaveURL(rangeUrl('2025-04-20', '2025-04-21'));
        await expect(shown(page)).toHaveText('۱۴۰۴/۰۱/۳۱ ~ ۱۴۰۴/۰۲/۰۱');
        expect(await incoming(page)).toBe(expectedIncome('2025-04-20', '2025-04-21'));

        // The restored page still works.
        await openPicker(page);
        await expect(panel(page).getByTestId('date-range-apply')).toBeEnabled();
    });

    test('a malformed range in the URL is refused with a message', async ({ page }) => {
        for (const query of ['start_date=2026-03-23&end_date=undefined', 'start_date=abc&end_date=xyz', 'start_date=2025-04-21&end_date=2025-04-20', 'start_date=2026-02-30&end_date=2026-03-01']) {
            const response = await page.goto(`${dashboardPath()}?${query}`);

            expect(response?.status(), query).toBe(200);
            await expect(page, query).toHaveURL(new RegExp(`${dashboardPath()}$`));
            await expect(page.getByText('بازه تاریخ نامعتبر بود و اعمال نشد', { exact: false }), query).toBeVisible();
            await expect(shown(page), query).toHaveText(DEFAULT_SHOWN);
        }
    });
});

test.describe('dashboard date range — loading state', () => {
    // The app's service worker answers page requests itself, and Playwright cannot route requests a
    // service worker handles; block it here so the dashboard response can be held.
    test.use({ serviceWorkers: 'block' });

    test.beforeEach(async ({ page }) => {
        await login(page, fixtures().users.alpha_admin.email);
        await page.goto(dashboardPath());
        await expect(shown(page)).toHaveText(DEFAULT_SHOWN);
    });

    test('rapid changes: while a range is loading nothing else can be sent', async ({ page }) => {
        const navigations: string[] = [];
        page.on('request', (r) => {
            if (r.isNavigationRequest() && r.frame() === page.mainFrame()) navigations.push(r.url());
        });

        // Hold the dashboard response so the loading state lasts until the test releases it.
        let held = false;
        let release: () => void = () => undefined;
        const gate = new Promise<void>((resolve) => (release = resolve));
        await page.route(/start_date=/, async (route) => {
            held = true;
            await gate;
            await route.continue();
        });

        await openPicker(page);
        await run(page, [{ year: 1404, month: 'فروردین' }, { day: '۳۱ فروردین ۱۴۰۴' }, 'next', { day: '۱ اردیبهشت ۱۴۰۴' }]);

        const applyBox = (await panel(page).getByTestId('date-range-apply').boundingBox())!;
        const presetBox = (await panel(page).getByTestId('date-range-preset-today').boundingBox())!;

        // While a navigation is pending Playwright will not query the old page, so the page samples its
        // own controls every 50 ms into sessionStorage, which survives the navigation.
        await page.evaluate(() => {
            const samples: unknown[] = [];
            const button = (selector: string) => document.querySelector(selector) as HTMLButtonElement | null;
            const started = Date.now();
            const timer = window.setInterval(() => {
                samples.push({
                    trigger: button('[data-testid="date-range-trigger"]')?.disabled ?? null,
                    apply: button('[data-testid="date-range-apply"]')?.disabled ?? null,
                    applyText: button('[data-testid="date-range-apply"]')?.textContent?.trim() ?? null,
                    preset: button('[data-testid="date-range-preset-today"]')?.disabled ?? null,
                    presetPressed: button('[data-testid="date-range-preset-today"]')?.getAttribute('aria-pressed') ?? null,
                    day: button('.adr-day')?.disabled ?? null,
                });
                sessionStorage.setItem('adr-loading-samples', JSON.stringify(samples));

                if (Date.now() - started > 10_000) window.clearInterval(timer);
            }, 50);
        });

        // Real mouse clicks at the buttons' positions; unlike locator.click they do not wait for the held navigation.
        await page.mouse.click(applyBox.x + applyBox.width / 2, applyBox.y + applyBox.height / 2);
        await expect.poll(() => held, { timeout: 10_000 }).toBe(true);

        // A second apply and a preset click while loading.
        await page.mouse.click(applyBox.x + applyBox.width / 2, applyBox.y + applyBox.height / 2);
        await page.mouse.click(presetBox.x + presetBox.width / 2, presetBox.y + presetBox.height / 2);
        // Give the old page a few samples after those clicks before releasing the response.
        await new Promise((resolve) => setTimeout(resolve, 500));

        release();
        await expect(page).toHaveURL(rangeUrl('2025-04-20', '2025-04-21'));
        await page.waitForLoadState('load');
        await expect(shown(page)).toHaveText('۱۴۰۴/۰۱/۳۱ ~ ۱۴۰۴/۰۲/۰۱');

        type Sample = { trigger: boolean; apply: boolean; applyText: string; preset: boolean; presetPressed: string; day: boolean };
        const samples: Sample[] = JSON.parse((await page.evaluate(() => sessionStorage.getItem('adr-loading-samples'))) ?? '[]');
        const firstLoading = samples.findIndex((sample) => sample.applyText === 'در حال اعمال…');

        expect(firstLoading, 'the loading state was observed').toBeGreaterThanOrEqual(0);
        // Samples taken during the 500 ms after the extra clicks, at 50 ms intervals.
        expect(samples.length - firstLoading).toBeGreaterThanOrEqual(8);

        for (const sample of samples.slice(firstLoading)) {
            expect(sample).toEqual({ trigger: true, apply: true, applyText: 'در حال اعمال…', preset: true, presetPressed: 'false', day: true });
        }

        expect(navigations.filter((u) => u.includes('start_date='))).toHaveLength(1);
        await page.unroute(/start_date=/);
    });
});

test.describe('dashboard date range — localisation', () => {
    test('Gregorian calendar: same picker and contract', async ({ page }) => {
        const company = fixtures().companies.alpha.id;

        setCompanySetting(company, 'localisation.calendar', 'gregorian');

        try {
            await login(page, fixtures().users.alpha_admin.email);
            await page.goto(dashboardPath());

            await openPicker(page);
            await expect(panel(page).locator('.adr-grid thead th').first()).toHaveText('ی');

            await panel(page).getByTestId('date-range-year').selectOption('2025');
            await panel(page).getByTestId('date-range-month').selectOption('3');
            await expectAllDaysReachable(page, 31);

            await panel(page).locator('.adr-day[data-date="2025-03-19"]').click();
            await panel(page).locator('.adr-day[data-date="2025-03-21"]').click();
            await applyAndWait(page, rangeUrl('2025-03-19', '2025-03-21'));

            // Persian digits are tied to the Jalali calendar (use_persian_digits()).
            await expect(shown(page)).toHaveText('2025/03/19 ~ 2025/03/21');
            expect(await incoming(page)).toBe(expectedIncome('2025-03-19', '2025-03-21'));
        } finally {
            setCompanySetting(company, 'localisation.calendar', 'jalali');
        }

        await page.goto(dashboardPath());
        await expect(shown(page)).toHaveText(DEFAULT_SHOWN);
    });

    test('invoice date fields keep their Jalali picker', async ({ page }) => {
        await login(page, fixtures().users.alpha_admin.email);
        await page.goto(`${dashboardPath()}/sales/invoices/create`);

        const input = page.getByPlaceholder('واردکردن تاریخ فاکتور');
        await expect(input).toBeVisible();
        await input.click();

        const days = page.locator('.vpd-days .vpd-day:not(.vpd-empty)');
        await expect(days.first()).toBeVisible();

        // Seven distinct columns in the first full week: the grid is not collapsed.
        const columns = await days.evaluateAll((els) => new Set(els.slice(7, 14).map((el) => Math.round(el.getBoundingClientRect().x))).size);
        expect(columns).toBe(7);

        await days.nth(9).click();
        await page.locator('.vpd-actions button').filter({ hasText: 'تایید' }).click();
        await expect(input).toHaveValue(/^[۰-۹]{4}\/[۰-۹]{2}\/[۰-۹]{2}$/);

        // The dashboard picker's styles are not loaded here.
        expect(await page.locator('.adr').count()).toBe(0);
    });
});
