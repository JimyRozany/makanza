# API Specification (v1)

Base path: `/api/v1`. JSON only. Consumers: the Next.js site and any other client (e.g. a separately built mobile app; only the contract lives here). This document is the contract; keep it in sync with the OpenAPI file. Product: student housing. Audience labels: `/tenant` = Student, `/landlord` = Owner (role keys unchanged, D23). Items tagged **Implemented (3a/3b/3c)** exist per the docs (unverified against code); all other endpoints are planned.

## 1. Conventions

- **Naming:** plural kebab-case nouns; actions that are not CRUD are `POST /resource/{id}/verb`. Audience prefixes: none (public/auth and per-user shared resources), `/landlord` (UI: Owner), `/tenant` (UI: Student), `/admin` (all staff). Role keys and prefixes keep the old names (D23). One endpoint per operation.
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
  Codes: `unauthenticated`, `forbidden`, `account_suspended`, `not_found`, `validation_failed`, `invalid_transition`, `duplicate_active_booking` (replaces the never-built `duplicate_active_request`), `listing_unavailable`, `rentable_unavailable`, `rentable_occupied`, `rental_mode_conflict`, `property_not_approved`, `account_pending`, `account_blocked`, `user_has_active_obligations`, `refund_not_allowed`, `refund_exceeds_payment`, `review_not_allowed`, `duplicate_review`, `coupon_invalid`, `role_escalation`, `last_platform_owner`, `export_not_ready`, `export_expired` (410), `student_profile_required`, `property_archived`, `unit_archived`, `image_limit_exceeded`, `image_processing_unavailable` (503, server missing GD), `appointment_conflict`, `too_many_requests`, `server_error`. 500s never leak internals.
- **Pagination (offset):** `?page=1&per_page=20` (max 50).
```json
"meta": { "current_page": 1, "per_page": 20, "total": 134, "last_page": 7 },
"links": { "next": "…?page=2", "prev": null }
```
  Messages use **cursor** pagination: `?cursor=…&per_page=30` → `meta.next_cursor`.
- **Filtering/sorting:** `filter[field]=value`, `sort=field` or `sort=-field` (whitelist per endpoint; unknown → 422).
- **Rate limits (defaults, configurable):** login/register/password 5–10/min per IP+email; public search 60/min; writes 30/min per user; messages 20/min per user; uploads 20/min.
- **Versioning:** URL major version; additive changes are non-breaking; breaking change → `/api/v2` with a deprecation window.
- **Exports and downloads:** report exports are asynchronous (`POST` → `202` + export id → poll → authorized download); private files are streamed through authenticated endpoints with `Content-Disposition` and `X-Content-Type-Options: nosniff`, never via a public URL.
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


**Additions (compatibility batch):** `GET /me` also returns `status` (`active|pending|suspended|blocked|deactivated`), `role` (key) and `student_profile` (students). `POST /register` is unchanged and still creates an `active` account (`pending` only when setting `registration.requires_approval` is on). Login/token for `blocked` → `403 account_blocked`; `suspended`/`deactivated` → `403 account_suspended`; `pending` users reach only `/me`, profile and verification endpoints (`403 account_pending` elsewhere).
## 3. Public endpoints

### GET /listings
Published, eligible listings only (property approved/active, rentable Available). Auth: none.
Query: `filter[rentable_type]` (`unit|room|bed`), `filter[university_id]` + `filter[max_distance_km]` (distance from the university by coordinates, D52), `filter[featured]`, `filter[location_id]` (includes descendants), `filter[property_type_id]`, `filter[price_min]`, `filter[price_max]`, `filter[currency]`, `filter[rental_period]`, `filter[bedrooms_min]`, `filter[bathrooms_min]`, `filter[amenities]=1,2` (all must match), `filter[available_on]=YYYY-MM-DD`, `filter[q]` (title/description keyword), `sort` ∈ `price, -price, published_at, -published_at` (default `-published_at`; on the default sort featured properties come first, D49), `page`, `per_page`.
```json
{ "data": [ {
  "id": 301, "slug": "sunny-2br-maadi", "title": "Sunny 2BR in Maadi",
  "price": {"amount": "12000.000", "currency": "EGP"}, "rental_period": "monthly",
  "rentable": {"type": "room", "id": 12, "name": "Room B"}, "bedrooms": 2, "bathrooms": "1.0", "area_sqm": "95.00",
  "property_type": {"id": 1, "name": "Apartment"},
  "location": {"id": 44, "name": "Maadi", "path": ["Egypt","Cairo","Maadi"]},
  "cover_image": {"url": "https://…/img.jpg", "alt": "Living room"},
  "available_from": "2026-12-01", "is_favorite": false } ],
  "meta": {…}, "links": {…} }
```
`is_favorite` is present only when authenticated. Errors: `422` for bad filters.

### GET /listings/{slug}
Adds: `description`, full `images[]` (ordered), `amenities[]` (property + unit merged), `unit` details, `property` (public location; approximate coordinates when `hide_exact_address`), `landlord: { display_name, verified }` (no contact info unless opted in), `available_until`, `deposit`. `404` if not published.

### Reference data: GET /locations, /locations/{id}, /amenities, /property-types, /currencies
**Implemented (Phase 3a).** Active records only, no auth, rate limited (`throttle:api`). Paginated with the standard shape; `per_page` default 100, max 200. Names are localized from `Accept-Language` (`en` default, `ar` supported) and fall back to the default name when no translation exists.

- `GET /locations`: `filter[type]` (`country|region|city|district|neighborhood`), `filter[parent_id]` (an id, or `root` for top-level), `filter[q]` (name contains). There is no separate `/children` endpoint: use `filter[parent_id]`. Invalid filter values return `422`.
- `GET /locations/{id}`: adds `path` (ancestors from the root, e.g. Egypt > Cairo > Maadi). Inactive or unknown → `404`.

```json
{ "data": { "id": 7, "parent_id": 3, "type": "district", "name": "Maadi", "slug": "maadi",
  "latitude": 29.9602, "longitude": 31.2569,
  "path": [ {"id":1,"type":"country","name":"Egypt","slug":"egypt"},
            {"id":3,"type":"city","name":"Cairo","slug":"cairo"},
            {"id":7,"type":"district","name":"Maadi","slug":"maadi"} ] } }
```
`/property-types` items: `{id, key, name}`. `/amenities`: `{id, key, name, icon, category}`. `/currencies`: `{code, name, symbol, minor_unit}`. HTTP caching headers are intentionally not set yet (responses can carry session cookies on stateful requests); add them with a cache layer later.


### Additional public endpoints (planned)
| Endpoint | Phase | Notes |
|---|---|---|
| `GET /universities`, `GET /universities/{id}` | 3e | active only; localized; `filter[location_id]`, `filter[q]`; paginated |
| `GET /faculties` | 3e | `filter[university_id]` (required) |
| `GET /nearby-places` | 3e | `filter[location_id]`, `filter[category]`; active only |
| `GET /listings/{slug}/reviews` | 6 | `filter[subject]=property\|owner`; published only; paginated; no author contact data |
| `GET /cms/pages/{key}` | 8 | `about\|contact\|privacy\|terms\|custom slug`; published only; localized; body is Markdown |
| `GET /faqs`, `GET /banners` | 8 | active/scheduled only; `filter[category]`, `filter[placement]` |
| `GET /settings/public` | 3d | whitelisted keys (platform name, support contacts, enabled locales, default currency) |
| `POST /contact-messages` | 8 | `name, email, subject?, message`; throttled; honeypot; `201` |

`GET /listings/{slug}` also returns `rentable {type,id,name}`, `rentables_summary` for per-room/per-bed units (available counts only), `nearby_places[]`, `rating {average,count}` (property and owner) and `owner {display_name, verified}`.

## 4. Student endpoints (`/tenant/*`, role `tenant`)

All scoped to the authenticated student; not-yours = `404`.

| Endpoint | Phase | Purpose / rules |
|---|---|---|
| `GET/PUT /tenant/student-profile` | 3e | `university_id, faculty_id, student_number, year_of_study`; faculty must belong to the university |
| `GET/POST /tenant/verification-requests` | 7 | multipart documents (private disk); `GET` own only |
| `GET /tenant/favorites` | 5 | paginated listing summaries (unavailable ones flagged `available:false`) |
| `POST /tenant/favorites` `{listing_id}` | 5 | idempotent; `422` if listing not published |
| `DELETE /tenant/favorites/{listing_id}` | 5 | `204` |
| `POST /tenant/bookings` | 5 | `listing_id, message?, desired_move_in?, occupants?, stay_length_periods?`. Rules: listing published and rentable Available (`422 listing_unavailable`); no active booking already (`409 duplicate_active_booking`); complete student profile when `booking.require_student_profile` is on (`422 student_profile_required`); transactional with lock. Notifies the owner |
| `GET /tenant/bookings`, `GET /tenant/bookings/{id}` | 5 | own; `filter[status]`, `sort=-created_at`; detail includes `history[]` |
| `POST /tenant/bookings/{id}/cancel` | 5 | `pending` or `accepted` only (else `422 invalid_transition`); `reason?` |
| `GET /tenant/rentals`, `GET /tenant/rentals/{id}` | 5 | own; includes period, price snapshot, rentable, owner summary, `history[]` |
| `POST /tenant/rentals/{id}/cancel` | 5 | `reason_code, note?`; only while `upcoming` (Q24); otherwise `422 invalid_transition` |
| `GET/POST /tenant/rentals/{id}/contracts` | 5 | list / upload (multipart, PDF by default, limits from config/settings) |
| `GET /tenant/contracts/{id}/download` | 5 | authorized streaming; party only |
| `GET /tenant/rent-payments`, `GET …/{id}` | 5 | own; `filter[rental_id]`, `filter[status]`, `filter[due_from/due_to]` |
| `POST /tenant/rent-payments/{id}/report-paid` | 5 | `paid_at, method?, reference?`; `due|overdue → pending_confirmation`; `collected_via_platform` cannot be sent |
| `GET /tenant/commissions` | 5 | commissions where the student is payer |
| `POST /tenant/rent-payments/{id}/refund-requests` | 5 | `amount, reason`; only platform-collected payments (`422 refund_not_allowed`), cumulative cap (`422 refund_exceeds_payment`) |
| `GET /tenant/refunds` | 5 | own |
| `GET /tenant/viewing-appointments`, `GET …/{id}` | 5 | own |
| `POST /tenant/viewing-appointments` | 5 | `listing_id, booking_id?, starts_at (UTC), ends_at, timezone, note?`; listing published; booking (if given) is the student's and active; future time → `proposed` |
| `POST /tenant/viewing-appointments/{id}/confirm`, `/cancel` | 5 | confirm only when proposed by the owner; `reason?` on cancel |
| `GET/POST /tenant/maintenance-requests`, `GET …/{id}` | 6 | create needs an `active` rental (`rental_id, category, title, description, room_id?, bed_id?`); own only |
| `POST /tenant/maintenance-requests/{id}/comments`, `/attachments` | 6 | comment text; multipart images/PDF (private disk) |
| Conversations, notifications, support cases, reviews, device tokens | 6 | see §7 |

Example booking request/response:
```http
POST /api/v1/tenant/bookings
{ "listing_id": 301, "message": "Interested from 1 Dec.", "desired_move_in": "2026-12-01", "occupants": 1 }
```
```json
{ "data": { "id": 88, "status": "pending", "listing": {"id":301,"slug":"sunny-room-maadi","title":"Sunny room in Maadi"},
  "rentable": {"type":"room","id":12},
  "message": "Interested from 1 Dec.", "desired_move_in": "2026-12-01", "expires_at": "2026-11-16T10:00:00Z",
  "created_at": "2026-11-02T10:00:00Z" } }
```
Error: `409 {"code":"duplicate_active_booking"}`.

## 5. Owner endpoints (`/landlord/*`, role `landlord`; all scoped to own resources)

### 5.1 Properties, units, images (implemented 3b/3c) and additions
| Endpoint | Notes |
|---|---|
| `GET /landlord/properties` | **Implemented (3b).** Own properties only. `filter[status]` (`active\|archived`), `filter[location_id]`, `filter[q]` (title), `sort` ∈ `created_at,-created_at,title,-title`; each item has `units_count`; **[change C]** adds `approval_status`, `is_featured`, derived `display_status`; new `filter[approval_status]` |
| `POST /landlord/properties` | `property_type_id, location_id, title, address_line` required; `description?, postal_code?, latitude?+longitude? (together), hide_exact_address? (default true), amenity_ids[]?`. `landlord_id`, `status`, `approval_status`, `is_featured` in the body are ignored; the property starts `pending` **[change C]**. Type/location/amenities must be active → `422` |
| `GET/PUT/PATCH /landlord/properties/{id}` | own only (else `404`). Update keeps an already-assigned reference even if it was deactivated since; choosing a deactivated one is `422`. Archived property → `422 property_archived` |
| `DELETE /landlord/properties/{id}` | **archives** (never hard-deletes), idempotent, `204`. `POST /landlord/properties/{id}/restore` re-activates (`200`) |
| `GET/POST /landlord/properties/{id}/units` | **Implemented (3b).** `GET` filter `filter[status]`. `POST`: `name` (unique per property, archived units included) required; `bedrooms 0-20, bathrooms (steps of 0.5), area_sqm?, floor?, furnishing? (unfurnished\|partially_furnished\|furnished), max_occupants?, description?, amenity_ids[]?`. Archived property → `422 property_archived` |
| `GET/PUT/PATCH/DELETE /landlord/units/{id}`, `POST /landlord/units/{id}/restore` | own only (else `404`). `DELETE` archives (`204`, idempotent). Archived unit → `422 unit_archived`; restoring while its property is archived → `422 property_archived`. **[change C]** `rental_mode` (`whole_unit|per_room|per_bed`) is accepted on create/update; changing it while anything on the unit is non-terminal → `422 rental_mode_conflict`. (Phase 3d: archive also blocked while the unit, a room or a bed has a non-terminal listing or rental) |
| `POST /landlord/properties/{id}/resubmit` | C: `rejected → pending` after edits |
| `GET/POST /landlord/units/{id}/rooms` | C: `GET` filter `filter[status]`; `POST`: `name` (unique per unit), `capacity, area_sqm?, furnishing?, description?`; archived unit → `422 unit_archived` |
| `GET/PUT/PATCH/DELETE /landlord/rooms/{id}`, `POST /landlord/rooms/{id}/restore` | C: own only (404 otherwise); `DELETE` archives; blocked while the room has a non-terminal listing/rental (3d) |
| `GET/POST /landlord/rooms/{id}/beds` | C: `label` unique per room |
| `GET/PUT/PATCH/DELETE /landlord/beds/{id}`, `POST /landlord/beds/{id}/restore` | C: same rules |
| `GET /landlord/units/{id}/occupancy` | 5: derived state of the unit and its rentables (§4.7 of `DATABASE.md`): counts, occupants, capacity |
| `GET /landlord/properties/{id}/images` | **Implemented (3c).** All images in display order (not paginated; at most 30). Each: `id, property_id, unit_id, url, width, height, mime_type, size_bytes, alt_text, sort_order, is_cover, created_at` |
| `POST /landlord/properties/{id}/images` | multipart `images[]` (1–20 files) + optional `unit_id` (must belong to the property). `201` with the created images. All-or-nothing: if any file is invalid or the property limit would be exceeded, nothing is stored. Throttled to 20/min per user |
| `PUT /landlord/properties/{id}/images/order` | `{ "ids": [..] }` must contain **every** image id of the property exactly once → `200` with the new order (`422` otherwise) |
| `PATCH /landlord/properties/{id}/images/{imageId}` | `alt_text?`, `unit_id?` only (path, cover and order cannot be set this way) |
| `POST /landlord/properties/{id}/images/{imageId}/cover` | makes it the single cover image |
| `DELETE /landlord/properties/{id}/images/{imageId}` | `204`; deleting the cover promotes the next image; the file is removed after the database commit |

All image writes on an archived property → `422 property_archived`. An image addressed through a property it does not belong to → `404`.

### 5.2 Listings (3d)
| Endpoint | Notes |
|---|---|
| `POST /landlord/listings` | create draft: `rentable_type (unit\|room\|bed), rentable_id, title, description?, price_amount, currency_code, rental_period, deposit_amount?, available_from?, available_until?` (replaces the earlier `POST /landlord/units/{id}/listings`; nothing was built). `422 rental_mode_conflict` if the type does not match the unit's mode; `409` if the rentable already has a non-terminal listing |
| `GET /landlord/listings`, `GET/PUT /landlord/listings/{id}` | `filter[status]`, `filter[rentable_type]` |
| `POST /landlord/listings/{id}/submit` | `draft|rejected→pending_review`; needs ≥1 image, required fields and an **approved** property (`422 property_not_approved`) |
| `POST /landlord/listings/{id}/pause`, `/resume`, `/archive` | transitions per state machine; resume refused while the rentable is Reserved/Occupied (`422 rentable_unavailable`) |

### 5.3 Bookings, rentals, payments, maintenance
| Endpoint | Phase | Notes |
|---|---|---|
| `GET /landlord/bookings`, `GET …/{id}` | 5 | for own listings; `filter[status]`, `filter[listing_id]`; student contact data only when `accepted` |
| `POST /landlord/bookings/{id}/accept`, `/reject` `{note?}` | 5 | `pending` only; row-locked; notifies the student |
| `POST /landlord/bookings/{id}/cancel` | 5 | `accepted` only |
| `POST /landlord/bookings/{id}/complete` | 5 | `start_date, end_date, occupants_count?`; `accepted` only; creates the rental (D28); `409 rentable_occupied` on a lost race |
| `GET /landlord/rentals`, `GET …/{id}` | 5 | own (`owner_id`) |
| `POST /landlord/rentals/{id}/end`, `/cancel` | 5 | `cancel`: `reason_code, note?` |
| `GET/POST /landlord/rentals/{id}/contracts`, `GET /landlord/contracts/{id}/download` | 5 | as for students |
| `GET /landlord/rent-payments`, `GET …/{id}` | 5 | own (`owner_id`) |
| `POST /landlord/rent-payments/{id}/confirm`, `/reject-report` | 5 | confirm → `paid` (`collected_via_platform` stays false); reject needs `note` |
| `PATCH /landlord/rent-payments/{id}` | 5 | `due_date`, `amount`, `note` while `due` (schedules are generated by the system; no owner-created rows) |
| `GET /landlord/commissions` | 5 | commissions where the owner is payer |
| `GET /landlord/maintenance-requests`, `GET …/{id}` | 6 | own properties; `filter[status]`, `filter[category]` |
| `POST /landlord/maintenance-requests/{id}/start`, `/resolve` `{note}`, `/reject` `{reason}`, `/assign` | 6 | assign to self or a permitted assignee |
| `GET /landlord/viewing-appointments`, `POST …` (propose), `POST …/{id}/confirm`, `/cancel`, `/complete`, `/no-show` | 5 | overlap → `409 appointment_conflict` |
| `GET /landlord/dashboard` | 5 | counts: properties by approval, units/rooms/beds by state, listings by status, bookings by status, upcoming appointments, due/overdue payments |
| `GET/PUT /landlord/profile` | 2 | `display_name, bio, contact_*` |

Example listing creation response:
```json
{ "data": { "id": 301, "status": "draft", "unit_id": 77, "rentable": {"type":"room","id":12}, "slug": "sunny-room-maadi",
  "price": {"amount":"4500.000","currency":"EGP"}, "rental_period":"monthly", "rejection_reason": null } }
```
**Image rules (implemented 3c).** JPEG, PNG and WebP only. The real format is verified by decoding the file (not by extension or client MIME type), then the image is **re-encoded**: this removes EXIF/GPS and any hidden payload (polyglot files, trailing code); EXIF orientation is applied first. Limits (all configurable in `config/media.php`): ≤5 MB per file, ≤20 files per request, ≤30 images per property; original size at least 800×600 (long side ≥800 and short side ≥600, so portrait photos work); at most **24 megapixels** (checked from the header before decoding, as a memory/decompression-bomb guard; this replaces the earlier 8000×8000 limit, because decoding an 8000×8000 image needs about 256 MB of RAM). Stored images are downscaled so the long side is ≤2560 px. Files are stored under `properties/{property_id}/{uuid}.{ext}` on `MEDIA_DISK`; the client file name is kept only as metadata and never used in a path. The first image of a property becomes its cover. Errors for a bad file are keyed `images.{index}` in `errors`; limit errors use `422 image_limit_exceeded`.

## 6. Administrator endpoints (`/admin/*`, permission-gated; staff of any role)

All admin mutations write `audit_logs` + `status_histories`. Lists are paginated with `filter[...]`/`sort` whitelists; unknown filters → `422`. Admin routes check **permissions only**.

### 6.1 Dashboard, users, staff
| Endpoint | Permission | Notes |
|---|---|---|
| `GET /admin/dashboard` | `dashboard.view` | counts: students, owners, properties (by approval/derived status), Available/Reserved/Occupied rentables, bookings by status, recent activity. Revenue block only with `dashboard.financial` (per-currency collected commissions; configuration warning when `commission.*` is unset) |
| `GET /admin/dashboard/growth` | `dashboard.view` | `filter[from]`, `filter[to]`, `interval=day\|week\|month`: users, properties, bookings |
| `GET /admin/users` (`filter[role]=tenant\|landlord`, `filter[status]`, `filter[university_id]`, `filter[q]`), `GET /admin/users/{id}` | `users.view` | detail adds profile, status history, verification; phone/student number only with `users.view_sensitive` |
| `POST /admin/users` | `users.create` | `name, email, role (tenant\|landlord), phone?, locale?`; creates `pending`; emails a set-password link |
| `PATCH /admin/users/{id}` | `users.update` | profile fields; role change only between tenant/landlord and only without non-terminal obligations |
| `POST /admin/users/{id}/suspend` `{reason}`, `/activate` | `users.manage` | suspend revokes tokens; `deactivated` users are activated the same way |
| `POST /admin/users/{id}/block` `{reason}`, `/unblock` | `users.block` | blocked → suspended on unblock |
| `DELETE /admin/users/{id}` | `users.delete` | soft delete + scheduled anonymization (D38); `409 user_has_active_obligations` |
| `GET /admin/users/{id}/activity` | `users.view_activity` | union of `user_activities`, `login_history`, status histories; paginated, filter by date |
| `GET /admin/login-history` | `login_history.view` | `filter[user_id]`, `filter[event]`, `filter[ip]`, dates |
| `GET /admin/verification-requests`, `GET …/{id}`, `POST …/{id}/approve`, `/reject` `{note}`, `/request-info` `{note}` | `users.verify` / `properties.verify` (by subject) | documents downloaded through `GET …/documents/{docId}` (authorized, audited) |
| `GET /admin/staff`, `POST /admin/staff`, `GET/PATCH /admin/staff/{id}`, `POST /admin/staff/{id}/suspend`, `/activate` | `staff.manage` | staff = users with a staff role |
| `PUT /admin/staff/{id}/roles` `{roles[]}` | `staff.manage` | anti-escalation (`422 role_escalation`, `422 last_platform_owner`) |
| `GET/POST /admin/roles`, `GET/PUT/DELETE /admin/roles/{id}`, `GET /admin/permissions` | `roles.manage` | system roles (`platform_owner`, `tenant`, `landlord`) are read-only; permission sets limited to those the caller holds |
| `GET /admin/staff/{id}/activity` | `staff.manage` | `audit_logs` where actor = staff |

### 6.2 Properties, units, listings
| Endpoint | Permission | Notes |
|---|---|---|
| `GET /admin/properties`, `GET /admin/properties/{id}` | `properties.view_all` | **Implemented (3b)**, filters `status`, `landlord_id`, `location_id`, `q`; detail includes units, amenities, landlord. **[change C]** adds `filter[approval_status]`, `filter[is_featured]`, `filter[display_status]`; detail adds approval fields, images, rooms/beds, occupancy |
| `POST /admin/properties`, `PUT/PATCH /admin/properties/{id}` | `properties.manage` | same rules and service as the owner endpoints; `landlord_id` is explicit on create; admin-created properties start `approved` |
| `DELETE /admin/properties/{id}` (archive), `POST …/restore`, `POST …/remove` (administrative soft delete) | `properties.manage` | blocked while listings/rentals are non-terminal |
| `POST /admin/properties/{id}/approve`, `/reject` `{reason}`, `/revoke` `{reason}` | `properties.approve` | `422 invalid_transition` otherwise; revoke/reject pauses non-terminal listings |
| `POST /admin/properties/{id}/feature`, `/unfeature` | `properties.feature` | 8 adds `featured_until`, `campaign_id` |
| `GET/POST /admin/properties/{id}/images`, other image routes | `properties.manage` | reuse the 3c service and limits |
| `GET/POST /admin/properties/{id}/units`, `GET/PUT/PATCH/DELETE /admin/units/{id}`, rooms and beds equivalents (`/admin/units/{id}/rooms`, `/admin/rooms/{id}`, `/admin/rooms/{id}/beds`, `/admin/beds/{id}`) | `units.manage` | same guards as owner routes (`rental_mode_conflict`, archive blocks) |
| `GET /admin/rentables` | `occupancy.view` | rentables with derived state and current listing price (the client's room/bed pricing review); `filter[property_id]`, `filter[state]`, `filter[rentable_type]` |
| `GET /admin/listings` (`filter[status]`), `GET /admin/listings/pending`, `GET /admin/listings/{id}` | `listings.view_all` | 3d |
| `POST /admin/listings/{id}/approve` | `listings.moderate` | `pending_review→published` |
| `POST /admin/listings/{id}/reject` `{reason}` (required) | `listings.moderate` | |
| `POST /admin/listings/{id}/suspend`, `/restore` `{reason}` | `listings.moderate` | force pause / restore |

### 6.3 Bookings, rentals, payments
| Endpoint | Permission | Notes |
|---|---|---|
| `GET /admin/bookings`, `GET …/{id}` | `bookings.view_all` (legacy alias `requests.view_all`) | `filter[status]`, `filter[student_id]`, `filter[property_id]`, dates |
| `POST /admin/bookings/{id}/accept`, `/reject`, `/cancel`, `/complete` | `bookings.manage` | on behalf of the owner; same state machine; audited |
| `GET /admin/rentals`, `GET …/{id}` | `rentals.view_all` | `filter[status]`, `filter[student_id]`, `filter[owner_id]`, `filter[property_id]`, `filter[period_from/to]`; detail has `history[]` |
| `POST /admin/rentals/{id}/end`, `/cancel` | `rentals.manage` | reason required |
| `GET /admin/rentals/{id}/contracts`, `GET /admin/contracts/{id}/download` | `contracts.view` | streamed, audited |
| `POST /admin/contracts/{id}/approve`, `/reject` `{note}` | `contracts.review` | |
| `GET /admin/rent-payments`, `GET …/{id}` | `payments.view` | `filter[status]`, `filter[collected_via_platform]`, `filter[student_id]`, `filter[property_id]`, dates; `GET /admin/rent-payments/summary` returns per-currency totals: paid, outstanding (`due`+`overdue`), overdue |
| `POST /admin/rent-payments/{id}/record` | `payments.record` | `paid_at, method, reference`; confirm on behalf |
| `POST /admin/rent-payments/{id}/mark-platform-collected` | `payments.record_platform` | sets `collected_via_platform = true` |
| `GET /admin/commissions`, `GET …/{id}`, `GET /admin/commissions/summary` | `commissions.view` | `filter[status]`, `filter[payer_type]`; per-currency summary |
| `POST /admin/commissions/{id}/collect` `{note?}`, `/waive` `{reason}`, `PATCH …/{id}` (amount correction while `due`) | `commissions.manage` | |
| `GET /admin/refunds`, `GET …/{id}` | `refunds.view` | |
| `POST /admin/refunds/{id}/approve`, `/reject` `{note}`, `/process` `{reference?}` | `refunds.manage` | `process` only records the manual hand-back (no gateway) |

### 6.4 Maintenance, reviews, support, abuse reports
| Endpoint | Permission | Notes |
|---|---|---|
| `GET /admin/maintenance-requests`, `GET …/{id}` | `maintenance.view_all` | `filter[status]`, `filter[category]`, `filter[property_id]`, `filter[assigned_to]`; per-property history via `filter[property_id]` |
| `POST /admin/maintenance-requests/{id}/start`, `/resolve`, `/reject` | `maintenance.manage` | |
| `POST /admin/maintenance-requests/{id}/assign` `{assignee_id}` | `maintenance.assign` | assignee must be the owner or staff holding `maintenance.manage` |
| `GET /admin/reviews`, `GET …/{id}` | `reviews.view` | `filter[status]`, `filter[reviewable_type]`, `filter[reported]` |
| `POST /admin/reviews/{id}/hide` `{reason}`, `/restore`, `DELETE /admin/reviews/{id}` | `reviews.moderate` | |
| `GET /admin/support-cases`, `GET …/{id}` | `tickets.view` / `complaints.view` / `disputes.view` | results limited to the caller's types; `filter[type]`, `filter[status]`, `filter[assigned_to]` |
| `POST /admin/support-cases/{id}/messages` `{body, is_internal?}` | type `*.manage` | |
| `POST /admin/support-cases/{id}/assign` `{assignee_id}` | `support.assign` | assignee must hold the type's `*.manage` |
| `POST /admin/support-cases/{id}/status` `{status, note?}` | type `*.manage` | per state machine |
| `GET /admin/reports`, `GET …/{id}`, `POST …/{id}/resolve` `{note}`, `POST …/{id}/dismiss` | `reports.view` / `reports.handle` | abuse reports (listing, property, review, user) |

### 6.5 Notifications
| Endpoint | Permission | Notes |
|---|---|---|
| `GET /admin/notification-templates`, `GET …/{id}`, `POST`, `PUT/PATCH …/{id}` | `notification_templates.manage` | `key, channel, locale, subject?, body`; unknown placeholders → `422`; system templates cannot be deleted |
| `POST /admin/notifications/broadcasts` | `notifications.send` | `title, body, template_id?, audience {roles?, user_ids?, university_id?, status?}, channels[], scheduled_at?`; returns `202` with a broadcast id; recipients guard and throttle |
| `GET /admin/notifications/broadcasts`, `GET …/{id}`, `GET …/{id}/deliveries`, `POST …/{id}/cancel` | `notifications.view` / `notifications.send` | history and delivery results |
| `GET/PUT /admin/alert-subscriptions` | `alerts.receive` | which system alerts the caller receives |

### 6.6 Catalog (locations, universities, categories, nearby places)
| Endpoint | Permission |
|---|---|
| `GET/POST /admin/locations`, `GET/PUT/PATCH /admin/locations/{id}` | `locations.manage` (**Implemented 3a**) |
| `GET/POST /admin/property-types`, `GET/PUT/PATCH /admin/property-types/{id}` | `property_types.manage` (**Implemented 3a**; UI "Categories") |
| `GET/POST /admin/amenities`, `GET/PUT/PATCH /admin/amenities/{id}` | `amenities.manage` (**Implemented 3a**) |
| `GET/POST /admin/currencies`, `GET/PUT/PATCH /admin/currencies/{code}` | `settings.manage` (**Implemented 3a**) |
| `GET/POST /admin/universities`, `GET/PUT/PATCH /admin/universities/{id}` | `universities.manage` (3e) |
| `GET/POST /admin/universities/{id}/faculties`, `GET/PUT/PATCH /admin/faculties/{id}` | `universities.manage` (3e) |
| `GET/POST /admin/nearby-places`, `GET/PUT/PATCH /admin/nearby-places/{id}`; `PUT /admin/properties/{id}/nearby-places` | `nearby_places.manage` (3e) |

Reference data is **never deleted** (`DELETE` → `405`): deactivate with `is_active=false`, which hides it from public endpoints while keeping history intact. Admin lists accept `filter[is_active]` and `filter[q]` (locations also `filter[type]`, `filter[parent_id]`); admin responses add `name_translations`, `sort_order` (where applicable), `is_active`, timestamps. Rules: `key` (property types, amenities) and `code` (currencies) are set on create and immutable; `name_translations` accepts only supported locales (`en`, `ar`); location `slug` is auto-generated from `name` when omitted (Arabic names are transliterated), must be unique among siblings, a child's type must be deeper than its parent's (`country < region < city < district < neighborhood`, levels may be skipped), and `latitude`/`longitude` must be given together.

Same rules for universities, faculties and nearby places: deactivate, never delete.

### 6.7 CMS and marketing (Phase 8)
| Endpoint | Permission | Notes |
|---|---|---|
| `GET/POST /admin/cms-pages`, `GET/PUT/PATCH/DELETE /admin/cms-pages/{id}` | `cms_pages.manage` | system pages (`about`, `contact`, `privacy`, `terms`) cannot be deleted; body Markdown; `status` draft/published |
| `GET/POST /admin/faqs`, `GET/PUT/PATCH/DELETE /admin/faqs/{id}`, `PUT /admin/faqs/order` | `faqs.manage` | |
| `GET/POST /admin/banners`, `GET/PUT/PATCH/DELETE /admin/banners/{id}` | `banners.manage` | image upload through `ImageProcessor`; also serves promotional content (`type=promo`) |
| `GET /admin/contact-messages`, `GET …/{id}`, `POST …/{id}/status` | `contact_messages.manage` | |
| `GET/POST /admin/campaigns`, `GET/PUT/PATCH …/{id}`, `POST …/{id}/start`, `/end` | `campaigns.manage` | |
| `GET/POST /admin/coupons`, `GET/PUT/PATCH …/{id}`, `POST …/{id}/disable` | `coupons.manage` | `discount_type, value, currency_code?, max_redemptions?, per_user_limit?, valid_from?, valid_until?`; target = commission (Q21) |
| `GET /admin/referrals`, `GET /admin/referrals/{id}` | `referrals.view` | |
| `GET /admin/marketing/campaigns/{id}/analytics` | `marketing_analytics.view` | redemptions, discount totals per currency, attributed bookings/rentals; impressions/clicks not tracked (Q32) |
| `POST /tenant/coupons/redeem`, `GET /me/referral` | auth | student applies a coupon to a `due` commission; referral code of the caller |

### 6.8 Analytics and exports (Phase 7)
| Endpoint | Permission | Notes |
|---|---|---|
| `GET /admin/analytics/users`, `/properties`, `/occupancy`, `/bookings`, `/financial`, `/maintenance` | `analytics.users`, `analytics.properties`, `analytics.occupancy`, `analytics.bookings`, `analytics.financial`, `analytics.maintenance` | `filter[from]`, `filter[to]` (dates in `general.timezone`), `interval`, report-specific filters; financial figures per currency |
| `POST /admin/exports` | `exports.create` + the report's permission | `{report, format: csv\|xlsx\|pdf, filters}` → `202` `{id, status: queued}` |
| `GET /admin/exports`, `GET /admin/exports/{id}` | `exports.create` | own exports (all with `exports.download_all`) |
| `GET /admin/exports/{id}/download` | owner of the export or `exports.download_all` | streamed from the private disk; `409 export_not_ready`, `410 export_expired`; audited |

### 6.9 Settings, audit, files
| Endpoint | Permission | Notes |
|---|---|---|
| `GET /admin/settings?group=`, `PUT /admin/settings` | `settings.manage` | registry-validated; groups general, booking, rental, payment, notification, files, retention |
| `GET/PUT /admin/settings/commission` | `settings.commission.manage` | |
| `GET/PUT /admin/settings/security` | `settings.security.manage` | runtime subset only (Q27); the rest is shown read-only |
| `GET /admin/audit-logs` | `audit_logs.view` | `filter[actor_id]`, `filter[action]`, `filter[auditable_type]`, dates |
| `GET /admin/files` | `files.view` | catalog over images and documents: `filter[kind]` (`property_image|contract|verification|maintenance|support|export`), size, owner; never returns private URLs |
| `DELETE /admin/files/{kind}/{id}` | `files.delete` | allowed kinds only (images, expired exports, orphan files); contracts and verification documents are never deleted by hand (retention job only) |

## 7. Messaging, notifications, reviews, support, devices (Phase 6; shared authenticated endpoints)
- **Conversations:** `GET /conversations` (participant's own), `POST /conversations` `{listing_id, body}` (student opens; reuses existing (listing, student)), `GET /conversations/{id}/messages` (cursor), `POST /conversations/{id}/messages` `{body ≤2000}`, `POST /conversations/{id}/read`.
- **Notifications:** `GET /notifications` (paginated), `POST /notifications/{id}/read`, `POST /notifications/read-all` (database channel from Phase 5).
- **Device tokens (API contract for the separately built mobile app):** `POST /devices` `{platform, token, device_name?, app_version?, locale?}` (idempotent on token), `GET /devices` (own), `DELETE /devices/{id}`.
- **Reviews:** `POST /reviews` `{rental_id, reviewable_type: property|user, reviewable_id, rating 1–5, comment?}` (only with a rental linking the caller and the subject; `403 review_not_allowed`, `409 duplicate_review`), `GET /reviews` (own), `PATCH/DELETE /reviews/{id}` (own).
- **Support cases:** `GET /support-cases` (own, or as counterparty), `POST /support-cases` `{type: ticket|complaint|dispute, subject, description, category?, rental_id?, booking_id?, property_id?, against_user_id?}` (dispute requires `rental_id`; parties derived from the rental), `GET /support-cases/{id}` (never includes internal notes), `POST /support-cases/{id}/messages` `{body}`, `POST /support-cases/{id}/attachments`, `POST /support-cases/{id}/reopen` (opener, from `resolved`).
- Message and review bodies are stored raw and returned as plain text; clients must escape/render as text.

## 8. Abuse reports (Phase 6)
`POST /reports` `{reportable_type: listing|property|review|user, reportable_id, reason, details?}` (auth, throttled; one open report per reporter+target).

## 9. Authorization summary
Every protected route: `auth:sanctum` → active-user check (status-aware) → role/permission middleware → **policy on the loaded model** → query scoped by ownership (`owner_id`, `student_id`, `landlord_id`). Details: `ROLES_AND_PERMISSIONS.md`.

## 10. Backend/client contract notes
- Backend ignores any client-supplied role, `landlord_id`, `owner_id`, `student_id`, `status` (except via explicit transition endpoints), `approval_status`, `is_featured`, `collected_via_platform` (except the staff endpoint), or ownership fields.
- Clients must treat unknown response fields as ignorable and enum values as open-ended where noted.
- Status enums: see `DATABASE.md §4`. UI labels (Student, Owner, derived property status) are presentation; the API uses the keys.
- Money fields are `{amount, currency}` strings; never add or compare amounts of different currencies client-side.
- The API stays client-agnostic: push delivery is a server-side adapter; clients only register device tokens.
