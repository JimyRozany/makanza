# Database Design (MySQL 8, InnoDB, utf8mb4)

Status: **Phase 3 (Batch C and 3a–3e) is implemented and feature-tested on SQLite. The project owner reports configured-environment migrate, test, rollback, and re-migrate commands succeeded.** Product identity at the time: **student housing** (general real estate since Stage R, D89–D110). Migrations are append-only: no existing migration is edited; every schema change below is a new migration (register in §9).

## 1. Key modeling decisions

1. **Property → unit → room → bed → listing.** *Property* = the building/site (address, location, shared amenities). *Unit* = an apartment/flat/villa inside a property. *Room* = a room inside a unit. *Bed* = a bed inside a room. A *rentable* is whichever level a listing offers: the whole unit, a room, or a bed. *Listing* = a time-bound public offer to rent one rentable (price, period, availability, moderation status). A detached house is a property with one unit (D25).
2. **Rental mode.** `property_units.rental_mode` ∈ `whole_unit | per_room | per_bed` (default `whole_unit`). A unit is rented in exactly one mode; the listing's rentable level must match the unit's mode. Changing the mode is blocked while any listing, booking or rental on the unit or its rooms/beds is non-terminal (service check under a unit row lock; `422 rental_mode_conflict`). Whole-unit and per-bed rental of the same unit is **not** allowed (Q20).
3. **Ownership (MVP):** one primary owner per property: `properties.landlord_id → users.id` (role key `landlord`, UI label "Owner"). Units, rooms, beds, listings and rentals inherit ownership via the property. Future co-owners/agencies: add `property_memberships`; ownership checks stay in one policy helper. Admins with `properties.manage` pass the same policy (D31).
4. **Approval vs. status.** `properties.status` (`active|archived`) is unchanged. ~~`properties.approval_status`~~ was removed in Stage R R3 (D103): only listings are reviewed. The derived property status is now Available / Rented / Inactive (§4.7).
5. **One active listing per rentable (DB-enforced).** `rental_listings` has three STORED generated columns, `active_unit_id`, `active_room_id`, `active_bed_id`, each equal to `rentable_id` when `rentable_type` matches and `status ∈ (draft, pending_review, published, paused)`, else NULL, each with a UNIQUE index. `CASE WHEN`, never `IF()`, so the migration runs on MySQL 8 and SQLite. (Supersedes the old single `active_unit_id` rule, D6→D26.)
6. **Bookings → rentals.** A student creates a `booking` on a listing (`pending, accepted, rejected, cancelled, completed`). Completing an accepted booking creates a `rental` (dates, price snapshot, status history) and makes the rentable Reserved/Occupied. One non-terminal rental per rentable is DB-enforced with the same generated-column pattern (D27, D28).
7. **Occupancy and availability are derived**, not stored: *Occupied* = a rental in `active`; *Reserved* = a rental in `upcoming`; *Available* = neither (and the rentable, its unit and property are active). Occupants = `rentals.occupants_count` of the active rental; capacity = `property_units.max_occupants` (whole unit), `rooms.capacity` (room) or 1 (bed). Rules in §4.7.
8. **Price/availability:** `price_amount DECIMAL(14,3)` + `currency_code` + `rental_period` on the listing (per rentable). Room/bed prices are the prices of their listings; there is no second price column. Rentals keep a **snapshot** of price/currency/period/deposit.
9. **Money:** DECIMAL only, never float, always with a currency; reports and dashboards aggregate **per currency** (D35).
10. **Payments are record-keeping only** (no gateway, D32). Stage R R4 (D89): no commission and no money collected by the platform — `commissions`, `refunds` and `rent_payments.collected_via_platform` were dropped.
11. **Locations:** adjacency-list hierarchy (`locations.parent_id`) with `type`. Properties reference the most specific `location_id`. `universities`, `faculties`, `nearby_places` reference locations. `hide_exact_address` controls public precision.
12. **Images vs documents:** property images are public-by-UUID-path on the media disk (D20). Contracts, verification documents, maintenance attachments, support attachments and exports are on the **private disk** and are served only through authorized streaming (D29).
13. **Favorites** link users ↔ listings; unique per pair; survive listing archive (shown as unavailable).
14. **Conversations:** one per (listing, student), participants table; access = membership.
15. **History retention:** polymorphic `status_histories` records every status change (who, from, to, note); `audit_logs` is append-only for sensitive actions; `login_history` and `user_activities` feed the user activity view (D39).
16. **Soft deletes:** `users`, `properties`, `property_units`, `rooms`, `beds`, `messages`, `reviews`. Listings, bookings, rentals, payments, commissions, refunds and support cases are never deleted; they reach terminal statuses. Reference tables use `is_active`.
17. **Concurrency:** §6, with a global lock order (D51).

**Implemented so far:** phases 1–3c were verified on 2026-11-14. Batch C adds user status values, property approval/featured fields, unit rental mode, rooms, beds, and `status_histories`. Phase 3d adds `audit_logs`, `settings`, and `rental_listings`, plus owner/admin workflow and public listing search. Phase 3e.1 adds universities and faculties; 3e.2 private student profiles; 3e.3 nearby places and property associations; 3e.4 university distance filtering; 3e.5 finalizes the apartment, studio, shared room, private room, and bed-in-shared-room categories. `favorites`, `bookings`, `notifications` (Phase 5), Phase 6.1 `conversations`/`conversation_participants`/`messages`, Phase 6.2 `notification_templates`/`notification_broadcasts`/`notification_deliveries`/`alert_subscriptions`, Phase 6.3 `device_tokens`, Phase 6.4 `abuse_reports`, Phase 6.5 `reviews`, Phase 6.6 `maintenance_requests`, and Phase 6.7 `support_cases` backend/website source are implemented; owner-reported migration/test verification for 6.7 passed. Generated columns use `CASE WHEN` instead of `IF()` so migrations can run on MySQL 8 and SQLite. Properties/units/rooms/beds are archived through `status`, never hard-deleted by owner endpoints.

**MySQL error 1215 reminder (applies to every new generated-column table):** a foreign key on a *base column of a stored generated column* cannot use `ON DELETE CASCADE` or `SET NULL`; use `RESTRICT`. Affected here: `property_images.property_id` (done, 3c), `bookings.rental_listing_id` and `bookings.tenant_id` (base columns of the active-booking guard). `rental_listings` and `rentals` generated columns are based on `status`, `rentable_type`, `rentable_id`, none of which has a foreign key, so they are unaffected (`unit_id` is not a base column). Always test migrations, rollback and re-migrate on MySQL 8, not only SQLite.

## 2. ERD

```mermaid
erDiagram
  users ||--o| landlord_profiles : has
  users ||--o| student_profiles : has
  universities ||--o{ faculties : has
  universities ||--o{ student_profiles : attended
  faculties ||--o{ student_profiles : studies
  locations ||--o{ universities : located_in
  users ||--o{ properties : "owns (landlord_id)"
  users }o--o{ roles : "model_has_roles"
  roles }o--o{ permissions : "role_has_permissions"
  locations ||--o{ locations : parent
  locations ||--o{ properties : located_in
  property_types ||--o{ properties : categorizes
  properties ||--o{ property_units : contains
  property_units ||--o{ rooms : contains
  rooms ||--o{ beds : contains
  properties ||--o{ property_images : has
  property_units ||--o{ property_images : optional
  properties }o--o{ amenities : property_amenities
  property_units }o--o{ amenities : unit_amenities
  properties }o--o{ nearby_places : property_nearby_places
  property_units ||--o{ rental_listings : "parent unit_id"
  currencies ||--o{ rental_listings : priced_in
  users ||--o{ rental_listings : created_by
  users ||--o{ favorites : saves
  rental_listings ||--o{ favorites : saved
  rental_listings ||--o{ bookings : receives
  users ||--o{ bookings : "tenant_id (student)"
  bookings ||--o| rentals : completes_into
  rentals ||--o{ rental_contracts : has
  rentals ||--o{ rent_payments : schedules
  rentals ||--o{ maintenance_requests : raises
  rentals ||--o{ reviews : enables
  users ||--o{ support_cases : opens
  support_cases ||--o{ support_case_messages : has
  rental_listings ||--o{ viewing_appointments : for
  bookings ||--o{ viewing_appointments : optional
  rental_listings ||--o{ conversations : about
  conversations ||--o{ conversation_participants : has
  conversations ||--o{ messages : contains
  users ||--o{ abuse_reports : files
  users ||--o{ audit_logs : acts
  users ||--o{ login_history : logs_in
  users ||--o{ device_tokens : registers
  notification_broadcasts ||--o{ notification_deliveries : delivers
  campaigns ||--o{ coupons : groups
  coupons ||--o{ coupon_redemptions : redeemed
  users ||--o| referral_codes : owns
  referral_codes ||--o{ referrals : brings
  users ||--o{ report_exports : requests
```

Polymorphic (no FK): `rental_listings.rentable_*`, `bookings.rentable_*`, `rentals.rentable_*`, `reviews.reviewable_*`, `status_histories.subject_*`, `abuse_reports.reportable_*`, `audit_logs.auditable_*`, `user_activities.subject_*`, `verification_requests.subject_*`, `notifications.notifiable_*`.

## 3. Data dictionary

Conventions: `id` = BIGINT UNSIGNED PK auto-increment; `created_at/updated_at` TIMESTAMP NULL unless stated; FKs named `<table>_<col>_foreign`. "Del" = ON DELETE behavior. Tags: **[done]** implemented per docs; **[change]** additive migration to an implemented table; **[new]** table not yet created. Phase codes: C, 3d, 3e, 5, 6, 7, 8 (see `IMPLEMENTATION_PLAN.md`).

### users [done] + [change C, 7]
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| name | VARCHAR(150) | no | | |
| email | VARCHAR(190) | no | | UNIQUE (kept for soft-deleted users; anonymization rewrites it, see below) |
| email_verified_at | TIMESTAMP | yes | | |
| password | VARCHAR(255) | no | | hashed |
| phone | VARCHAR(32) | yes | | E.164; private |
| locale | VARCHAR(5) | no | 'en' | |
| avatar_path | VARCHAR(255) | yes | | |
| status | ENUM('active','suspended','deactivated','pending','blocked') | no | 'active' | INDEX. **[change C, #19]** `pending` and `blocked` are **appended at the end** of the list (metadata-only ALTER on MySQL). Semantics in §4.8 |
| last_login_at | TIMESTAMP | yes | | |
| anonymized_at | TIMESTAMP | yes | | **[change 7, #45]** set by the retention job (D38) |
| remember_token, deleted_at | | yes | | soft delete |

Invariants: admin/staff accounts are never created via public registration. `suspended`, `deactivated` and `blocked` users cannot authenticate (middleware + login check; existing tokens revoked). `pending` users can authenticate but only reach `/me`, profile and verification routes. Public registration still creates `active` unless setting `registration.requires_approval` is on (default off). Email stays reserved after soft delete; the anonymization job rewrites it to a non-routable placeholder and clears PII (D38). Status changes write `status_histories` (`subject_type = user`).

### roles, permissions (Spatie Laravel Permission) [done]
Standard Spatie tables: `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`. Seeded roles: `platform_owner`, `landlord`, `tenant`. **[change C, data only]** staff roles are seeded as permission subsets: `support_agent`, `moderator`, `finance`, `content_manager` (names and subsets in `ROLES_AND_PERMISSIONS.md`). Public registration may assign only `landlord` or `tenant`. Spatie is justified because granular admin roles are an explicit requirement. No schema change.

### landlord_profiles [done]
| Column | Type | Null | Notes |
|---|---|---|---|
| user_id | BIGINT UNSIGNED | no | FK users, UNIQUE, Del RESTRICT |
| display_name | VARCHAR(150) | no | shown publicly |
| bio | TEXT | yes | |
| contact_phone / contact_email | VARCHAR | yes | public contact only if landlord opts in |
| verification_status | ENUM('unverified','pending','verified','rejected') | no | default 'unverified'; reserved, unused until verification module |

Tenant data lives on `users` (no tenant profile table in MVP).

### currencies [done]
`code` CHAR(3) PK · `name` VARCHAR(60) · `symbol` VARCHAR(8) · `minor_unit` TINYINT UNSIGNED (0–3) · `is_active` BOOL default 1.

### locations [done]
| Column | Type | Null | Notes |
|---|---|---|---|
| parent_id | BIGINT UNSIGNED | yes | FK self, Del RESTRICT |
| type | ENUM('country','region','city','district','neighborhood') | no | |
| name | VARCHAR(150) | no | default-locale name |
| name_translations | JSON | yes | e.g. {"ar": "..."} |
| slug | VARCHAR(190) | no | UNIQUE (parent_id, slug) |
| latitude / longitude | DECIMAL(10,7) | yes | |
| is_active | BOOL | no | default 1 |

Indexes (verified): UNIQUE (parent_id, slug), (type, is_active); `parent_id` is covered by the self-FK and the unique prefix.

### property_types [implemented, 3a/3e.5] + [Stage R R3, D101]
`key` VARCHAR(50) UNIQUE · `name` · `name_translations` JSON null · `sort_order` SMALLINT default 0 · `is_active` · **`category` ENUM('residential','commercial') default 'residential'** (decides the property's fields and the allowed listing combinations) · **`allows_room_rental` BOOL default 0** (rooms/beds may be rented separately, D102). Admin-managed; admins may add types under an existing category. Stage R seed: apartment (residential, rooms yes), studio (residential, rooms no), villa (residential, rooms yes), shop (commercial, rooms no). The old student-housing types (`shared_room`, `private_room`, `shared_bed`) and the legacy baseline types stay as inactive rows.

### properties [done] + [change C, #20; 8, #44] + [Stage R R3: approval removed, D103]
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| landlord_id | BIGINT UNSIGNED | no | | FK users, Del RESTRICT |
| property_type_id | BIGINT UNSIGNED | no | | FK, RESTRICT (the client's "category") |
| location_id | BIGINT UNSIGNED | no | | FK locations, RESTRICT |
| title | VARCHAR(190) | no | | |
| description | TEXT | yes | | |
| **custom_amenities** | JSON | yes | | **[D114]** the owner's own facilities: list of ≤ 10 strings, ≤ 40 characters each (validated in `SavePropertyRequest`); public as written, not filterable |
| address_line | VARCHAR(255) | no | | private unless exposed |
| postal_code | VARCHAR(20) | yes | | |
| latitude / longitude | DECIMAL(10,7) | yes | | |
| hide_exact_address | BOOL | no | 1 | public pages show approximate location |
| status | ENUM('active','archived') | no | 'active' | unchanged; archived = the client's "Inactive" |
| ~~**is_featured**~~ | BOOL | no | 0 | **dropped in Stage R R6** (featuring moved to `rental_listings`, D94) |
| ~~**featured_at**~~ | TIMESTAMP | yes | | **dropped in Stage R R6** |
| ~~**featured_until**, `featured_campaign_id`~~ | | | | **dropped in Stage R R6** |
| **featured_campaign_id** | BIGINT UNSIGNED | yes | | **[change 8, #44]** FK campaigns, Del RESTRICT |
| deleted_at | TIMESTAMP | yes | | administrative removal |

Indexes: (landlord_id,status), (location_id), (latitude,longitude) (`(is_featured)` dropped in R6).
Invariants: archiving a property pauses its published listings (service, transactional). **Stage R (D103):** `approval_status`, `approval_reviewed_by`, `approval_reviewed_at` and `approval_rejection_reason` were dropped (migration `2026_12_27_100300`); only listings are reviewed. Featuring moved to listings in Stage R R6 (`ListingFeatureService`, `listings.feature`). The ownership badge (`verified`) comes from the latest `property_ownership` verification request (D79). A property owns exactly one hidden unit (D110 (2)), created with it by `PropertyService`.

### property_units [done] + [change C, #21] + [Stage R R3, D101/D110 (2)]
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| property_id | BIGINT UNSIGNED | no | | FK, Del RESTRICT |
| name | VARCHAR(100) | no | | e.g. "Apt 3B"; UNIQUE (property_id, name) |
| bedrooms | TINYINT UNSIGNED | no | 0 | |
| bathrooms | DECIMAL(3,1) | no | 1.0 | |
| area_sqm | DECIMAL(8,2) | yes | | |
| floor | SMALLINT | yes | | |
| furnishing | ENUM('unfurnished','partially_furnished','furnished') | yes | | |
| max_occupants | TINYINT UNSIGNED | yes | | capacity of the **whole unit**; for `per_room`/`per_bed` units capacity is derived from rooms/beds and this value is informational |
| description | TEXT | yes | | |
| status | ENUM('active','archived') | no | 'active' | |
| **rental_mode** | ENUM('whole_unit','per_room','per_bed') | no | 'whole_unit' | **[change C]** default keeps every existing row valid. Changing it is guarded (§1 item 2) |
| **floors_count** | TINYINT UNSIGNED | yes | | **[R3]** residential only (villa) |
| **frontage_width_m** | DECIMAL(6,2) | yes | | **[R3]** commercial only |
| **utilities** | JSON | yes | | **[R3]** commercial only: `{electricity, water, bathroom}` booleans |
| **allowed_activity** | VARCHAR(150) | yes | | **[R3]** commercial only |
| deleted_at | TIMESTAMP | yes | | |

Indexes: (property_id,status), (bedrooms), (bathrooms).
**Stage R:** one hidden unit per property (name `Main`), created and archived with the property; the API has no unit create/archive/restore routes. `rental_mode` is set by the rent listing (create, or edit before the first submission) and cannot change while a place has an open booking or rental (`409 conflict`). A commercial unit refuses bedrooms/furnishing/max_occupants/floors_count; a residential unit refuses the shop fields.

### amenities, property_amenities, unit_amenities [done]
`amenities`: `key` UNIQUE, `name`, `name_translations` JSON null, `icon` VARCHAR(50) null, `category` VARCHAR(50) null, `sort_order`, `is_active`.
Pivots: `property_amenities(property_id, amenity_id)` and `unit_amenities(unit_id, amenity_id)`, composite PK, secondary index `(amenity_id, property_id|unit_id)`. **Verified FKs:** `property_id`/`unit_id` Del CASCADE; `amenity_id` Del **RESTRICT**. Building-level amenities (lift, parking) on property; in-unit (AC, balcony) on unit. Public API merges both.

### rooms [in progress, C, #22]
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| unit_id | BIGINT UNSIGNED | no | | FK property_units, Del RESTRICT (units are archived, not deleted) |
| name | VARCHAR(100) | no | | UNIQUE (unit_id, name), archived rooms included |
| capacity | TINYINT UNSIGNED | no | 1 | persons the room sleeps; when beds exist it must be ≥ the number of active beds |
| area_sqm | DECIMAL(8,2) | yes | | |
| furnishing | ENUM('unfurnished','partially_furnished','furnished') | yes | | |
| description | TEXT | yes | | |
| **price_amount** | DECIMAL(14,3) | yes | | **[R3, D93]** monthly price on a per-room listing; a room without a price is not bookable |
| status | ENUM('active','archived') | no | 'active' | |
| deleted_at | TIMESTAMP | yes | | administrative removal |

Index: (unit_id,status). A room is *rentable* only when its unit is `per_room`; in other modes it is descriptive. Rooms and beds can be added only when the property type `allows_room_rental` (`422 rental_mode_conflict`). The per-place listing's `price_amount` follows the lowest active place price.

### beds [in progress, C, #23]
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| room_id | BIGINT UNSIGNED | no | | FK rooms, Del RESTRICT |
| label | VARCHAR(50) | no | | e.g. "Bed A"; UNIQUE (room_id, label) |
| **price_amount** | DECIMAL(14,3) | yes | | **[R3, D93]** monthly price on a per-bed listing |
| status | ENUM('active','archived') | no | 'active' | |
| deleted_at | TIMESTAMP | yes | | |

Index: (room_id,status). Capacity is always 1. A bed is *rentable* only when its unit is `per_bed`.

### rental_listings [implemented, 3d.4, #10] + [Stage R R3: restructured, D93/D101–D103]
The table keeps its name; a row is a **listing** (sale or rent offer) on a property's hidden unit. Migration `2026_12_27_100400_restructure_rental_listings_for_stage_r` (rolls back on MySQL 8 and SQLite).
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| unit_id | BIGINT UNSIGNED | no | | FK property_units, RESTRICT (the property's hidden unit) |
| **purpose** | ENUM('sale','rent') | no | 'rent' | **[R3]** |
| **audience** | ENUM('family','student','commercial') | yes | | **[R3]** rent only; residential → family/student, commercial → commercial |
| created_by | BIGINT UNSIGNED | no | | FK users, RESTRICT |
| title | VARCHAR(190) | no | | |
| slug | VARCHAR(220) | no | | UNIQUE; `slug(title)-purpose-unitId` |
| description | TEXT | yes | | |
| **contact_phone** | VARCHAR(32) | yes | | **[D111]** shown to a seeker after the owner accepts the viewing/booking; empty → profile phone |
| **contact_whatsapp** | VARCHAR(32) | yes | | **[D111]** same reveal rule; no fallback |
| price_amount | DECIMAL(14,3) | no | | sale price, monthly rent, or for per-room/per-bed the lowest place price |
| currency_code | CHAR(3) | no | | FK currencies |
| **price_negotiable** | BOOL | no | 0 | **[R3]** sale only |
| **payment_method** | ENUM('cash','installments','both') | yes | | **[R3]** sale only |
| **installment_details** | TEXT | yes | | **[R3]** sale only, free text |
| deposit_amount | DECIMAL(14,3) | yes | | rent only |
| **min_duration_months** | TINYINT UNSIGNED | yes | | **[R3]** rent only |
| **included_utilities** | JSON | yes | | **[R3]** rent only: subset of electricity, water, gas, internet |
| available_from / available_until | DATE | yes | | rent only; until ≥ from |
| status | ENUM('draft','pending_review','published','rejected','paused','expired','closed','archived') | no | 'draft' | **[R3]** adds `expired`, `closed` |
| **expires_at** | TIMESTAMP | yes | | **[R3/R5]** Free plan: publish time + `plans.listing_duration_days` (120); null on paid plans; past it the listing becomes `expired` (`listings:expire`) |
| **featured_at / featured_until** | TIMESTAMP | yes | | **[R6, D94]** featured now when `featured_at` is set and `featured_until` is null or future; index (featured_at, featured_until) |
| **featured_source** | ENUM('credit','admin','campaign') | yes | | **[R6]** |
| **featured_campaign_id** | FK campaigns RESTRICT | yes | | **[R6]** moved from properties |
| **priority_tier** | TINYINT UNSIGNED | no | 0 | **[R6, D95]** copy of the owner's plan tier for the default search order; index (status, priority_tier, published_at) |
| **plan_paused_at** | TIMESTAMP | yes | | **[R5, D98]** set when the system paused the listing because the plan allows fewer listings; cleared when it comes back (approval of a request or a manual resume) |
| **edited_needs_review** | BOOL | no | 0 | **[R3, D103]** a published/paused listing edited outside price/availability; cleared by the admin |
| **edited_at** | TIMESTAMP | yes | | **[R3]** last reviewed-field edit (also edits of an expired listing) |
| active_sale_unit_id / active_rent_unit_id | BIGINT UNSIGNED | yes | | **[R3]** generated (STORED on MySQL, VIRTUAL on SQLite), each UNIQUE |
| submitted_at, published_at, archived_at | TIMESTAMP | yes | | |
| reviewed_by | BIGINT UNSIGNED | yes | | FK users |
| reviewed_at | TIMESTAMP | yes | | |
| rejection_reason | TEXT | yes | | shown to the owner |

Removed in R3: `rentable_type`, `rentable_id`, `rental_period` (rent is monthly only), `active_unit_id`, `active_room_id`, `active_bed_id`. The rental mode lives on `property_units.rental_mode`; bookings and rentals keep their own `rentable_type/rentable_id` (the chosen unit, room or bed).
Generated column: `active_rent_unit_id = CASE WHEN status IN ('draft','pending_review','published','paused','expired') AND purpose = 'rent' THEN unit_id END` (same for sale) → at most one open sale and one open rent listing per property (D102).
Indexes: (status, published_at), (status, purpose, price_amount), (status, edited_needs_review), (unit_id), (currency_code).
Submit/resume/renew rules (service): property and unit `active`; the purpose/audience/mode combination allowed by the property type; ≥1 image; active currency; per-room/per-bed needs ≥1 active priced place; plan quota hook (R5).

### property_images [done]
| Column | Type | Null | Notes |
|---|---|---|---|
| property_id | BIGINT UNSIGNED | no | FK, Del **RESTRICT** (MySQL forbids CASCADE on the base column of the stored generated column below, error 1215; properties are archived, never deleted) |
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
| cover_property_id | BIGINT UNSIGNED | yes | STORED generated `CASE WHEN is_cover = 1 THEN property_id ELSE NULL END`, UNIQUE |

Index: (property_id, sort_order).

### favorites [new, 5, #12]
`user_id` FK CASCADE · `rental_listing_id` FK CASCADE · `created_at`. UNIQUE (user_id, rental_listing_id). Index (rental_listing_id).

### bookings [new, 5, #13: replaces the planned `rental_requests`; nothing was built]
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| rental_listing_id | BIGINT UNSIGNED | no | | FK, Del **RESTRICT** (base column of a generated column) |
| tenant_id | BIGINT UNSIGNED | no | | FK users, Del **RESTRICT** (base column of a generated column); the student |
| rentable_type, rentable_id | ENUM('unit','room','bed'), BIGINT UNSIGNED | no | | snapshot copied from the listing at creation |
| status | ENUM('pending','accepted','rejected','cancelled','completed') | no | 'pending' | |
| message | TEXT | yes | | max 2000 chars (validated) |
| desired_move_in | DATE | yes | | |
| occupants | TINYINT UNSIGNED | yes | | |
| stay_length_periods | SMALLINT UNSIGNED | yes | | in the listing's rental_period units |
| expires_at | TIMESTAMP | yes | | from setting `booking.expiry_days` (default 14, D9) |
| responded_by / responded_at | FK users / TIMESTAMP | yes | | accept or reject |
| response_note | VARCHAR(500) | yes | | |
| cancelled_by | BIGINT UNSIGNED | yes | | FK users; null = system |
| cancelled_at | TIMESTAMP | yes | | |
| cancel_reason_code | VARCHAR(30) | yes | | `expired`, `rentable_taken`, `student_cancelled`, `owner_cancelled`, `admin_cancelled`, `other` |
| cancel_note | VARCHAR(500) | yes | | |
| completed_by / completed_at | FK users / TIMESTAMP | yes | | owner or admin |
| active_listing_id, active_tenant_id | BIGINT UNSIGNED | yes | | STORED generated: set only when status ∈ (pending, accepted) |

UNIQUE (active_listing_id, active_tenant_id): MySQL allows many NULL pairs, so only one active booking per student+listing. Indexes: (rental_listing_id,status), (tenant_id,status,created_at), (status,expires_at), (rentable_type,rentable_id,status).
Privacy: the owner sees the student's name, university/faculty and verification status on a booking; phone/email only once the booking is `accepted`.

### viewing_appointments [new, 5, #14]
| Column | Type | Null | Notes |
|---|---|---|---|
| rental_listing_id | BIGINT UNSIGNED | no | FK RESTRICT |
| booking_id | BIGINT UNSIGNED | yes | FK bookings, SET NULL (was `rental_request_id`; nothing was built) |
| tenant_id | BIGINT UNSIGNED | no | FK users |
| proposed_by | BIGINT UNSIGNED | no | FK users (student or owner) |
| status | ENUM('proposed','confirmed','completed','cancelled','no_show') | no | default 'proposed' |
| starts_at / ends_at | DATETIME | no | UTC; ends_at > starts_at |
| timezone | VARCHAR(64) | no | IANA, from the platform setting `general.timezone` (Q16) |
| note | VARCHAR(500) | yes | |
| cancelled_by | FK users | yes | |
| cancellation_reason | VARCHAR(500) | yes | |
| confirmed_at, completed_at, cancelled_at | TIMESTAMP | yes | |

Indexes: (rental_listing_id, starts_at), (tenant_id,status), (status,starts_at).

### conversations [implemented 6.1-A, 6, #16]
`rental_listing_id` FK (RESTRICT) · `tenant_id` FK users · `last_message_at` TIMESTAMP null. UNIQUE (rental_listing_id, tenant_id). Index (last_message_at).

### conversation_participants
**Implemented 6.1-A.** `conversation_id` FK CASCADE · `user_id` FK (RESTRICT) · `last_read_message_id` BIGINT null · `joined_at` · `left_at` null. UNIQUE (conversation_id, user_id); index (user_id).

### messages
**Implemented 6.1-A** (`softDeletes()` provides `deleted_at`). `conversation_id` FK CASCADE · `sender_id` FK users (RESTRICT) · `body` TEXT (max 2000 validated; stored raw, escaped on output) · soft delete. Index (conversation_id, id). Sender must be a participant (service check).

### notifications [new, 5, #17]
Laravel's standard `notifications` table (UUID PK, `type`, `notifiable_type/id`, `data` JSON, `read_at`, timestamps).

### abuse_reports [implemented 6.4, 6, #18c: was named `reports`; renamed to avoid confusion with analytics reports (D45)]
`reporter_id` FK nullable with SET NULL · `reportable_type` ENUM('listing','property','review','user') · `reportable_id` · `reason` ENUM('spam','fraud','inaccurate','inappropriate','other') · `details` TEXT null · `status` ENUM('open','reviewing','resolved','dismissed') default 'open' · `handled_by` FK nullable with SET NULL · `handled_at` · `resolution_note` · `open_key` CHAR(64) nullable UNIQUE. Indexes: (status,created_at), (reportable_type,reportable_id). One open report per reporter+target is enforced by `open_key` and the service check.

### settings [implemented; migration/rollback commands owner-confirmed, 3d, #18a]
`key` VARCHAR(100) PK · `value` JSON null · `updated_by` FK null · timestamps. The **registry lives in code**: for each key a type, default, validation rules and group (`general`, `commission`, `booking`, `rental`, `payment`, `notification`, `security`, `files`, `retention`, `maintenance`, `support`, `registration`, `property`, `listing`, `student_profile`). Unknown keys → `422`. Changes write `audit_logs` (old/new values). `commission` and `security` have separate permissions; the public endpoint returns only explicitly whitelisted general keys. No secrets (provider keys stay in env). Values the client has not decided stay **unset**; each consumer documents its fallback:

| Group | Keys (all values TBD unless noted) |
|---|---|
| booking | `expiry_days` (default 14), `require_student_profile` (default true), `require_verified_student` (default false), `max_active_per_student` (unset = unlimited) |
| rental | `min_duration`, `max_duration` (months; `allowed_periods` removed in Stage R R3 — rent is monthly), `overdue_grace_days` (default 0) |
| referral | `enabled` (default false — Stage R R4, D91: referrals paused), `qualify_on`, `reward_type`, `reward_value`, `reward_currency`, `reward_valid_days` |
| payment | `methods` (list of keys) |
| subscription | **[R5]** `payment_methods` (list of `{key, label_en, label_ar, account}`, ≤10; shown to advertisers, its keys validate requests), `grace_days` (default 3), `reminder_days` (default 3) |
| listing / property | `nearby_place.categories` (unset = accept validated category keys without a configured allowlist) |
| registration | `requires_approval` (default false) |
| notification | enabled channels, quiet hours (unset), `push_enabled` (default false) |
| security | small runtime subset only (password policy, throttles); sessions and token expiry stay env (Q27) |
| files | `contract_max_kb`, `contract_mime_types` (default PDF), `exports_retention_days`, `exports_max_rows` (unset = config default) |
| retention | `user_anonymize_after_days`, `login_history_days`, `activity_days`, `export_days` (defaults 365/180/365/7 per D78; explicitly null = job does nothing) |
| general | `platform_name`, `support_email`, `support_phone`, `default_currency`, `timezone`, `locales`; a whitelisted subset is public |
| maintenance / support | category key lists (placeholders until confirmed) |
| student_profile | `required_fields` |

### status_histories [implemented, 3d, #15; migration/rollback commands owner-confirmed]
`subject_type`, `subject_id` · `from_status` VARCHAR(30) null · `to_status` VARCHAR(30) · `actor_id` FK users null (null = system, e.g. expiry job) · `note` VARCHAR(500) null · `created_at`. Index (subject_type, subject_id, created_at). Append-only.
Subject types (morph aliases): `listing`, `booking`, `rental`, `rent_payment`, `commission` and `refund` (historic rows only; tables dropped in Stage R R4), `property` (the `status` column), `property_approval` (historic rows only; the column was dropped in Stage R R3), `user`, `maintenance_request`, `support_case`, `review`, `verification_request`, `appointment`, and from Stage R R5 `plan`, `subscription`, `subscription_request` (audit only).

### audit_logs [implemented; migration/rollback commands owner-confirmed, 3d, #18b]
`actor_id` FK null · `action` VARCHAR(100) (e.g. `listing.approved`) · `auditable_type` VARCHAR(255) null · `auditable_id` VARCHAR(64) null (string so models with non-numeric keys, e.g. currency codes, can be audited) · `old_values`, `new_values` JSON null · `ip_address` VARCHAR(45) · `user_agent` VARCHAR(255) · `request_id` CHAR(36) · `created_at`. Indexes: (actor_id,created_at), (action,created_at), (auditable_type,auditable_id). Append-only; never updated or deleted by the app. Never store passwords/tokens in values.

### rentals [new, 5, #27]
Created only by completing a booking (D28). Never deleted.
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| booking_id | BIGINT UNSIGNED | no | | FK bookings, RESTRICT, **UNIQUE** (one rental per booking) |
| rental_listing_id | BIGINT UNSIGNED | no | | FK, RESTRICT (listing at the time) |
| unit_id | BIGINT UNSIGNED | no | | FK property_units, RESTRICT |
| property_id | BIGINT UNSIGNED | no | | FK properties, RESTRICT (denormalized for scoping and reports) |
| rentable_type, rentable_id | ENUM('unit','room','bed'), BIGINT UNSIGNED | no | | polymorphic, no FK |
| student_id | BIGINT UNSIGNED | no | | FK users, RESTRICT |
| owner_id | BIGINT UNSIGNED | no | | FK users, RESTRICT; snapshot of `properties.landlord_id`, used for ownership scoping (`owner_id = user.id`) |
| start_date / end_date | DATE | no | | end ≥ start (service validation; optional raw CHECK) |
| occupants_count | TINYINT UNSIGNED | no | 1 | ≤ capacity when capacity is known |
| price_amount | DECIMAL(14,3) | no | | snapshot of the listing price |
| currency_code | CHAR(3) | no | | FK currencies |
| rental_period | ENUM('daily','weekly','monthly','yearly') | no | | snapshot |
| deposit_amount | DECIMAL(14,3) | yes | | snapshot |
| status | ENUM('upcoming','active','ended','cancelled') | no | 'upcoming' | §4.2 |
| activated_at, ended_at | TIMESTAMP | yes | | |
| cancelled_by | BIGINT UNSIGNED | yes | | FK users; null = system |
| cancelled_at | TIMESTAMP | yes | | |
| cancellation_reason_code | VARCHAR(30) | yes | | required when cancelled |
| cancellation_note | VARCHAR(500) | yes | | |
| active_unit_id, active_room_id, active_bed_id | BIGINT UNSIGNED | yes | | STORED generated, each UNIQUE: `CASE WHEN status IN ('upcoming','active') AND rentable_type = '…' THEN rentable_id ELSE NULL END`. At most one non-terminal rental per rentable (Q23) |

Indexes: (student_id,status), (owner_id,status), (property_id,status), (status,start_date), (status,end_date), (rentable_type,rentable_id,status). History in `status_histories` (`subject_type = rental`).

### rental_contracts [new, 5, #28]
Private disk only (D29). Path pattern `contracts/{rental_id}/{uuid}.{ext}`; the stored name is never user-controlled.
| Column | Type | Null | Notes |
|---|---|---|---|
| rental_id | BIGINT UNSIGNED | no | FK rentals, RESTRICT |
| uploaded_by | BIGINT UNSIGNED | no | FK users, RESTRICT (student, owner or admin) |
| disk | VARCHAR(30) | no | must resolve to the private disk |
| path | VARCHAR(255) | no | generated |
| original_name | VARCHAR(190) | yes | metadata only |
| mime_type | VARCHAR(100) | no | verified server-side, not from the client |
| size_bytes | INT UNSIGNED | no | limit from config/settings (unset by default, Q34) |
| sha256 | CHAR(64) | no | integrity and duplicate detection |
| version | SMALLINT UNSIGNED | no | default 1; a replacement is a new row, the old one becomes `superseded` |
| status | ENUM('uploaded','approved','rejected','superseded') | no | default 'uploaded' |
| reviewed_by / reviewed_at | FK users / TIMESTAMP | yes | admin with `contracts.review` |
| review_note | VARCHAR(500) | yes | |

Indexes: (rental_id,status), (uploaded_by). UNIQUE (rental_id, version).

### rent_payments [new, 5, #29; Stage R R4 dropped `collected_via_platform` and its index (D89)]
Record-keeping only between owner and tenant; MAKANZA never collects the money (D89). Rows are generated per rental (one per period plus an optional deposit row, Q25) and can be adjusted before payment.
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| rental_id | BIGINT UNSIGNED | no | | FK rentals, RESTRICT |
| student_id | BIGINT UNSIGNED | no | | FK users, RESTRICT (payer; snapshot) |
| owner_id | BIGINT UNSIGNED | no | | FK users, RESTRICT (payee; snapshot) |
| kind | ENUM('rent','deposit','fee') | no | 'rent' | |
| period_start / period_end | DATE | yes | | rent rows; for `deposit` rows `period_start` = rental start (keeps the UNIQUE below) |
| due_date | DATE | no | | |
| amount | DECIMAL(14,3) | no | | > 0 |
| currency_code | CHAR(3) | no | | FK currencies; equals the rental's currency |
| status | ENUM('due','pending_confirmation','paid','overdue','cancelled') | no | 'due' | §4.3 |
| paid_at | TIMESTAMP | yes | | when the payment actually happened |
| method | VARCHAR(30) | yes | | key from setting `payment.methods` |
| reference | VARCHAR(100) | yes | | receipt/transfer note, never card data |
| reported_by / reported_at | FK users / TIMESTAMP | yes | | student marks it paid → `pending_confirmation` |
| confirmed_by / confirmed_at | FK users / TIMESTAMP | yes | | owner or admin |
| overdue_at | TIMESTAMP | yes | | set by the scheduled job |
| created_by | BIGINT UNSIGNED | yes | | FK users; null = schedule generator |
| note | VARCHAR(500) | yes | | |

UNIQUE (rental_id, kind, period_start): makes schedule generation idempotent (manual `fee` rows leave `period_start` NULL). Indexes: (rental_id,status), (student_id,status,due_date), (owner_id,status,due_date), (status,due_date) (overdue job), (collected_via_platform,status).

### ~~commissions~~ [dropped in Stage R R4, migration `2026_12_27_140339` (D89: no commission)]
Historical schema below; the table no longer exists.
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| rental_id | BIGINT UNSIGNED | no | | FK rentals, RESTRICT |
| payer_type | ENUM('student','owner') | no | | |
| payer_id | BIGINT UNSIGNED | no | | FK users, RESTRICT |
| amount | DECIMAL(14,3) | no | | ≥ 0 |
| currency_code | CHAR(3) | no | | FK currencies |
| status | ENUM('due','collected','waived') | no | 'due' | §4.4 |
| calculation | JSON | no | | snapshot: basis amount, type (`fixed`/`percent`), configured value, settings used; later settings changes never rewrite it |
| due_date | DATE | yes | | from `commission.due_trigger` |
| collected_at / collected_by | TIMESTAMP / FK users | yes | | |
| collection_note | VARCHAR(500) | yes | | |
| waived_at / waived_by | TIMESTAMP / FK users | yes | | |
| waive_reason | VARCHAR(500) | yes | | required |
| coupon_id | BIGINT UNSIGNED | yes | | **[8, #44]** FK coupons, RESTRICT |
| discount_amount | DECIMAL(14,3) | no | 0 | **[8, #44]** `amount` is net of this |

UNIQUE (rental_id, payer_type) makes generation idempotent. Indexes: (status,due_date), (payer_id,status). If `commission.*` settings are unset, no row is generated.

### ~~refunds~~ [dropped in Stage R R4, migration `2026_12_27_140339` (D89: the platform collects no money)]
Historical schema below; the table no longer exists. Was only for payments with `collected_via_platform = 1` (checked in the service under a payment row lock; no cross-table DB constraint).
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| rent_payment_id | BIGINT UNSIGNED | no | | FK rent_payments, RESTRICT |
| requested_by | BIGINT UNSIGNED | no | | FK users, RESTRICT |
| amount | DECIMAL(14,3) | no | | > 0; Σ non-rejected refunds ≤ payment amount |
| currency_code | CHAR(3) | no | | equals the payment currency |
| reason | VARCHAR(500) | no | | |
| status | ENUM('requested','approved','rejected','processed') | no | 'requested' | §4.5 |
| decided_by / decided_at | FK users / TIMESTAMP | yes | | `refunds.manage` |
| decision_note | VARCHAR(500) | yes | | |
| processed_by / processed_at | FK users / TIMESTAMP | yes | | staff recorded that the refund was handed back (no gateway) |
| processing_reference | VARCHAR(100) | yes | | |

Indexes: (rent_payment_id,status), (status,created_at).

### universities [implemented, 3e.1, #24; migration/rollback commands owner-confirmed]
`location_id` FK locations RESTRICT null · `name` VARCHAR(190) · `name_translations` JSON null · `slug` VARCHAR(190) UNIQUE · `latitude/longitude` DECIMAL(10,7) null · `is_active` BOOL default 1. Index (location_id,is_active). Deactivated, never deleted (D13).

### faculties [implemented, 3e.1, #24; migration/rollback commands owner-confirmed]
`university_id` FK universities RESTRICT · `name` · `name_translations` JSON null · `slug` (UNIQUE (university_id, slug)) · `is_active`. Index (university_id,is_active).

### student_profiles [implemented, 3e.2, #25; migration/rollback commands owner-confirmed]
| Column | Type | Null | Notes |
|---|---|---|---|
| user_id | BIGINT UNSIGNED | no | FK users, RESTRICT, UNIQUE |
| university_id | BIGINT UNSIGNED | yes | FK universities, RESTRICT |
| faculty_id | BIGINT UNSIGNED | yes | FK faculties, RESTRICT; must belong to the university (service) |
| student_number | VARCHAR(50) | yes | private; UNIQUE (university_id, student_number); never in public responses |
| year_of_study | TINYINT UNSIGNED | yes | |
| verification_status | ENUM('unverified','pending','verified','rejected') | no | default 'unverified'; mirrors the latest `verification_requests` outcome |
| verified_at | TIMESTAMP | yes | |

Indexes: (university_id), (faculty_id), (verification_status). "Complete" = fields listed in setting `student_profile.required_fields`.

### nearby_places [implemented, 3e.3, #26; migration/rollback commands owner-confirmed]
`location_id` FK locations RESTRICT null · `name` · `name_translations` JSON null · `category` VARCHAR(50) (key from a settings list) · `address_line` null · `latitude/longitude` DECIMAL(10,7) null · `is_active`. Indexes (category,is_active), (location_id).
### property_nearby_places [implemented, 3e.3, #26; migration/rollback commands owner-confirmed]
`property_id` FK properties CASCADE · `nearby_place_id` FK nearby_places RESTRICT · `distance_m` INT UNSIGNED null · `walking_minutes` SMALLINT UNSIGNED null · PK (property_id, nearby_place_id). University proximity is **not** stored: computed from coordinates (D52); when `hide_exact_address` is true, radius filtering uses the location coordinates rather than the property's coordinates.

### reviews [implemented 6.5, owner verification passed, 6, #32]
| Column | Type | Null | Notes |
|---|---|---|---|
| author_id | BIGINT UNSIGNED | no | FK users, RESTRICT |
| rental_id | BIGINT UNSIGNED | no | FK rentals, RESTRICT; proves the relationship (D41) |
| reviewable_type | ENUM('property','user') | no | student may review property or owner; owner reviews student |
| reviewable_id | BIGINT UNSIGNED | no | polymorphic, no FK |
| rating | TINYINT UNSIGNED | no | 1–5 |
| comment | TEXT | yes | max 2000 validated; stored raw, escaped on output |
| status | ENUM('published','hidden') | no | default 'published'; soft delete keeps moderator/audit history |
| status | ENUM('published','hidden') | no | default 'published' |
| hidden_by / hidden_at | FK users / TIMESTAMP | yes | |
| hide_reason | VARCHAR(500) | yes | |
| deleted_at | TIMESTAMP | yes | soft delete (author or moderator) |

UNIQUE (author_id, rental_id, reviewable_type, reviewable_id). Indexes: (reviewable_type,reviewable_id,status), (status,created_at). Averages are computed per subject; add a denormalized counter only if profiling demands.

### maintenance_requests [implemented 6.6, owner verification passed, 6, #33]
| Column | Type | Null | Notes |
|---|---|---|---|
| rental_id | BIGINT UNSIGNED | no | FK rentals, RESTRICT; requester must be the rental's student and the rental `active` |
| student_id | BIGINT UNSIGNED | no | FK users, RESTRICT |
| property_id, unit_id | BIGINT UNSIGNED | no | FK, RESTRICT (denormalized for owner scoping and history) |
| room_id, bed_id | BIGINT UNSIGNED | yes | FK, RESTRICT |
| category | VARCHAR(30) | no | key from setting `maintenance.categories` |
| title | VARCHAR(190) | no | |
| description | TEXT | no | |
| status | ENUM('pending','in_progress','resolved','rejected') | no | default 'pending' |
| assigned_to | BIGINT UNSIGNED | yes | FK users (the owner or staff with `maintenance.manage`) |
| assigned_by / assigned_at | FK users / TIMESTAMP | yes | |
| resolution_note | TEXT | yes | |
| rejection_reason | VARCHAR(500) | yes | |
| resolved_at | TIMESTAMP | yes | |

Indexes: (property_id,status), (student_id,status), (assigned_to,status), (status,created_at), (category,status).
### maintenance_comments [implemented 6.6, owner verification passed, 6, #33]
`maintenance_request_id` FK CASCADE · `author_id` FK users RESTRICT · `body` TEXT (max 2000) · timestamps. Index (maintenance_request_id,id).
### maintenance_attachments [implemented 6.6, owner verification passed, 6, #33]
`maintenance_request_id` FK CASCADE · `uploaded_by` FK users · `disk` (private) · `path` · `original_name` · `mime_type` · `size_bytes` · `width/height` null · created_at. Images are re-encoded with the existing `ImageProcessor` (D19); PDFs are only type-checked.

### support_cases [implemented 6.7, owner migration/test verification passed, 6, #34]
| Column | Type | Null | Notes |
|---|---|---|---|
| type | ENUM('ticket','complaint','dispute') | no | D40 |
| reference | VARCHAR(20) | no | UNIQUE, human readable |
| opened_by | BIGINT UNSIGNED | no | FK users, RESTRICT |
| against_user_id | BIGINT UNSIGNED | yes | FK users; required for `dispute`, optional for `complaint` |
| rental_id / booking_id / property_id | BIGINT UNSIGNED | yes | FK, RESTRICT; `dispute` requires `rental_id` and the parties must be that rental's student and owner |
| category | VARCHAR(30) | yes | key from a settings list |
| subject | VARCHAR(190) | no | |
| description | TEXT | no | |
| status | ENUM('open','in_progress','resolved','closed') | no | default 'open' |
| **priority** | ENUM('normal','priority','premium') | no | **[Stage R R7, D97]** default 'normal'; copied from the opener's effective plan `support_level` when the case is opened; index (priority, created_at); the admin list orders premium → priority → normal, newest first |
| assigned_to | BIGINT UNSIGNED | yes | FK users; must hold the type's `*.manage` permission |
| assigned_by / assigned_at | FK users / TIMESTAMP | yes | |
| resolution_note | TEXT | yes | required to resolve a dispute |
| resolved_at, closed_at | TIMESTAMP | yes | |

Indexes: (type,status,created_at), (assigned_to,status), (opened_by), (against_user_id), (rental_id).
### support_case_messages [implemented 6.7, owner migration/test verification passed, 6, #34]
`support_case_id` FK RESTRICT · `author_id` FK users · `body` TEXT (max 2000) · `is_internal` BOOL default 0 (staff-only; never returned to the parties) · `created_at`. Append-only. Index (support_case_id,id).
### support_case_attachments [implemented 6.7, owner migration/test verification passed, 6, #34]
`support_case_id` FK RESTRICT · `support_case_message_id` FK null · `uploaded_by` FK · private-disk file columns as `maintenance_attachments`.

### notification_templates [implemented 6.2, 6, #35]
`key` VARCHAR(100) · `channel` ENUM('database','email','push') · `locale` VARCHAR(5) · `subject` VARCHAR(190) null · `body` TEXT (placeholders `{{name}}` from a per-key whitelist) · `is_system` BOOL default 0 (editable, not deletable) · `is_active` BOOL default 1 · `updated_by` FK null. UNIQUE (key, channel, locale).
### notification_broadcasts [implemented 6.2, 6, #35]
`created_by` FK users RESTRICT · `template_id` FK null · `title` VARCHAR(190) · `body` TEXT · `audience` JSON (roles, user ids, university, status…) · `channels` JSON · `status` ENUM('draft','scheduled','queued','sending','sent','failed','cancelled') · `scheduled_at`, `started_at`, `finished_at` · `recipients_count` INT UNSIGNED null · `error` VARCHAR(500) null. Index (status,scheduled_at).
### notification_deliveries [implemented 6.2, 6, #35]
`notification_broadcast_id` FK null · `notification_id` CHAR(36) null (Laravel `notifications` UUID) · `user_id` FK users RESTRICT · `channel` · `status` ENUM('queued','sent','failed','skipped') · `error` VARCHAR(255) null · `sent_at` null. UNIQUE (notification_broadcast_id, user_id, channel) (idempotent resend). Index (user_id,created_at).
### alert_subscriptions [new, 6.2, #35, added 2026-11-29]
`user_id` FK users CASCADE · `alert_key` VARCHAR(60) (registry in code: `App\Support\SystemAlerts`) · `is_enabled` BOOL default 1 · timestamps. UNIQUE (user_id, alert_key). No row = subscribed (default on). Stores `GET/PUT /admin/alert-subscriptions`; the spec had no table for it.
### device_tokens [implemented 6.3, 6, #36]
`user_id` FK users CASCADE · `platform` ENUM('ios','android','web') · `token` TEXT (encrypted cast) · `token_hash` CHAR(64) UNIQUE · `device_name` VARCHAR(100) null · `app_version` VARCHAR(30) null · `locale` VARCHAR(5) null · `last_used_at`, `revoked_at` null. Index (user_id,revoked_at). API contract only; the mobile app is built elsewhere. `DELETE` sets `revoked_at` (soft revoke); registering the same token again by the same user clears it. A token already held by another user is answered `404` (no ownership leak). Max active tokens per user: `config('push.max_devices_per_user')` (default 20).

### login_history [done, 7, #37]
`user_id` FK users SET NULL null · `identifier_hash` CHAR(64) null (hash of the attempted email for unknown users) · `event` ENUM('login','logout','failed','token_issued','token_revoked','password_reset','locked_out') · `guard` VARCHAR(20) · `ip_address` VARCHAR(45) · `user_agent` VARCHAR(255) · `request_id` CHAR(36) · `created_at`. Indexes (user_id,created_at), (event,created_at), (ip_address,created_at). Append-only; pruned by retention setting.
### user_activities [done, 7, #37]
`user_id` FK users RESTRICT · `action` VARCHAR(100) (e.g. `booking.created`) · `subject_type`, `subject_id` null · `metadata` JSON null (ids only, no PII) · `created_at`. Indexes (user_id,created_at), (action,created_at). Append-only; pruned by retention.
### verification_requests [done, 7, #38]
`subject_type` ENUM('user','property') · `subject_id` · `type` VARCHAR(30) (`student`, `owner_identity`, `property_ownership`) · `status` ENUM('pending','approved','rejected','needs_info') · `submitted_by` FK users · `reviewed_by` FK null · `reviewed_at` · `review_note` VARCHAR(500) null. Indexes (status,created_at), (subject_type,subject_id,type). One pending request per subject+type is checked in the service under a lock on the subject row (no portable DB guard).
### verification_documents [done, 7, #38]
`verification_request_id` FK RESTRICT · `uploaded_by` FK · `disk` (private) · `path` · `original_name` · `mime_type` · `size_bytes` · `sha256` · `created_at`.
### report_exports [new, 7, #39]
`requested_by` FK users RESTRICT · `report_key` VARCHAR(50) (`users`, `properties`, `occupancy`, `bookings`, `financial`, `maintenance`) · `format` ENUM('csv','xlsx','pdf') · `filters` JSON · `status` ENUM('queued','processing','ready','failed','expired') · `disk` · `path` null · `size_bytes` null · `row_count` null · `error` VARCHAR(500) null · `started_at`, `finished_at`, `expires_at`. Indexes (requested_by,created_at), (status,expires_at).

### cms_pages [new, 8, #40]
`key` VARCHAR(50) UNIQUE (`about`, `contact`, `privacy`, `terms`, or custom) · `slug` VARCHAR(190) UNIQUE · `type` ENUM('system','custom') (system pages cannot be deleted) · `title` · `body` LONGTEXT (Markdown, raw HTML disabled, D48) · `translations` JSON null (`{"ar":{"title","body"}}`) · `status` ENUM('draft','published') · `seo_title`, `seo_description` null · `published_at` · `updated_by` FK.
### faqs [new, 8, #40]
`question` · `answer` TEXT · `translations` JSON null · `category` VARCHAR(50) null · `sort_order` SMALLINT · `is_active` · `updated_by` FK. Index (is_active,sort_order).
### banners [new, 8, #40]
`type` ENUM('banner','promo') · `title` · `translations` JSON null · `image_disk` ('public') · `image_path` · `alt_text` null · `link_url` VARCHAR(500) null (validated: https or site-relative) · `placement` VARCHAR(30) · `starts_at`, `ends_at` null · `sort_order` · `is_active` · `created_by` FK. Index (placement,is_active,starts_at,ends_at). Images pass through `ImageProcessor`.
### contact_messages [new, 8, #40] — implemented 2026-12-10 (adds `phone` VARCHAR(32) null: the website form asks for a mobile)
`name` · `email` · `subject` null · `message` TEXT (max 2000) · `user_id` FK null · `status` ENUM('new','read','replied','spam') · `handled_by` FK null · `handled_at` · `ip_address` VARCHAR(45). Index (status,created_at). Public form is throttled and has a honeypot field.

### campaigns [new, 8, #41] — implemented 2026-12-10 (with `properties.featured_until` / `featured_campaign_id`; Stage R R6 moved the placement columns to `rental_listings` and dropped `properties.is_featured`, `featured_at`, `featured_until`, `featured_campaign_id`)
`name` · `description` TEXT null · `type` ENUM('discount','featured','announcement') · `status` ENUM('draft','scheduled','active','ended','cancelled') · `starts_at`, `ends_at` · `created_by` FK. Index (status,starts_at).
### coupons [new, 8, #42] — implemented 2026-12-10 (with `coupon_redemptions` and `commissions.coupon_id/discount_amount`). Stage R R8 (migration `2026_12_27_145608_move_coupons_to_subscriptions`): coupons discount subscription requests (D91)
`code` VARCHAR(40) UNIQUE · `campaign_id` FK null · `discount_type` ENUM('fixed','percent') · `value` DECIMAL(14,3) · `currency_code` CHAR(3) null (fixed only) · `target` ENUM('subscription') default 'subscription' (**Stage R R8, D91**; was `commission`) · `applies_months` TINYINT UNSIGNED default 1 (**R8**: monthly payments discounted per redemption, 1–12) · `max_redemptions` INT null · `per_user_limit` SMALLINT null · `redemptions_count` INT UNSIGNED default 0 (updated under a row lock) · `valid_from`, `valid_until` null · `status` ENUM('active','disabled') · `source` ENUM('manual','referral') · `issued_to_user_id` FK null · `created_by` FK.
### coupon_redemptions [new, 8, #42]
`coupon_id` FK RESTRICT · `user_id` FK · ~~`commission_id` FK RESTRICT UNIQUE~~ (dropped in Stage R R4) · **`subscription_request_id` FK subscription_requests RESTRICT null UNIQUE** (R8; null only on commission-era rows) · **`month_number` TINYINT UNSIGNED default 1** (R8; month within the run, month 1 = a redemption) · `discount_amount` DECIMAL(14,3) · `currency_code` · `created_at`. Index (coupon_id,user_id). A rejected or cancelled request's row is deleted (no money was paid).
### referral_codes / referrals [new, 8, #43] — implemented 2026-12-10; paused by setting `referral.enabled` = false in Stage R R4 (D91) (adds `referrals.qualifying_rental_id` FK rentals null; `rejection_reason` VARCHAR(100))
`referral_codes`: `user_id` FK UNIQUE · `code` VARCHAR(20) UNIQUE · `is_active`. `referrals`: `referrer_id` FK · `referred_user_id` FK **UNIQUE** (referred once) · `referral_code_id` FK · `status` ENUM('pending','qualified','rewarded','rejected') · `qualified_at` · `reward_coupon_id` FK null · `rejection_reason` null. Qualifying event comes from a setting (unset until answered); self-referral is rejected.

### plans [new, Stage R R5, migration `2026_12_27_141431_create_subscription_tables` (D92)]
`key` VARCHAR(30) UNIQUE (immutable) · `name_en`, `name_ar` VARCHAR(100) · `price_amount` DECIMAL(14,3) (monthly; 0 = free) · `currency_code` FK currencies RESTRICT · `listings_limit` SMALLINT UNSIGNED (pending-review + published listings) · `featured_credits` SMALLINT UNSIGNED (per cycle, used in R6) · `priority_tier` TINYINT UNSIGNED (search order, R6) · `stats_level` ENUM('none','basic','detailed','advanced') (R7) · `support_level` ENUM('normal','priority','premium') (R7) · `listing_duration_days` SMALLINT UNSIGNED null (Free: 120; null = no expiry) · `is_default` BOOL (exactly one, free and active; enforced in code) · `is_active` BOOL · `sort_order` · timestamps; index (is_active,sort_order). No delete (deactivate). Seeded by `PlanSeeder` (`firstOrCreate` by key) in every environment.

### subscription_requests [new, Stage R R5 (D90)]
`user_id` FK users RESTRICT · `plan_id` FK plans RESTRICT · `kind` ENUM('new','renewal','upgrade','downgrade') (server-derived) · `amount` DECIMAL(14,3) (server-computed; upgrade = prorated difference) · `currency_code` FK · **`coupon_id` FK coupons null RESTRICT, `discount_amount` DECIMAL(14,3) default 0** (R8, D91: `amount` is the amount to pay after the coupon; gross = amount + discount) · `payment_method` VARCHAR(50) · `payment_reference` VARCHAR(100) · receipt: `disk`, `path` (`subscription-receipts/{user}/{uuid}.{ext}` on the private disk, never served), `original_name`, `mime_type`, `size_bytes`, `sha256` · `status` ENUM('pending','approved','rejected','cancelled') · `reviewed_by` FK users null SET NULL · `reviewed_at` · `rejection_reason` VARCHAR(500) null · `subscription_id` FK subscriptions null SET NULL · timestamps · `pending_user_id` generated (= `user_id` while `pending`) **UNIQUE**: one pending request per advertiser. Indexes (status,created_at), (user_id,status), (status,reviewed_at). Receipts are kept like verification documents (not deletable by hand; listed in the admin file catalog as `subscription_receipt`).

### subscriptions [new, Stage R R5 (D92, D98)]
One row per paid subscription run: `user_id` FK users RESTRICT · `plan_id` FK plans RESTRICT (current plan) · `status` ENUM('active','grace','ended') · `starts_at`, `ends_at` (30-day cycles; renewals extend `ends_at`) · `grace_ends_at` null · `ended_at` null · `next_plan_id` FK plans null (scheduled downgrade, applied at `ends_at`) · `keep_listing_id` FK rental_listings null SET NULL (kept published when the plan ends) · `activated_by_request_id` FK subscription_requests null · `reminded_at` null (one reminder per cycle) · timestamps · `open_user_id` generated (= `user_id` while `active` or `grace`) **UNIQUE**: one open subscription per advertiser. Indexes (status,ends_at), (status,grace_ends_at), (user_id,status). Free advertisers have no row: their plan is the default plan.

### listing_view_visits [new, Stage R R7, migration `2026_12_27_144553_create_listing_statistics_and_support_priority` (D96)]
Dedupe of listing views: `listing_id` FK rental_listings CASCADE · `visitor_key` CHAR(64) = HMAC-SHA256 (app key) of `u:<user id>` or `v:<random first-party cookie id>` — **never an IP** · `view_date` DATE · `created_at`. UNIQUE (listing_id, visitor_key, view_date); index (view_date). Rows of past days are deleted daily by `listing-views:prune`.

### listing_daily_stats [new, Stage R R7 (D96)]
`listing_id` FK rental_listings CASCADE · `date` DATE · `views` INT UNSIGNED default 0. UNIQUE (listing_id, date); index (date). Days older than `retention.listing_views_days` (default 365) are deleted by `listing-views:prune` (daily 02:50). Favorites and requests are counted from `favorites`, `bookings`, `viewing_appointments` and `conversations` (`created_at`).

### listing_feature_uses [new, Stage R R6, migration `2026_12_27_143239_move_featured_placement_to_listings` (D94)]
One plan credit spent: `subscription_id` FK subscriptions RESTRICT · `listing_id` FK rental_listings CASCADE · `user_id` FK users RESTRICT · `starts_at`, `ends_at` (7 days) · timestamps. Index (subscription_id, created_at). Credits used in a cycle = rows of the subscription created since the cycle start.

### Framework tables
`personal_access_tokens`, `sessions`, `password_reset_tokens`, `jobs`, `failed_jobs`, `job_batches`, `cache`, `cache_locks`. The queue worker and scheduler are required from Phase 5 (see `DEPLOYMENT.md`).

## 4. Status state machines

All transitions run in a transaction with `lockForUpdate()`, re-validate, write `status_histories` (actor null = system) and dispatch events after commit. Illegal transitions return `422 invalid_transition`.

### 4.1 Listing (unchanged except the new guards)
`draft → pending_review` (owner; property must be `approved`, rentable active and matching `rental_mode`) · `pending_review → published | rejected` (admin with `listings.moderate`) · `rejected → draft` (owner edits) · `published ⇄ paused` (owner; admin may force-pause = suspension recorded; **system** pauses on rental creation, property de-approval or archive) · `draft|rejected|paused|published → archived` (owner/admin; terminal).
Editing a published listing: changes to price, period, availability dates, description/title are allowed and logged; changes to the rentable or images count toward re-review only if setting `listing.reedit_requires_review` is on (default **off**, D11). A listing resumed by the owner while its rentable is Reserved/Occupied is refused (`422 rentable_unavailable`).

### 4.2 Booking and rental
**Booking:** `pending → accepted | rejected` (owner, or admin with `bookings.manage`) · `pending|accepted → cancelled` (student; owner may cancel an accepted one; admin; system on expiry with `cancel_reason_code = expired`, or when the rentable is taken) · `accepted → completed` (owner or admin; **creates the rental**). Terminal: rejected, cancelled, completed. Accepting is intent only (D8 kept at this step).
**Completion transaction (D28, lock order D51):** lock unit → room/bed → listing → booking; verify the booking is `accepted`, the listing `published`, the rentable Available; insert the rental (price snapshot; `upcoming`, or `active` if `start_date` ≤ today); system-cancel other `pending|accepted` bookings for the rentable (`rentable_taken`); system-pause the listing; generate the payment schedule and commissions (if configured); histories and events after commit. A duplicate-key error on the rentals generated-column UNIQUE means a concurrent completion won → `409 rentable_occupied`.
**Rental:** `upcoming → active` (daily job at `start_date`, or at creation) · `active → ended` (job at `end_date`, or early checkout by owner/admin) · `upcoming|active → cancelled` (reason code required; who may cancel: Q24) . Terminal: ended, cancelled. On cancel, not-yet-due unpaid payments become `cancelled`; overdue ones and commissions remain for settlement. The listing stays paused until the owner resumes it.

### 4.3 Rent payment
`due → pending_confirmation` (student reports paid) · `due|overdue|pending_confirmation → paid` (owner confirms, or admin records) · `pending_confirmation → due` (owner/admin rejects the report with a note) · `due → overdue` (scheduled job: `due_date` < today in `general.timezone` + `rental.overdue_grace_days`; idempotent, chunked) · `due|overdue → cancelled` (owner/admin with reason, or system on rental cancellation for not-yet-due rows). Terminal: paid, cancelled. `collected_via_platform` can only be true when set by staff with `payments.record_platform`.

### ~~4.4 Commission~~ (removed in Stage R R4, D89)
`due → collected` (staff with `commissions.manage`) · `due → waived` (staff, reason required). Terminal: collected, waived. While `due`, the amount may be corrected by staff with a note (audited).

### ~~4.5 Refund~~ (removed in Stage R R4, D89)
`requested → approved | rejected` (staff with `refunds.manage`; the student requests only for platform-collected payments) · `approved → processed` (staff records the manual hand-back). Terminal: rejected, processed.

### 4.6 Appointment (unchanged)
`proposed → confirmed` (the *other* party than the proposer) · `proposed|confirmed → cancelled` (either party) · `confirmed → completed | no_show` (owner, after `starts_at`).

### 4.7 Property approval, derived property status, availability
**Approval:** `pending → approved | rejected` (`properties.approve`; rejection needs a reason) · `rejected → pending` (owner resubmits after editing) · `approved → rejected` (revocation with reason; system-pauses non-terminal listings) · `approved → pending` only if `property.reedit_requires_review` is on and a sensitive field changed (Q30). History uses `subject_type = property_approval`.
**Derived property status** (never stored; Stage R R3): archived → **Inactive**; else at least one Available rentable → **Available**; none → **Rented**. (Pending/Rejected came from the dropped property approval, D103.)
**Rentable state:** Occupied (rental `active`) · Reserved (rental `upcoming`) · Available (neither; rentable, unit, property active; property approved). **Unit state:** `whole_unit` = its own state; `per_room`/`per_bed` = Available if ≥1 rentable Available, else Reserved if any Reserved, else Occupied; counts are returned (`rentables_total/available/reserved/occupied`, `occupants`, `capacity`).

### 4.8 User status (D36)
`active` ⇄ `suspended` (`users.manage`, reason; revokes tokens) · `active|suspended → blocked` (`users.block`, reason, permanent; email stays reserved) · `blocked → suspended` (`users.block` only) · `pending → active` (admin-created: user sets a password through the emailed link; or admin approval when `registration.requires_approval`) · `deactivated` legacy: behaves like `suspended`; admin can move it to `active`.

### 4.9 Maintenance request
`pending → in_progress | rejected` · `in_progress → resolved | rejected` (owner, the assignee, or staff with `maintenance.manage`; rejection needs a reason, resolution a note). Assignment is allowed in `pending|in_progress` (`maintenance.assign`). Terminal: resolved, rejected (the student opens a new request to reopen).

### 4.10 Support case (ticket / complaint / dispute)
`open → in_progress` (assignment or first staff action) · `in_progress → resolved` (resolution note; required for disputes) · `resolved → in_progress` (reopened by the opener or staff) · `open|in_progress|resolved → closed` (staff; terminal). Internal notes do not change status.

### 4.11 Review
`published ⇄ hidden` (moderator, reason required to hide) · `published|hidden → deleted` (soft delete by the author or a moderator; row kept). The author may edit a published review (edits logged). Reported reviews arrive through `abuse_reports`.

### 4.12 Verification, export, broadcast
**Verification:** `pending → approved | rejected | needs_info`; `needs_info → pending` (resubmission). **Export:** `queued → processing → ready | failed`; `ready → expired` (job). **Broadcast:** `draft → scheduled|queued → sending → sent | failed`; `draft|scheduled → cancelled`.

## 5. Business invariants (checked in code and, where possible, in DB)
- A rentable has at most one non-terminal listing (DB unique, three generated columns) and at most one non-terminal rental (DB unique).
- A listing's rentable type matches its unit's `rental_mode`; `rental_mode` cannot change while anything on the unit is non-terminal (service, unit row lock).
- Only `published` listings whose rentable is Available, whose unit/room/bed/property are `active`, whose property is `approved` and not soft-deleted, and whose owner is `active`, appear publicly.
- `price_amount > 0`; `available_until ≥ available_from`; `deposit` uses the listing currency; rental end ≥ start.
- A booking can only be created for a `published` listing by an `active` student (with a complete student profile when `booking.require_student_profile` is on); student ≠ listing owner; one active booking per student/listing (DB unique).
- A rental exists only for a completed booking (`booking_id` UNIQUE); price/currency/period are snapshots and never change.
- `rent_payments.currency_code` equals the rental's; `collected_via_platform = 1` only via `payments.record_platform`; refunds only on such payments and Σ non-rejected refunds ≤ payment amount (service, payment row lock).
- One commission per (rental, payer type); none is generated while `commission.*` is unset; amounts are never summed across currencies.
- A review needs a rental linking author and subject; one review per (author, rental, subject).
- A maintenance requester is the rental's student; a dispute's parties are that rental's student and owner.
- Appointment `ends_at > starts_at`, in the future when created; two `confirmed` appointments for the same rentable cannot overlap (service, under lock).
- Message sender must be a current participant. At most one cover image per property (DB unique).
- Private files are never reachable by URL; every download goes through an authorized endpoint.
- A user with non-terminal bookings, rentals, disputes or unpaid platform commissions cannot be deleted (`409 user_has_active_obligations`). The last `platform_owner` cannot be removed.

## 6. Concurrency
- **Global lock order (D51):** property → unit → room → bed → listing → booking → rental → payment/commission. Any transaction touching several of these locks them in this order.
- **Listing/booking status changes:** `DB::transaction`, `lockForUpdate()` the row, re-validate, write status + `status_histories`, dispatch events after commit.
- **Creating a booking:** lock listing → verify `published` and Available → insert; the generated-column UNIQUE is the final guard; map the duplicate-key error to `409 duplicate_active_booking`.
- **Accepting a booking:** intent only; no auto-reject, no unpublish.
- **Completing a booking:** §4.2; two owners/admins completing different bookings for the same rentable collide on the rentals UNIQUE → loser gets `409 rentable_occupied` and its transaction rolls back.
- **Changing `rental_mode`:** lock the unit row first, then check listings/bookings/rentals of the unit, its rooms and beds.
- **Payments/refunds:** lock the payment row; compute Σ refunds under that lock. Schedule generation is idempotent (UNIQUE `rental_id, kind, period_start`); commission generation is idempotent (UNIQUE `rental_id, payer_type`).
- **Scheduled jobs** (overdue, rental activation/ending, booking expiry, featured expiry, export expiry, retention pruning) are idempotent, chunked, and write histories with a null actor; two overlapping runs must not double-apply (conditional `UPDATE ... WHERE status = ...`).
- **Coupon redemption:** lock the coupon row, check limits, insert the redemption (UNIQUE `commission_id`), bump `redemptions_count`.
- **Exports:** a queued job per request; row limits and chunked reads; the file is written to a temp name and moved when complete.
- **Appointment overlap / image reorder:** unchanged (lock the rentable's unit rows; single transaction for `sort_order`).

## 7. Index summary for common queries
Public search: `rental_listings (status, published_at)`, `(status, rental_period, price_amount)`, `(rentable_type, rentable_id)`; `property_units (bedrooms)`, `(bathrooms)`; `properties (location_id)`, `(latitude, longitude)`, `(is_featured)`; amenity filter via pivot PKs plus reverse index `(amenity_id, property_id)` / `(amenity_id, unit_id)`.
Dashboards: `bookings (tenant_id,status,created_at)`, `(rental_listing_id,status)`; `rentals (owner_id,status)`, `(student_id,status)`, `(status,start_date/end_date)`; `rent_payments (status,due_date)`; `commissions (status,due_date)`; `properties (landlord_id,status)`; `favorites (user_id)`; `messages (conversation_id,id)`.
Admin queues: `maintenance_requests (status,created_at)`, `support_cases (type,status,created_at)`, `abuse_reports (status,created_at)`, `verification_requests (status,created_at)`.
Analytics are live aggregate queries over these indexes plus a short cache (D53); add a snapshot table only after profiling.

## 8. Future tables (NOT planned; proposals only)
| Table | Purpose | Impact |
|---|---|---|
| `leases`/e-signature tables | digitally signed agreements | would extend `rental_contracts`; provider decision |
| `payment_gateway_*` | online payments | needs provider choice (Q19); keep apart from the rental flow |
| `subscriptions`, `plans` | owner plans | revenue model is commission (Q1 answered); only if the model changes |
| `agency_accounts`, `agency_members`, `property_memberships` | organizations/co-owners | replaces direct `landlord_id` checks inside one policy helper |
| `saved_searches` | engagement | independent of core |
| `rental_occupants` | co-occupants with accounts | Q22 |
| `stored_files` | unified file registry | only if quotas or cross-store search are needed (D47) |
| `daily_stats` | dashboard snapshots | only after profiling (D53) |

## 9. Migration register

Numbers are **identifiers**: the original numbers 1–18 are kept (nothing is renumbered), new migrations continue from 19. From the compatibility batch on, **execution order is by phase**, not by number. Statuses were **verified against the code on 2026-11-14**.

| # | Migration | Phase | Status |
|---|---|---|---|
| 1 | framework tables (users, sessions, password reset, jobs, cache); `personal_access_tokens` is a separate file (#17 part) | 1–2 | done (verified) |
| 2 | Spatie permission tables | 2 | done |
| 3 | `landlord_profiles` | 2 | done |
| 4 | `currencies` | 3a | done |
| 5 | `locations` | 3a | done |
| 6 | `property_types`, `amenities` | 3a | done |
| 7 | `properties` | 3b | done |
| 8 | `property_units` | 3b | done |
| 9 | `property_amenities`, `unit_amenities` | 3b | done |
| 10 | `rental_listings` (**rentable-based definition, §3**) | 3d | implemented; migration/rollback commands owner-confirmed; runs **after** #19–#23 and #15/#18a/#18b |
| 11 | `property_images` | 3c | done (ran without #10) |
| 12 | `favorites` | 5 | planned |
| 13 | `bookings` (was `rental_requests`) | 5 | planned |
| 14 | `viewing_appointments` | 5 | planned |
| 15 | `status_histories` | **3d** (moved earlier; introduced with C) | implemented; SQLite migration and feature tests pass |
| 16 | `conversations`, `conversation_participants`, `messages` | 6 | implemented 2026-11-29 (6.1-A, rewritten to match §3); `migrate:fresh` run pending on the owner's MySQL |
| 17 | `notifications` (5); `personal_access_tokens` | 5; 2 | planned; tokens done |
| 18 | split: **18a `settings`, 18b `audit_logs`** (3d, moved earlier); **18c `abuse_reports`** (6, was `reports`) | 3d / 6 | 18a/18b implemented; migration/rollback owner-confirmed; 18c implemented 2026-12-02, owner migration/test run pending |
| 19 | `users.status` ENUM + `pending`, `blocked` (appended); rollback remaps them to `suspended` first | C | implemented; migration/rollback commands owner-confirmed |
| 20 | `properties` + `approval_status`, `approval_*`, `is_featured`, `featured_at`; existing rows default to `approved` (D56) | C | implemented; migration/rollback commands owner-confirmed |
| 21 | `property_units` + `rental_mode` | C | implemented; migration/rollback commands owner-confirmed |
| 22 | `rooms` | C | implemented; migration/rollback commands owner-confirmed |
| 23 | `beds` | C | implemented; migration/rollback commands owner-confirmed |
| 24 | `universities`, `faculties` | 3e | implemented; migration/rollback commands owner-confirmed |
| 25 | `student_profiles` | 3e | implemented; migration/rollback commands owner-confirmed |
| 26 | `nearby_places`, `property_nearby_places` | 3e | implemented; migration/rollback commands owner-confirmed |
| 27 | `rentals` | 5 | planned |
| 28 | `rental_contracts` | 5 | planned |
| 29 | `rent_payments` | 5 | planned |
| 30 | `commissions` | 5 | planned |
| 31 | `refunds` | 5 | planned |
| 32 | `reviews` | 6 | implemented and owner migration/test verification passed 2026-12-03 |
| 33 | `maintenance_requests`, `maintenance_comments`, `maintenance_attachments` | 6 | implemented and owner migration/test verification passed 2026-12-03 |
| 34 | `support_cases`, `support_case_messages`, `support_case_attachments` | 6 | implemented 2026-12-03; owner migration/test verification passed |
| 35 | `notification_templates`, `notification_broadcasts`, `notification_deliveries` | 6 | planned |
| 36 | `device_tokens` | 6 | planned |
| 37 | `login_history`, `user_activities` | 7 | done (2026-12-09, 7.2-D) |
| 38 | `verification_requests`, `verification_documents` | 7 | done (2026-12-09, 7.2-E) |
| 39 | `report_exports` | 7 | **implemented 2026-12-10** (`2026_12_09_225111_create_report_exports_table`) |
| 40 | `cms_pages`, `faqs`, `banners`, `contact_messages` | 8 | planned |
| 41 | `campaigns` | 8 | planned |
| 42 | `coupons`, `coupon_redemptions` | 8 | planned |
| 43 | `referral_codes`, `referrals` | 8 | planned |
| 44 | additive: `commissions.coupon_id/discount_amount`, `properties.featured_until/featured_campaign_id` | 8 | planned |
| 45 | `users.anonymized_at` | 7 | done (2026-12-09, 7.2-C) |
| R5 | `plans`, `subscription_requests`, `subscriptions`, `rental_listings.plan_paused_at` | Stage R R5 | **implemented 2026-12-27** (`2026_12_27_141431_create_subscription_tables`) |
| R6 | `rental_listings.featured_*`, `priority_tier`, `listing_feature_uses`; drops the property featured columns | Stage R R6 | **implemented 2026-12-27** (`2026_12_27_143239_move_featured_placement_to_listings`) |
| R7 | `listing_view_visits`, `listing_daily_stats`, `support_cases.priority`; setting `retention.listing_views_days` | Stage R R7 | **implemented 2026-12-27** (`2026_12_27_144553_create_listing_statistics_and_support_priority`) |
| R8 | `coupons.target` = subscription, `coupons.applies_months`, `coupon_redemptions.subscription_request_id/month_number`, `subscription_requests.coupon_id/discount_amount` | Stage R R8 | **implemented 2026-12-27** (`2026_12_27_145608_move_coupons_to_subscriptions`) |
| D111 | `rental_listings.contact_phone`, `rental_listings.contact_whatsapp` | owner request 2026-12-30 | **implemented 2026-12-30** (`2026_12_30_145745_add_contact_numbers_to_rental_listings`) |
| D114 | `properties.custom_amenities` | owner request 2026-12-31 | **implemented 2026-12-31** (`2026_12_31_144140_add_custom_amenities_to_properties_table`) |

**Execution order:** done (1–9, 11) → C: 19, 20, 21, 22, 23 → 3d: 15, 18b, 18a, 10 → 3e: 24, 25, 26 → 5: 12, 13, 14, 17(notifications), 27–31 → 6: 16, 18c, 32–36 → 7: 37, 38, 39, 45 → 8: 40–44.
No circular dependencies: every FK points to a table executed earlier; polymorphic references have no FK. Forward references are avoided by adding late columns in separate migrations (#44). Migrations are append-only once shared; fix mistakes with new migrations. Each migration is tested on MySQL 8 and SQLite, including rollback and re-migrate.

## 10. Seed strategy
- **Always (all envs):** roles & permissions (incl. staff roles), `currencies` (supported list TBD, Q2), `property_types` (student-housing set D58), `amenities`, initial `locations` for launch areas (TBD, Q3), `universities`/`faculties` (TBD), system `notification_templates` (EN/AR text TBD), system `cms_pages` placeholders, the settings registry defaults (no business values).
- **Local/dev only:** one `platform_owner`, one staff user per staff role, owner, student with documented dev-only passwords; demo properties/units/rooms/beds/listings/bookings/rentals via factories.
- **Production:** the first platform owner is created with an artisan command (`app:create-admin`), never a seeder with a default password.
