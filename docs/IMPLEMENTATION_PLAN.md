# Implementation Plan

Status legend: `[ ]` not started · `[-]` in progress · `[x]` completed · `[!]` blocked.
A task is `[x]` only when implementation, validation, authorization, tests, docs, and acceptance criteria are all addressed. Current state: **Phases 1, 2 (one task still `[-]`), 3a, 3b and 3c are implemented; everything else is `[ ]`.** Re-planned for the student-housing product (see `GAP_ANALYSIS.md`, decisions D23–D53); no implemented item below was edited or un-checked. Implementation status is docs-reported and unverified against the code (the code was not available for the re-plan).

Phase order: P1 · P2 · P3a–c (done) → **C compatibility batch** → **3d** listings (+ settings, audit logs, status histories) → **3e** universities/faculties/nearby/categories → **4** public site → **5** bookings → rentals → payments/commissions → **6** notifications/messaging/reviews/support/maintenance → **7** full admin dashboard, reports/export, admin staff → **8** CMS + marketing → **9** hardening/launch.
Every task below lists acceptance criteria (**AC**) and tests (**T**). Definition of done for every task: validation, authorization (policy + permission), mass-assignment guard, audit log for admin/sensitive actions, API spec + OpenAPI export + docs updated, migrations run and roll back on MySQL 8 **and** SQLite, mutation-checked security tests.

## Phase 1: Foundation and setup
Depends on: nothing.
- [x] Scaffold Laravel in `backend/` (latest stable compatible with installed PHP); configure MySQL, `.env.example`
- [x] Scaffold Next.js (App Router, TS, Tailwind) in `website/`; `.env.example`
- [x] `/api/v1` route file, request-id middleware, consistent error/pagination format (see API spec)
- [x] Sanctum + CORS + session config per `ARCHITECTURE.md §4` (chosen topology recorded)
- [x] Pest, Pint, ESLint, Prettier, Vitest, Playwright baseline; CI workflow running them
- [x] OpenAPI generation setup (e.g. Scribe or l5-swagger; choose one and record in decisions)
- [x] Health endpoint `GET /api/v1/health`

Acceptance: both apps boot; `php artisan migrate` works on MySQL; one passing Pest and one Vitest test; error format verified by test.
DoD: docs updated; CI green; no secrets committed.

## Phase 2: Users, roles, permissions
Depends on: P1.
- [x] Migrations: users, Spatie tables, landlord_profiles
- [x] Register (tenant/landlord only), login, logout, `me`, email verify, password reset, token endpoint
- [x] Active-user middleware; rate limits on auth routes
- [x] Role/permission seeders; dev accounts; `app:create-admin`
- [x] Next.js auth pages (login, register, forgot/reset password, verify email), server session helper, role-based dashboard guards and redirects
- [-] Email links (password reset, verification) point to the website, not the API (`AppServiceProvider`; `EmailLinksTest` written but **not yet run**; run `php artisan test`)
Tests: auth flows, suspended user blocked, privilege escalation via payload rejected, wrong-role 403s.
Acceptance: all negative scenarios 5, 7, 9 from `ROLES_AND_PERMISSIONS.md` pass (covered by `RolesAndPermissionsNegativeScenariosTest`).
Phase 2 is closed once `EmailLinksTest` passes locally and login → dashboard is checked manually against a running API.

## Phase 3: Locations, properties, units, listings
Depends on: P2. Delivered in batches: **3a** reference data (done) · **3b** properties & units (done) · **3c** images (done) · **C** compatibility batch (new) · **3d** listings workflow & public listing query · **3e** universities, faculties, nearby places, categories.

**Batch 3c: property images** (done)
- [x] `property_images` migration (single-cover guard in the database), `PropertyImage` model, `config/media.php`
- [x] `ImageProcessor` (GD): real-format check, size/pixel limits, EXIF orientation, metadata stripping by re-encoding, downscale
- [x] `PropertyImageService`: all-or-nothing upload, per-property limit under a row lock, reorder, cover, delete with promotion and post-commit file removal
- [x] Endpoints: list, upload, reorder, update alt text/unit, set cover, delete; archived property blocks changes; upload throttle 20/min
- [x] Tests: security (non-images, SVG/GIF/PDF, polyglot, GPS marker, bomb header), limits, ordering, cover invariant at DB level, IDOR (incl. image of another property), mutation-checked
- [x] Verified on MySQL 8.0: `migrate:fresh --seed`, rollback/re-migrate, and the full Pest suite (101 tests) pass; CI runs migrations + Pest on MySQL
- [ ] Thumbnails / extra sizes and `srcset` (future, when the public site needs them)
- [ ] Orphan-file cleanup command for crashed uploads (future; low risk because files are deleted when the transaction fails)

**Batch 3b: properties and units** (done)
- [x] Migrations: properties, property_units, property_amenities, unit_amenities; models, enums, factories
- [x] Landlord CRUD for properties and units (archive/restore instead of delete), amenities sync, validation, write rate limit (30/min)
- [x] Ownership: `PropertyPolicy::manage` (single rule) + ownership-scoped route binding (not-yours = 404); admin read-only view with `properties.view_all`
- [x] Tests: scenario 1 (IDOR) on every property/unit operation, role/401/403 matrix, suspended user, mass assignment, defaults
- [ ] Archiving a property must also pause/archive its active listings, and archiving a unit (and, new, a room or bed) must be blocked while it has a non-terminal listing or rental (**Phase 3d, task 3d.4**)
- [ ] Public exposure of properties only through published listings (**Phase 3d, task 3d.7**)

**Batch 3a: reference data**
- [x] Migrations: currencies, locations, property_types, amenities; models, `LocationType` enum, factories
- [x] Public read endpoints with filters, pagination, `Accept-Language` localization
- [x] Admin management endpoints (permission-gated; deactivate instead of delete); granular-permission tests
- [x] Seeders: baseline currencies/property types/amenities (idempotent), demo locations (dev only)
- [ ] Audit-log entries for admin catalog changes (waits for the `audit_logs` table, **now Phase 3d, task 3d.2**)
- [x] Deactivating reference data never cascades; new property assignments must be active while existing references are kept (tested in 3b)

**Batch C: compatibility batch (additive changes to 3b; small, run before 3d)**
Depends on: 3b, 3c. Every change is a new migration; no existing migration is edited. Run the full Pest and Vitest suites after each task; the failures observed are the authoritative list of tests to change (the lists below are expectations, **unverified**).
- [ ] C.1 Migration #19: `users.status` gains `pending`, `blocked` (appended); `UserStatus` enum cases; active-user middleware branches (`account_blocked`, `account_pending`); status history rows. **AC:** blocked → 403 `account_blocked`, pending reaches only `/me`/profile/verification routes, suspended/deactivated unchanged; registration still creates `active`; migration + rollback pass on MySQL and SQLite. **T:** new status matrix tests; scenario 24; existing suspended-user tests unchanged.
- [ ] C.2 Migration #21: `property_units.rental_mode` (default `whole_unit`); enum `RentalMode`; unit create/update accepts it; resources expose it. **AC:** existing units read as `whole_unit`; invalid value 422. **T:** unit resource/validation tests.
- [ ] C.3 Migrations #22, #23: `rooms`, `beds`; models, factories, `RoomPolicy`/`BedPolicy` delegating to `PropertyPolicy::manage`; owner endpoints (list/create/update/archive/restore) with ownership-scoped bindings (`landlordRoom`, `landlordBed`). **AC:** not-yours = 404 on every room/bed operation; archived unit/room blocks writes (`422 unit_archived`); names/labels unique per parent. **T:** scenario 1 repeated for rooms and beds; role/401/403 matrix; defaults; mass assignment.
- [ ] C.4 Migration #20: `properties.approval_status` (+reviewer fields), `is_featured`, `featured_at`; backfill existing rows to `approved`; new owner rows `pending`; factories default `approved` with `pending()`/`rejected()` states. **AC:** payload attempts to set them are ignored; existing data unchanged. **T:** mass-assignment extension; backfill test (rows created before the migration read `approved`).
- [ ] C.5 `PropertyApprovalService` + endpoints: `POST /admin/properties/{id}/approve|reject|revoke`, `POST /landlord/properties/{id}/resubmit`, feature/unfeature. **AC:** state machine `DATABASE.md §4.7`; reject needs reason; histories (`property_approval`) written; audit pending until 3d (written once `audit_logs` exists: add the call in 3d.2). **T:** illegal transitions 422; permission gating (`properties.approve`, `properties.feature`); scenario 21 (the listing part lands in 3d).
- [ ] C.6 Permissions seeder (idempotent): new names for properties/units/occupancy, `users.*` additions, staff roles skeleton (`support_agent`, `moderator`, `finance`, `content_manager`), `requests.view_all` kept as alias. **AC:** `platform_owner` has all; a role with only `properties.manage` can write properties and nothing else. **T:** granular-permission tests extended.
- [ ] C.7 Extend `PropertyPolicy::manage` **in one place**: owner OR `properties.manage`; admin property routes (`POST/PUT/PATCH/DELETE /admin/properties…`, admin units/rooms/beds, admin images) using an unscoped binding; derived `display_status` in resources; admin list filters. **AC:** landlord routes still 404 for not-yours and 403 for admins (role check first); admin routes 403 without the permission. **T:** admin CRUD matrix; images through admin; scenario 1 unchanged.
- [ ] C.8 Frontend labels Student/Owner (register form, nav, dashboards); route folders unchanged. **AC:** no key renamed. **T:** update Vitest assertions on label text.
- [ ] C.9 Docs/OpenAPI regenerated; `GAP_ANALYSIS.md` code-verification checklist (section 4) completed against the repo and corrected.

Existing tests expected to change in batch C (confirm by running the suites; names unknown because the code was unavailable):
| Area (3b/2) | Why it changes |
|---|---|
| tests asserting property/unit **defaults** | new columns (`approval_status`, `is_featured`, `rental_mode`) appear in defaults |
| tests asserting an **exact JSON shape** of property/unit resources (landlord and admin) | additive fields (`approval_status`, `is_featured`, `display_status`, `rental_mode`) |
| tests asserting **admins cannot write properties** (route absent → 404/405, or policy `manage` false for admin) | D31 widens `PropertyPolicy::manage`; they flip to 403 without permission / 2xx with `properties.manage` |
| **mass-assignment** tests | extend payloads with `approval_status`, `is_featured` |
| tests hard-coding the **permission or role list**, or the `users.status` values | new permissions, staff roles, two new statuses |
| Vitest tests asserting **"Tenant"/"Landlord"** labels | labels become Student/Owner |
| Unchanged and must stay green: `RolesAndPermissionsNegativeScenariosTest` (scenarios 5, 7, 9), scenario 1 on every 3b operation, 3c image tests | |


**Batch 3d: listings workflow and public listing query (rentable-based)**
Depends on: C. Foundations first (settings, audit and history are needed by the workflow and by later money rules).
- [ ] 3d.1 Migration #15 `status_histories` (+ morph aliases) and `StatusHistory` recorder. **AC:** append-only; actor null = system. **T:** write/read, no update/delete path.
- [ ] 3d.2 Migration #18b `audit_logs` + `AuditLogger`; wire existing admin catalog changes (closes the 3a open item) and the C.5 approval actions. **AC:** no passwords/tokens in values; `request_id` stored. **T:** audit entry on each admin mutation; viewer `GET /admin/audit-logs` (`audit_logs.view`).
- [ ] 3d.3 Migration #18a `settings` + typed `SettingsRegistry` (keys in `DATABASE.md §3`), `GET/PUT /admin/settings`, `GET /settings/public`, commission/security groups behind their own permissions. **AC:** unknown key 422; unset values documented fallbacks; changes audited. **T:** validation per type, permission split, public whitelist.
- [ ] 3d.4 Migration #10 `rental_listings` (rentable + three generated columns) + `ListingWorkflowService` (state machine `§4.1`), listing CRUD for owners (`POST /landlord/listings`…), submit rules (approved property, active rentable, matching mode, ≥1 image), property/unit/room/bed archive guards (the open 3b items), de-approval/archive pauses listings. **AC:** one non-terminal listing per rentable enforced by the database (test via raw insert); mode mismatch 422; checked on MySQL for error 1215 (no FK on generated-column base columns). **T:** state machine incl. illegal transitions; scenarios 12, 21, 22 (listing part); IDOR on listings; concurrency duplicate insert.
- [ ] 3d.5 Admin moderation: pending queue, approve/reject/suspend/restore. **AC:** reason required on reject/suspend; histories + audit. **T:** scenarios 6, 12; permission gating.
- [ ] 3d.6 `ListingSearch` query class and `GET /listings`, `GET /listings/{slug}` (filters incl. `rentable_type`, `featured`; featured first on default sort). **AC:** only eligible listings (property approved/active, unit/room/bed active, owner active, rentable Available once rentals exist); `404` otherwise. **T:** visibility matrix, filters/sort, scenario 8, EXPLAIN review of indexes.
- [ ] 3d.7 Public exposure of properties only through published listings (open 3b item). **T:** property endpoints never public.
Acceptance (3d): scenarios 1, 6, 8, 12, 21, 22 pass; OpenAPI shows these endpoints.

**Batch 3e: universities, faculties, nearby places, categories**
Depends on: 3d (public API) and C.
- [ ] 3e.1 Migration #24 `universities`, `faculties`; admin CRUD (`universities.manage`, deactivate never delete, localized names); public `GET /universities`, `/faculties`. **AC:** D13 rules; faculty belongs to university. **T:** granular-permission tests, localization, filters.
- [ ] 3e.2 Migration #25 `student_profiles`; `GET/PUT /tenant/student-profile`; `student_profile` in `/me`; completeness check driven by `student_profile.required_fields`. **AC:** student number never in public/owner responses; unique per university. **T:** IDOR, privacy of fields, validation.
- [ ] 3e.3 Migration #26 `nearby_places`, `property_nearby_places`; admin CRUD + property association; listing detail shows them. **T:** permission and association tests.
- [ ] 3e.4 `filter[university_id]` + `filter[max_distance_km]` in the listing search (coordinates, D52). **T:** distance filter, `hide_exact_address` not leaking coordinates.
- [ ] 3e.5 Categories: seed student-housing `property_types` once Q5 is answered; label "Category" in UI. **T:** seeder idempotency.

## Phase 4: Public website and search
Depends on: 3d, 3e public endpoints. Decide Q4 (AR+EN/RTL) and Q33 (listing grouping) **before** starting.
- [ ] Layout, homepage, search with filters/sort/pagination (URL-persisted): location, university distance, category, price, period, rentable type, amenities, availability. **AC:** bilingual routes/RTL per Q4 decision.
- [ ] Listing detail (rentable info, rooms/beds availability summary, nearby places), SEO metadata, canonical, sitemap, robots, JSON-LD only for real fields.
- [ ] Location, university and category pages; static pages with **placeholder content** (CMS arrives in Phase 8); loading/empty/error/not-found states.
- [ ] Responsive + accessibility pass (keyboard, contrast, labels).
**T:** search query/filter/sort backend feature tests; component tests; E2E "search → detail". **AC:** pages render server-side with metadata; Lighthouse baseline recorded (not a promised number).

## Phase 5: Bookings → rentals → payments and commissions
Depends on: 3d, 3e, P4 (public listing pages). Requires the queue worker and scheduler in CI and deployment (`DEPLOYMENT.md`), and a private disk.
- [ ] 5.1 Favorites (migration #12) and viewing appointments (#14, with `booking_id`). **T:** IDOR, overlap check, scenario 3.
- [ ] 5.2 Database notifications (#17 `notifications`) for booking/rental/payment events. **T:** dispatch after commit.
- [ ] 5.3 `bookings` (#13) + `BookingService`: create (lock listing, Available check, student profile rule, duplicate guard 409), accept/reject/cancel by owner/student/admin, expiry job (`cancelled` + `expired`). **AC:** state machine `§4.2`; D8 holds at accept. **T:** concurrent duplicate booking, transitions, expiry, scenarios 2, 3, 11, 14.
- [ ] 5.4 `rentals` (#27) + completion transaction (lock order D51): create rental with price snapshot, cancel competing bookings, system-pause the listing, histories; derived availability (`RentableAvailability`) used by search and dashboards; rental activation/ending jobs; cancel/end endpoints. **AC:** one non-terminal rental per rentable (DB-enforced); two concurrent completions → one winner, `409 rentable_occupied`; Available/Reserved/Occupied counts correct per unit, room, bed. **T:** concurrency, occupancy matrix for all three modes, scenarios 15, 22.
- [ ] 5.5 `rental_contracts` (#28) on the private disk: upload (real-type check, hash), version/supersede, authorized streaming, admin review, audited admin access. **AC:** no URL ever reaches a private file. **T:** scenarios 10, 17.
- [ ] 5.6 `rent_payments` (#29): schedule generation (idempotent, Q25 default), report-paid, owner confirm/reject, admin record, `collected_via_platform` only via `payments.record_platform`, overdue job. **AC:** state machine `§4.3`; currency equals the rental's; job idempotent when run twice. **T:** transitions, job, scenario 15.
- [ ] 5.7 `commissions` (#30) + `CommissionService` reading `commission.*` settings; collect/waive. **AC:** nothing generated while settings are unset (dashboard warning); one row per (rental, payer); amounts are snapshots. **T:** generation with each setting shape, idempotency, permissions.
- [ ] 5.8 `refunds` (#31): request (platform-collected only), approve/reject/process, cumulative cap under lock. **T:** scenario 16 incl. concurrent requests.
- [ ] 5.9 Owner/student dashboards with metrics; admin read endpoints for bookings, rentals, payments, commissions, refunds (permissions in `ROLES…`).
**T (phase):** negative scenarios 14–17, 22; full happy path E2E booking → accepted → completed → payment reported → confirmed. **AC:** per-currency summaries; no float money anywhere; OpenAPI updated.

## Phase 6: Communication, reviews, support, maintenance
Depends on: P5. Decide Q11/Q28 (providers) before bulk email/push goes live; until then `log` drivers.
- [ ] 6.1 Conversations/messages (#16): participant policy, cursor pagination, throttling. **T:** scenario 4, 13.
- [ ] 6.2 Notification management (#35): templates (placeholder whitelist, EN/AR), targeted/bulk broadcasts (queued, recipients guard, delivery history), system alerts (`alerts.receive`). **T:** scenario 26, idempotent resend, template validation.
- [ ] 6.3 Device tokens (#36): `POST/GET/DELETE /devices`, encrypted token + hash, `PushSender` interface with `log`/`null` driver. **AC:** API contract only; no mobile code. **T:** ownership 404, idempotency.
- [ ] 6.4 Abuse reports (#18c `abuse_reports`): listing/property/review/user, admin queue. **T:** one open report per target, handling workflow.
- [ ] 6.5 Reviews (#32): create (rental required), moderate/hide/restore/delete, public listing reviews, rating summary. **T:** scenario 25, visibility, reported reviews.
- [ ] 6.6 Maintenance (#33): create, comment/attachments (private disk), status flow, assignment rules, per-property history. **T:** scenario 18, state machine.
- [ ] 6.7 Support cases (#34): tickets, complaints, disputes, internal notes, assignment limited by permission, history. **T:** scenario 19, per-type permission scoping.
**AC (phase):** each module has admin list/detail + owner/student endpoints per `API_SPECIFICATION.md`; every admin action audited.

## Phase 7: Full admin dashboard, reports/export, admin staff
Depends on: P5, P6 (data), 3d (audit/settings). Record the XLSX and PDF library choices (section C of `DECISIONS…`) first.
- [ ] 7.1 Admin dashboard and growth analytics (live aggregates + short cache; per-currency revenue only with `dashboard.financial`). **T:** numbers against fixtures, permission split.
- [ ] 7.2 User management: create (invite flow, `pending`), edit, suspend/block/activate/deactivate mapping, delete + anonymization job (migration #45, retention settings), verification workflow (#38) incl. student and property verification, activity view and `login_history`/`user_activities` (#37). **T:** scenarios 24, 29; anonymization idempotent; obligations guard.
- [ ] 7.3 Admin screens for properties/units/occupancy/bookings/rentals/payments/commissions/refunds/maintenance/reviews/support/notifications on the website (Next.js admin dashboard, permission-aware navigation; guards are UX only).
- [ ] 7.4 Analytics and exports (#39): six analytics endpoints with date filters, `POST /admin/exports`, queued generation, private disk, expiry job, CSV neutralization. **AC:** CSV streamed in chunks; XLSX/PDF via the recorded libraries; per-currency totals. **T:** scenarios 20, 27; large dataset chunk test; expired export 410.
- [ ] 7.5 Staff accounts and roles: `/admin/staff`, `/admin/roles`, `/admin/permissions`, anti-escalation, last-owner protection, staff activity logs. **T:** scenario 23; seeded staff roles behave as specified.
- [ ] 7.6 File management catalog (`/admin/files`) + orphan-cleanup command. **T:** per-kind delete rules; no private URLs in responses.
- [ ] 7.7 Settings screens (general, booking, rental, notification, files, retention, commission, security subset). **T:** registry validation, audit.
**AC (phase):** all 16 requirement modules reachable by a permitted staff role; negative scenarios 20, 23, 24, 27, 29 automated.

## Phase 8: CMS and marketing
Depends on: P4, P7. Record the Markdown renderer dependency (PD3) first.
- [ ] 8.1 CMS (#40): pages (system pages protected), FAQs, banners/promos (images through `ImageProcessor`), contact messages + public form (throttle, honeypot); website pages consume the API and replace Phase 4 placeholders. **T:** draft not public, localization, upload security.
- [ ] 8.2 Campaigns (#41) and featured scheduling (#44: `featured_until`, `featured_campaign_id`, expiry job). **T:** schedule/expiry, search ordering.
- [ ] 8.3 Coupons and redemptions (#42; `commissions.coupon_id/discount_amount` in #44): redeem against a `due` commission under row lock. **T:** scenario 28, limits under concurrency.
- [ ] 8.4 Referral program (#43): codes, referral qualification (setting), reward coupon issuance, self-referral rejected. **T:** scenario 28.
- [ ] 8.5 Campaign analytics (redemptions, discount totals, attributed bookings/rentals). **T:** per-currency totals.

## Phase 9: Hardening and launch
- [ ] Security review (OWASP checklist), authorization test sweep over **all** negative scenarios 1–29, dependency audit, private-file access review (no public path to any private file)
- [ ] Performance & index review with `EXPLAIN` on search, dashboards, rentals/payments queries; export load test
- [ ] Accessibility audit; AR/RTL review; backup/restore drill (database **and** private disk); monitoring/logging; queue worker and scheduler supervision; retention jobs enabled with confirmed values (Q26)
- [ ] Production deploy per `DEPLOYMENT.md`
DoD: all negative scenarios automated; restore tested; runbook written; open questions Q18/Q19/Q26 answered or their defaults explicitly accepted.

## Later phases
Payment gateway, e-signature, agencies/co-owners, subscriptions, saved searches, real-time messaging, staff 2FA: each starts with a design update to these docs and a decision recorded in `DECISIONS_AND_OPEN_QUESTIONS.md`.
