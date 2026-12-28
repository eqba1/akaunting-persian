# Phase 5 — Dashboard date range

## 1. Reproduced before any change

Browser (in-app pane and Playwright, Jalali company alpha, fa-IR):

| Observation | Evidence |
|---|---|
| The calendar opened as a single column: only days 1–5 of the month could be clicked | computed layout: the header container's rule `.suggestion-buttons button { margin: .5rem 0 }` (app.css) also hit the library's floated month arrows; pushed 8 px below the 50 px controls bar, the floats narrowed the next `overflow:hidden` block (`.vpd-month`) to 216 px, the 7 weekday cells wrapped, and the wrapped floats squeezed `.vpd-days` to 82 px |
| Choosing one day and pressing تایید navigated to `?start_date=2026-03-23&end_date=undefined` → **HTTP 500** | log: `Could not parse 'undefined'` in `DateTime::getFinancialWeeks()` via `getDatePickerShortcuts()` |
| `?start_date=abc&end_date=xyz` and `?start_date=2026-02-30&end_date=2026-13-01` → **HTTP 500** | same code path |
| Reversed range accepted silently (widgets query an empty `BETWEEN`) | page 200, picker showed the reversed text |
| Only `start_date`: data fell back to the fiscal year while the picker showed start → today | picker text vs. controller merge |

Failing tests recorded before the fix:

| Test | Result before fix | Kept at |
|---|---|---|
| E2E reproduction (3 tests) | **3 failed**: 28 of 31 days unreachable; URL contained `undefined`; status 500 | `storage/app/test-reports/phase5/repro-before-fix/` (spec replaced by `50-dashboard-date-range.spec.ts`) |
| `tests/Feature/Common/DashboardDateRangeTest.php` (22 tests) | **5 errors, 9 failures** | `storage/app/test-reports/phase5/phpunit-before-fix.log` |

The PHPUnit run also exposed two server defects not visible in the browser at first:

| Defect | Before | Cause |
|---|---|---|
| Shortcuts depend on the range being viewed | with `2026-03-21..2026-04-15` selected, "this week/month/quarter" all became the first period of the fiscal year | `getFinancialWeeks/Months/Quarters()` size their lists from `request('end_date')` |
| "Previous" shortcuts ignore the Jalali calendar | previous month `2026-07-23..2026-08-31` (should be Mordad 1405 `..2026-08-22`); previous quarter started `03-22` | Gregorian `subMonth()->endOfMonth()` / `subQuarter()` |

The valid-range totals were already correct (7 data-driven ranges passed before the fix): the aggregation was not the defect.

## 2. What changed

| Piece | Where |
|---|---|
| Range contract: both dates, strict `Y-m-d`, real day, 1900–2199, start ≤ end, ≤ 3660 days; otherwise refused whole | `app/Utilities/DateRange.php` (`fromRequest`, `date`, `days`, `picker`) |
| Dashboard: refused range → redirect to the same dashboard without a range + warning; valid or default range → `$date_range` published; widgets read the canonical range | `app/Http/Controllers/Common/Dashboards.php` |
| Widget data endpoint refuses a malformed range with 422 | `app/Http/Controllers/Common/Widgets.php` |
| Shortcuts anchored at the fiscal-year start, stepped on the active calendar, independent of the request; "today" added | `app/Traits/DateTime.php` (`getDatePickerShortcuts`, `getPeriodStart`, `getPeriodAround`); also used by report filters |
| One client conversion point: Jalali/Gregorian ⇄ Julian day, ISO validation, ordering, URL building | `resources/assets/js/plugins/date-range.js` |
| RTL range picker: trigger, presets (today, this month, this quarter, fiscal year, previous month, previous year), month/year selects and arrows, day grid of buttons, draft separate from the applied range, apply / cancel / clear, Escape and outside click cancel, bottom sheet under 640 px, disabled while loading, reset on back/forward cache restore | `resources/assets/js/components/AkauntingDateRange.vue` |
| Dashboard uses it for both calendars (the Jalali library picker, Element date picker and shortcut dropdown are removed from this page only) | `resources/views/common/dashboards/show.blade.php`, `resources/assets/js/views/common/dashboards.js` |
| Texts | `resources/lang/{fa-IR,en-GB,en-US}/date_range.php` |
| Rebuilt only `public/js/common/dashboards.min.js` (`webpack.bundle.mix.js`, `MIX_BUNDLE=common/dashboards`) | previous file kept outside the repository for comparison |

Contract between the pieces:

```
page → picker   window.dashboard_date_range = {url, value:{start,end,is_default}, presets[], calendar, months[12], weekdays[7], persian_digits, texts}
picker → page   @apply(range | null)          range = {start:'YYYY-MM-DD', end:'YYYY-MM-DD'} ordered and valid; null = default fiscal year
page → server   buildRangeUrl(url, range)     throws for an invalid range, so one is never sent
server          DateRange::fromRequest        default | valid | invalid (→ 302 + warning)
```

Invoice and other date inputs (`AkauntingDate.vue`, the library picker) are untouched.

## 3. Activation and rollback

No migration and no setting. Deploy the PHP, Blade, language files and the rebuilt `public/js/common/dashboards.min.js`.
Rollback: restore those files from version control (and the previous bundle); nothing is stored.

## 4. Tests run and actual results

### Calendar arithmetic (client)

| Check | Result |
|---|---|
| `date-range.js` against the installed `jalaali-js` 1.2.8, every day 1900-01-01 … 2199-12-31 (Jalali ⇄ day number round trip, weekday vs. `Date.UTC`), leap years and month lengths 1279–1578 | **109,573 days, 3,600 months, 0 mismatches** |
| `date-range.js` against the server calendar (`Morilog\Jalali\CalendarUtils`), every day 2015–2035 | **7,670 days, 0 mismatches** |

### PHPUnit

```bash
docker run --rm -v "$PWD":/app -w /app akaunting-php:8.2 timeout 500 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage --filter DashboardDateRangeTest
```

| Run | Result |
|---|---|
| before the fix | 22 tests: **5 errors** (HTTP 500 exceptions), **9 failures** (8 malformed ranges accepted or crashing, shortcuts, Gregorian reversed range) |
| after the server fix, with `JalaliFinancialPeriodTest` and `DashboardsTest` | **OK — 42 tests, 143 assertions** |
| after the Blade change, with `DashboardsTest` | **OK — 34 tests, 97 assertions** |
| widget-data guard test added | 1 error: the endpoint's own form request needs `dashboard_id`, `name`, `class` (test payload) → added → **OK — 23 tests, 71 assertions** |
| regression `--filter Reports` (report filters use the shortcuts) | **OK — 22 tests, 121 assertions** |
| regression `--filter 'Localisation\|Dashboard\|Reports\|Widget\|DateRange'` | **OK — 83 tests, 307 assertions** |

`DashboardDateRangeTest` covers: 12 malformed ranges refused whole with a warning; 7 Jalali ranges (one day in a leap Esfand, leap Esfand → Farvardin, whole Farvardin, month boundary, fiscal year 1404, 1404/12/29 → 1405/01/01, empty range) whose cash-flow totals are distinct powers of two; default range = fiscal year 1405; shortcuts identical with and without a selected range and equal to Shahrivar / fiscal year 1405; Gregorian calendar with the same contract; widget-data endpoint 422.

### Browser E2E (Chromium, MySQL 8.0, fresh reset)

```bash
(cd tests/e2e && ./node_modules/.bin/playwright test --global-timeout=590000)
```

Spec `50-dashboard-date-range` (16 tests). Ranges are picked with real clicks (year/month selects, arrows, day buttons found by their Persian accessible name); expected Gregorian bounds and Jalali labels are written by hand; expected totals come from the fixture rows or, for presets, from `e2e:income-total` (a direct SQL sum), never from the widget code.

| Test | Proves |
|---|---|
| 6 × calendar ranges | one day (30 Esfand 1403), leap Esfand → Farvardin across the year with the arrow, 31 Farvardin → 1 Ordibehesht, the same clicked in reverse (still sent start-first), 29 Esfand 1404 (no day 30) → 1 Farvardin 1405, whole Farvardin; URL, trigger text and cash-flow total; identical after reload |
| every day reachable — desktop 1366 / mobile 390 | Farvardin 1405 (31), Esfand 1403 (30), Esfand 1404 (29): each day button on screen and the element hit at its centre; panel inside the viewport; no page overflow; bottom sheet on mobile; Saturday first; apply works |
| single day / cancel / Escape / outside click | apply disabled with one day; Escape returns focus to the trigger; reopening starts from the shown range; no navigation at all |
| clear | empty status text, no selected day, apply returns to the default fiscal year URL |
| presets | today, this month, previous month, fiscal year (server clock frozen at the test's instant); chip pressed, calendar shows the start, URL and total |
| back / forward | each history entry shows its own range and total; restored page usable |
| rapid changes | response held; during loading the trigger, apply ("در حال اعمال…"), presets and days are disabled; a second apply and a preset click change nothing; exactly one range navigation |
| malformed URL ranges | `undefined`, text, reversed, impossible day → 200 on the dashboard without a range, warning visible, default range shown |
| Gregorian calendar (setting switched by `e2e:setting`, restored after) | Sunday first, all 31 days of March 2025 reachable, range 2025-03-19 … 21 → URL, Latin digits, total |
| invoice date input | the invoice form's Jalali picker still opens with 7 columns, sets a Jalali date; dashboard picker styles are not on that page |

| Run | Result |
|---|---|
| spec 50 alone, run 1 | 13 passed, 3 failed — (a) presets: test reference ignored the fixture invoice payment on 2026-08-01 inside "previous month" → reference total moved to `e2e:income-total`; (b) Gregorian: expected Persian digits, but the app ties Persian digits to the Jalali calendar (`use_persian_digits()`) → expectation corrected; (c) rapid changes: the response hold had no effect — the trace shows the dashboard's requests are answered by the app's service worker, which Playwright cannot route → that test blocks service workers |
| run 2 | 14 passed, 2 failed — (a) `e2e:income-total` returned 0: `getIncomeTypes()` is empty in the console process → plain SQL filter; (b) `locator.click` waits for the navigation it starts, which was being held → mouse clicks at the button position |
| run 3 | 15 passed, 1 failed — locator queries and `page.evaluate` also wait for the pending navigation (poll timed out without a value) → the old page samples its own controls into `sessionStorage`, read after the navigation |
| rapid test alone | **1 passed** |
| full suite, run 1 | 45 passed (Phases 0–4), **7 failed + 9 did not run** in spec 50: every admin sign-in bounced. Cause: the Phase 3 spec froze the server clock up to 9 minutes ahead of real time and its emergency step stored `sessions_revoked_at` there, so later sign-ins of that admin were refused until real time caught up (observed: revocation 31 s in the future ten minutes after the run). Fixed in `30-two-factor.spec.ts`: its clock anchor starts ten minutes in the past. Not an application defect (a real clock does not move backwards) |
| **full suite, run 2** | **61 passed (3.8 min)** — Phase 0 (10), 1 (11), 2 (9), 3 (6), 4 (9), 5 (16) |

Reports, traces and screenshots: `storage/app/test-reports/phase5/e2e/` (`artifacts/50-dashboard-date-range-*-reachable-*/date-range-{desktop,mobile}.png`). Failing reproduction before the fix: `storage/app/test-reports/phase5/repro-before-fix/`.

Visual review of the screenshots: desktop panel under the trigger, 7 Saturday-first columns, presets wrap, status shows the range and day count; mobile bottom sheet, arrows point the right way in RTL.

### Full PHPUnit suite

```bash
docker run --rm -v "$PWD":/app -w /app akaunting-php:8.2 timeout 2700 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage
```

**OK — 433 tests, 2385 assertions** (11:36; 410 before this phase). Log: `storage/app/test-reports/phase5/full.log`.

**Phase 5 exit criteria met:** failing tests recorded before the fix; targeted PHPUnit, real-browser E2E (61/61 including Phases 0–4) and the full suite pass.

## 5. Remaining limits

| Limit | Note |
|---|---|
| Gregorian month and weekday names | taken from Carbon's translations for the app locale |
| Year select | the current year −15 … +5, widened to include the shown and selected range; arrows go further |
| Report pages | their own date filter is unchanged; they now receive the corrected shortcut periods and a "today" option |
| Service worker | the admin pages are served through the app's service worker; one E2E test disables it to hold a response |
| Pre-existing, not changed | lazy-load errors logged by the portal payment-history widget (suggested as a separate task) |

