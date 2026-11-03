# Database Design (MySQL 8, InnoDB, utf8mb4)

Status: design only; no migrations exist yet.

## 1. Key modeling decisions

1. **Property vs unit vs listing.** *Property* = the physical building/site (address, location, amenities shared by the building). *Unit* = a rentable space inside a property (flat, room, villa as a single unit). *Listing* = a time-bound public offer to rent one unit (price, period, availability, moderation status). Detached houses are a property with one unit.
2. **Multiple units per property:** yes (`property_units.property_id`).
3. **Ownership (MVP):** one primary landlord per property: `properties.landlord_id → users.id`. Units and listings inherit ownership via the property. Future co-owners/agencies: add `property_memberships(property_id, member_type, member_id, role)`; centralize checks in one policy helper so only it changes.
4. **One active listing per unit:** enforced by DB. `rental_listings.active_unit_id` is a STORED generated column = `unit_id` when status ∈ (`draft`,`pending_review`,`published`,`paused`), else NULL, with a UNIQUE index. Past listings (`rejected`, `archived`) accumulate as history.
5. **Price/availability:** `price_amount DECIMAL(14,3)` + `currency_code` (FK `currencies`) + `rental_period` enum (`daily`,`weekly`,`monthly`,`yearly`). Optional `available_from`/`available_until` dates. No floats. `currencies.minor_unit` tells the app how many decimals to round/display (0, 2, or 3).
6. **Locations:** adjacency-list hierarchy (`locations.parent_id`) with `type` (country → region → city → district → neighborhood). Properties reference the most specific `location_id`. Optional `latitude/longitude DECIMAL(10,7)` on locations and properties. `hide_exact_address` controls public precision.
7. **Images:** `property_images` ordered by `sort_order`; one cover per property enforced via generated column `cover_property_id` + UNIQUE. An image may optionally be tied to a unit.
8. **Favorites** link `users` ↔ `rental_listings` (users save what they see: listings). Unique per pair. Favorites survive listing archive (shown as unavailable).
9. **Rental requests** belong to a listing and a tenant. At most one *active* (`pending`/`accepted`) request per tenant per listing (generated columns + UNIQUE).
10. **Viewing appointments** reference a listing, optionally a rental request, and the tenant. Stored as UTC `starts_at/ends_at` plus the IANA `timezone` used for display.
11. **Conversations:** one per (listing, tenant), with a participants table (supports future agency staff). Access = membership in `conversation_participants`.
12. **History retention:** polymorphic `status_histories` records every status change (who, from, to, note). `audit_logs` is append-only for sensitive actions.
13. **Soft deletes:** `users`, `properties`, `property_units`, `messages`. Listings/requests/appointments are never deleted; they move to terminal statuses (`archived`, `cancelled`, ...) to preserve history. Reference tables use `is_active`.
14. **Concurrency:** see §6.
15. **Money:** never float; DECIMAL only.

## 2. ERD (MVP)

```mermaid
erDiagram
  users ||--o| landlord_profiles : has
  users ||--o{ properties : "owns (landlord_id)"
  users }o--o{ roles : "model_has_roles"
  roles }o--o{ permissions : "role_has_permissions"
  locations ||--o{ locations : parent
  locations ||--o{ properties : located_in
  property_types ||--o{ properties : categorizes
  properties ||--o{ property_units : contains
  properties ||--o{ property_images : has
  property_units ||--o{ property_images : "optional"
  properties }o--o{ amenities : property_amenities
  property_units }o--o{ amenities : unit_amenities
  property_units ||--o{ rental_listings : offered_as
  currencies ||--o{ rental_listings : priced_in
  users ||--o{ rental_listings : created_by
  users ||--o{ favorites : saves
  rental_listings ||--o{ favorites : saved
  rental_listings ||--o{ rental_requests : receives
  users ||--o{ rental_requests : "tenant_id"
  rental_listings ||--o{ viewing_appointments : for
  rental_requests ||--o{ viewing_appointments : "optional"
  users ||--o{ viewing_appointments : "tenant_id"
  rental_listings ||--o{ conversations : about
  conversations ||--o{ conversation_participants : has
  users ||--o{ conversation_participants : joins
  conversations ||--o{ messages : contains
  users ||--o{ messages : sends
  users ||--o{ reports : files
  users ||--o{ audit_logs : acts
  users ||--o{ status_histories : actor
```

Polymorphic (no FK): `status_histories`, `reports.reportable_*`, `audit_logs.auditable_*`, `notifications.notifiable_*`.

## 3. Data dictionary (MVP)

Conventions: `id` = BIGINT UNSIGNED PK auto-increment; `created_at/updated_at` TIMESTAMP NULL unless stated; FKs named `<table>_<col>_foreign`. "Del" = ON DELETE behavior.

### users
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| name | VARCHAR(150) | no | | |
| email | VARCHAR(190) | no | | UNIQUE |
| email_verified_at | TIMESTAMP | yes | | |
| password | VARCHAR(255) | no | | hashed |
| phone | VARCHAR(32) | yes | | E.164; private |
| locale | VARCHAR(5) | no | 'en' | |
| avatar_path | VARCHAR(255) | yes | | |
| status | ENUM('active','suspended','deactivated') | no | 'active' | INDEX |
| last_login_at | TIMESTAMP | yes | | |
| remember_token, deleted_at | | yes | | soft delete |

Invariants: admin accounts are never created via public registration. Suspended/deactivated users cannot authenticate (middleware + login check).

### roles, permissions (Spatie Laravel Permission)
Standard Spatie tables: `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`. Seeded roles: `platform_owner`, `landlord`, `tenant`. Public registration may assign only `landlord` or `tenant`. Spatie is justified because granular admin roles are an explicit requirement.

### landlord_profiles
| Column | Type | Null | Notes |
|---|---|---|---|
| user_id | BIGINT UNSIGNED | no | FK users, UNIQUE, Del RESTRICT |
| display_name | VARCHAR(150) | no | shown publicly |
| bio | TEXT | yes | |
| contact_phone / contact_email | VARCHAR | yes | public contact only if landlord opts in |
| verification_status | ENUM('unverified','pending','verified','rejected') | no | default 'unverified'; reserved, unused until verification module |

Tenant data lives on `users` (no tenant profile table in MVP).

### currencies
`code` CHAR(3) PK · `name` VARCHAR(60) · `symbol` VARCHAR(8) · `minor_unit` TINYINT UNSIGNED (0–3) · `is_active` BOOL default 1.

### locations
| Column | Type | Null | Notes |
|---|---|---|---|
| parent_id | BIGINT UNSIGNED | yes | FK self, Del RESTRICT |
| type | ENUM('country','region','city','district','neighborhood') | no | |
| name | VARCHAR(150) | no | default-locale name |
| name_translations | JSON | yes | e.g. {"ar": "..."} |
| slug | VARCHAR(190) | no | UNIQUE (parent_id, slug) |
| latitude / longitude | DECIMAL(10,7) | yes | |
| is_active | BOOL | no | default 1 |

Indexes: (type,is_active), (parent_id).

### property_types
`key` VARCHAR(50) UNIQUE · `name` · `name_translations` JSON null · `sort_order` SMALLINT default 0 · `is_active`. Admin-managed (apartment, villa, studio, room, ...: initial set is an open question).

### properties
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| landlord_id | BIGINT UNSIGNED | no | | FK users, Del RESTRICT |
| property_type_id | BIGINT UNSIGNED | no | | FK, RESTRICT |
| location_id | BIGINT UNSIGNED | no | | FK locations, RESTRICT |
| title | VARCHAR(190) | no | | |
| description | TEXT | yes | | |
| address_line | VARCHAR(255) | no | | private unless exposed |
| postal_code | VARCHAR(20) | yes | | |
| latitude / longitude | DECIMAL(10,7) | yes | | |
| hide_exact_address | BOOL | no | 1 | public pages show approximate location |
| status | ENUM('active','archived') | no | 'active' | |
| deleted_at | TIMESTAMP | yes | | |

Indexes: (landlord_id,status), (location_id), (latitude,longitude).
Invariant: archiving a property pauses/archives its active listings (service, transactional).

### property_units
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| property_id | BIGINT UNSIGNED | no | | FK, Del RESTRICT |
| name | VARCHAR(100) | no | | e.g. "Apt 3B"; UNIQUE (property_id, name) |
| bedrooms | TINYINT UNSIGNED | no | 0 | |
| bathrooms | DECIMAL(3,1) | no | 1.0 | |
| area_sqm | DECIMAL(8,2) | yes | | |
| floor | SMALLINT | yes | | |
| furnishing | ENUM('unfurnished','partially_furnished','furnished') | yes | | |
| max_occupants | TINYINT UNSIGNED | yes | | |
| description | TEXT | yes | | |
| status | ENUM('active','archived') | no | 'active' | |
| deleted_at | TIMESTAMP | yes | | |

Indexes: (property_id,status), (bedrooms), (bathrooms).

### amenities, property_amenities, unit_amenities
`amenities`: `key` UNIQUE, `name`, `name_translations` JSON null, `icon` VARCHAR(50) null, `category` VARCHAR(50) null, `sort_order`, `is_active`.
Pivots: `property_amenities(property_id, amenity_id)` and `unit_amenities(unit_id, amenity_id)`, composite PK, FKs Del CASCADE. Building-level amenities (lift, parking) on property; in-unit (AC, balcony) on unit. Public API merges both.

### rental_listings
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| unit_id | BIGINT UNSIGNED | no | | FK property_units, RESTRICT |
| created_by | BIGINT UNSIGNED | no | | FK users, RESTRICT |
| title | VARCHAR(190) | no | | |
| slug | VARCHAR(220) | no | | UNIQUE |
| description | TEXT | yes | | |
| price_amount | DECIMAL(14,3) | no | | > 0 |
| currency_code | CHAR(3) | no | | FK currencies |
| rental_period | ENUM('daily','weekly','monthly','yearly') | no | | |
| deposit_amount | DECIMAL(14,3) | yes | | same currency |
| available_from / available_until | DATE | yes | | until ≥ from |
| status | ENUM('draft','pending_review','published','rejected','paused','archived') | no | 'draft' | |
| active_unit_id | BIGINT UNSIGNED | yes | | STORED generated; UNIQUE |
| submitted_at, published_at, archived_at | TIMESTAMP | yes | | |
| reviewed_by | BIGINT UNSIGNED | yes | | FK users |
| reviewed_at | TIMESTAMP | yes | | |
| rejection_reason | TEXT | yes | | shown to landlord |

Generated column: `active_unit_id BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status IN ('draft','pending_review','published','paused'), unit_id, NULL)) STORED, UNIQUE`.
Search indexes: (status, published_at), (status, rental_period, price_amount), (unit_id), (currency_code). Location/bedroom filters join `property_units`→`properties` using indexes above. If profiling later shows joins are the bottleneck, add a denormalized read table or move to a search engine (documented trigger, not MVP).

### property_images
| Column | Type | Null | Notes |
|---|---|---|---|
| property_id | BIGINT UNSIGNED | no | FK, Del CASCADE |
| unit_id | BIGINT UNSIGNED | yes | FK, Del SET NULL |
| uploaded_by | BIGINT UNSIGNED | no | FK users |
| disk | VARCHAR(30) | no | e.g. `public` |
| path | VARCHAR(255) | no | generated, never user-supplied |
| original_name | VARCHAR(190) | yes | |
| mime_type | VARCHAR(50) | no | |
| size_bytes | INT UNSIGNED | no | |
| width / height | SMALLINT UNSIGNED | no | |
| alt_text | VARCHAR(190) | yes | |
| sort_order | SMALLINT UNSIGNED | no | default 0 |
| is_cover | BOOL | no | default 0 |
| cover_property_id | BIGINT UNSIGNED | yes | STORED generated `IF(is_cover, property_id, NULL)`, UNIQUE |

Index: (property_id, sort_order).

### favorites
`user_id` FK CASCADE · `rental_listing_id` FK CASCADE · `created_at`. UNIQUE (user_id, rental_listing_id). Index (rental_listing_id).

### rental_requests
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| rental_listing_id | BIGINT UNSIGNED | no | | FK, RESTRICT |
| tenant_id | BIGINT UNSIGNED | no | | FK users, RESTRICT |
| status | ENUM('pending','accepted','rejected','cancelled','expired') | no | 'pending' | |
| message | TEXT | yes | | max 2000 chars (validated) |
| desired_move_in | DATE | yes | | |
| occupants | TINYINT UNSIGNED | yes | | |
| stay_length_periods | SMALLINT UNSIGNED | yes | | in the listing's rental_period units |
| expires_at | TIMESTAMP | yes | | |
| responded_by / responded_at | FK users / TIMESTAMP | yes | | |
| response_note | VARCHAR(500) | yes | | |
| active_listing_id, active_tenant_id | BIGINT UNSIGNED | yes | | STORED generated: set only when status ∈ (pending, accepted) |

UNIQUE (active_listing_id, active_tenant_id): MySQL allows many NULL pairs, so only one active request per tenant+listing. Indexes: (rental_listing_id,status), (tenant_id,status,created_at), (status,expires_at).

### viewing_appointments
| Column | Type | Null | Notes |
|---|---|---|---|
| rental_listing_id | BIGINT UNSIGNED | no | FK RESTRICT |
| rental_request_id | BIGINT UNSIGNED | yes | FK, SET NULL |
| tenant_id | BIGINT UNSIGNED | no | FK users |
| proposed_by | BIGINT UNSIGNED | no | FK users (tenant or landlord) |
| status | ENUM('proposed','confirmed','completed','cancelled','no_show') | no | default 'proposed' |
| starts_at / ends_at | DATETIME | no | UTC; ends_at > starts_at |
| timezone | VARCHAR(64) | no | IANA, from the property's location/country setting |
| note | VARCHAR(500) | yes | |
| cancelled_by | FK users | yes | |
| cancellation_reason | VARCHAR(500) | yes | |
| confirmed_at, completed_at, cancelled_at | TIMESTAMP | yes | |

Indexes: (rental_listing_id, starts_at), (tenant_id,status), (status,starts_at).

### conversations
`rental_listing_id` FK (RESTRICT) · `tenant_id` FK users · `last_message_at` TIMESTAMP null. UNIQUE (rental_listing_id, tenant_id). Index (last_message_at).

### conversation_participants
`conversation_id` FK CASCADE · `user_id` FK · `last_read_message_id` BIGINT null · `joined_at` · `left_at` null. UNIQUE (conversation_id, user_id); index (user_id).

### messages
`conversation_id` FK CASCADE · `sender_id` FK users · `body` TEXT (max 2000 validated; stored raw, escaped on output) · soft delete. Index (conversation_id, id). Sender must be a participant (service check).

### notifications
Laravel's standard `notifications` table (UUID PK, `type`, `notifiable_type/id`, `data` JSON, `read_at`, timestamps).

### reports
`reporter_id` FK · `reportable_type`, `reportable_id` (listing or user in MVP) · `reason` ENUM('spam','fraud','inaccurate','inappropriate','other') · `details` TEXT null · `status` ENUM('open','reviewing','resolved','dismissed') default 'open' · `handled_by` FK null · `handled_at` · `resolution_note`. Indexes: (status,created_at), (reportable_type,reportable_id).

### status_histories
`subject_type`, `subject_id` · `from_status` VARCHAR(30) null · `to_status` VARCHAR(30) · `actor_id` FK users null (null = system, e.g. expiry job) · `note` VARCHAR(500) null · `created_at`. Index (subject_type, subject_id, created_at). Append-only.

### audit_logs
`actor_id` FK null · `action` VARCHAR(100) (e.g. `listing.approved`) · `auditable_type/id` null · `old_values`, `new_values` JSON null · `ip_address` VARCHAR(45) · `user_agent` VARCHAR(255) · `request_id` CHAR(36) · `created_at`. Indexes: (actor_id,created_at), (action,created_at), (auditable_type,auditable_id). Append-only; never updated or deleted by the app. Never store passwords/tokens in values.

### settings
`key` VARCHAR(100) PK · `value` JSON · `updated_by` FK null. Platform-wide settings (Phase 6).

### Framework tables
`personal_access_tokens`, `sessions`, `password_reset_tokens`, `jobs`, `failed_jobs`, `cache`, `cache_locks`.

## 4. Status state machines

**Listing:** `draft → pending_review` (landlord) · `pending_review → published | rejected` (admin with `listings.moderate`) · `rejected → draft` (landlord edits) · `published ⇄ paused` (landlord; admin may force-pause = suspension recorded in history) · `draft|rejected|paused|published → archived` (landlord/admin; terminal).
Editing a published listing: changes to *price, period, availability dates, description/title* by the landlord are allowed and logged; changes to *unit or images count toward re-review only if* the platform setting `listing.reedit_requires_review` is on (default **off**, open question). Archiving/pausing makes it vanish from public search immediately; pending requests remain but cannot receive new appointments.

**Rental request:** `pending → accepted | rejected` (landlord) · `pending|accepted → cancelled` (tenant; landlord may cancel an accepted one) · `pending → expired` (scheduled job after `expires_at`, default 14 days, configurable). Terminal: rejected, cancelled, expired.

**Appointment:** `proposed → confirmed` (the *other* party than the proposer) · `proposed|confirmed → cancelled` (either party) · `confirmed → completed | no_show` (landlord, after `starts_at`).

## 5. Business invariants (checked in code and, where possible, in DB)
- A listing's unit has no other non-terminal listing (DB unique).
- Only `published` listings, whose unit/property are `active`, whose property is not soft-deleted, and whose landlord is `active`, appear publicly.
- `price_amount > 0`; `available_until ≥ available_from`; `deposit` uses the listing currency.
- Requests can only be created for `published` listings; tenant ≠ listing's landlord.
- Only one active request per tenant/listing (DB unique).
- Appointment `ends_at > starts_at`, in the future when created; two `confirmed` appointments for the same unit cannot overlap (service check under lock).
- Message sender must be a current participant.
- Exactly ≤ 1 cover image per property (DB unique).

## 6. Concurrency
- **Listing status changes / request responses:** inside `DB::transaction`, `lockForUpdate()` the listing (or request) row, re-validate the transition, write status + `status_histories`, then dispatch events after commit.
- **Creating a request:** transaction → lock listing row → verify `published` → insert. The generated-column UNIQUE is the final guard; catch the duplicate-key error and return `409 duplicate_active_request`.
- **Accepting a request:** *accepted = intent only* (not a lease). It does **not** auto-reject others nor unpublish the listing in the MVP; the landlord pauses/archives when done. (Reversible default; see open questions.)
- **Appointment overlap:** lock the listing's unit rows via the listing, query overlapping confirmed appointments, then confirm.
- **Image reorder:** single transaction updating `sort_order` for the submitted ID list (validated to belong to the property).

## 7. Index summary for common queries
Public search: `rental_listings (status, published_at)`, `(status, rental_period, price_amount)`; `property_units (bedrooms)`, `(bathrooms)`; `properties (location_id)`, `(latitude, longitude)`; amenity filter via pivot PKs plus reverse index `(amenity_id, property_id)` / `(amenity_id, unit_id)`.
Dashboards: `rental_requests (tenant_id,status,created_at)`, `(rental_listing_id,status)`; `properties (landlord_id,status)`; `favorites (user_id)`; `messages (conversation_id,id)`.

## 8. Future tables (NOT in MVP; proposals only)
| Table | Purpose | Impact |
|---|---|---|
| `leases`, `lease_parties` | signed agreements from an accepted request | links `rental_request_id`, `unit_id`; document storage on private disk |
| `payments`, `refunds` | online payments | needs provider choice; money in DECIMAL + currency; keep apart from rental flow |
| `subscriptions`, `plans` | landlord plans | gates listing limits; plan check in a policy/middleware |
| `commissions` | per-rental fees | requires lease/payment events |
| `promoted_listings` | featured placement | adds ordering signal to search |
| `property_verifications`, `verification_documents` | trust | private disk, admin review queue; uses `landlord_profiles.verification_status` |
| `agency_accounts`, `agency_members`, `property_memberships` | organizations/co-owners | replaces direct `landlord_id` checks inside one policy helper |
| `saved_searches`, `reviews` | engagement | independent of core |

## 9. Migration order
1. framework tables (users, sessions, password reset, jobs, cache)
2. Spatie permission tables
3. `landlord_profiles`
4. `currencies`
5. `locations`
6. `property_types`, `amenities`
7. `properties`
8. `property_units`
9. `property_amenities`, `unit_amenities`
10. `rental_listings` (with generated column)
11. `property_images`
12. `favorites`
13. `rental_requests`
14. `viewing_appointments`
15. `status_histories`
16. `conversations`, `conversation_participants`, `messages`
17. `notifications`, `personal_access_tokens`
18. `reports`, `audit_logs`, `settings`

No circular dependencies: every FK points to an earlier table; polymorphic references have no FK. Migrations are append-only once shared; fix mistakes with new migrations.

## 10. Seed strategy
- **Always (all envs):** roles & permissions, `currencies` (supported list TBD), base `property_types`, `amenities`, initial `locations` for launch areas (TBD).
- **Local/dev only:** one `platform_owner`, landlord, tenant with documented dev-only passwords; demo properties/units/listings via factories.
- **Production:** the first platform owner is created with an artisan command (`app:create-admin`), never a seeder with a default password.
