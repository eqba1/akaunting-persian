# Phase 7 — No "Powered by Akaunting" attribution or promotion in the application layouts

> This edition shows Akaunting's name, logo and attribution again (`resources/views/components/attribution.blade.php`),
> because the license requires them in a distributed copy. The adverts stay removed.

> **2026-12-28:** the online gateways (Zarinpal, `modules/IranianPayments`, and PayPal) were removed from the project.
> Mentions of them below are history.

A small UI change, so no module: the layout and view files are edited directly.

## 1. Found before the change

| Place | Content | Loaded from |
|---|---|---|
| Admin, signed and preview footers | "طراحی شده توسط Akaunting: نرم افزار حسابداری رایگان" linking to akaunting.com, plus the version | `trans('footer.powered')`, `footer.link`, `footer.software` |
| Portal footer | same, plus the version | same |
| Sign-in footer | attribution and link | same |
| Admin header | "suggested apps" buttons | `<x-suggestions />`, which asks Akaunting's app store API |
| Admin and portal side menus | help icon opening Akaunting's support site | `trans('header.support_link')` = `https://akaunting.com/support` (found by the E2E link check, not in the first review) |
| Dashboard | Bank Feeds advert with an image | `App\Widgets\BankFeeds` → `assets.akaunting.com/software/admin/bank-feeds.png`; swapped into every new dashboard by `Widgets::optimizeCoreWidgets()` and listed in `database/seeds/Dashboards.php` |
| Portal invoice list, portal payment list (when empty) | "Now create your own invoice — it's free / Get started for free" → `akaunting.com/accounting-software?utm_…&utm_campaign=plg`, animated image | `assets.akaunting.com/software/portal/{invoice,payment}.gif` |
| Portal and signed "payment received" page | the same sign-up promotion | `assets.akaunting.com/software/portal/finish.gif` |

Failing tests recorded before the change: PHPUnit `PromotionRemovalTest` 6 tests, **6 failures**
(`storage/app/test-reports/phase7/phpunit-before-fix.log`; one of them was a test mistake, see §4) and E2E
`70-promotion-removal` **5 of 5 failed** on the attribution text
(`storage/app/test-reports/phase7/e2e-before-fix/`).

## 2. What changed

| File | Change |
|---|---|
| `resources/views/components/layouts/admin/footer.blade.php` | attribution and link removed; version kept (useful for support) |
| `resources/views/components/layouts/{portal,signed,preview}/footer.blade.php` | attribution, link and version removed; the vertical spacing kept so customer pages keep their layout; `footer_start` / `footer_end` stacks kept |
| `resources/views/components/layouts/auth/footer.blade.php` | attribution and link removed; stacks kept |
| `resources/views/components/layouts/admin/header.blade.php` | `<x-suggestions />` no longer rendered (stacks kept) |
| `resources/views/components/layouts/{admin,portal}/menu.blade.php` | help icon linking to akaunting.com/support removed (no script referenced it) |
| `app/Utilities/Widgets.php` | `optimizeCoreWidgets()` no longer replaces a core widget with Bank Feeds |
| `database/seeds/Dashboards.php` | Bank Feeds removed from the default dashboard |
| `resources/views/widgets/bank_feeds.blade.php` | renders the Bank Feeds app's own widget when that app is installed, otherwise nothing — dashboards that already have the widget lose the advert without a data change |
| `resources/views/portal/{invoices,payments}/index.blade.php` | empty state: a neutral sentence, no link or image |
| `resources/views/components/layouts/portal/finish/content.blade.php` | empty; the page title ("پرداخت دریافت شد، سپاسگزاریم!") and the buttons remain |
| `resources/lang/{fa-IR,en-GB,en-US}/portal.php` | `no_invoices`, `no_payments` added (old keys kept) |

Not changed, on purpose:

| Content | Reason |
|---|---|
| Email footer (`footer.powered_by`, `footer.tag_line`) | not one of the admin, portal, signed, preview or sign-in layouts |
| App store pages (`components/modules/*`, `layouts/modules/*`) | the marketplace itself, reached only from Apps |
| Sign-in slider | local illustrations and feature captions, no link or remote content |
| Help links to akaunting.com/docs on empty admin lists (`EmptyPage`) | documentation, not promotion |
| `app/Listeners/Update/V30/Version300.php` | historical 3.0 upgrade step |
| Akaunting logo in the side menus | product branding, not attribution or promotion; not requested |
| Translation keys `footer.*`, `portal.create_your_invoice`, `portal.get_started` | kept for modules that may still use them |

## 3. Activation and rollback

No migration or setting. Deploy the files. Rollback: restore them from version control. An existing Bank Feeds
widget row shows the advert again after rollback; nothing is deleted.

## 4. Tests run and actual results

### PHPUnit

```bash
docker run --rm -v "$PWD":/app -w /app akaunting-php:8.2 timeout 590 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage --filter 'PromotionRemovalTest|DashboardsTest|DashboardDateRangeTest|CustomerInvoicePageTest|Portal\\|WidgetsTest|InvoicesTest'
```

| Run | Result | Cause → action |
|---|---|---|
| before the change | 6 tests, **6 failures** | attribution on every page; the new-dashboard test created no widgets because `CreateDashboard` only attaches a dashboard to a signed-in or given user (test-side: `users` passed) |
| after footers, header, dashboard, portal lists | **OK — 66 tests, 294 assertions** | finish page assertions use the existing title key `portal.payment_received` |
| after removing the support link (check added for `akaunting.com/support`) | **OK — 24 tests, 173 assertions** (`PromotionRemovalTest|DashboardsTest|CustomerInvoicePageTest|Portal\\`) | |

`tests/Feature/Common/PromotionRemovalTest.php`: sign-in; admin dashboard (version kept); a new dashboard gets no Bank Feeds widget; an existing Bank Feeds widget shows no advert; empty portal invoice and payment lists show neutral text; portal invoice, portal finish, signed invoice, signed finish and preview pages. Each page is checked for the attribution texts, `utm_campaign=plg`, `assets.akaunting.com`, the akaunting.com footer link and akaunting.com/support.

### Browser E2E (Chromium, fresh reset)

```bash
(cd tests/e2e && ./node_modules/.bin/playwright test --global-timeout=590000)
```

| Run | Result | Cause → action |
|---|---|---|
| spec 70 before the change | **5 of 5 failed** (attribution text) | reports: `storage/app/test-reports/phase7/e2e-before-fix/` |
| full, 1 | 74 passed, 3 failed | (a) admin dashboard and portal list still linked to `https://akaunting.com/support` (help icon in the side menus) → removed from both menus, PHPUnit check added; (b) test-side: `getByText` matched the hidden `<title>` of the finish page → heading role |
| full, 2 | 76 passed, 1 failed | test-side: the admin invoice page has no link to the preview → preview route opened directly |
| **full, 3** | **77 passed (4.7 min)** — Phase 0 (10), 1 (11), 2 (9), 3 (6), 4 (9), 5 (16), 6 (11), 7 (5) | |

| Spec `70-promotion-removal` | Proves |
|---|---|
| sign-in | no attribution text, no akaunting.com link or image, no request to any akaunting.com host |
| admin | dashboard, invoice and preview pages: same checks; the admin footer still shows the version |
| signed invoice | same checks |
| portal (customer without invoices) | invoice and payment lists show "هنوز فاکتوری برای شما صادر نشده است." / "هنوز پرداختی ثبت نشده است.", same checks |
| after a Zarinpal payment | lands on the finish page; heading "پرداخت دریافت شد، سپاسگزاریم!" visible; same checks; invoice paid |

Reports: `storage/app/test-reports/phase7/e2e/`.

Visual review (failure screenshots of run 1 and the finish page): admin dashboard without suggestion buttons or advert; portal empty list with only the neutral sentence; finish page with heading and PDF/show/print buttons and no promotion.

### Full PHPUnit suite

```bash
docker run --rm -v "$PWD":/app -w /app akaunting-php:8.2 timeout 2700 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage
```

**OK — 493 tests, 2766 assertions** (13:18; 487 before this phase). Log: `storage/app/test-reports/phase7/full.log`.

**Phase 7 exit criteria met:** failing tests recorded before the change; targeted PHPUnit, real-browser E2E (77/77 including Phases 0–6) and the full suite pass.

## 5. Remaining limits

| Item | Note |
|---|---|
| Finish page on the signed link | its buttons (PDF, show, print) point to portal routes, so a signed-out customer is asked to log in — pre-existing, unchanged |
| Emails, app store, sign-in slider, logo | see "Not changed, on purpose" |

