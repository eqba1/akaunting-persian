# Risks

> **2026-12-28:** the online gateways (Zarinpal, `modules/IranianPayments`, and PayPal) were removed from the project.
> Mentions of them below are history.

Ordered by expected damage, not likelihood.

---

## R1 — 141 uncommitted files *(critical, present today)*

Every fork customisation — Jalali, RTL, currencies, Balance Sheet, Cash Flow,
API keys, marketplace-key removal — exists **only in the working tree**. There is
no commit and no branch. A bad `git checkout`, a failed merge, or a disk problem
loses all of it.

- **Impact:** total loss of the fork's differentiating work
- **Mitigation:** Phase 0. Commit before anything else
- **Cost of ignoring:** unbounded

---

## R2 — Payment gateway has no idempotency to inherit *(critical, design)*

`PaymentController::dispatchPaidEvent()` takes the amount from the **invoice**,
the reference from the **session**, and performs no duplicate check. The only
thing preventing a double payment today is that `checkAmount()` throws
`over_payment` — a side effect, not a guard.

- **Impact:** double-charged customers, duplicate `transactions` rows, books that
  do not reconcile
- **Mitigation:** `payment_attempts` with a unique `authority`; early return on
  `completed`; amount verified against the gateway; attempt update and
  `PaymentReceived` in one `\DB::transaction()`
- **Do not** rely on `setReference()` — a server-to-server callback has no session

---

## R3 — Money in a non-ISO currency *(high)*

The fork added **IRT (Toman)** alongside IRR at rate `0.1`. Zarinpal settles in
**IRR**. An invoice denominated in IRT must be converted before the gateway call
and verified in the same unit on return.

- **Impact:** a 10× under- or over-charge
- **Mitigation:** store both `amount` and `gateway_amount` + currency on the
  attempt; assert on the gateway's own unit; add an explicit IRT→IRR test

---

## R4 — `QUEUE_CONNECTION=sync` makes SMS synchronous *(high)*

`Notification implements ShouldQueue`, but the sync driver runs it **inline**.
A Kavenegar timeout would block — and potentially fail — the request that created
the invoice.

- **Impact:** invoice creation fails because an SMS gateway was slow
- **Mitigation:** `SmsChannel::send()` catches everything, logs to `sms_logs`,
  never rethrows. Never call SMS inside the accounting `\DB::transaction()`.
  Consider moving to a real queue driver later
- **Test:** a provider that always throws must not prevent invoice creation

---

## R5 — Asset build is fragile *(high, operational)*

The Mix CLI wrapper hangs. Webpack must be driven directly, and three builds have
already been killed by resource contention. A missing bundle **fails silently**:
a 404 `<script>`, no Vue mount, a form that renders one field and a button that
does nothing. That exact failure has already happened once in this fork.

- **Impact:** a feature looks broken when the code is correct
- **Mitigation:** stop Docker before building; use the documented direct webpack
  invocation; after every build assert the new bundle exists **and** is in
  `public/mix-manifest.json`

---

## R6 — Card-to-card approval is the accounting boundary *(high)*

A submission must never touch accounting. Only approval may create a transaction.

- **Impact:** invoices marked paid for money that never arrived
- **Mitigation:** submissions land in their own table with `status=pending`;
  approval is permission-gated, idempotent, and the only path that dispatches
  `PaymentReceived`
- **Test:** approving twice creates exactly one transaction

---

## R7 — Dead signed routes *(medium, latent)*

`routes/signed.php` maps `signed.invoices.payment` and `signed.invoices.confirm`
to `Portal\Invoices@payment` / `@confirm`, **neither of which exists**. Any hit
is a 500.

- **Impact:** confusing 500s while building payment flows; possible copy-paste of
  a broken pattern
- **Mitigation:** decide during Phase 4/5 whether to implement or remove. Do not
  build new flows on those names

---

## R8 — Core `PaymentController` is shared *(medium)*

Both existing modules extend it. "Improving" it for Zarinpal changes PayPal and
OfflinePayments too.

- **Impact:** regressions in working payment methods
- **Mitigation:** put Zarinpal's logic in the module and **override** rather than
  edit the abstract. Touch core only if a hook genuinely cannot be added in the
  module, and say so explicitly

---

## R9 — `x-date` / `AkauntingDate.vue` is used everywhere *(medium)*

One component backs every date field. Phase 1 edits it.

- **Impact:** a regression hits invoices, transactions, reports, wizard at once
- **Mitigation:** after rebuild, verify invoice create, transaction create,
  dashboard range, wizard financial-start, and a report filter

---

## R10 — dompdf RTL/Persian rendering *(medium)*

The browser renders Persian RTL well; dompdf is far weaker, especially with
embedded fonts and bidi text.

- **Impact:** a beautiful HTML invoice that prints as a broken PDF
- **Mitigation:** verify the **PDF** at every step of Phase 6, not the HTML
  preview. Budget time for font embedding

---

## R11 — Tests do not cover the real code paths *(medium)*

`running_in_test()` short-circuits plan limits and API-key company resolution;
`FeatureTestCase` disables exception handling. **286 green tests coexisted with a
completely unusable Create button** in this fork.

- **Impact:** false confidence
- **Mitigation:** payment tests must exercise the real branch; assert on HTTP
  status with `withExceptionHandling()`; manual verification remains mandatory

---

## R12 — Docker daemon instability *(low, operational)*

The daemon has wedged repeatedly (500 on `_ping`), and containers were killed
mid-build by memory pressure. The VM has ~2 GiB.

- **Impact:** lost build time, confusing failures
- **Mitigation:** stop the stack before builds; restart Docker Desktop when
  `_ping` 500s; do not run the full suite and a build concurrently

---

## R13 — `en-GB` is the fallback locale *(low, recurring)*

It has 40 lang files. A new module that ships only `fa-IR` and `en-US` renders
raw keys for anyone else. This has already bitten twice in this fork.

- **Mitigation:** every new module ships `en-GB` too
