# Phase 2 — Card to card (`modules/BankTransfer`)

> **2026-12-28:** the online gateways (Zarinpal, `modules/IranianPayments`, and PayPal) were removed from the project.
> Mentions of them below are history.

## 1. What was added

| Behaviour | Where |
|---|---|
| Company bank accounts: holder, bank, card, account number, Sheba, ledger account, enabled, order (soft-deleted) | `Models/BankAccount.php`, `Http/Controllers/Accounts.php`, `Http/Requests/Account.php`, `Resources/views/accounts/*` |
| Normalisation of Persian/Arabic digits and separators; card Luhn; Sheba ISO 13616 mod 97; account number digits-only 6–26 | `Support/IranianBanking.php` |
| Customer card: account details with copy buttons, balance, declaration form with private receipt upload, history with rejection reasons | `Http/Controllers/Payment.php`, `Resources/views/show.blade.php` |
| Declaration → `pending` only; never touches the invoice or ledger | `Services/SubmissionService::submit()` |
| Review: approve (ledger entry) / reject (note required), idempotent, row-locked, balance re-checked | `Services/SubmissionService::approve()/reject()`, `Http/Controllers/Submissions.php` |
| Full history (submitted, approved, rejected, approve_refused) with user and time | `Models/SubmissionEvent.php`, `bank_transfer_events` |
| Receipts on the non-public `local` disk; served only to reviewers, the portal owner, or a 30-minute signed link from the invoice page | `Payment::receipt()`, `Submissions::receipt()`, `Config/bank-transfer.php` |
| Settings: enabled, title, instructions, receipt required, order | `Http/Controllers/Settings.php` |
| Installed (switched off) for new companies | `database/seeds/Modules.php`, `ModuleActivator`, `TestCompany` |

## 2. Rules

| Rule | Enforcement |
|---|---|
| A declaration never settles an invoice | `submit()` only creates `pending`; PHPUnit + E2E assert 0 transactions and unchanged status |
| Only an authorised reviewer writes the ledger | `update-bank-transfer-submissions` (admin roles on install); customers get 302/403 |
| Approving twice or simultaneously records once | `SELECT … FOR UPDATE` on the submission; non-pending → `already_approved`; unique `transaction_id` |
| Amount above the balance | refused at declaration; re-checked under the invoice row lock at approval (`exceeds_balance` → stays pending, event recorded) |
| Race with Zarinpal | both lock the invoice row; whichever settles first wins, the other is refused/reviewed |
| Rejecting | note required (3–500 chars), no ledger write; approved cannot be rejected |
| Receipt file | content-sniffed MIME (`image/jpeg`, `image/png`, `application/pdf`), ≤ 5120 KB, stored as `bank-transfer/receipts/{company}/{uuid}.{ext}`; served with `nosniff`, `CSP: sandbox`, `no-store` |
| Customer-entered text in the dynamic payment card | wrapped in `v-pre` so Vue never compiles it as a template |
| Abuse | named limiter `bank-transfer-submit`: 5 declarations per minute per IP + invoice |
| Currencies | IRR and IRT only |
| Account number | no national checksum exists, so only digits and length are enforced; card and Sheba are checksum-validated |

## 3. Activation

```bash
php artisan migrate --force
```

```bash
php artisan module:install bank-transfer <company_id> fa-IR
```

Settings → کارت به کارت: enable, add at least one account. Reviewers work in
`/{company}/bank-transfer/submissions`.

## 4. Rollback

| Step | Effect |
|---|---|
| Settings → disable | method disappears; pending declarations stay reviewable |
| Disable module | screens hidden; submissions, receipts, events and ledger entries remain |
| Revert code | migration `down()` intentionally drops nothing (financial evidence) |

## 5. Defects found by the tests and fixed

| Found by | Defect | Fix |
|---|---|---|
| E2E, trace | **Existing portal JS race:** the hidden payment-method select re-emits its default ~600 ms after mount and replaced the card the customer had chosen on a tab (harmless with one method, visible with two) | `apps.js`: tab clicks pass `chosen = true`; automatic changes cannot override a chosen tab; responses carry a request id and stale ones are dropped (`show`, `signed`, `preview` blades pass `true`). Rebuilt only `public/js/portal/apps.min.js` with `webpack.bundle.mix.js` |
| E2E, trace | **Existing portal JS:** request errors were assigned as a component name → `InvalidCharacterError`, customer saw nothing | `showPaymentMethodError()` renders the message as bound text in `role="alert"` |
| E2E + browser | Copy buttons did nothing: the card is compiled by Vue at runtime, whose attribute decoder does not understand Blade's zero-padded `&#039;`, so the inline handler was a syntax error (`onclick === null`) | handler emitted with `ENT_COMPAT` (only `&`, `<`, `>`, `"` escaped); clipboard falls back to `execCommand` and always shows "copied" or "could not copy"; PHPUnit asserts no `&#039;` in handlers |
| E2E + browser (DOM count = 2) | The portal renders a payment card in **every** tab pane, so ids were duplicated and labels bound to the hidden pane's inputs (broken for assistive tech and label clicks) | card markup has no ids; inputs nested in their labels; PHPUnit asserts no `id=` in the card |
| E2E | Admin module pages have no Vue bundle, so flash messages (approve/reject/save/re-check) were never shown | server-rendered `partials/flash` (`role=status|alert`) in all admin views of both modules |

Test-side mistakes corrected (application unchanged): a flash helper read the oldest message of the
accumulated collection; an unordered `first()` picked a disabled account via the `(company_id, enabled)` index;
Laravel's fake upload guesses MIME from the file name (replaced by a real temp file holding HTML); the
validation test exceeded the declaration limiter (limiter now has its own test).

Also verified and **not** recurring: two old `There is no active transaction` log lines from a pre-fix
`e2e:reset`; a fresh reset left the count unchanged (2 → 2).

## 6. Tests run and actual results

### PHPUnit

```bash
docker run --rm -v "$PWD":/app -w /app akaunting-php:8.2 timeout 580 php -d memory_limit=1G ./vendor/bin/phpunit --no-coverage --filter BankTransfer
```

| Run | Result |
|---|---|
| 1 | 16 tests, 3 failures — flash helper read the first message |
| 2 | 1 failure — disabled account chosen by unordered query |
| 3–4 | 1 failure — fake upload MIME from name; then limiter hit |
| 5 | **OK — 17 tests, 148 assertions** (limiter test added) |
| 6–7 | **OK — 17 tests, 154 assertions** (handler and id assertions added) |

Files: `modules/BankTransfer/Tests/Unit/IranianBankingTest.php`, `modules/BankTransfer/Tests/Feature/BankTransferTest.php`.

Regression after the portal JS/blade changes:
`--filter 'BankTransfer|IranianPayments|OfflinePayments|InvoicesTest|DocumentTransactionsTest|RetirePaypal'` →
**OK — 100 tests, 518 assertions**; both payment modules after the flash partial → **OK — 67 tests, 417 assertions**.

### Browser E2E (MySQL 8.0, real Chromium)

```bash
cd tests/e2e && npx playwright test --global-timeout=580000
```

| Spec | Result |
|---|---|
| Phase 0 (10) and Phase 1 Zarinpal (11) — regression | all passed |
| `20-bank-transfer` › settings; account typed in Persian digits; checksum-invalid Sheba refused by the server | passed |
| › both methods side by side; card and Sheba copied to the real clipboard with visible confirmation | passed |
| › declaration with receipt → `pending`, 0 transactions, balance still 900,000 | passed |
| › admin views receipt (`image/png`), approves → 1 transaction 300,000, invoice `partial`, reviewer recorded; replayed approval → still 1; history shows reviewer name | passed |
| › rejection with reason → no transaction; reason visible to the customer | passed |
| › amount above balance refused by the server | passed |
| › customer declares, then pays online → invoice paid; approval refused, submission stays pending, `approve_refused` recorded | passed |
| › 5 simultaneous approvals → 1 transaction, 1 `approved` event | passed |
| › receipt: other customer 403, owner 200, unsigned guest 403, other company's admin gets no image and no data | passed |

Final run: **30 passed (2.2 min)**. Reports: `storage/app/test-reports/phase2/e2e/`.

### Full PHPUnit suite

| Run | Result |
|---|---|
| 1 (while other Docker work ran) | process ended with **exit 139 (segfault)** after ~80 of 387 tests, no assertion failure recorded. The tests around that point (`Auth\UsersTest`, `Banking\AccountsTest`, `DocumentTransactionsTest`) were re-run on their own: **OK — 46 tests, 107 assertions**. Not reproduced; treated as an environment crash, not a pass |
| 2 (no parallel Docker load, with `--log-events-text`) | **OK — 387 tests, 2105 assertions** (10:36). Log: `storage/app/test-reports/phase2/full-2.log`, events: `full-2-events.txt` |

**Phase 2 exit criteria met:** module PHPUnit, real-browser E2E (30/30 including Phase 0 and 1 regression)
and the full suite pass.

### Repository note

`.gitignore` ignored everything under `modules/`, so both new modules would never have been committed.
`!modules/IranianPayments/` and `!modules/BankTransfer/` were added; the marketplace modules stay ignored.
