# Final integrated scenario and overall status

> **2026-12-28:** the online gateways (Zarinpal, `modules/IranianPayments`, and PayPal) were removed from the project.
> Mentions of them below are history.

## 1. Scenario (`tests/e2e/specs/90-integrated-scenario.spec.ts`)

One continuous run through every phase, in a real Chromium browser against MySQL 8.0 and the local
Zarinpal and Kavenegar mocks. No real payment and no real SMS: the application reaches the mock hosts only
because `APP_ENV=e2e` allows the sandbox/test host override.

| Step | What happens | Verified |
|---|---|---|
| 1. 2FA sign-in | admin enables Google Authenticator (key read from the page, code computed with an independent RFC 6238 implementation); a new browser signs in with password + next step's code | second-step page shown; signed in; 2FA enabled in the database |
| 2. Invoice | created through the form with the proposed number | number matches `INV-` + 8 random digits; status draft |
| 3. Finalise | "mark sent" clicked on the invoice page | status sent; exactly the customer's SMS with the invoice number and a signed link |
| 4. Test SMS | typed with Persian digits and spaces on the SMS settings page | "تحویل سرویس شد"; the mock received it for `09121234567` |
| 5. Mobile | a 390×844 touch browser opens the link from the SMS, then pays through Zarinpal | summary shows the number and amount due 1,000,000; no horizontal scroll; finish page heading |
| 6. Accounting | database truth | invoice paid; paid total 1,000,000; one transaction of 1,000,000; one paid attempt; the day's income rose by exactly 1,000,000; payment SMS sent |
| 7. Dashboard | today chosen with real clicks on the Jalali calendar, applied | URL `?start_date=today&end_date=today`; cash-flow incoming equals the ledger total for today and includes the payment |

The server clock is frozen from the sign-in onwards so TOTP steps, "today" and the payment date agree. After the
run the admin's second factor is removed with `security:2fa-disable --force` so repeated local runs start alike.

## 2. Results

```bash
(cd tests/e2e && ./node_modules/.bin/playwright test --global-timeout=590000)
```

| Run | Result |
|---|---|
| **full suite with a fresh reset, including the integrated scenario (first run)** | **81 passed (6.0 min)** — Phase 0 (10), 1 (11), 2 (9), 3 (6), 4 (9), 5 (16), 6 (11), 7 (5), 8 (3), integrated (1) |

Full PHPUnit suite after the last code change (Phase 8): **OK — 510 tests, 2812 assertions** (`storage/app/test-reports/phase8/full.log`).
The integrated scenario adds no application code, so that suite result still applies.

Reports, trace-on-failure setting and screenshots (`phone-invoice.png`, `phone-paid.png`, `dashboard-today.png`):
`storage/app/test-reports/final/e2e/`.

Visual review of the scenario screenshots:

| Screenshot | Finding |
|---|---|
| `phone-invoice.png` (390 px, opened from the SMS link) | number, "در انتظار پرداخت", amount due 1,000,000 ریال, Jalali dates, pay button and both payment methods in the first screen; no attribution. The page title reads "Invoice: INV-…" in English — pre-existing, `setting('invoice.title')` was stored in English when the fixture company was created (noted in Phase 4) |
| `phone-paid.png` | heading "پرداخت دریافت شد، سپاسگزاریم!" and PDF/show/print buttons, no promotion. Those buttons point to portal routes, so a signed-out customer is asked to sign in (pre-existing, Phase 7 limits) |
| `dashboard-today.png` | the range shows ۱۴۰۵/۰۶/۲۳ ~ ۱۴۰۵/۰۶/۲۳; cash flow shows only Shahrivar 1405 with today's income |

## 3. Phase summary

| Phase | Capability | Report |
|---|---|---|
| 0 | Baseline and test infrastructure | `docs/phase-0-baseline.md` |
| 2 | Card to card with reviewed receipts (`modules/BankTransfer`) | `docs/phase-2-bank-transfer.md` |
| 3 | Google Authenticator two-factor sign-in (core) | `docs/phase-3-two-factor.md` |
| 4 | Modern customer invoice page | `docs/phase-4-invoice-design.md` |
| 5 | Dashboard date range fix | `docs/phase-5-dashboard-date-range.md` |
| 6 | Customer SMS through Kavenegar (`modules/SmsNotifications`) | `docs/phase-6-sms-notifications.md` |
| 7 | No Akaunting attribution or promotion | `docs/phase-7-promotion-removal.md` |
| 8 | Random, never-repeating invoice numbers (`modules/InvoiceNumbers`) | `docs/phase-8-invoice-numbers.md` |

## 4. Not done / limits

| Item | State |
|---|---|
| Real Zarinpal connection | not run — no merchant id was provided; all payment results are against the mock and `Http::fake` |
| Real Kavenegar connection | not run — no API key was provided; no real SMS was sent |
| Production asset build | not run; only `public/js/portal/apps.min.js` and the dashboard bundle were rebuilt where a phase needed it |
| Commits | none made; all changes are in the working tree |
