# Jalali (Persian) Calendar

How the Jalali calendar is wired into this fork, and what to do when you add a
feature that touches dates.

---

## 1. The one rule

**The database is always Gregorian. Jalali exists only at the edges.**

```
                 ┌──────────────── Jalali ────────────────┐
                 │                                        │
   user types ──►│  input boundary                        │
                 │  (DateFormat middleware, Import)       │
                 └────────────────┬───────────────────────┘
                                  │  converted to Gregorian
                                  ▼
                    ┌─────────────────────────────┐
                    │  application + database     │  ← always Gregorian
                    │  models, queries, API, CSV  │
                    └─────────────┬───────────────┘
                                  │  converted to Jalali
                 ┌────────────────┴───────────────────────┐
                 │  display boundary                      │
   user sees  ◄──│  (x-date, company_date(), JS pickers)  │
                 └────────────────────────────────────────┘
```

Nothing between those two boundaries knows the calendar exists. That is why
enabling Jalali cannot corrupt stored data, and why switching back to Gregorian
is a settings change rather than a migration.

**Never** store, compare, sort, or query a Jalali string. If you find yourself
writing `where('issued_at', '1405-06-05')`, you are on the wrong side of a
boundary.

---

## 2. Switching it on

Two settings under `localisation`, with fallbacks in `config/setting.php`:

| Setting | Values | Default | Effect |
|---|---|---|---|
| `localisation.calendar` | `jalali` \| `gregorian` | `jalali` | Selects the calendar |
| `localisation.persian_digits` | bool | `true` | `۱۴۰۵` vs `1405` (display only) |

Everything branches off `Jalali::isActive()`. Setting `calendar` to `gregorian`
returns the app to stock Akaunting behaviour — the Gregorian paths are still
present and still tested.

`Jalali::isActive()` is memoised per request; call `Jalali::forget()` after
changing the setting (tests do this).

---

## 3. The conversion layer

`app/Utilities/Jalali.php` is the **only** place that knows how to convert.
It wraps `morilog/jalali` so the library stays replaceable.

```php
// Gregorian ──► Jalali (display)
Jalali::format($date, 'd M Y', $persian_digits);   // "۰۵ شهریور ۱۴۰۵"
Jalali::yearOf($date);                             // 1405
Jalali::monthOf($date);                            // 6

// Jalali ──► Gregorian (input)
Jalali::toGregorian('1405-06-05');                 // "2026-08-27"
Jalali::toDate('۱۴۰۵/۰۶/۰۵');                      // Date instance

// Building & arithmetic (Jalali-aware, not Carbon month maths)
Jalali::create(1405, 1, 1);                        // Date  2026-03-21
Jalali::addMonths($date, 3);                       // clamps to month length
Jalali::addYears($date, -1);
Jalali::startOfYearFor($date);                     // 1 Farvardin of that year
Jalali::monthLength(1403, 12);                     // 30 (leap)
Jalali::isLeapYear(1403);                          // true

// Digits
Jalali::toPersianDigits('1405');                   // "۱۴۰۵"
Jalali::toLatinDigits('۱۴۰۵');                     // "1405"  (also Arabic-Indic)
```

### Two behaviours worth knowing

**Gregorian input passes through untouched.** `toGregorian()` decides by year
range: `1000–1699` is Jalali, anything else is Gregorian and is returned as-is.
The two ranges cannot overlap in practice, so imports, API payloads and seeded
data keep working with no flag and no guessing.

**`M` renders a full month name.** Persian months are not abbreviated. Truncating
*شهریور* to three characters gives *شهر* — a different word ("city"). So under
Jalali, `M` is treated as `F`. This is why `d M Y` is a good default format for
both calendars.

> The underlying library does **not** honour `\` escapes in format strings. Our
> `M → F` expansion skips escaped characters, but the library still renders them
> as date parts. Avoid escapes in date formats.

---

## 4. Where each boundary lives

### Input (Jalali → Gregorian)

| File | Covers |
|---|---|
| `app/Http/Middleware/DateFormat.php` | POST/PATCH/PUT form fields (`issued_at`, `due_at`, `paid_at`, …) |
| `app/Abstracts/Import.php` | Spreadsheet imports — accepts Jalali **and** Gregorian |

To add a field, append it to the `$columns->fields` list in `DateFormat`, or
listen for the `DatesFormating` event from a module.

### Display (Gregorian → Jalali)

| File | Covers |
|---|---|
| `app/View/Components/Date.php` | `<x-date>` — used in ~28 views |
| `app/Utilities/helpers.php` | `company_date()`, `jalali_date()` |
| `app/Traits/DateTime.php` | Period labels, fiscal year, date-picker shortcuts |

**Use `<x-date>` or `company_date()` in views.** Calling `->format()` directly on
a model attribute bypasses the boundary and will print Gregorian.

### Financial periods

`app/Traits/DateTime.php` is calendar-aware throughout. Jalali months are
31,31,31,31,31,31,30,30,30,30,30,29/30 days, so Carbon's month arithmetic does
not line up — `addPeriod()` and the `getFinancial*()` family delegate to
`Jalali::addMonths()`.

With `financial_start = 01-01`, the fiscal year runs **Nowruz to Nowruz**:

```
1405/01/01  →  1405/12/29
2026-03-21  →  2027-03-20
```

---

## 5. The JavaScript side

The active calendar is published to the browser on `window.Laravel`, set in all
nine `resources/views/components/layouts/*/head.blade.php` files:

```js
window.Laravel = { csrfToken, calendar: 'jalali', persianDigits: true }
```

Components read it and branch. `vue-persian-datetime-picker` is registered
globally in `resources/assets/js/plugins/globalComponents.js`, so Blade-inlined
templates can use `<persian-date-picker>` directly.

| Component | Was | Now |
|---|---|---|
| `AkauntingDate.vue` | flatpickr | Jalali picker (flatpickr kept for Gregorian) |
| `AkauntingSearch.vue` | flatpickr | Jalali range picker for list filters |
| `AkauntingRecurring.vue` | element-ui | Jalali picker ×2 |
| `dashboards/show.blade.php` | element-ui range | Jalali range + shortcut links |

### The critical prop pair

```html
<persian-date-picker
    format="YYYY-MM-DD"          <!-- the VALUE — Gregorian, goes to the server -->
    display-format="jYYYY/jMM/jDD"  <!-- what the user SEES — Jalali -->
    :convert-numbers="persianDigits" />
```

Get these backwards and you write Jalali strings into the database.

> **The picker's `@change` hands back `Date` objects, not strings.** Always
> normalise before use — `momentJalaali(d).format('YYYY-MM-DD')`. Passing the raw
> value through produces `"Sun Aug 23 2026 00:00:00 GMT+0330"`, which the backend
> cannot parse. This was a real bug; see `AkauntingSearch.onJalaliDateSelected()`.

Day-month-only fields (fiscal year start) are detected by the absence of a year
token in `dateConfig.dateFormat` and use `jDD-jMM` for both value and display,
because that setting *is* a Jalali day-month.

---

## 6. Reports

Period columns are labelled with `getPeriodicDate()`, which is calendar-aware —
quarterly columns come out as `فروردین ۱۴۰۵ - خرداد ۱۴۰۵`.

**Do not parse a period label back into dates.** Labels are localised. The
drill-down in `app/Reports/ProfitLoss.php` matches a label against the actual
`getFinancial*()` periods and uses their real boundaries. Re-parsing the text as
Gregorian silently produced the wrong range (a Gregorian month under a Jalali
quarter column) — that was a real bug.

---

## 7. Adding a date-bearing feature

1. Store Gregorian. Change nothing about your migration or model.
2. Register new POST fields in `DateFormat`'s field list.
3. Render with `<x-date>` or `company_date()` — never `->format()`.
4. In Vue, use `<akaunting-date>`; it already branches on the calendar.
5. For period maths, use `Jalali::addMonths()` / the `DateTime` trait — never
   Carbon's `addMonth()` on a Jalali-derived date.
6. Add a test both ways: assert Jalali behaviour **and** that Gregorian is
   unchanged.

---

## 8. Tests

```bash
docker compose exec app ./vendor/bin/phpunit --filter "Jalali|PersianInterface"
```

| File | Covers |
|---|---|
| `tests/Unit/Utilities/JalaliTest.php` | Conversion, formatting, digits, full round-trip over a leap and non-leap year |
| `tests/Unit/Utilities/JalaliPeriodTest.php` | Month/year arithmetic, clamping, zero/negative offsets |
| `tests/Feature/Localisation/JalaliDateInputTest.php` | Input boundary |
| `tests/Feature/Localisation/JalaliImportTest.php` | Spreadsheet imports |
| `tests/Feature/Localisation/JalaliFinancialPeriodTest.php` | Fiscal year, periods, labels |
| `tests/Feature/Reports/ProfitLossDrillDownTest.php` | Drill-down ranges |
| `tests/Feature/Localisation/PersianInterfaceTest.php` | RTL, translations, currency, font |

Every suite includes a Gregorian regression guard. Keep them.

> `ProfitLoss` loads itself in its constructor. Calling `setDates()` again
> **appends** columns rather than replacing them — a test that does both sees
> eight quarters instead of four.

---

## 9. Known gaps

| Gap | Status |
|---|---|
| Exports (`.xlsx`/CSV) emit Gregorian | Deliberate — preserves the export→import round-trip. Imports accept both. Flip only if you also flip exports. |
| Marketplace app names in English | "Schedule Reports", "Double-Entry", "Connect Your Bank" are remote product names, not UI strings |
| Production asset build | Host Node's 2 GB default heap OOMs terser on the large bundles. Build with `NODE_OPTIONS=--max-old-space-size=8192` |

## 10. Building assets

The Mix CLI wrapper hangs on this toolchain. Drive webpack directly:

```bash
NODE_ENV=production NODE_OPTIONS=--max-old-space-size=8192 \
  node node_modules/webpack/bin/webpack.js --mode=production \
  --config=node_modules/laravel-mix/setup/webpack.config.js
```

Drop `NODE_ENV`/`--mode` to `development` for a fast (~45 s) unminified build.
