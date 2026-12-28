# Project Audit — akaunting-fa

> **2026-12-28:** the online gateways (Zarinpal, `modules/IranianPayments`, and PayPal) were removed from the project.
> Mentions of them below are history.

Read-only audit. No files were modified, no packages installed, no schema changed.
Everything below was verified against the running application or by reading the
code; where something could not be verified it is marked **unverified**.

Audit date: 1405-06-08 (2026-08-30). App version 3.2.2.

---

## A. Project architecture

| Concern | Finding |
|---|---|
| Framework | Laravel **10.x** (`laravel/framework: ^10.0`) |
| PHP | `^8.1` required; container runs **8.2.33** |
| Frontend build | Laravel Mix 6 + webpack 5. **The Mix CLI wrapper hangs on this toolchain** — webpack must be driven directly |
| JS framework | **Vue 2.7.14** (Options API), not Vue 3 |
| Livewire | `livewire/livewire ^3.0` present and overridden, but **not used for any screen in scope** |
| CSS | **Tailwind 3.4.19** via `presets.js`; no Bootstrap |
| UI kit | `element-ui` 2.15 (Vue 2), `flatpickr`, `vue-persian-datetime-picker` 2.10.4 (fork addition) |
| Module system | `akaunting/laravel-module ^4.0`; modules live in `modules/`, not `vendor/` |
| Modules installed | `OfflinePayments` 3.0.4, `PaypalStandard` |
| Core overrides | `overrides/` shadows 5 vendor namespaces via composer `exclude-from-classmap` |
| Localization | Laravel lang files, 40 files × 60 locales. `fa-IR` **complete (0 missing keys)** |
| Fallback locale | **`en-GB`** — a gotcha; new lang files must exist there or keys render raw |
| Jalali | `morilog/jalali` behind `App\Utilities\Jalali`; DB stays Gregorian |
| Timezone | `setting('localisation.timezone')`, default `Europe/London` — **not changed to Asia/Tehran** |
| PDF | `barryvdh/laravel-dompdf ^2.0`; templates in `resources/views/components/documents/template/` |
| Queues | `QUEUE_CONNECTION=sync` — **notifications run inline, not in background** |
| Notifications | `App\Abstracts\Notification`, channels `['mail','database']` |
| Mail | Standard Laravel mailer + `EmailTemplate` model for editable bodies |
| Auth | Laratrust roles/permissions; Sanctum config present but unused |
| API auth | Fork-built company-scoped API keys (`AuthenticateWithApiKey`) |
| Customer portal | `routes/portal.php` + `routes/signed.php`, `Portal\*` controllers |
| Signed URLs | Laravel `URL::signedRoute` via `signed.*` route names |

### Fork-specific customisations already in place

- Jalali calendar layer (`App\Utilities\Jalali`, `App\Traits\DateTime`, `DateFormat` middleware)
- RTL fixes (login layout, ApexCharts axis reversal, donut legends)
- IRR + IRT (Toman) currencies
- Balance Sheet and Cash Flow Statement reports (native, not paid apps)
- Company-scoped API keys with a Settings CRUD screen
- Marketplace API-key requirement **removed** (middleware, controller, routes deleted)
- Vazirmatn self-hosted font
- `docker-compose.yml` + `docker/` for local dev

> **141 files are uncommitted.** All of the above is working-tree only. This is
> the single largest risk to the planned work — see `RISKS.md`.

---

## B. Payment architecture

### Extension points (the good news)

Payment gateways are **first-class modules**. No core change is needed to add one.

| Hook | Mechanism |
|---|---|
| Registration | `App\Events\Module\PaymentMethodShowing` — a module listener pushes into `$event->modules->payment_methods[]` |
| Discovery | `App\Utilities\Modules::getPaymentMethods()`, cached per company + audience |
| Base class | `App\Abstracts\Http\PaymentController` (`show`, `cancel`, `finish`, URL helpers, per-module logger) |
| Routes | Modules ship `Routes/{guest,portal,signed}.php`; `Route::portal()` / `Route::signed()` macros apply prefix + middleware |
| Settings | Module `Settings` controller + `setting('<alias>.*')` |

`PaypalStandard` is the closest template for Zarinpal (redirect + return + cancel
+ server callback). `OfflinePayments` is the template for card-to-card.

### Payment → accounting flow

```
Portal/signed invoice page
  → Modules::getPaymentMethods()          (which buttons to show)
  → <module>.invoices.show                (renders the method's form/redirect)
  → gateway
  → <module>.invoices.confirm|return      (module controller)
  → PaymentController::finish()
  → dispatchPaidEvent()
  → event(PaymentReceived)
      ├── CreateDocumentTransaction  → CreateBankingDocumentTransaction
      │       ├── checkAmount()      → sets status 'paid' | 'partial', throws on overpay
      │       ├── CreateTransaction  → row in `transactions`
      │       └── CreateDocumentHistory
      └── SendDocumentPaymentNotification
```

Status is set in `CreateBankingDocumentTransaction::checkAmount()`
(`app/Jobs/Banking/CreateBankingDocumentTransaction.php`), inside a
`\DB::transaction()`.

### Payment-safety assessment — read this before building Zarinpal

| Property | Current state |
|---|---|
| Idempotency | **None by design.** The only thing preventing a double payment is that a second full-amount payment on a paid invoice exceeds `amount - paid` and throws `over_payment`. That is a side effect, not a guard. |
| Duplicate callbacks | Not handled. A replayed callback re-enters `finish()` |
| Amount verification | **Not performed.** `dispatchPaidEvent()` sets `$request['amount'] = $invoice->amount` — the *invoice's* amount, never the gateway's reported amount |
| Already-paid invoices | No pre-check; relies on the overpay exception, which surfaces as a flash error |
| Reference storage | `setReference()`/`getReference()` use the **PHP session**. A server-to-server callback has no session, so the gateway reference is silently lost |
| Failed / cancelled | `cancel()` exists and only flashes a warning; no attempt record is kept |
| Callback replay | Nothing persists which gateway transaction ids were already consumed |
| Transaction consistency | Good — the accounting write is wrapped in `\DB::transaction()` |

**Implication:** Zarinpal cannot safely reuse `PaymentController::setReference()`.
It needs a persisted payment-attempt record. This is the single most important
design decision in the plan.

---

## C. Invoice architecture

| Layer | Location |
|---|---|
| Model | `App\Models\Document\Document` (`type = invoice`), plus `DocumentItem`, `DocumentTotal`, `DocumentHistory` |
| Admin controller | `App\Http\Controllers\Sales\Invoices` |
| Portal controller | `App\Http\Controllers\Portal\Invoices` (`show`, `signed`, `finish`, `printInvoice`, `pdfInvoice`, `preview`) |
| Admin views | `resources/views/sales/invoices/` |
| Portal views | `resources/views/portal/invoices/{index,show,signed,preview,finish}.blade.php` |
| Print/PDF views | `resources/views/sales/invoices/print_{default,classic,modern}.blade.php` |
| Shared templates | `resources/views/components/documents/template/{default,classic,modern,line-item}.blade.php` |
| Template choice | `setting('invoice.template')` |
| Sending | `App\Notifications\Sale\Invoice` + `EmailTemplate` |
| URL generation | `URL::signedRoute('signed.invoices.show', [$invoice->id])` |

Four templates already exist, selectable from settings — a "modern invoice
design" should be a **new template** alongside them, not a rewrite of one.

---

## D. Customer portal

- **Routes:** `routes/portal.php` (authenticated customer), `routes/signed.php` (tokenised, no login)
- **Middleware:** `portal` and `signed` groups, applied by `App\Providers\Route`
- **Authorization:** portal scopes to `user()->contact->id`; signed relies on Laravel's signature
- **Payment entry point:** `Portal\Invoices@show` passes `$payment_methods` to the view
- **Responsive:** `resources/views/portal/invoices/show.blade.php` already uses `lg:` breakpoints and `rtl:` variants

> **Dead routes found:** `routes/signed.php` maps `signed.invoices.payment` and
> `signed.invoices.confirm` to `Portal\Invoices@payment` / `@confirm`, but
> **neither method exists** on that controller. Hitting those routes 500s.

---

## E. Date / Jalali system — traced end to end

```
Blade  x-form.group.date  (show-date-format, date-format → dateConfig)
  → AkauntingDate.vue
      isJalali ? <persian-date-picker> : <flat-picker>
      format        = YYYY-MM-DD        (the submitted value — Gregorian)
      display-format= jYYYY/jMM/jDD     (what the user sees — Jalali)
  → POST/PATCH/PUT
  → App\Http\Middleware\DateFormat      ← THE CONVERSION BOUNDARY
      Jalali::toGregorian() for a fixed field list
  → FormRequest validation (expects Y-m-d H:i:s)
  → Eloquent → MySQL (Gregorian)
  → App\Utilities\Jalali::format() on the way out
  → <x-date> / company_date() / getPeriodicDate()
```

The boundary is correctly centralised in **one** middleware. The design is sound.

### Where the date-range behaviour actually stands

I reproduced this on the running dashboard:

- `window.dashboard_default_range` = `["2026-03-21","2027-03-20"]` ✅
- picker displays `۱۴۰۵/۰۱/۰۱ ~ ۱۴۰۵/۱۲/۲۹` ✅
- Vue `filter_date` = `["2026-03-21","2027-03-20"]` — **plain Gregorian strings**, which is exactly what `onChangeFilterDate` needs ✅

So the *value* pipeline on the dashboard is correct. Two real defects remain:

1. **The picker only opens from the calendar icon.** Clicking the visible date
   text does nothing — verified on both the dashboard and the invoice form.
   `vue-persian-datetime-picker` binds opening to its `<label class="vpd-icon-btn">`;
   the `<input>` is left editable and is not wired to open the popup. Users click
   the text first, so the control reads as broken. **This affects every date field
   in the application.**

2. **`DateFormat` only converts a fixed list of POST fields**
   (`paid_at, due_at, issued_at, started_at, ended_at, expire_at,
   recurring_started_at, recurring_limit_date`). `start_date` / `end_date` are
   **GET query parameters and are not in that list**. Today that is harmless
   because the picker emits Gregorian, but any hand-edited or bookmarked URL
   carrying a Jalali range is silently misparsed. It is an unguarded edge of the
   boundary.

> If you are seeing a *different* dashboard range symptom than these two, tell me
> the exact steps — I could not reproduce a wrong range from the UI.

---

## F. Create Company page

There are three distinct screens; only one shows a defect.

| Screen | Route | State |
|---|---|---|
| Admin create | `companies.create` | Verified at desktop **and** 375px mobile — buttons render, correct size, not disabled. **No defect found** |
| Switcher modal | `Modals\Companies` | `edit` only — there is no create modal |
| **Wizard (initial setup)** | `wizard.companies.edit` | **Defect present** |

### Root cause of the wizard display defect

The financial-year-start field's clear button renders as a raw character:

```
<i class="vpd-clear-btn">x</i>     font-family: monospace, sans-serif
```

It is a literal lowercase `x` in monospace, 30×32px, sitting at the input's
leading edge — it reads as a broken glyph or missing icon. It appears because
`AkauntingDate.vue` passes `:clearable="notRequired"` and the wizard's
`financial_start` is `not-required`.

Measurements taken on the live page, which **rule out** the usual suspects:

- button row: 815px wide, children 388px + 388px + 40px gap → not overflowing
- `flex-shrink: 1` on both, `parentOverflow: visible`
- neither button `disabled`; `button_loading_company` initialises `false`
- no wizard-specific JS console errors (only pre-existing ServiceWorker noise)

So this is **a CSS/icon defect in the date picker, not a button layout or
JavaScript failure**. If the button problem you are seeing is something else,
I need a screenshot of that specific screen.

---

## G. SMS architecture

**There is no SMS infrastructure of any kind.** No `kavenegar`, `nexmo`,
`vonage`, or `twilio` in `composer.json`, `config/`, or `app/`.

What exists to build on:

- `App\Abstracts\Notification` — `via()` returns `['mail','database']`; a custom
  channel slots in here cleanly
- Laravel's notification channel contract (`send($notifiable, $notification)`)
- `EmailTemplate` model — precedent for user-editable message bodies
- Contact model already stores `phone`

**Critical constraint:** `QUEUE_CONNECTION=sync`. `Notification implements
ShouldQueue`, but with the sync driver the job runs **inline inside the request**.
An SMS provider timeout would therefore block invoice creation unless the channel
swallows and logs its own failures. This is the main reason SMS must not be
called from inside the accounting transaction.

---

## H. Database

Existing tables the planned work touches:

| Table | Role |
|---|---|
| `documents` | invoices; `status` is set to `paid`/`partial` here |
| `document_totals`, `document_items`, `document_item_taxes` | invoice lines |
| `document_histories` | audit trail; payments append a row |
| `transactions` | **the accounting payment record** |
| `transaction_taxes` | tax split |
| `contacts` | customer, incl. `phone` for SMS |
| `accounts` | bank/cash account a payment lands in |
| `settings` | module config (`offline-payments.*`, would be `zarinpal.*`, `kavenegar.*`) |
| `notifications` | Laravel database channel |
| `jobs`, `failed_jobs` | present but unused while `sync` |
| `media`, `mediables` | receipt uploads for card-to-card |

New tables required (none exist today):

| Proposed | Purpose |
|---|---|
| `payment_attempts` | gateway authority/ref, amount, status, invoice, idempotency key. **Required for safe Zarinpal.** |
| `offline_payment_submissions` | card-to-card: submitted → pending → approved/rejected, receipt media, reviewer |
| `sms_logs` | provider, recipient, template, payload, status, provider message id, error |

`transactions` should stay the single source of accounting truth. Attempts and
submissions are **pre-accounting** records; only an approved/verified one creates
a `transactions` row.

---

## I. Testing

| Item | State |
|---|---|
| Runner | PHPUnit 10.5.64 (not Pest) |
| Suites | `Unit` (7 files), `Feature` (38 files) |
| Module tests | Auto-discovered via `./modules/**/Tests/{Unit,Feature}` — **new modules can ship their own tests** |
| Invoice tests | `tests/Feature/Sales/InvoicesTest.php`, `Document/CancelDocumentTest.php` |
| Payment tests | `tests/Feature/Banking/DocumentTransactionsTest.php`, `modules/OfflinePayments/Tests/Feature/PaymentsTest.php` |
| Fork tests | `tests/Feature/Localisation/*` (4), `tests/Feature/Reports/*` (3), `tests/Feature/Auth/ApiKeyTest.php`, `tests/Feature/Settings/ApiKeysTest.php` |
| Browser / E2E | **None.** No Dusk, no Playwright |
| Notable | `FeatureTestCase::setUp()` calls `withoutExceptionHandling()`, so tests asserting 4xx must re-enable it |
| Notable | Plan-limit and API-key code paths short-circuit on `running_in_test()`, so tests never exercise the real branch |

Full suite is ~286 tests and slow (10–20 min) on this machine. Targeted runs are
the norm and are what `CLAUDE.md` mandates.
