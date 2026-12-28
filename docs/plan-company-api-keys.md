# Plan — Per-Company API Keys

**Status: proposal. Nothing implemented yet.**

Goal: an admin creates API keys for a company; a key authenticates API requests
and is locked to that one company, regardless of what the request asks for.

---

## 1. What exists today

| Piece | State |
|---|---|
| `AuthenticateOnceWithDynamicApi` | Dispatcher: `Basic` → basic middleware, `Bearer` → OAuth, none → 401 |
| Basic auth | **The only working path.** `Auth::onceBasic()`, email + password |
| Bearer / OAuth | **Dead.** Routes to `AuthenticateOnceWithOAuth`, but `config/oauth.php` does not exist, so `oauth.enabled` is always false |
| `App\Traits\HasApiTokens` | **Dead code.** References `Laravel\Passport\*`; Passport is not in `composer.json` and not in `vendor/`. Calling `createToken()` fatals |
| `laravel/sanctum` | In `composer.json` with `config/sanctum.php`, but **no `personal_access_tokens` migration** — unused |
| Company resolution | `Companies::getCompanyIdFromApi()` — query `?company_id` → header `X-Company` → user's first company |
| `permission:read-api` | Real permission, applied to the whole `api` middleware group |

Two consequences worth stating plainly:

- **Today any valid user's Basic credentials can reach every company they belong
  to**, just by changing `X-Company`. Per-company keys are what fixes that.
- **There is no usable token infrastructure to build on.** Passport is absent,
  Sanctum is uninstalled. This will be a purpose-built implementation.

### Choice: purpose-built, not Sanctum

Sanctum has no notion of a tenant on a token. Adding company scoping means a
custom column, a custom guard and overriding its middleware — more moving parts
than writing the ~120 lines this needs, in a codebase whose conventions
(jobs, `Tenants` scope, Laratrust) are already clear. I recommend purpose-built.
Say the word if you'd rather I force-fit Sanctum.

---

## 2. Data model

New table `api_keys` (migration `2026_08_29_000000_core_api_keys.php`):

| Column | Type | Notes |
|---|---|---|
| `id` | increments | |
| `company_id` | integer, indexed | **the scope** |
| `user_id` | integer, indexed | who the key acts as |
| `name` | string | "Zapier", "Mobile app" |
| `prefix` | string(12), indexed | plaintext lookup handle, e.g. `ak_1_a3f9c2` |
| `token` | string(64), unique | **SHA-256 of the secret. Never the secret** |
| `last_used_at` | timestamp, nullable | |
| `expires_at` | timestamp, nullable | null = never |
| `enabled` | boolean, default 1 | revoke without deleting |
| `created_from`, `created_by` | | Akaunting convention |
| timestamps + `softDeletes` | | |

Model `App\Models\Auth\ApiKey` using `Tenants`, `Owners`, `Sources`,
`SoftDeletes`, `Sortable`, `SearchString` — same shape as `Tax`.

### Token format

```
ak_<company_id>_<32 random chars>
     └─ prefix ─┘
```

Shown **once** on creation, then only `prefix` is ever displayed. Lookup is by
`prefix` (indexed), then `hash_equals()` against the stored SHA-256 — so a
stolen database yields no usable keys, and lookup stays O(1) without scanning.

---

## 3. Authentication flow

Extend the existing dispatcher rather than replacing it.

```
Authorization: Bearer ak_…   ┐
X-API-Key: ak_…              ┴─►  AuthenticateWithApiKey   (new)
Authorization: Bearer <other>  ─►  AuthenticateOnceWithOAuth (inert)
Authorization: Basic …         ─►  AuthenticateOnceWithBasicAuth
(none)                         ─►  401
```

`AuthenticateWithApiKey::handle()`:

1. Read the key from `X-API-Key`, or `Authorization: Bearer` when it starts `ak_`
2. Split the prefix; `ApiKey::withoutGlobalScopes()->where('prefix', …)->first()`
3. Reject → **401** if: not found, hash mismatch, `enabled = 0`, `expires_at` past
4. Reject → **401** if the owning user is missing or disabled
5. `Auth::onceUsingId($key->user_id)`
6. Stash `$request->attributes->set('api_key_company_id', $key->company_id)`
   and `auth_method = 'api_key'`
7. Touch `last_used_at` (throttled to ≤1 write/minute, so a busy key does not
   write on every request)

Deliberately not sessions — matches `onceBasic()`.

---

## 4. Company locking

This is the requirement's core, so it fails **loudly**, not silently.

In `Companies::getCompanyIdFromApi()`, add a new Priority 0:

```php
if ($company_id = $request->attributes->get('api_key_company_id')) {
    return $company_id;   // authoritative
}
```

And in `IdentifyCompany`, before resolution: if the request carries an API key
**and** an explicit `?company_id` / `X-Company` that differs from the key's
company → **403** `"API key is not valid for this company."`

Silently ignoring the mismatch would let a client believe it wrote to company 2
while writing to company 1. A 403 is the safer failure.

Everything downstream is unchanged: `$company->makeCurrent()` plus the `Tenants`
global scope already constrain every query.

---

## 5. Admin UI

Follows the `Settings\Taxes` pattern exactly.

- Controller `App\Http\Controllers\Settings\ApiKeys` — index/create/store/edit/update/enable/disable/destroy
- Jobs `CreateApiKey`, `UpdateApiKey`, `DeleteApiKey` in `app/Jobs/Auth/`
- Request `App\Http\Requests\Auth\ApiKey` — `name` required, `user_id` required and must belong to the company, `expires_at` nullable date
- Views under `resources/views/settings/api_keys/`
- Routes in the existing `settings.` group in `routes/admin.php`
- Menu entry under Settings

**Creation response:** the plaintext key is shown once, in a copy-to-clipboard
panel with an explicit "you will not see this again" warning. It is never
persisted and never re-displayable.

The list shows name, user, prefix, last used, expiry, status — never the secret.

### Permissions

Four new Laratrust permissions, assigned to `admin` (and `manager` if you want):

```
create-settings-api-keys
read-settings-api-keys
update-settings-api-keys
delete-settings-api-keys
```

Added in the migration for existing installs and in `database/seeds/Permissions.php`
for fresh ones.

> Separately: `create-modules-api-key` and `update-modules-api-key` are still in
> your DB, orphaned by the marketplace-key removal. I'd leave them unless you
> want them cleaned up — it's unrelated to this work.

---

## 6. Translations

New `resources/lang/en-US/api_keys.php` + `fa-IR/api_keys.php`, matching the
existing convention. All UI strings, validation messages and the one-time-secret
warning in both languages. Persian first-class, as with everything else here.

---

## 7. Tests

`tests/Feature/Auth/ApiKeyTest.php`:

| Case | Expect |
|---|---|
| Valid key authenticates | 200 |
| `X-API-Key` and `Bearer ak_…` both work | 200 |
| Unknown / malformed key | 401 |
| Disabled key | 401 |
| Expired key | 401 |
| Key whose user is disabled | 401 |
| **Key for company 1 reading company 1** | 200 |
| **Key for company 1 with `X-Company: 2`** | **403** |
| **Key for company 1 sees no company 2 records** | data scoped |
| `last_used_at` updates | timestamp set |
| Basic auth still works | regression guard |
| Secret is never returned after creation | absent from index/show |
| Token stored hashed | DB value ≠ plaintext |

Plus `tests/Feature/Settings/ApiKeysTest.php` for CRUD + permissions.

Run targeted: `--filter "ApiKey"`.

---

## 8. Files

**New (14)**
```
database/migrations/2026_08_29_000000_core_api_keys.php
app/Models/Auth/ApiKey.php
app/Http/Middleware/AuthenticateWithApiKey.php
app/Http/Controllers/Settings/ApiKeys.php
app/Http/Requests/Auth/ApiKey.php
app/Jobs/Auth/{CreateApiKey,UpdateApiKey,DeleteApiKey}.php
resources/views/settings/api_keys/{index,create,edit}.blade.php
resources/lang/{en-US,fa-IR}/api_keys.php
tests/Feature/Auth/ApiKeyTest.php
tests/Feature/Settings/ApiKeysTest.php
```

**Modified (6)**
```
app/Http/Middleware/AuthenticateOnceWithDynamicApi.php   dispatch to api-key
app/Http/Middleware/IdentifyCompany.php                  403 on company mismatch
app/Traits/Companies.php                                 Priority 0
app/Http/Kernel.php                                      register middleware
routes/admin.php                                         settings routes
database/seeds/Permissions.php                           new permissions
```

No changes to `routes/api.php`, controllers, resources or existing auth paths.

---

## 9. Risk

| Risk | Mitigation |
|---|---|
| Breaking Basic auth | Dispatcher only adds a branch; regression test covers Basic |
| Key leaks via API responses | Secret never stored plaintext; resource excludes it; test asserts absence |
| Cross-company access | 403 on mismatch + `Tenants` scope + explicit tests |
| `last_used_at` write amplification | Throttled to ≤1/min |
| Migration on a live DB | Additive only — new table + new permission rows |

**Open questions for you**

1. **Should Basic auth stay enabled once keys exist?** Leaving it means
   email+password still reaches every company the user belongs to, which
   partly undercuts the point. Options: leave it, add a setting to disable it,
   or drop it. My recommendation: add a setting, default on, so nothing breaks.
2. **Should keys carry scopes** (read-only vs read-write)? Not in this plan;
   the key inherits its user's permissions. Easy to add later.
3. **Per-key rate limits**, or keep the shared 60/min?

---

## 10. Sequence

1. Migration + model + permissions
2. Auth middleware + dispatcher wiring
3. Company locking (`Companies`, `IdentifyCompany`)
4. Tests for 2–3 — **verify security before any UI**
5. CRUD controller, jobs, request
6. Views + translations + menu
7. UI tests
8. Targeted run + manual check in the browser

Roughly 500 lines. Steps 1–4 are the security-critical part and I'd want your
eyes on them before I build the UI on top.

---

**Awaiting your go-ahead. I'll implement nothing until you accept, and I'd
especially like an answer on the Basic-auth question in §9 before starting.**
