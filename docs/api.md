# REST API

Base URL `/api`, JSON in and JSON out. Every response documented here was
captured from a running instance of this fork, not read off the source.

```bash
curl -H 'X-API-Key: ak_1_4cioa2eleGbCW5vDsxjAg5aTvzcV0zXP' \
     -H 'Accept: application/json' \
     http://localhost:8000/api/ping
# {"status":"ok","timestamp":"2026-08-29T15:07:09.184124Z"}
```

---

## 1. Authentication

Every route — `ping` included — requires credentials. There are two ways in.

### API keys (recommended)

A key belongs to **one company** and authenticates as **one user**. Send it as
either header; they behave identically:

```
X-API-Key: ak_1_4cioa2eleGbCW5vDsxjAg5aTvzcV0zXP
Authorization: Bearer ak_1_4cioa2eleGbCW5vDsxjAg5aTvzcV0zXP
```

Create keys at **Settings → API Keys** (`/{company}/settings/api-keys`). The
secret is shown **once** on creation and stored only as a SHA-256 hash — it
cannot be recovered, only replaced.

Format: `ak_<company_id>_<32 random chars>`. The leading company id is a
convenience for humans reading logs; the binding is enforced server-side from
the stored row, not parsed from the string.

A key stops working the moment it is disabled or passes its expiry — no cache,
no grace period. Each successful call records `last_used_at` (throttled to at
most one write per minute).

### Basic auth (legacy)

```
Authorization: Basic <base64 of email:password>
```

Still enabled by default, but **it is not company-scoped**: the credentials
reach every company the user belongs to, selected by `?company_id` or
`X-Company`. Turn it off once your integrations use keys:

```
Settings → localisation fallback: api.basic_auth = false
```

or `SETTING_FALLBACK_API_BASIC_AUTH=false` in `.env`. API keys keep working
when it is off.

### Failures

Every authentication failure returns the same body, whether the key is unknown,
malformed, disabled, expired, its user is disabled, or no credentials were sent
at all. That is deliberate — a caller cannot probe for which keys exist.

```json
{ "message": "Invalid credentials.", "status_code": 401 }
```

> An earlier revision of this document claimed a missing `Authorization` header
> returns `{"message":"Unauthenticated.","error":"invalid_client"}` with a
> `WWW-Authenticate` header. That branch exists in the code but is unreachable
> while OAuth is disabled. The observed response is the `401` above, with no
> `WWW-Authenticate` header.

Sessions are never used; every request authenticates on its own.

The authenticating user must hold the `read-api` permission, and controllers
apply their own per-resource permissions on top. A key cannot exceed what its
user is allowed to do — it only narrows which company that applies to.

---

## 2. Choosing a company

Data is company-scoped. Resolution order
(`App\Traits\Companies::getCompanyIdFromApi`):

1. **API key** — authoritative; overrides everything below
2. OAuth token — when Bearer auth is active (inactive in this fork)
3. Query string — `?company_id=1`
4. Header — `X-Company: 1`
5. Fallback — the user's first company

**With an API key you send nothing.** The key already names its company:

```bash
curl -H 'X-API-Key: ak_1_…' http://localhost:8000/api/items
```

If you *do* name a company and it disagrees with the key, the request is
refused rather than quietly served from the key's own company:

```json
{ "message": "API key is not valid for this company.", "status_code": 403 }
```

That applies to both `X-Company` and `?company_id`. A silent override would let
a client believe it had written to a company it never touched.

Verified on a user who belongs to **both** companies, so only the key is doing
the confining:

| Request | Result |
|---|---|
| key for company 1 → `/api/items` | 32 items |
| key for company 2 → `/api/items` | 0 items |
| key for company 1 + `X-Company: 2` | **403** |
| key for company 2 + `?company_id=1` | **403** |
| key for company 2 → `POST /api/categories` | 201, row written to company 2 |

With **Basic auth** the old rules still apply — `?company_id` / `X-Company`
select the company, and asking for one the user cannot access returns **500**,
not 403 or 404. That is stock Akaunting behaviour.

---

## 3. Endpoints

Standard REST verbs (`index`, `store`, `show`, `update`, `destroy`) unless noted.

| Resource | Path | Extra routes |
|---|---|---|
| Ping | `/api/ping` | `GET` only |
| Users | `/api/users` | `GET {id}/enable`, `GET {id}/disable` |
| Companies | `/api/companies` | `GET {id}/owner`, `/enable`, `/disable` |
| Dashboards | `/api/dashboards` | `/enable`, `/disable` |
| Items | `/api/items` | `/enable`, `/disable` |
| Contacts | `/api/contacts` | `/enable`, `/disable` |
| Documents | `/api/documents` | `GET {id}/received` |
| Document transactions | `/api/documents/{document}/transactions` | nested |
| Accounts | `/api/accounts` | `/enable`, `/disable` |
| Reconciliations | `/api/reconciliations` | |
| Transactions | `/api/transactions` | |
| Transfers | `/api/transfers` | |
| Categories | `/api/categories` | `/enable`, `/disable` |
| Currencies | `/api/currencies` | `/enable`, `/disable` |
| Taxes | `/api/taxes` | `/enable`, `/disable` |
| Settings | `/api/settings` | |
| Reports | `/api/reports` | full `Route::resource` — also exposes `create`/`edit` |
| Translations | `/api/translations/{locale}/all`<br>`/api/translations/{locale}/{file}` | `GET` only |

Invoices and bills are **not** separate endpoints — both are `documents`,
discriminated by `type`:

```bash
GET /api/documents?search=type:invoice
GET /api/documents?search=type:bill
```

---

## 4. List responses

Collections are paginated and wrapped in `data` / `links` / `meta`.

```bash
GET /api/items?limit=1
```

```json
{
  "data": [
    {
      "id": 21,
      "company_id": 1,
      "type": "product",
      "name": "Aspernatur qui.",
      "sale_price": 12.56,
      "sale_price_formatted": "13 ریال",
      "purchase_price": 18.14,
      "purchase_price_formatted": "18 ریال",
      "category_id": 5,
      "enabled": true,
      "created_at": "2026-08-27T16:13:24+01:00",
      "created_from": "core::factory",
      "owner":    { "name": "(تعریف نشده)", "email": null },
      "taxes":    { "data": [] },
      "category": { "id": 5, "name": "عمومی", "type": "item", "...": "..." }
    }
  ],
  "links": { "first": "...?page=1", "last": "...?page=26", "prev": null, "next": "...?page=2" },
  "meta":  { "current_page": 1, "from": 1, "last_page": 26, "per_page": 1, "to": 1, "total": 26, "path": "...", "links": [] }
}
```

Notes that matter for a client:

- **`meta.links` is pagination UI markup**, with localised labels (`پیشین`,
  `بعدی`). Ignore it; use `links.next` / `meta.last_page`.
- **Money appears twice** — `sale_price` is a raw number, `sale_price_formatted`
  is localised (`13 ریال`). Compute against the raw field only.
- **Relations are nested and inconsistently wrapped** — `category` is a bare
  object, `taxes` is `{"data": []}`. Handle both.
- **Dates are ISO-8601 Gregorian with an offset**, never Jalali. See §7.

### Query parameters

| Parameter | Meaning | Example |
|---|---|---|
| `limit` | Page size. Default `setting('default.list_limit')` = **25** | `?limit=100` |
| `page` | Page number | `?page=3` |
| `search` | Search-string filter | `?search=type:invoice` |
| `sort` | Sort column; `-` prefix descends | `?sort=-name` |
| `company_id` | Company scope | `?company_id=1` |

`search` uses the search-string syntax, not free text — `field:value`, with
comparisons (`paid_at>=2026-01-01`) and boolean joins.

---

## 5. Writes

`POST` returns **201** with the created resource under `data`, plus a `Location`
header pointing at the show route.

```bash
curl -H 'X-API-Key: ak_2_P7dgaxAWRIDp2TbeMqkE3b4w9v5WXwpF' \
     -H 'Content-Type: application/json' -H 'Accept: application/json' \
     -X POST http://localhost:8000/api/categories \
     -d '{"company_id":2,"name":"دسته شرکت دوم","type":"income","color":"#328aef","enabled":1}'
```

```json
{ "data": { "id": 33, "company_id": 2, "name": "دسته شرکت دوم",
            "type": "income", "enabled": true, "created_from": "core::api" } }
```

`DELETE` returns **204** with an empty body. Records are soft-deleted.

Send `company_id` explicitly in write payloads — several request classes require
it rather than inferring it from scope. With an API key the value must match the
key's company, or the request is refused with **403**; the key is what decides
where the row lands, not the payload.

---

## 6. Errors

| Status | When | Body |
|---|---|---|
| 401 | Any auth failure — unknown, malformed, disabled or expired key; bad password; no credentials | `{"message":"Invalid credentials.","status_code":401}` |
| 403 | API key used against a different company | `{"message":"API key is not valid for this company.","status_code":403}` |
| 403 | `contacts` / `documents` without a `type` in `search` | `{"message":"User does not have any of the necessary access rights.","status_code":403}` |
| 422 | Validation failed | `{"message":"...","errors":{"name":["..."]}}` |
| 429 | Rate limited | throttle response |
| 500 | Record not found; inaccessible company under Basic auth | `{"message":"No query results for model [...] 999999","status_code":500}` |

Two rough edges inherited from upstream, both confirmed here:

- **A missing record is `500`, not `404`.** Controllers call `errorInternal()`
  when a `find()` misses.
- **Validation messages are localised.** On this fork they come back in Persian
  (`فیلد name الزامی است.`). Key off `errors` field names, never message text.

---

## 7. Dates and the Jalali calendar

**The API is always Gregorian, in both directions.** The Jalali calendar is a
presentation concern of the web UI and does not reach JSON.

```json
"created_at": "2026-08-27T16:13:24+01:00"
```

Write endpoints that accept dates (`documents`, `transactions`, `transfers`,
`accounts`, `reconciliations`) run the `date.format` middleware, which *does*
accept a Jalali string and convert it — `1405-06-05` and `2026-08-27` both
store the same day. That is a convenience, not a contract: prefer ISO Gregorian
in API clients.

Money is separate: `*_formatted` fields follow the company locale and will
contain Persian digits and `ریال`. Never parse them.

See [`docs/jalali-calendar.md`](jalali-calendar.md).

---

## 8. Rate limiting

`throttle:api` — **60 requests/minute**, keyed by **user id** (falling back to
IP). Configure with `APP_THROTTLES_API`.

Note the consequence for keys: the limit is per *user*, not per key. Several
keys backed by the same user share one budget. If you need integrations to be
throttled independently, back each with its own user.

---

## 9. Managing keys

**Settings → API Keys** (`/{company}/settings/api-keys`), gated by the
`create/read/update/delete-settings-api-keys` permissions, granted to `admin`.

| Field | Meaning |
|---|---|
| Name | Label for your own reference |
| Acts as | The user the key authenticates as; must belong to this company |
| Expires | Optional; blank means never |
| Enabled | Revoke without deleting — takes effect on the next request |

The list shows only the prefix (`ak_1_4cioa2…`), never the secret. Keys are
scoped to the company you are in when you create them.

The secret and the company are fixed for the life of a key: editing changes the
name, user, expiry and enabled flag only. To rotate a secret, issue a new key
and delete the old one — so a credential already in the wild can never silently
change what it reaches.

Keys can also be minted without the UI:

```bash
docker compose exec app php artisan tinker --execute='
use App\Models\Auth\ApiKey;
$m = ApiKey::mint(1);
ApiKey::withoutGlobalScopes()->create([
    "company_id" => 1, "user_id" => 1, "name" => "CI",
    "prefix" => $m["prefix"], "token" => $m["token"], "enabled" => 1,
]);
echo $m["secret"], PHP_EOL;'
```

---

## 10. Configuration

| Env | Default | Purpose |
|---|---|---|
| `API_PREFIX` | `api` | URL prefix |
| `API_DOMAIN` | *(none)* | Serve the API on its own domain |
| `API_VERSION` | `v3` | Content-negotiation version |
| `API_DEBUG` | `false` | Verbose API errors |
| `APP_THROTTLES_API` | `60` | Requests per minute |
| `SETTING_FALLBACK_API_BASIC_AUTH` | `true` | Allow email + password on the API |

---

## 11. Quick reference

```bash
BASE=http://localhost:8000/api
KEY='ak_1_4cioa2eleGbCW5vDsxjAg5aTvzcV0zXP'
AUTH="-H X-API-Key:$KEY -H Accept:application/json"

curl -s $AUTH "$BASE/ping"
curl -s $AUTH "$BASE/items?limit=25&sort=-name"
curl -s $AUTH "$BASE/documents?search=type:invoice&limit=10"
curl -s $AUTH "$BASE/contacts?search=type:customer"
curl -s $AUTH "$BASE/transactions?search=paid_at>=2026-01-01"
curl -s $AUTH -H 'Content-Type: application/json' \
     -X POST "$BASE/categories" -d '{"company_id":1,"name":"X","type":"item","enabled":1}'
curl -s $AUTH -X DELETE "$BASE/categories/33"
```

No `company_id` anywhere: the key supplies it.

> Quote credentials in real scripts (`-u 'user:pass'`). Interpolating them
> through an unquoted shell variable silently produces a `401`.
