# Architecture — akaunting-fa

> **2026-12-28:** the online gateways (Zarinpal, `modules/IranianPayments`, and PayPal) were removed from the project.
> Mentions of them below are history.

How the pieces fit together, and the seams the planned features should attach to.

---

## 1. Layer map

```
┌─ Blade (570 files) ──────────────────────────────────────────┐
│  x-* components; layouts admin | portal | signed | wizard    │
│  mounts Vue 2 islands (#app) — NOT a SPA                     │
└──────────────────────────┬───────────────────────────────────┘
                           │ window.Laravel { csrfToken, calendar,
                           │                  persianDigits, jalaliYear }
┌──────────────────────────▼───────────────────────────────────┐
│  Vue 2.7 (22 webpack bundles, one per screen family)         │
│  AkauntingDate | AkauntingMoney | AkauntingSearch | ...       │
└──────────────────────────┬───────────────────────────────────┘
                           │ HTTP
┌──────────────────────────▼───────────────────────────────────┐
│  Middleware   date.format · money · company.identify ·       │
│               permission · plan.limits · dropzone            │
├──────────────────────────────────────────────────────────────┤
│  Controllers → FormRequest → Job (dispatch) → Event          │
├──────────────────────────────────────────────────────────────┤
│  Models (Tenants global scope = company_id)                  │
└──────────────────────────┴───────────────────────────────────┘
                           │
                    MySQL, prefix uty_
```

**Everything is company-scoped** by the `Tenants` trait's global scope. Any new
model that stores per-company data must include `company_id` in `$fillable` to
inherit it.

---

## 2. The command pattern

Akaunting does not put business logic in controllers. The chain is:

```
Controller → $this->ajaxDispatch(new SomeJob($request)) → Job::handle() → Event
```

Jobs live in `app/Jobs/<Domain>/` and implement `ShouldCreate` / `ShouldUpdate` /
`ShouldDelete`. **New write paths should follow this**, not inline Eloquent.

---

## 3. Module system

```
modules/<Name>/
├── module.json          alias, providers, active, routes.redirect_after_install
├── Providers/Main.php   views, lang, migrations, assets
├── Providers/Event.php  auto-discovers Listeners/
├── Http/Controllers/    Payment.php extends App\Abstracts\Http\PaymentController
├── Listeners/           ShowAsPaymentMethod, ShowInSettingsMenu, AddLandingPage
├── Routes/              guest.php | portal.php | signed.php | admin.php
├── Resources/views|lang|assets
└── Tests/Feature|Unit   auto-discovered by phpunit
```

A module reaches the host application **only through events and settings**. It
never edits core. This is the boundary the new features must respect.

### Payment method registration

```php
// modules/<X>/Listeners/ShowAsPaymentMethod.php
public function handle(PaymentMethodShowing $event)
{
    $event->modules->payment_methods[] = [
        'code' => 'zarinpal.zarinpal',
        'name' => setting('zarinpal.name'),
        'order' => setting('zarinpal.order', 1),
        'description' => '...',
    ];
}
```

`Modules::getPaymentMethods()` fires the event and caches per
`company_id` + audience. **Cache must be cleared when settings change** —
`Modules::clearPaymentMethodsCache()`.

---

## 4. Payment / accounting seam

The one line that matters:

```php
// app/Abstracts/Http/PaymentController.php
public function dispatchPaidEvent($invoice, $request)
{
    $request['amount'] = $invoice->amount;      // ← invoice amount, NOT gateway amount
    $request['payment_method'] = $this->alias;
    $request['reference'] = $this->getReference($invoice);   // ← from SESSION
    event(new PaymentReceived($invoice, $request));
}
```

Downstream, `CreateBankingDocumentTransaction`:

```php
\DB::transaction(function () {
    $this->transaction = $this->dispatch(new CreateTransaction($this->request));
    $this->model->save();          // status: paid | partial
    $this->createHistory();
});
```

`checkAmount()` throws `over_payment` when `amount > invoice.amount - paid`.

### Where new gateways must diverge

`dispatchPaidEvent()` is **not safe for a real gateway** as-is, for two reasons
established in the audit: the reference lives in the session (lost on a
server-to-server callback), and the amount is taken from the invoice rather than
verified against the gateway.

Recommended shape for Zarinpal — note it *wraps* rather than replaces the core
event, so accounting stays untouched:

```
callback →
  1. load PaymentAttempt by authority          (DB, not session)
  2. if attempt.status == 'completed'          → redirect to finish  (idempotent replay)
  3. verify with Zarinpal                      (server-to-server)
  4. assert gateway_amount == attempt.amount   (amount verification)
  5. DB::transaction:
       mark attempt completed (unique index on authority = replay guard)
       dispatchPaidEvent(...)   ← reuses core accounting untouched
  6. redirect to finish
```

Step 2 + the unique index give idempotency. Step 4 gives amount verification.
Neither requires modifying core.

---

## 5. Portal & signed URLs

| | Portal | Signed |
|---|---|---|
| Prefix | `/{company}/portal` | `/{company}/signed` |
| Auth | logged-in customer | `URL::signedRoute` signature |
| Scope | `user()->contact->id` | the invoice in the URL |
| Used by | customer login | emailed invoice links |

Both render the same `portal.invoices.show` view. A module adds its own pages by
shipping `Routes/portal.php` and `Routes/signed.php` — `PaypalStandard` shows the
pattern exactly.

`PaymentController::getModuleUrl()` picks portal vs signed automatically via
`request()->isPortal()`, so a module gets both for free.

---

## 6. Jalali boundary

**One rule: the database is always Gregorian.**

```
input  →  App\Http\Middleware\DateFormat  →  Gregorian  →  DB
DB     →  App\Utilities\Jalali::format()  →  Jalali     →  screen
```

| Direction | Where |
|---|---|
| In | `DateFormat` middleware (fixed field list) + `Abstracts\Import` |
| Out | `x-date` component, `company_date()`, `Traits\DateTime::getPeriodicDate()` |
| Periods | `Jalali::addMonths()` — Jalali months are 29–31 days, Carbon arithmetic does not align |
| JS | `window.Laravel.calendar` drives `AkauntingDate.vue`'s picker choice |

`Jalali::toGregorian()` disambiguates by year range (1000–1699 = Jalali), so
already-Gregorian input passes through untouched. That is what keeps imports and
the API working with no flag.

**Do not scatter conversion.** New date fields register in `DateFormat`'s list;
new displays use `x-date`.

---

## 7. Notifications (and where SMS attaches)

```php
abstract class Notification extends BaseNotification implements ShouldQueue
{
    public function via($notifiable) { return ['mail', 'database']; }
}
```

SMS should be **a Laravel notification channel**, so invoice code keeps calling
`$contact->notify(new InvoiceSent($invoice))` and never learns Kavenegar exists:

```
App\Contracts\SmsProvider              (interface: send(to, message): SmsResult)
   ├── Modules\Kavenegar\KavenegarProvider
   └── App\Services\Sms\NullProvider   (logs only; used in tests/dev)

App\Notifications\Channels\SmsChannel  → resolves SmsProvider from the container
                                       → writes an sms_logs row either way
```

Binding happens in a service provider, so swapping providers is a config change.
Because `QUEUE_CONNECTION=sync`, `SmsChannel::send()` **must catch its own
exceptions** — an uncaught provider timeout would otherwise propagate into the
request that created the invoice.

---

## 8. Frontend build

22 entry points in `webpack.mix.js`, one bundle per screen family. A new screen
needs its own entry **and a rebuild** — a missing bundle fails silently as a 404
`<script>` with no Vue mount (this is exactly how the API-key screen appeared
broken).

```bash
# Mix CLI hangs; drive webpack directly. Stop Docker first — contention
# turned an 8-minute build into three failed 30-minute ones.
NODE_ENV=production NODE_OPTIONS=--max-old-space-size=8192 \
  node node_modules/webpack/bin/webpack.js --mode=production \
  --config=node_modules/laravel-mix/setup/webpack.config.js
```

Tailwind `rtl:` variants only exist in `public/css/app.css` **after** a build.

---

## 9. Recommended module boundaries

```
modules/Zarinpal/                  ← new module   (online gateway)
modules/CardToCard/                ← new module   (offline, admin-approved)
modules/Kavenegar/                 ← new module   (SMS provider only)

app/Contracts/SmsProvider.php      ← core (tiny)  interface only
app/Notifications/Channels/        ← core (small) SmsChannel
app/Services/Sms/NullProvider.php  ← core (small) safe default
database/migrations/…sms_logs      ← core         shared observability
```

Rationale for the three core additions: an interface, a channel and a null
implementation are **provider-agnostic plumbing**. Putting them in the Kavenegar
module would make every future provider depend on Kavenegar — the exact coupling
the requirement forbids.

Everything else — Zarinpal, card-to-card, Kavenegar's HTTP client — stays in
modules.

### Invoice design and bug fixes

- Modern invoice template → **new file** in `components/documents/template/`,
  selectable via `setting('invoice.template')`. Not a rewrite.
- Responsive customer invoice → edits to `portal/invoices/show.blade.php` only.
- Date picker and wizard defects → `AkauntingDate.vue` + CSS. Frontend-only.
