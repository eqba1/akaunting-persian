# Fix — Persian text in invoice PDFs (reversed, unjoined letters)

## 1. Symptom

Downloading an invoice as PDF (admin, portal, signed link, e-mail attachment) produced Persian text drawn left to
right with separate letters: `شرکت آلفا` read `افلآ تکرش`, `صورتحساب برای` read `یارب باسحتروص`.

## 2. Root cause (reproduced, not assumed)

| Check | Result |
|---|---|
| Print HTML sent to both engines | 2,176 ordinary Arabic-block characters (U+0600–06FF), no presentation forms, no bidi controls — the text is correct |
| Browser print of the same page (Chromium → PDF) | glyphs shaped (U+FE8E, U+FED4 …) and in right-to-left order — correct |
| dompdf PDF, raw text read with pdfjs | `افلآ تکرش …` — logical characters drawn left to right; producer `dompdf 2.0.8 + CPDF` |
| dompdf 2.0.8 / php-font-lib source | no Unicode bidi algorithm; font library reads `cmap` only, no `GSUB` table (no joining forms) |
| dompdf 3.0.0 – 3.1.6 release notes | no RTL, bidi or shaping support |

The HTML, the Vazirmatn font and the browser print were fine; the PDF engine cannot lay out right-to-left scripts.
Fonts or CSS cannot fix that.

## 3. Fix

Chosen by the owner: mPDF (applies the bidi algorithm and OpenType GSUB/GPOS shaping; Vazirmatn has GDEF, GSUB
and GPOS tables).

| Piece | Where |
|---|---|
| Dependency | `mpdf/mpdf ^8.3` (v8.3.1) + `mpdf/psr-http-message-shim`, `mpdf/psr-log-aware-trait`, `paragonie/random_compat`, `setasign/fpdi`; no existing package changed (lock compared before/after) |
| Adapter with the methods callers use on the dompdf wrapper (`loadHTML`, `setPaper`, `setOption(s)`, `output`, `save`, `download`, `stream`); Vazirmatn with `useOTL = 0xFF`, `directionality = rtl`, A4, temp dir `storage/app/temp/mpdf` | `app/Utilities/Pdf/MpdfWrapper.php` |
| Engine choice per resolution of `dompdf.wrapper`: right-to-left locale → mPDF, otherwise dompdf (unchanged for other languages). Covers every PDF: invoices, bills, payments, transfers, reports, e-mail attachments | `app/Providers/Binding.php` |
| Layout: mPDF ignores `display:inline-block` columns, `html[dir="rtl"]` / `[class~=…]` selectors, floats inside floats and `<thead>` backgrounds, which the three document templates use. Before rendering, only those patterns are rewritten: column rows → right-to-left tables (browser widths), label/value lines → two-cell tables, header background → cells, `.text-white` and `.right-column` → inline styles; the classic template's framed number row stays floated blocks (borders inside table cells are not drawn by mPDF). Templates and `print.css` are unchanged | `app/Utilities/Pdf/MpdfHtml.php` |

Licence note: mPDF is `GPL-2.0-only`; Akaunting is `BUSL-1.1`. Raised before the choice; accepted by the owner.

## 4. Visual comparison

`storage/app/test-reports/pdf-rtl/`: `admin-19-dompdf.png` (before), `admin-19-browser-print.png` (browser reference),
`after-fix-modern.png`, `after-fix-classic.png`, `after-fix-default.png`, `after-fix-long-page2.png` (25-line invoice,
page 2 with totals).

| Template | After the fix, compared with the browser print |
|---|---|
| modern | dark header with white company details on the left, logo right; customer and invoice details side by side; items header row; totals left |
| classic | double framed invoice number between double rules; same two-column blocks; dashed row separators (rounded corners of the frame kept, as blocks) |
| default | logo and company, rule, two columns, items table, totals |
| 25-line invoice | 2 pages, items 16–25 and totals on page 2 |

Remaining differences: table header cells have square corners (mPDF does not round table cells); totals rows of the
classic template have no dashed underline.

## 5. Tests run and actual results

### Recorded failing first

| Test | Before the fix |
|---|---|
| E2E `tests/e2e/specs/41-invoice-pdf-rtl.spec.ts` | failed: signed-link PDF text `افلآ تکرش , ناریا …` instead of `شرکت آلفا` (`storage/app/test-reports/pdf-rtl/e2e-before-fix.log`) |
| PHPUnit `tests/Feature/Common/InvoicePdfRtlTest.php` | 3 tests, 2 failures: Persian download and e-mail attachment produced by `dompdf 2.0.8 + CPDF`; English passed (`phpunit-before-fix-3.log`). Runs 1–2 were test mistakes: UTF-16 producer string not decoded; `dompdf` contains `mpdf` |

### After the fix

| Run | Result |
|---|---|
| `InvoicePdfRtlTest` | **OK — 3 tests** (Persian → mPDF with Vazirmatn embedded, English → dompdf, e-mail attachment → mPDF) |
| E2E spec 41 | **passed** — admin, portal and signed-link PDFs contain `شرکت آلفا`, `صورتحساب برای`, `شماره فاکتور`, `خدمات طراحی` in reading order, never reversed; Vazirmatn embedded |
| `tests/Unit/Utilities/MpdfHtmlTest.php` + engine + invoice page | **OK — 15 tests, 77 assertions** |
| Regression `MpdfHtmlTest|InvoicePdfRtlTest|CustomerInvoicePageTest|InvoicesTest|BillsTest|TransactionsTest|TransfersTest|ReportsTest|Portal\\|SmsNotificationsTest` | **OK — 100 tests, 447 assertions** |
| **Full browser suite, fresh reset** | **82 passed (5.8 min)** — all phases, the integrated scenario and spec 41 |

### Full PHPUnit suite

```bash
docker run --rm -v "$PWD":/app -w /app akaunting-php:8.2 timeout 2700 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage
```

**OK — 519 tests, 2854 assertions** (14:02; 510 before this fix). Log: `storage/app/test-reports/pdf-rtl/full.log`.

## 6. Rollback

Remove the `register()` method from `app/Providers/Binding.php` (every PDF goes back to dompdf), then optionally
`composer remove mpdf/mpdf` and delete `app/Utilities/Pdf/`. No data or settings are involved.
