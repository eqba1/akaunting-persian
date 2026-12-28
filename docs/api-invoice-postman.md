# Creating an Invoice via the API (Postman)

Verified end-to-end against this fork: the request below returned **201** and
created invoice id 53, which was then deleted again.

---

## The one thing that will trip you up

There is **no `/api/invoices` endpoint.** Invoices are documents, and the
document type must appear **in the query string**, not just the JSON body:

```
POST /api/documents?search=type:invoice
```

Omit `?search=type:invoice` and you get:

```json
{ "message": "User does not have any of the necessary access rights.", "status_code": 403 }
```

…even as an admin with every permission. This is not a permissions problem.
`Permissions::assignPermissionsToController()` resolves which permission to
check by reading the **`search` parameter** for `contacts` and `documents`. With
no `search`, it resolves an empty permission name and denies the request. The
`"type": "invoice"` in your body is used to build the record — never to pick the
permission.

Same applies to `PATCH` and `DELETE` on a document.

---

## Postman setup

### 1. Authorization (collection level)

Use an API key. Set Auth type to **No Auth** and add a collection-level header:

| Key | Value |
|---|---|
| `X-API-Key` | `ak_1_4cioa2eleGbCW5vDsxjAg5aTvzcV0zXP` |

`Authorization: Bearer ak_1_…` is equivalent if you prefer Postman's Bearer
auth type. Create keys at **Settings → API Keys**; the secret is shown once.

The key already names its company, so **do not send `company_id` or
`X-Company`** — naming a different company returns `403`.

Basic Auth (`admin@example.com` / `123456`) still works while
`api.basic_auth` is on, but is not company-scoped. See
[`docs/api.md`](api.md) §1.

### 2. Headers

| Key | Value |
|---|---|
| `Content-Type` | `application/json` |
| `Accept` | `application/json` |

`Accept: application/json` matters — without it validation failures come back as
an HTML error page instead of JSON.

### 3. Request

**Method** `POST`
**URL** `http://localhost:8000/api/documents?search=type:invoice`
**Body** → *raw* → *JSON*

```json
{
  "type": "invoice",
  "company_id": 1,
  "document_number": "INV-API-001",
  "status": "draft",
  "issued_at": "2026-08-29 00:00:00",
  "due_at": "2026-09-28 00:00:00",
  "currency_code": "IRR",
  "currency_rate": 1,
  "contact_id": 12,
  "contact_name": "Allison Quitzon",
  "category_id": 26,
  "amount": 3000,
  "items": [
    { "name": "خدمات مشاوره",   "quantity": 2, "price": 1000, "total": 2000 },
    { "name": "پشتیبانی ماهانه", "quantity": 1, "price": 1000, "total": 1000 }
  ]
}
```

### 4. Response — `201 Created`

```json
{
  "data": {
    "id": 53,
    "type": "invoice",
    "document_number": "INV-API-001",
    "status": "draft",
    "issued_at": "2026-08-29T07:48:04+01:00",
    "due_at": "2026-09-28T07:48:04+01:00",
    "amount": 3000,
    "amount_formatted": "3,000 ریال",
    "contact_id": 12,
    "contact_name": "Allison Quitzon",
    "currency_code": "IRR",
    "created_from": "core::api"
  }
}
```

---

## Required fields

From `App\Http\Requests\Document\Document::rules()`. Every one of these is
`required` — omitting any gives `422`.

| Field | Rule | Note |
|---|---|---|
| `type` | string | `invoice` |
| `document_number` | unique per type + company | `422` on duplicate |
| `status` | string | `draft`, `sent`, `paid`, `partial`, `cancelled`, `viewed` |
| `issued_at` | `Y-m-d H:i:s`, ≤ `due_at` | see Dates below |
| `due_at` | `Y-m-d H:i:s`, ≥ `issued_at` | |
| `amount` | numeric | you compute it; the API does not |
| `currency_code` | must exist & be enabled | `IRR` |
| `currency_rate` | `> 0` | `1` for the default currency |
| `contact_id` | integer | an existing customer |
| `contact_name` | string | required **in addition to** the id |
| `category_id` | integer | must be an **income** category |
| `items.*.name` | string | |
| `items.*.price` | amount | |
| `items.*.quantity` | required, max 10 chars (12 if decimal) | |

`company_id` is not in the rules but should be sent — it is used for the
`document_number` uniqueness scope, and an empty value weakens that check.

### Finding valid IDs first

```
GET /api/contacts?search=type:customer&limit=5     → contact_id, contact_name
GET /api/categories?search=type:income&limit=5     → category_id
GET /api/currencies?limit=5                        → currency_code, currency_rate
```

`category_id` must be `type: income`. An expense category is accepted by
validation but puts the invoice in the wrong side of your reports.

---

## Dates

Two behaviours specific to this endpoint (`date.format` middleware):

**1. Midnight is replaced with the current time.** Send `00:00:00` and you get
back the time of the request:

```
sent:     "issued_at": "2026-08-29 00:00:00"
stored:   "issued_at": "2026-08-29T07:48:04+01:00"
```

The date is preserved; only the time changes. Send an explicit time if you care.

**2. Jalali dates are accepted and converted.** Verified:

```
sent:     "issued_at": "1405-06-08 09:30:00"     (8 Shahrivar 1405)
stored:   "issued_at": "2026-08-30T09:30:00+01:00"
```

Both calendars work because the middleware routes by year range. **Responses are
always Gregorian ISO-8601.** Prefer Gregorian in API clients and treat Jalali
input as a convenience, not a contract.

---

## Errors

| Status | Cause | Fix |
|---|---|---|
| `401` | Bad credentials | Check Basic Auth; quote them in shell (`-u 'user:pass'`) |
| `403` | `"User does not have any of the necessary access rights."` | **Add `?search=type:invoice`** |
| `422` | Validation | Read `errors` by field name — messages are Persian |
| `500` | Bad `contact_id` / `category_id` / company | Verify the ids exist for that company |

A `422` looks like this — key off field names, never message text:

```json
{
  "message": "فیلد name الزامی است. (and 3 more errors)",
  "errors": { "document_number": ["..."], "contact_id": ["..."] }
}
```

---

## curl equivalent

```bash
curl -H 'X-API-Key: ak_1_4cioa2eleGbCW5vDsxjAg5aTvzcV0zXP' \
     -H 'Content-Type: application/json' -H 'Accept: application/json' \
     -X POST 'http://localhost:8000/api/documents?search=type:invoice' \
     -d '{
       "type": "invoice", "company_id": 1,
       "document_number": "INV-API-001", "status": "draft",
       "issued_at": "2026-08-29 00:00:00", "due_at": "2026-09-28 00:00:00",
       "currency_code": "IRR", "currency_rate": 1,
       "contact_id": 12, "contact_name": "Allison Quitzon",
       "category_id": 26, "amount": 3000,
       "items": [{ "name": "خدمات مشاوره", "quantity": 2, "price": 1000, "total": 2000 }]
     }'
```

## Related

```
GET    /api/documents?search=type:invoice        list invoices
GET    /api/documents/{id}                       show
PATCH  /api/documents/{id}?search=type:invoice   update
DELETE /api/documents/{id}?search=type:invoice   delete (204, soft)
POST   /api/documents/{document}/transactions    record a payment
GET    /api/documents/{id}/received              mark received
```

Bills are the same endpoint with `type: bill` and an **expense** category.
See [`docs/api.md`](api.md).
