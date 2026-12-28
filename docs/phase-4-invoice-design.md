# Phase 4 — Modern customer invoice page (portal, signed link, admin preview)

> **2026-12-28:** the online gateways (Zarinpal, `modules/IranianPayments`, and PayPal) were removed from the project.
> Mentions of them below are history.

## 1. What changed

| Piece | Where |
|---|---|
| One shared component for the three customer views | `resources/views/components/documents/customer/invoice.blade.php` (`x-documents.customer.invoice`, props `invoice`, `payment-methods`, `mode` = `portal`\|`signed`\|`preview`, `text-document-transaction`) |
| Views now only provide layout, header buttons and scripts | `resources/views/portal/invoices/{show,signed,preview}.blade.php` |
| Page stylesheet, loaded only by the component | `public/css/customer-invoice.css` |
| Texts | `resources/lang/{fa-IR,en-GB,en-US}/customer_invoice.php` |
| Card-to-card numbers wrap at digit groups, not inside them | `modules/BankTransfer/Resources/views/show.blade.php` |

No asset rebuild: the compiled Tailwind file lacks utilities this page needs (`sticky`, `print:`,
`focus-visible:`), so the page uses its own small stylesheet, following the pattern of `public/css/persian.css`.

## 2. Layout

| Area | Content |
|---|---|
| Summary (first on mobile, right column on desktop, sticky ≥ 1024 px) | invoice number (LTR-isolated), status badge in text (overdue computed from due date), seller → customer, **amount due** (large), due date, issue date, total, paid, one **pay** button |
| Payment section (`#ci-payment`) | method tabs as real `<button role="tab" aria-selected>`; panels `role="tabpanel"`; Zarinpal first, then card to card, by method order |
| Details (`<details>`, closed by default) | payments received, then the unchanged invoice template (items, taxes, discount, totals) in a region that scrolls horizontally inside itself |

Contract kept with `resources/assets/js/views/portal/apps.js`: tab ids `tabs-payment-method-{code}-tab`,
panels `tabs-payment-method-{code}`, the dynamic `<component v-bind:is="method_show_html">`, the hidden
`portal` form with the payment-method select and `document_id`. The handler is `onChangePaymentMethod`
in the portal and `onChangePaymentMethodSigned` on signed/preview pages.

## 3. Rules

| Rule | Implementation |
|---|---|
| Pay action follows the invoice state | shown only when status ∉ {paid, cancelled}, amount due > 0 and at least one customer method exists — the same rule the portal used before, so existing payment modules keep working; each module still validates on the server (Zarinpal and card to card refuse drafts) |
| Paid / cancelled | no pay button, no payment section, no tabs; a status note instead |
| Draft | note "not issued yet" |
| No page-level horizontal scroll | every grid child `min-width: 0`; long text `overflow-wrap: anywhere`; header title no longer `nowrap`; wide tables scroll inside `.ci-document-scroll` |
| Print | `@media print` hides the pay button, payment section and header buttons; `beforeprint` opens the details so lines are printed, `afterprint` restores |
| PDF / print routes | unchanged (`sales.invoices.print_{template}` via dompdf, `x-layouts.print`) — they never contained interactive controls |
| Accessibility | labelled sections, tab buttons operable with the keyboard, `details/summary` native toggle, `:focus-visible` outline, status in words (not colour only), 44–48 px touch targets |

## 4. Visual review (screenshots and rendered PDFs, not only assertions)

| Output | Finding |
|---|---|
| 360 px first screen | number, status, amount due, dates and pay button visible in the first card; long company name wraps |
| 360 px payments | both methods usable; card and Sheba copy buttons visible. Found: Sheba wrapped inside a digit group (`break-all`) → fixed |
| 1366 px | two columns: summary + payment on the right, details on the left |
| Browser print (rendered with `sips`) | summary and invoice printed, no controls; 3 A4 pages, lines on the following pages |
| dompdf PDF page 1 | Persian items, names and Jalali dates legible and in order. **Pre-existing:** the items table header row (item/quantity/price/amount) is not visible. The template and PDF route are unchanged in this phase (`git diff` shows no content change in `components/documents/template/default.blade.php` and `Abstracts/View/Components/Documents/Template.php`); the header uses an inline background colour with white text. Cause not verified; left as a known limitation |

Also observed, not changed here: the page title uses `setting('invoice.title')`, which the company seed
stores in the locale of the process that created the company ("Invoice" for these fixtures); the Akaunting
promotional footer is handled in Phase 7.

## 5. Activation and rollback

No migration, no settings, no rebuild. Deploy the files; the stylesheet is referenced with the app version
query string. Rollback: restore the three views from version control and delete the component, stylesheet and
`customer_invoice.php` files.

## 6. Tests run and actual results

### PHPUnit

```bash
docker run --rm -v "$PWD":/app -w /app akaunting-php:8.2 timeout 580 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage --filter "CustomerInvoicePageTest|BankTransferTest|CheckoutTest|InvoicesTest|OfflinePayments"
```

| Run | Result |
|---|---|
| 1 | 68 tests, **2 failures** in the existing `OfflinePayments\PaymentsTest`: the first version offered payment only for sent/viewed/partial, while the portal contract (and that module) allows every status except paid/cancelled → contract restored |
| 2 | **OK — 68 tests, 463 assertions** |

`tests/Feature/Portal/CustomerInvoicePageTest.php`: partial invoice shows number, status, amount due, one pay
button, tabs and details; paid and cancelled show no pay button, section or tabs; overdue badge; portal uses
portal handlers; print page and PDF contain no interactive controls and the PDF is a real `%PDF-` file.

### Browser E2E

```bash
(cd tests/e2e && ./node_modules/.bin/playwright test --global-timeout=595000)
```

| Run | Result |
|---|---|
| 1 | 29 passed, 7 failed: (a) "elements outside the viewport" listed only the page-load bar, invisible tooltips and the closed off-canvas profile drawer — none scrolled the page → check restricted to visible, non-fixed elements with `scrollWidth ≤ innerWidth` as primary assertion; (b) **PDF 500**: dompdf font cache directory `storage/fonts` missing in the isolated E2E storage → added to `stack.sh`; (c) Zarinpal spec looked for the payment row that now lives in the closed details → opens details first |
| 2 | no result: the shell's working directory was inside `reports/artifacts`, which Playwright deletes at start; now run from a subshell in `tests/e2e` |
| 3 | **45 passed** |
| 4 (after the Sheba wrap fix from the visual review) | **45 passed (2.9 min)** |

| Spec `40-invoice-design` | Proves |
|---|---|
| ×4 widths (360, 390, 768, 1366) with a 25-line invoice and a 90-character Persian customer name | number, status, amount due, due date and pay button visible; pay button not covered; no page overflow before and after opening details; details open with Enter; line 25 present; Zarinpal button and card-to-card submit/copy buttons visible and not covered; screenshots saved |
| tabs | real `BUTTON`, Enter selects (`aria-selected=true`), every visible control has an accessible name |
| paid / cancelled | no pay button, payment section or tabs; status note |
| portal | logged-in customer gets the same page, pay button clickable, no overflow |
| print | under print media the pay button, payment section and header buttons are hidden and the lines are visible; Chromium print PDF > 10 KB |
| PDF | 200 `application/pdf`; pdfjs text contains the invoice number, the line price `125000` and Persian text; page 1 rendered to PNG with `sips` |

Regression in the same runs: Phase 0 (10), Phase 1 (11), Phase 2 (9), Phase 3 (6) — all passed.
Reports and screenshots: `storage/app/test-reports/phase4/e2e/` (`artifacts/40-invoice-design-*/*.png`).

### Full PHPUnit suite

```bash
docker run --rm -v "$PWD":/app -w /app akaunting-php:8.2 timeout 2700 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage
```

**OK — 410 tests, 2314 assertions** (11:46; 404 before this phase). Log: `storage/app/test-reports/phase4/full.log`.

**Phase 4 exit criteria met:** targeted PHPUnit, real-browser E2E (45/45 including Phases 0–3) and the full suite pass.
