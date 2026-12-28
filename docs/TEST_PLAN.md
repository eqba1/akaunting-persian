# Test Plan

> **2026-12-28:** the online gateways (Zarinpal, `modules/IranianPayments`, and PayPal) were removed from the project.
> Mentions of them below are history.

PHPUnit 10.5.64. No Pest, no Dusk, no Playwright. Module tests are auto-discovered
from `modules/**/Tests/{Unit,Feature}`, so each new module ships its own.

```bash
# Targeted runs are the norm (CLAUDE.md forbids full-suite runs during dev)
docker run --rm -v "$PWD":/app akaunting-php:8.2 \
  ./vendor/bin/phpunit --filter "Zarinpal|CardToCard|Sms"
```

Two harness facts that will cost you time if unknown:

- `FeatureTestCase::setUp()` calls `withoutExceptionHandling()`. Any test
  asserting a 4xx **must** call `$this->withExceptionHandling()` first, or the
  framework throws instead of returning a response.
- `running_in_test()` short-circuits plan limits and API-key company resolution.
  Payment tests must not rely on those branches being exercised.

---

## Phase 1 — Date fixes

**Unit** (`tests/Unit/Utilities/`)
- `Jalali::format()` emits no literal `j` for any supported format
- day-month formats resolve to a full Persian month name

**Feature** (`tests/Feature/Localisation/JalaliDateInputTest.php`)
- `start_date` / `end_date` submitted as Jalali convert to Gregorian
- already-Gregorian range values pass through untouched
- Gregorian calendar mode unchanged (regression guard)

**Manual** (no browser harness)
- clicking the date **text** opens the calendar — invoice, transaction, dashboard, wizard
- clear button shows an icon, not a monospace `x`
- dashboard range change produces `?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD`

---

## Phase 3 — SMS

**Unit**
- `NullProvider::send()` returns a successful `SmsResult` and sends nothing
- `SmsResult` carries provider message id and error

**Feature**
- channel writes an `sms_logs` row on success
- channel writes an `sms_logs` row on **failure**, with the error
- **a provider that throws does not prevent invoice creation** ← the critical one
- credentials never appear in `sms_logs.payload` or the application log
- `via()` includes `sms` only when the provider is configured and enabled

**Module** (`modules/Kavenegar/Tests/Feature/SettingsTest.php`)
- settings CRUD; test-send endpoint reports success and failure distinctly

---

## Phase 4 — Card-to-card

**Feature** (`modules/CardToCard/Tests/Feature/`)

| Test | Assertion |
|---|---|
| submit | creates `offline_payment_submissions` row `status=pending` |
| submit | creates **no** `transactions` row |
| submit | invoice status **unchanged** |
| approve | creates exactly one transaction |
| approve | invoice becomes `paid` (or `partial`) |
| approve twice | second attempt rejected; still one transaction |
| reject | no transaction; invoice unchanged |
| authorization | a customer cannot approve |
| authorization | approval requires the module permission |
| receipt upload | media attached to the submission |

---

## Phase 5 — Zarinpal *(most important suite in the project)*

**Feature** (`modules/Zarinpal/Tests/Feature/`)

| Scenario | Expected |
|---|---|
| happy path | attempt `pending` → gateway verified → one transaction → invoice `paid` → attempt `completed` |
| **duplicate callback** | second callback creates **no** second transaction; redirects to finish |
| **replayed callback (hours later)** | same as above; unique `authority` prevents insert |
| **amount mismatch** | gateway reports less than `attempt.amount` ⇒ attempt `failed`, **no** transaction |
| **already-paid invoice** | callback short-circuits before verification; no transaction |
| failed payment | attempt `failed`; invoice untouched |
| cancelled payment | attempt `cancelled`; redirect to invoice with notice |
| unknown authority | 404/redirect; nothing written |
| tampered authority | rejected |
| concurrent callbacks | exactly one transaction (DB transaction + unique index) |
| IRT invoice | converted to IRR for the gateway; verified in IRR; transaction recorded in the invoice's currency |
| session absent | callback succeeds with no session (server-to-server) |

**Explicitly assert** `Transaction::where('document_id', $invoice->id)->count() === 1`
in every duplicate/replay case. Counting rows is the only assertion that actually
proves idempotency.

---

## Phase 6 — Invoice template

**Feature**
- every registered template renders for an invoice without error
- the new template appears in invoice settings
- PDF generation returns a non-trivial PDF (smoke)

**Manual**
- **PDF**, not just HTML: Persian text is RTL, Vazirmatn embeds, digits correct,
  Jalali dates, IRR/IRT symbol placement, table alignment, page breaks on a long invoice

---

## Phase 7 — Responsive portal

No automated coverage is practical without a browser harness.

**Manual matrix** — 375px / 768px / 1280px, RTL:
- payment buttons visible without horizontal scroll
- tap targets ≥ 44px
- totals legible; no overflow
- signed **and** portal variants both checked
- both card-to-card and Zarinpal buttons present and distinguishable

---

## Regression suite (run before every merge)

```bash
--filter "Jalali|PersianInterface|ApiKey|BalanceSheet|CashFlow|ProfitLoss"
```

Guards the existing fork work: Jalali conversion and periods, RTL/translations,
currency defaults, API-key company scoping, the three financial reports.

Run the **full** suite (~286 tests, 10–20 min) once per phase, not per change —
and never concurrently with an asset build.

---

## Gaps worth accepting knowingly

- **No E2E.** Every UI fix in Phases 1, 2, 6, 7 is manually verified. Adding Dusk
  is a reasonable Phase 8 if this recurs.
- **No load/concurrency harness.** The concurrent-callback test approximates it
  with two sequential calls; a true race needs parallel processes.
- **Gateway sandbox.** Zarinpal tests should mock the HTTP client; at least one
  manual run against Zarinpal's sandbox is still required before release.
