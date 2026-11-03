# API Specification (v1)

Base path: `/api/v1`. JSON only. Consumers: the Next.js site and any other client (e.g. a separately built mobile app). This document is the contract; keep it in sync with the OpenAPI file.

## 1. Conventions

- **Naming:** plural kebab-case nouns; actions that are not CRUD are `POST /resource/{id}/verb`. Audience prefixes: none (public/auth), `/landlord`, `/tenant`, `/admin`. One endpoint per operation.
- **IDs:** listings are addressed publicly by `slug` (`GET /listings/{slug}`); everything else by numeric `id`.
- **Methods/status:** `200` OK · `201` created (+`Location`) · `204` no body · `401` unauthenticated · `403` forbidden (role) · `404` not found/not yours · `409` conflict · `422` validation/invalid transition · `429` throttled · `500` generic.
- **Headers:** `Accept: application/json`, `Accept-Language: en|ar`, optional `X-Request-Id`; the response always includes `X-Request-Id`.
- **Dates:** ISO-8601 UTC (`2026-11-02T10:00:00Z`); date-only fields `YYYY-MM-DD`. **Money:** string decimals plus currency, e.g. `{"amount":"1500.000","currency":"EGP"}` (never floats). Currency list is configurable.
- **Success envelope:** `{ "data": {...} }` or for lists `{ "data": [...], "meta": {...}, "links": {...} }`.
- **Errors:**
```json
{
  "message": "The given data was invalid.",
  "code": "validation_failed",
  "errors": { "price_amount": ["The price amount must be greater than 0."] },
  "request_id": "9f1c…"
}
```
  Codes: `unauthenticated`, `forbidden`, `not_found`, `validation_failed`, `invalid_transition`, `duplicate_active_request`, `listing_unavailable`, `appointment_conflict`, `too_many_requests`, `server_error`. 500s never leak internals.
- **Pagination (offset):** `?page=1&per_page=20` (max 50).
```json
"meta": { "current_page": 1, "per_page": 20, "total": 134, "last_page": 7 },
"links": { "next": "…?page=2", "prev": null }
```
  Messages use **cursor** pagination: `?cursor=…&per_page=30` → `meta.next_cursor`.
- **Filtering/sorting:** `filter[field]=value`, `sort=field` or `sort=-field` (whitelist per endpoint; unknown → 422).
- **Rate limits (defaults, configurable):** login/register/password 5–10/min per IP+email; public search 60/min; writes 30/min per user; messages 20/min per user; uploads 20/min.
- **Versioning:** URL major version; additive changes are non-breaking; breaking change → `/api/v2` with a deprecation window.
- **Documentation:** generate OpenAPI 3 from code annotations/Form Requests (tool chosen in Phase 1), published at `/docs` in non-production and exported as `docs/openapi.json` for the mobile developer. CI fails if the export is stale.

## 2. Authentication

Browser (Sanctum SPA cookies): `GET /sanctum/csrf-cookie` then call endpoints with credentials. Other clients: bearer token.

| Method & URL | Auth | Purpose |
|---|---|---|
| `POST /register` | guest (throttled) | body: `name, email, password, password_confirmation, role (tenant\|landlord), phone?, locale?` → `201` user; sends verification email |
| `POST /login` | guest (throttled) | `email, password` → `200` user (cookie session). Suspended → `403 account_suspended` |
| `POST /auth/token` | guest (throttled) | `email, password, device_name` → `{ "data": { "token": "…", "user": {…} } }` |
| `POST /logout` | auth | ends session / revokes current token → `204` |
| `GET /me` | auth | current user + `roles`, `permissions` |
| `PATCH /me` | auth | `name, phone, locale, avatar` |
| `PUT /me/password` | auth | `current_password, password, password_confirmation` |
| `POST /forgot-password`, `POST /reset-password` | guest (throttled) | always `200` on forgot (no user enumeration) |
| `POST /email/verification-notification`, `GET /email/verify/{id}/{hash}` | auth/signed | verification |

Example `GET /me`:
```json
{ "data": { "id": 12, "name": "Sara", "email": "sara@example.com", "role": "tenant",
  "permissions": [], "email_verified": true, "locale": "en" } }
```

## 3. Public endpoints

### GET /listings
Published, eligible listings only. Auth: none.
Query: `filter[location_id]` (includes descendants), `filter[property_type_id]`, `filter[price_min]`, `filter[price_max]`, `filter[currency]`, `filter[rental_period]`, `filter[bedrooms_min]`, `filter[bathrooms_min]`, `filter[amenities]=1,2` (all must match), `filter[available_on]=YYYY-MM-DD`, `filter[q]` (title/description keyword), `sort` ∈ `price, -price, published_at, -published_at` (default `-published_at`), `page`, `per_page`.
```json
{ "data": [ {
  "id": 301, "slug": "sunny-2br-maadi", "title": "Sunny 2BR in Maadi",
  "price": {"amount": "12000.000", "currency": "EGP"}, "rental_period": "monthly",
  "bedrooms": 2, "bathrooms": "1.0", "area_sqm": "95.00",
  "property_type": {"id": 1, "name": "Apartment"},
  "location": {"id": 44, "name": "Maadi", "path": ["Egypt","Cairo","Maadi"]},
  "cover_image": {"url": "https://…/img.jpg", "alt": "Living room"},
  "available_from": "2026-12-01", "is_favorite": false } ],
  "meta": {…}, "links": {…} }
```
`is_favorite` is present only when authenticated. Errors: `422` for bad filters.

### GET /listings/{slug}
Adds: `description`, full `images[]` (ordered), `amenities[]` (property + unit merged), `unit` details, `property` (public location; approximate coordinates when `hide_exact_address`), `landlord: { display_name, verified }` (no contact info unless opted in), `available_until`, `deposit`. `404` if not published.

### GET /locations, /locations/{id}/children, /amenities, /property-types, /currencies
Active reference data, cacheable (`ETag`/short TTL). `GET /locations?filter[type]=city&filter[parent_id]=…`.

## 4. Tenant endpoints (role `tenant`)

| Endpoint | Purpose / rules |
|---|---|
| `GET /tenant/favorites` | paginated listing summaries (unavailable ones flagged `available:false`) |
| `POST /tenant/favorites` `{listing_id}` | idempotent; `422` if listing not published; `201`/`200` |
| `DELETE /tenant/favorites/{listing_id}` | `204` |
| `POST /tenant/rental-requests` | body `listing_id, message?, desired_move_in?, occupants?, stay_length_periods?`. Rules: listing published; no active request already (`409 duplicate_active_request`); `422 listing_unavailable`. Transactional with lock. Notifies landlord. |
| `GET /tenant/rental-requests` | own; `filter[status]`, `sort=-created_at` |
| `GET /tenant/rental-requests/{id}` | own only (else 404); includes `history[]` |
| `POST /tenant/rental-requests/{id}/cancel` | `pending` or `accepted` only (else `422 invalid_transition`) |
| `GET /tenant/viewing-appointments`, `GET …/{id}` | own |
| `POST /tenant/viewing-appointments` | `listing_id, rental_request_id?, starts_at (UTC), ends_at, timezone, note?`; listing published; request (if given) is the tenant's and active; future time → status `proposed` |
| `POST /tenant/viewing-appointments/{id}/confirm` | only when proposed by landlord |
| `POST /tenant/viewing-appointments/{id}/cancel` | `reason?` |
| Conversations | see §7 |

Example request/response:
```http
POST /api/v1/tenant/rental-requests
{ "listing_id": 301, "message": "Interested from 1 Dec.", "desired_move_in": "2026-12-01", "occupants": 2 }
```
```json
{ "data": { "id": 88, "status": "pending", "listing": {"id":301,"slug":"sunny-2br-maadi","title":"Sunny 2BR in Maadi"},
  "message": "Interested from 1 Dec.", "desired_move_in": "2026-12-01", "expires_at": "2026-11-16T10:00:00Z",
  "created_at": "2026-11-02T10:00:00Z" } }
```
Error: `409 {"code":"duplicate_active_request"}`.

## 5. Landlord endpoints (role `landlord`; all scoped to own resources)

| Endpoint | Notes |
|---|---|
| `GET/POST /landlord/properties`, `GET/PUT/DELETE /landlord/properties/{id}` | `POST` body: `property_type_id, location_id, title, description?, address_line, postal_code?, latitude?, longitude?, hide_exact_address?, amenity_ids[]`. `DELETE` = archive (soft). |
| `GET/POST /landlord/properties/{id}/units`, `GET/PUT/DELETE /landlord/units/{id}` | `name, bedrooms, bathrooms, area_sqm?, floor?, furnishing?, max_occupants?, amenity_ids[]` |
| `GET/POST /landlord/properties/{id}/images` | multipart `images[]`; `PUT …/images/order` `{ids:[…]}`; `POST …/images/{imageId}/cover`; `DELETE …/images/{imageId}` |
| `POST /landlord/units/{id}/listings` | create draft: `title, description?, price_amount, currency_code, rental_period, deposit_amount?, available_from?, available_until?`. `409` if the unit already has an active listing |
| `GET /landlord/listings`, `GET/PUT /landlord/listings/{id}` | `filter[status]` |
| `POST /landlord/listings/{id}/submit` | `draft|rejected→pending_review`; needs ≥1 image & required fields (`422` lists missing) |
| `POST /landlord/listings/{id}/pause`, `/resume`, `/archive` | transitions per state machine |
| `GET /landlord/rental-requests`, `GET …/{id}` | for own listings; `filter[status]`, `filter[listing_id]` |
| `POST /landlord/rental-requests/{id}/accept`, `/reject` `{note?}` | `pending` only; row-locked; notifies tenant |
| `POST /landlord/rental-requests/{id}/cancel` | `accepted` only |
| `GET /landlord/viewing-appointments`, `POST …` (propose), `POST …/{id}/confirm`, `/cancel`, `/complete`, `/no-show` | overlap → `409 appointment_conflict` |
| `GET /landlord/dashboard` | counts: properties, units, listings by status, requests by status, upcoming appointments |
| `GET/PUT /landlord/profile` | `display_name, bio, contact_*` |

Example listing creation response:
```json
{ "data": { "id": 301, "status": "draft", "unit_id": 77, "slug": "sunny-2br-maadi",
  "price": {"amount":"12000.000","currency":"EGP"}, "rental_period":"monthly",
  "rejection_reason": null } }
```
Image rules: JPEG/PNG/WebP only (server verifies real MIME by content, not extension); ≤5 MB each, ≤20 per upload request, ≤30 per property (configurable); min 800×600, max 8000×8000; stored under `properties/{property_id}/{uuid}.{ext}` on `MEDIA_DISK`, original filename never used as path; re-encode to strip EXIF/GPS (Phase 3 decision). First image becomes cover. Deleting a cover promotes the next by `sort_order`. Files are deleted from storage after DB commit.

## 6. Administrator endpoints (permission-gated)

| Endpoint | Permission |
|---|---|
| `GET /admin/dashboard` | `dashboard.view` |
| `GET /admin/users`, `GET /admin/users/{id}`; `POST /admin/users/{id}/suspend` `{reason}`, `/activate` | `users.view` / `users.manage` (suspend revokes tokens) |
| `GET /admin/listings` (`filter[status]`), `GET /admin/listings/pending`, `GET /admin/listings/{id}` | `listings.view_all` |
| `POST /admin/listings/{id}/approve` | `listings.moderate`; `pending_review→published` |
| `POST /admin/listings/{id}/reject` `{reason}` (required) | `listings.moderate` |
| `POST /admin/listings/{id}/suspend`, `/restore` `{reason}` | `listings.moderate` (force pause / restore) |
| `GET /admin/reports`, `GET …/{id}`, `POST …/{id}/resolve` `{note}`, `POST …/{id}/dismiss` | `reports.view` / `reports.handle` |
| `GET /admin/rental-requests` | `requests.view_all` (read-only) |
| `apiResource /admin/locations`, `/admin/property-types`, `/admin/amenities` | `*.manage` |
| `GET/PUT /admin/settings` | `settings.manage` |
| `GET /admin/audit-logs` | `audit_logs.view` |

All admin mutations write `audit_logs` + `status_histories`. Example:
```http
POST /api/v1/admin/listings/301/reject
{ "reason": "Photos do not match the described unit." }
```
→ `200 {"data":{"id":301,"status":"rejected","rejection_reason":"…"}}`; `422 invalid_transition` if not `pending_review`.

## 7. Messaging and notifications (Phase 6)
- `GET /conversations` (participant's own), `POST /conversations` `{listing_id, body}` (tenant opens; reuses existing (listing,tenant)), `GET /conversations/{id}/messages` (cursor), `POST /conversations/{id}/messages` `{body ≤2000}`, `POST /conversations/{id}/read`.
- `GET /notifications` (paginated), `POST /notifications/{id}/read`, `POST /notifications/read-all`.
- Message bodies are stored raw and returned as plain text; clients must escape/render as text.

## 8. Reports (Phase 6)
`POST /reports` `{reportable_type: listing|user, reportable_id, reason, details?}` (auth, throttled; one open report per reporter+target).

## 9. Authorization summary
Every protected route: `auth:sanctum` → active-user check → role/permission middleware → **policy on the loaded model** → query scoped by ownership. Details: `ROLES_AND_PERMISSIONS.md`.

## 10. Backend/client contract notes
- Backend ignores any client-supplied role, `landlord_id`, `status` (except via explicit transition endpoints), or ownership fields.
- Clients must treat unknown response fields as ignorable and enum values as open-ended where noted.
- Listing/request/appointment status enums: see `DATABASE.md §4`.
