# Phase 0 — Baseline and test infrastructure

> **2026-12-28:** the online gateways (Zarinpal, `modules/IranianPayments`, and PayPal) were removed from the project.
> Mentions of them below are history.

Verified against the code and against the running E2E stack on 2026-09-13
(1405/06/22). This complements `ARCHITECTURE.md` and `PROJECT_AUDIT.md`; where they
disagree, this file reflects what was re-checked.

---

## 1. Invoice status lifecycle (as the code actually behaves)

Statuses live in `documents.status`. There is **no separate "finalised" status**.

| Transition | Trigger | Code |
|---|---|---|
| → `draft` | `CreateDocument` job (UI, API, import, duplicate, recurring child) | `app/Jobs/Document/CreateDocument.php` |
| `draft` → `sent` | "Mark as sent" (`DocumentMarkedSent`) or e-mail sent (`DocumentSent`) | `app/Listeners/Document/MarkDocumentSent.php` |
| `sent` → `viewed` | customer opens the portal/signed page (`DocumentViewed`) | `MarkDocumentViewed` (only from `sent`) |
| → `partial` / `paid` | a transaction is attached (`PaymentReceived` → `CreateBankingDocumentTransaction::checkAmount()`) | status computed from `amount - paid` |
| → `cancelled` | `CancelDocument` job | `MarkDocumentCancelled` |
| `paid`/`partial` → `sent` | transaction deleted | `app/Observers/Transaction.php` |
| amount edited below paid | `UpdateDocument` recomputes `partial`/`paid` | `UpdateDocument` |

A zero-amount invoice marked sent becomes `paid` immediately (`MarkDocumentSent`).
`UpdateDocument` locks edits for statuses in `['sent','received','viewed','partial','paid','overdue','unpaid','cancelled']`.

> Consequence for Phase 6 (SMS): "issue/finalise" must be defined as the
> `draft → sent` transition (`DocumentMarkedSent` or `DocumentSent`), not creation.

## 2. Customer-facing access paths

| Path | Route file | Middleware | Authorisation |
|---|---|---|---|
| Signed link | `routes/signed.php` → `/{company_id}/signed/invoices/{invoice}` | `signed` group: session, csrf, `signature`, `company.identify` | Laravel URL signature over the full URL (company id + invoice id + query) |
| Portal | `routes/portal.php` → `/{company_id}/portal/invoices/{invoice}` | `portal` group: `auth`, `company.identify`, `permission:read-client-portal` | logged-in customer; `InvoiceShow` request |
| Preview (admin) | `routes/preview.php` | `preview` group | admin panel permission |

`IdentifyCompany` rejects a company the user does not belong to **unless the request
is signed** (`isNotSigned($company_id) && isNotUserCompany`). A signed request therefore
relies entirely on the signature: the signature covers the path, so moving a link to
another company prefix or invoice id invalidates it (proven by E2E, see §6).

Payment method modules add `/{company_id}/{portal|signed}/{alias}/invoices/{invoice}/…`
routes through `Route::portal()` / `Route::signed()` macros (`app/Providers/Route.php`).

**Dead routes (still present):** `signed.invoices.payment` and `signed.invoices.confirm`
point to `Portal\Invoices@payment/@confirm`, which do not exist.

## 3. Payment → accounting

```
PaymentController::dispatchPaidEvent()   amount = invoice.amount (full), reference = session
  → event PaymentReceived (assigns transaction number)
    → CreateDocumentTransaction listener (catches exceptions, flashes, may return a redirect)
      → CreateBankingDocumentTransaction
          checkAmount(): throws over_payment when amount > amount - paid; sets paid|partial
          DB::transaction { CreateTransaction; document->save(); history }
    → SendDocumentPaymentNotification
```

Known properties (unchanged from the audit, re-verified):

- no idempotency and no row lock: two concurrent payments can both pass `checkAmount()`;
- `dispatchPaidEvent()` always uses the **full invoice amount**, not the balance;
- the listener swallows exceptions for signed/customer requests, so the caller cannot
  rely on an exception to detect failure;
- **`OfflinePayments::confirm` lets anyone holding a signed link post `PaymentReceived`**
  and mark the invoice paid with no admin review. This is existing behaviour; Phase 2
  replaces card-to-card with a reviewed flow and Phase 1 decides the operational list.
  **Closed on 2026-12-28:** `App\Http\Middleware\BlockUnreviewedPayments` answers 404 on these routes.

## 4. Company scoping

`App\Traits\Tenants` adds `App\Scopes\Company` (`where company_id = company_id()`) to
every model with `company_id` in `$fillable`, except the tables listed in the scope.
`company_id()` comes from the `{company_id}` URL segment (`IdentifyCompany`), the API key,
or the console's current company. New per-company tables must carry `company_id`,
put it in `$fillable`, and never be queried with `withoutGlobalScopes()` on a
customer-reachable path.

Settings (`setting()`) are stored per company (`settings.company_id`); module settings
such as `zarinpal.*` are therefore company-scoped by construction.

## 5. Environment facts that shape every phase

| Fact | Consequence |
|---|---|
| No PHP on the host; PHP 8.2.33 runs in `akaunting-php:8.2` | all PHP commands run through Docker |
| Docker VM: 4 GB, 4 CPUs | one E2E stack + one PHPUnit run at a time |
| PHP CLI default `memory_limit` is 128M in the image | PHPUnit must run with `-d memory_limit=1G` (a full run died in `Exporter` at 128M) |
| `QUEUE_CONNECTION=sync` in `.env` | queued work runs inline unless a phase changes the connection |
| Plan-limit check calls the Akaunting API (10 s timeout, fails open, cached 1 h) outside tests | first write in a fresh E2E cache can be slow; not a blocker |
| `php artisan install` rewrites `.env` | never used for E2E; `e2e:reset` builds the schema instead |

## 6. Baseline test results (before any feature work)

### PHPUnit (SQLite in-memory, as configured in `phpunit.xml`)

| Run | Command | Result |
|---|---|---|
| Related subset | `docker run --rm -v "$PWD":/app akaunting-php:8.2 timeout 580 ./vendor/bin/phpunit --no-coverage --filter 'Localisation\|Jalali\|InvoicesTest\|DocumentTransactionsTest\|PaymentsTest\|OfflinePayments\|PaypalStandard\|Auth\\\\\|DashboardsTest\|CancelDocumentTest'` | **OK — 99 tests, 1048 assertions** (2:42) |
| Full suite, default 128M | same image, no `-d memory_limit` | **crashed** near test 306/319: `Allowed memory size of 134217728 bytes exhausted` in `sebastian/exporter`. Not a test failure |
| Full suite, 1G | `docker run --rm -v "$PWD":/app akaunting-php:8.2 timeout 2700 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage` | **OK — 319 tests, 1683 assertions** (8:54, peak 127 MB) |

Reports: `storage/app/test-reports/phase0/baseline-related.xml`, `baseline-full.log`, `baseline-full.xml`.

**Pre-existing test failures: none.** The runner's only defect is the memory limit;
every later PHPUnit command here uses `-d memory_limit=1G`.

### Pre-existing issues observed (not caused by this work, not blocking)

| Issue | Evidence | Affects |
|---|---|---|
| `Attempted to lazy load [document] on model [Transaction]` reported on customer portal pages | E2E `laravel.log`, userId = customer | report-only; page renders |
| `CreateCompany: user() returned null` reported when a company is created from the console | E2E `laravel.log` during `e2e:reset` | expected by that job; fixtures attach users explicitly |
| Admin invoice title shows English `Invoice` in fa-IR | E2E screenshot of `sales/invoices/create` | translation gap, cosmetic |
| Crossing company or invoice ids redirects with a warning (HTTP 200 on the list) instead of 404 | `App\Exceptions\Handler` `ModelNotFoundException` branch | no data exposed (asserted by E2E) |
| Update notification "v3.2.3" (remote check) | dashboard notifications | cosmetic; external call |

### Browser E2E (Playwright 1.63.0, Chromium 1243)

| Spec | Proves |
|---|---|
| `00-baseline` › admin logs in and sees the Jalali RTL dashboard | real login form, `dir=rtl`, fa locale, company name, Jalali fiscal-year range in the picker |
| › wrong password is rejected without revealing why | generic failure JSON, stays on login |
| › customer opens an invoice from its signed link | 200, number and exact amount visible without login |
| › a tampered signature is refused | 403, no data |
| › customer sees own invoice in the portal | portal login + own invoice |
| `company isolation` › admin of alpha cannot open beta invoice | beta prefix rejected; beta id under alpha prefix redirects with warning; beta amount never rendered |
| › customer of alpha cannot reach beta invoice | same for the portal |
| › a signed link cannot be moved to another company or invoice | 403 for both manipulations |
| › restricted user can read but cannot open create form | 200 on show, 403 on create |
| `01-create-invoice` › admin creates an invoice through the form | customer picker, item line, totals, save, detail page and list |

Result: **10 passed** (run 3 of the harness after fixing test selectors; see §7).

## 7. Test-harness defects found and fixed while building the baseline

Each first-run failure was diagnosed from its screenshot/snapshot before changing anything.

| Failure | Cause | Fix |
|---|---|---|
| fixture reset: `Field 'number' doesn't have a default value` | fixture called `CreateBankingDocumentTransaction` directly; the number is assigned by `PaymentReceived` | fixtures raise `PaymentReceived`, like the real flow |
| dashboard: company name "hidden" | first of 33 matches is a hidden span | scope to `navigation` |
| dashboard: date not in text | range is an `<input>` value | assert input values |
| isolation: expected ≥ 400, got 200 | handler redirects to the company's own list with a warning | assert redirect + alert + no beta amount |
| create invoice: customer option not found | the empty-state customer box and the item "add" button share a label; `.first()` hit the item button | target `button:has(.text-add-contact)` |
| create invoice: new number missing from list | new invoices are drafts; default tab shows unpaid only | open `?list_records=all` |

No application code was changed to make these pass.
