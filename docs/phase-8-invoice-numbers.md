# Phase 8 — Random, never-repeating invoice numbers (`modules/InvoiceNumbers`)

## 1. Found before the change

| Fact | Evidence |
|---|---|
| Invoice numbers are sequential: prefix + `number_next` padded to `number_digit` | `App\Utilities\DocumentNumber`, bound in `App\Providers\Binding`; counter advanced by `IncreaseNextDocumentNumber` on `DocumentCreated` |
| The only database constraint does not stop duplicates of active invoices | `unique(document_number, deleted_at, company_id, type)`; `deleted_at` is NULL for active rows and MySQL never treats two NULLs as equal (`SHOW INDEX FROM e2e_documents`) |
| Uniqueness is only a form-request rule, among non-deleted invoices | `App\Http\Requests\Document\Document` — a deleted invoice's number can be reused, and two saves can race |
| Numbers are also produced by the invoice form, duplicates and recurring copies, and written by imports without the create job | `Documents\Form::getDocumentNumber`, `Document::onCloning`, `Imports\Sales\Invoices\Sheets\Invoices` (`new Model($row)`) |

Failing tests recorded before the module existed: `RandomNumberGeneratorTest` + `InvoiceNumbersTest`, 17 tests —
**14 errors, 3 failures** (`storage/app/test-reports/phase8/phpunit-before-fix.log`).

## 2. Design

| Piece | Where |
|---|---|
| `DocumentNumber` contract rebound by the module; random only for `invoice` documents of companies with the module enabled and random numbers on, otherwise core's sequential implementation | `Support/RandomDocumentNumber.php`, `Providers/Main.php` |
| Generator: prefix + `digits` random digits (6–12, default 8), cryptographically secure source, skips taken numbers, stops after 100 taken draws with a clear error | `Support/RandomNumberGenerator.php`, `Contracts/NumberSource.php`, `Support/SecureNumberSource.php` |
| "Taken": reserved, or on any invoice of the company including deleted ones and invoices from before installation | `RandomDocumentNumber::isTaken` |
| Reservation per company and type with a real unique key; rows are never deleted | `invoice_number_reservations`, `Models/Reservation.php` |
| Every save of an invoice (form, API, import, copy) reserves its number or is refused | `Observers/DocumentNumberObserver.php` (`creating`, `updating` when the number changes) |
| A reused number typed into the form or sent to the API is a field error | `afterResolving(App\Http\Requests\Document\Document)` in `Providers/Main.php`, after core validation |
| Settings: random on/off, digits | `Http/Controllers/Settings.php`, `Http/Requests/Setting.php`, `Resources/views/settings/edit.blade.php` |
| Installed for every company, random numbers on | `database/seeds/Modules.php`, `app/Utilities/ModuleActivator.php`, `database/seeds/TestCompany.php`, `Listeners/FinishInstallation.php` |

Why these hooks work (checked in the framework source):

| Question | Answer |
|---|---|
| Does the module's binding replace core's? | Laravel registers package providers before application providers and applies each provider's `$bindings` during registration; the module package registers module providers from its own `boot()`, i.e. after every `register()` — the later `bind()` wins |
| Does the module's request check run after validation? | `FormRequestServiceProvider` registers its `afterResolving(ValidatesWhenResolved)` callback first; callbacks run in registration order |
| Console processes? | The module activator reports every module enabled in the console, so the module reads the company's `modules` row itself |

## 3. Activation and rollback

```bash
php artisan migrate --force
```

```bash
php artisan module:install invoice-numbers <company_id> fa-IR
```

Settings → شماره فاکتور تصادفی: random numbers and digits.

| Rollback step | Effect |
|---|---|
| Settings → random off | sequential numbers again (the counter kept advancing) |
| Disable module | core numbering; reservations kept, not checked |
| Revert code | migration `down()` drops nothing, so re-enabling still knows every used number |

## 4. Tests run and actual results

### PHPUnit

```bash
docker run --rm -v "$PWD":/app -w /app akaunting-php:8.2 timeout 560 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage --filter 'InvoiceNumbersTest|RandomNumberGeneratorTest'
```

| Run | Result | Cause → action |
|---|---|---|
| before the module | 17 tests, **14 errors, 3 failures** | module absent (recorded failing tests) |
| after implementation, 1 | 17 tests, 1 failure | the exhausted-number error called the translator inside a plain unit test → message translated only when the application is running |
| after implementation, 2 | **OK — 17 tests, 45 assertions** | |

Regression of the areas the module touches (invoices, bills, recurring, imports, document transactions, portal, both payment modules, SMS, dashboard range, promotion removal):
`--filter 'InvoicesTest|BillsTest|Recurring|DocumentTransactionsTest|Import|Portal\\|CheckoutTest|BankTransferTest|SmsNotificationsTest|DashboardDateRangeTest|PromotionRemovalTest|InvoiceNumbersTest|RandomNumberGeneratorTest'` → **OK — 164 tests, 940 assertions** (5:20; the shell's 600 s wait ended first, the run itself completed inside its own `timeout 590`).

Covered: installation for new companies; random numbers with prefix and digits; bills and recurring templates stay sequential; sequential when the setting is off or the module disabled; saved numbers reserved and skipped, also after deletion; a deleted invoice's number typed into the form → 422 on `document_number`; a duplicate that bypasses the form (as an import does) refused; changing a number keeps the old one taken and refuses a used one; duplicating an invoice gets a fresh random number; each company has its own number space; settings digits 6–12; an accountant cannot change the mode.

### Browser E2E (Chromium, fresh reset)

```bash
(cd tests/e2e && ./node_modules/.bin/playwright test --global-timeout=590000)
```

| Run | Result |
|---|---|
| spec 80 + 01-create-invoice | **4 passed** |
| **full** | **80 passed (5.7 min)** — Phase 0 (10), 1 (11), 2 (9), 3 (6), 4 (9), 5 (16), 6 (11), 7 (5), 8 (3) |

| Spec `80-invoice-numbers` | Proves |
|---|---|
| proposals | three visits to the invoice form propose three different `INV-` + 8-digit numbers |
| never again | an invoice saved through the form, deleted through its menu and the confirmation dialog; the reserved count is unchanged; typing that number into a new invoice shows "این شماره فاکتور قبلاً استفاده شده است" and nothing is saved |
| mode switch | sequential (`INV-` + 5 digits) when switched off, random again when switched on |

Reports: `storage/app/test-reports/phase8/e2e/`.

### Full PHPUnit suite

```bash
docker run --rm -v "$PWD":/app -w /app akaunting-php:8.2 timeout 2700 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage
```

**OK — 510 tests, 2812 assertions** (14:43; 493 before this phase). Log: `storage/app/test-reports/phase8/full.log`.

**Phase 8 exit criteria met:** failing tests recorded before the module; targeted and regression PHPUnit, real-browser E2E (80/80 including Phases 0–7) and the full suite pass.

