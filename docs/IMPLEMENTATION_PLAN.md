# Implementation Plan

> **2026-12-28:** the online gateways (Zarinpal, `modules/IranianPayments`, and PayPal) were removed from the project.
> Mentions of them below are history.

Seven features, eight phases, ordered so that each is independently shippable and
revertable. **Phase 0 is a prerequisite, not a feature.**

Change classification used throughout:

| Code | Meaning |
|---|---|
| **1** | Core modification |
| **2** | Existing module extension |
| **3** | New module |
| **4** | Frontend-only change |
| **5** | Bug fix |

---

## Phase 0 — Stabilise the working tree *(prerequisite)*

**Objective.** 141 uncommitted files carry every fork customisation. Nothing else
should start until that is committed and the baseline is green.

- **Classification:** none (process)
- **Files:** none
- **DB:** none
- **Tests:** run `--filter "Jalali|PersianInterface|ApiKey|Report"`, then the full suite once
- **Dependencies:** none
- **Risk:** a mistake here loses weeks of fork work
- **Rollback:** n/a
- **Complexity:** **XS** — but non-negotiable

Suggested commit grouping: Jalali layer · RTL/font · currencies · reports ·
API keys · marketplace-key removal · docker+docs.

---

## Phase 1 — Date picker & Jalali defects *(bug fix)*

**Objective.** Make every date field openable and remove the stray glyph. This is
feature 6 plus the wizard half of feature 4.

- **Classification:** **5** (bug fix), **4** (frontend-only)
- **Files:**
  - `resources/assets/js/components/AkauntingDate.vue` — make the input open the popup
  - `public/css/persian.css` or `resources/assets/sass/app.css` — style `.vpd-clear-btn`
  - `app/Http/Middleware/DateFormat.php` — add `start_date` / `end_date` to the field list
- **DB:** none
- **Routes:** none
- **UI:** clicking the date text opens the calendar; clear button becomes a proper icon
- **Tests:** extend `tests/Feature/Localisation/JalaliDateInputTest.php` for the two new fields; assert no literal `j` token survives in a display format
- **Dependencies:** Phase 0
- **Risks:** `AkauntingDate.vue` is used by every date field — a regression is broad. Mitigate by verifying invoice, transaction, dashboard and wizard after the rebuild
- **Rollback:** revert the two files, rebuild
- **Complexity:** **S**

> Requires an asset rebuild. Budget ~10 minutes with Docker stopped.

---

## Phase 2 — Create Company page *(bug fix)*

**Objective.** Feature 4. Note the audit found **no defect on the admin create
page** at desktop or mobile; the reproducible defect is on the **wizard**, and is
fixed by Phase 1's clear-button styling.

- **Classification:** **5**
- **Files:** `resources/assets/js/views/wizard/Company.vue` (only if a button issue is confirmed beyond the glyph)
- **DB / routes:** none
- **Tests:** none automated (no browser harness); manual checklist in `TEST_PLAN.md`
- **Dependencies:** Phase 1
- **Risks:** **the reported symptom may not be the one I found.** Confirm with a screenshot before spending effort
- **Rollback:** revert one file
- **Complexity:** **XS**, or **S** if a second defect is confirmed

---

## Phase 3 — SMS abstraction + Kavenegar *(new module + small core)*

**Objective.** Feature 7, built so invoice logic never references Kavenegar.

- **Classification:** **3** (module) + **1** (small, deliberate core additions)
- **Files:**
  - core: `app/Contracts/SmsProvider.php`, `app/Services/Sms/{SmsResult,NullProvider}.php`, `app/Notifications/Channels/SmsChannel.php`, `app/Providers/Sms.php`
  - module: `modules/Kavenegar/` (provider, settings screen, lang, tests)
  - migration: `sms_logs`
- **DB:** new `sms_logs` (company_id, notifiable, to, provider, template, status, provider_message_id, error, payload, timestamps)
- **Routes:** module settings routes only
- **UI:** Settings → SMS (credentials, sender line, enable/disable, test send)
- **Tests:**
  - unit: `NullProvider`, `SmsResult`
  - feature: channel writes a log row on success **and** on failure
  - feature: **a throwing provider does not roll back invoice creation** ← the key test
  - module: settings CRUD
- **Dependencies:** Phase 0
- **Risks:** `QUEUE_CONNECTION=sync` means the channel runs inline — it **must** catch its own exceptions. Credentials must never be logged
- **Rollback:** drop the module + revert the provider binding; `sms_logs` can stay (additive)
- **Complexity:** **M**

---

## Phase 4 — Card-to-card / offline payment *(new module)*

**Objective.** Feature 2, with mandatory admin approval.

- **Classification:** **3**
- **Files:** `modules/CardToCard/` — `Payment` controller, `Submissions` admin controller, jobs, `ShowAsPaymentMethod` listener, portal/signed/admin routes, views, lang, tests
- **DB:** new `offline_payment_submissions` (company_id, document_id, contact_id, amount, currency_code, reference, payer_name, paid_at, receipt media, status `pending|approved|rejected`, reviewed_by, reviewed_at, note)
- **Routes:** portal + signed submit; admin list / approve / reject
- **UI:** customer form (amount, sender name, reference, date, receipt upload); admin review queue with badge
- **Tests:**
  - submitting creates a **pending** row and **no** `transactions` row and does **not** change invoice status
  - approving creates exactly one transaction and sets `paid`/`partial`
  - approving twice is rejected
  - rejecting creates nothing
  - a customer cannot approve their own submission
- **Dependencies:** Phase 0; Phase 3 only if approval should send an SMS
- **Risks:** the approval action is the accounting boundary — it must be permission-gated and idempotent
- **Rollback:** disable the module; pending submissions are inert because they never touched accounting
- **Complexity:** **M–L**

**Required flow:** `submitted → pending → (admin approves) → transaction created →
invoice paid`. A submission alone must never mark an invoice paid.

---

## Phase 5 — Zarinpal gateway *(new module)*

**Objective.** Feature 1 — the highest-risk phase.

- **Classification:** **3**
- **Files:** `modules/Zarinpal/` — `Payment` controller (`show`, `redirect`, `callback`, `cancel`), `PaymentAttempt` model, settings, routes (guest + portal + signed), views, lang, tests
- **DB:** new `payment_attempts` (company_id, document_id, gateway, authority **unique**, amount, currency_code, status `pending|completed|failed|cancelled`, gateway_ref, gateway_payload, idempotency_key, timestamps)
- **Routes:** `Routes/guest.php` for the callback (**no session, no CSRF**), portal + signed for the payment page
- **UI:** payment button on portal + signed invoice; success/failure pages
- **Tests:** see the safety matrix below — all of it
- **Dependencies:** Phases 0 and 4 (reuse the review/logging patterns)
- **Risks:** money. Every item in the matrix is a real failure mode
- **Rollback:** disable the module. `payment_attempts` rows are pre-accounting and harmless
- **Complexity:** **L**

### Mandatory safety matrix

| Concern | Design |
|---|---|
| Idempotency | `authority` carries a **unique index**; the callback loads the attempt and returns early if already `completed` |
| Duplicate callbacks | Second call hits the early return, redirects to finish, creates nothing |
| Amount verification | Compare Zarinpal's verified amount against `attempt.amount`; mismatch ⇒ `failed`, no transaction |
| Already-paid invoice | Check invoice status **before** verifying; short-circuit to finish |
| Failed payment | Attempt marked `failed`; invoice untouched |
| Cancelled payment | Attempt marked `cancelled`; return to invoice with a notice |
| Callback replay | Guarded by the unique index inside the DB transaction |
| Transaction consistency | Attempt update **and** `dispatchPaidEvent()` inside one `\DB::transaction()` |
| Accounting consistency | Reuse `PaymentReceived` unchanged — never write `transactions` directly |
| Session loss | Reference comes from `payment_attempts`, **never** `PaymentController::setReference()` |
| Currency | Zarinpal settles in **IRR**; convert if the invoice is in IRT and record both |

---

## Phase 6 — Modern invoice template *(new template)*

**Objective.** Feature 3.

- **Classification:** **2** (extends the existing template mechanism) + **4**
- **Files:** new `resources/views/components/documents/template/modern_fa.blade.php`; register in the invoice settings template list; print/PDF counterpart
- **DB:** none (`setting('invoice.template')` already exists)
- **Routes:** none
- **UI:** new selectable template, RTL-first, Vazirmatn, Jalali dates via `x-date`, IRR/IRT aware
- **Tests:** feature test that each template renders for an invoice; PDF generation smoke test
- **Dependencies:** Phase 0
- **Risks:** dompdf's RTL and font support is weaker than the browser's — verify the **PDF**, not just the HTML
- **Rollback:** remove the file and the settings entry; existing templates untouched
- **Complexity:** **M**

---

## Phase 7 — Responsive customer invoice page *(frontend)*

**Objective.** Feature 5.

- **Classification:** **4**
- **Files:** `resources/views/portal/invoices/show.blade.php`, `signed.blade.php`, related components
- **DB / routes:** none
- **UI:** mobile-first layout, larger tap targets, payment buttons above the fold on mobile, RTL-correct
- **Tests:** manual matrix at 375 / 768 / 1280; snapshot that payment method buttons render
- **Dependencies:** Phases 4 and 5 (so all payment buttons exist to lay out)
- **Risks:** shared with the signed view — check both
- **Rollback:** revert blades; no build needed unless classes are new to Tailwind
- **Complexity:** **S–M**

---

## Recommended order

```
0 Stabilise        ── must be first
├── 1 Date fixes           (independent, fast win)
│   └── 2 Create Company   (depends on 1)
├── 3 SMS + Kavenegar      (independent)
├── 4 Card-to-card         (independent; +SMS if notifying)
│   └── 5 Zarinpal         (reuses 4's patterns)
├── 6 Invoice template     (independent)
└── 7 Responsive portal    (after 4 and 5)
```

Phases 1, 3, 4 and 6 can run in parallel after Phase 0.

## Complexity summary

| Phase | Complexity | Type |
|---|---|---|
| 0 Stabilise | XS | process |
| 1 Date fixes | S | 5 / 4 |
| 2 Create Company | XS–S | 5 |
| 3 SMS + Kavenegar | M | 3 + 1 |
| 4 Card-to-card | M–L | 3 |
| 5 Zarinpal | L | 3 |
| 6 Invoice template | M | 2 + 4 |
| 7 Responsive portal | S–M | 4 |
