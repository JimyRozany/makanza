# Implementation Plan

Status legend: `[ ]` not started · `[-]` in progress · `[x]` completed · `[!]` blocked.
A task is `[x]` only when implementation, validation, authorization, tests, docs, and acceptance criteria are all addressed. Current state (2026-12-03): **Phases 1–6 are implemented; the owner reports Phase 6.7 tests passed and confirms `npm run build` succeeds. Phase 7 is next; record the XLSX/PDF library choices before beginning.** Update 2026-12-09: the Phase 1–6 frontend integration (Stage B) was accepted by the owner (D76, `PHASE1-6_STAGE_B_CLOSURE_REPORT.md`); Phase 7 may start. Follow-ups outside this closure include a manual browser check for 6.7, booking-flow Playwright E2E and manual browser pass, and fuller dashboard metrics tracked in 7.1. Phase 3e.5 uses the confirmed student-housing categories in D58; radius search applies a coordinate bounding box before Haversine distance. Two Phase 2 follow-ups remain open (owner profile endpoints, manual login → dashboard check). Re-planned for the student-housing product (see `GAP_ANALYSIS.md`, decisions D23–D58).

**Update 2026-12-31: Stage R was accepted by the owner (D115, with D111–D114). The current work is the production launch checklist in `docs/RUNBOOK.md` §1.**

**Update 2026-12-27: Stage R (business-model restructure, D89–D110) is the current work; see the Stage R section below and `docs/STAGE_R_RESTRUCTURE_PLAN.md`.**

## AI execution task sizing (added 2026-11-21)

The phase checklist is the roadmap, not a prompt-sized assignment. AI sessions must execute one small, coherent task at a time using `docs/AI_TASK_TEMPLATE.md` and the low-token protocol in `docs/AI_WORKFLOW.md`. Split work when it spans Backend + Website + broad E2E verification or multiple independent modules. Use execution sub-IDs (e.g. 6.1-A/B/C) without changing official roadmap IDs. Deliver only changed files, preferably a patch; update `docs/AI_PROGRESS.md` and `docs/AI_HANDOFF.md` at checkpoints and at the end. Never let a whole phase become one AI task.

Phase order: P1 · P2 · P3a–c (done) → **C compatibility batch** → **3d** listings (+ settings, audit logs, status histories) → **3e** universities/faculties/nearby/categories → **4** public site → **5** bookings → rentals → payments/commissions → **6** notifications/messaging/reviews/support/maintenance → **7** full admin dashboard, reports/export, admin staff → **8** CMS + marketing → **9** hardening/launch.
Every task below lists acceptance criteria (**AC**) and tests (**T**). Definition of done for every task: validation, authorization (policy + permission), mass-assignment guard, audit log for admin/sensitive actions, API spec + OpenAPI export + docs updated, migrations run and roll back on MySQL 8 **and** SQLite, mutation-checked security tests.

## Phase 1: Foundation and setup
Depends on: nothing.
- [x] Scaffold Laravel in `backend/` (latest stable compatible with installed PHP); configure MySQL, `.env.example`
- [x] Scaffold Next.js (App Router, TS, Tailwind) in `website/`; `.env.example`
- [x] `/api/v1` route file, request-id middleware, consistent error/pagination format (see API spec)
- [x] Sanctum + CORS + session config per `ARCHITECTURE.md §4` (chosen topology recorded)
- [x] Pest, Pint, ESLint, Prettier, Vitest, Playwright baseline; CI workflow running them (tools verified; the CI workflow file was not part of the 2026-11-14 verification upload)
- [x] OpenAPI generation setup (Scribe, D22; **the current export is stale**, regenerate in C.9)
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
- [x] Email links (password reset, verification) point to the website, not the API (`AppServiceProvider`; `EmailLinksTest` passes, 3/3 on SQLite and MySQL 8, 2026-11-14)
- [ ] Manual check: login → dashboard against a running API and website (not run during verification)
- [ ] Owner profile endpoints `GET/PUT /landlord/profile` (`display_name, bio, contact_*`): listed in the API spec but **not built** (verified: no route; the profile is read-only through `/me`). **AC:** owner-only, validation, `landlord_profile` in `/me` reflects changes. **T:** auth matrix, validation, mass-assignment (`verification_status` not writable).
Tests: auth flows, suspended user blocked, privilege escalation via payload rejected, wrong-role 403s.
Acceptance: all negative scenarios 5, 7, 9 from `ROLES_AND_PERMISSIONS.md` pass (covered by `RolesAndPermissionsNegativeScenariosTest`).
Phase 2 is closed once the two open items above are done (the email-links test part is closed).

## Phase 3: Locations, properties, units, listings
Depends on: P2. Delivered in batches: **3a** reference data (done) · **3b** properties & units (done) · **3c** images (done) · **C** compatibility batch (new) · **3d** listings workflow & public listing query · **3e** universities, faculties, nearby places, categories.

**Batch 3c: property images** (done)
- [x] `property_images` migration (single-cover guard in the database), `PropertyImage` model, `config/media.php`
- [x] `ImageProcessor` (GD): real-format check, size/pixel limits, EXIF orientation, metadata stripping by re-encoding, downscale
- [x] `PropertyImageService`: all-or-nothing upload, per-property limit under a row lock, reorder, cover, delete with promotion and post-commit file removal
- [x] Endpoints: list, upload, reorder, update alt text/unit, set cover, delete; archived property blocks changes; upload throttle 20/min
- [x] Tests: security (non-images, SVG/GIF/PDF, polyglot, GPS marker, bomb header), limits, ordering, cover invariant at DB level, IDOR (incl. image of another property), mutation-checked
- [x] Verified on MySQL 8.0: `migrate:fresh --seed`, rollback/re-migrate, and the full Pest suite (102 tests, re-verified 2026-11-14 on MySQL 8.0.46) pass; the CI workflow itself was not in the verification upload
- [ ] Thumbnails / extra sizes and `srcset` (future, when the public site needs them)
- [ ] Orphan-file cleanup command for crashed uploads (future; low risk because files are deleted when the transaction fails)

**Batch 3b: properties and units** (done)
- [x] Migrations: properties, property_units, property_amenities, unit_amenities; models, enums, factories
- [x] Landlord CRUD for properties and units (archive/restore instead of delete), amenities sync, validation, write rate limit (30/min)
- [x] Ownership: `PropertyPolicy::manage` (single rule) + ownership-scoped route binding (not-yours = 404); admin read-only view with `properties.view_all`
- [x] Tests: scenario 1 (IDOR) on every property/unit operation, role/401/403 matrix, suspended user, mass assignment, defaults
- [-] Archiving a property pauses its published listings; unit/room/bed archival is guarded against non-terminal listings (**Phase 3d.4**; rental guards activate with Phase 5)
- [x] Public property details are exposed only through eligible listing resources (**Phase 3d.7**)

**Batch 3a: reference data**
- [x] Migrations: currencies, locations, property_types, amenities; models, `LocationType` enum, factories
- [x] Public read endpoints with filters, pagination, `Accept-Language` localization
- [x] Admin management endpoints (permission-gated; deactivate instead of delete); granular-permission tests
- [x] Seeders: baseline currencies/property types/amenities (idempotent), demo locations (dev only)
- [x] Audit-log entries for admin catalog changes (completed in Phase 3d.2)
- [x] Deactivating reference data never cascades; new property assignments must be active while existing references are kept (tested in 3b)

**Batch C: compatibility batch (additive changes to 3b; small, run before 3d)**
Depends on: 3b, 3c. Every change is a new migration; no existing migration is edited. Run the full Pest and Vitest suites after each task. The test lists below are **verified** against the code (2026-11-14); the failures observed remain the final authority.
- [x] C.1 Migration #19, application/frontend status handling, and user status-history recording; feature tests pass and owner reports migration/rollback success.
- [x] C.2 Rental mode migration, enum, validation, resource field, and lock-protected transition guard; feature tests pass and owner reports migration/rollback success.
- [x] C.3 Rooms/beds migrations, models, factories, policies, owner/admin CRUD, and scoped/unscoped bindings; security and validation tests pass.
- [x] C.4 Approval fields, owner/admin creation defaults, resource fields, and factory states; feature tests pass and owner reports migration/rollback success.
- [x] C.5 Approval service, state transitions, histories, and endpoints; audit integration completed in 3d.2 and feature tests pass.
- [x] C.6 New property/unit/occupancy/user permissions and staff roles seeded; granular permission tests pass.
- [x] C.7 Property policy, admin property CRUD/approval routes, unit/room/bed routes, image routes, display status resource field, derived listing status, and admin filters; feature tests pass.
- [x] C.8 Student/Owner frontend labels and pending account routing updated; website Vitest suite passes.
- [x] C.9 Scribe regenerated on a temporary SQLite database; `GAP_ANALYSIS.md` re-audit and backend/frontend test suites pass.

Existing tests that change in batch C (**verified 2026-11-14**):
| File › test | Why it changes |
|---|---|
| `tests/Feature/Api/V1/PropertyAuthorizationTest.php` › `admin property access is permission gated for reads and writes` | view-only staff receive 403 for writes; staff with only `properties.manage` can update, create, and archive; the test passed after the change |
| same file › `the policy is the single ownership rule: owner landlord only` (l.109) | still passes; add the admin-with-permission case; rename |
| `tests/Feature/Api/V1/PropertyImageAuthorizationTest.php` › `platform owners can see images through the read-only admin view` (l.111) | title only |
| `tests/Feature/Api/V1/PropertyManagementTest.php` › `landlord creates a property owned by themselves and ignores client-supplied ownership and status` (l.29); `landlord creates units with amenities and unit names are unique per property` (l.136) | extended with `approval_status`, `is_featured`, `rental_mode`; nothing breaks |
| `database/factories/PropertyFactory.php` (support file) | default `approval_status = approved` |
| Exact-JSON-shape, default-value, permission/role-list, `users.status`-value tests | **none exist** |
| Vitest | **none change** (no test asserts "Tenant"/"Landlord" text) |
| Must stay green unchanged | `RolesAndPermissionsNegativeScenariosTest` (5), scenario 1 tests, `guests get 401 and tenants and platform owners get 403 on landlord endpoints`, `PropertyImageAuthorizationTest` landlord/403/401 tests, all `PropertyImageTest` tests, `AuthTest`, `CatalogAdminTest` |

**Batch 3d: listings workflow and public listing query (rentable-based)**
Depends on: C. Foundations first (settings, audit and history are needed by the workflow and by later money rules).
- [x] 3d.1 Migration #15 `status_histories`, generic recorder, morph aliases for current status-bearing models, append-only model enforcement, and feature tests.
- [x] 3d.2 Migration #18b `audit_logs`, `AuditLogger`, admin catalog and property approval/feature events, permission-gated paginated viewer, credential redaction, and feature tests. Owner-reported MySQL migration/test/rollback commands succeeded.
- [x] 3d.3 Migration #18a `settings` + typed `SettingsRegistry`, `GET/PUT /admin/settings`, `GET /settings/public`, commission/security groups behind separate permissions, auditing, and feature tests. Owner-reported MySQL migration/test/rollback commands succeeded.
- [x] 3d.4 Migration #10 `rental_listings` + owner draft CRUD, submit rules, archive guards, and property de-approval/archive pausing. Owner-reported MySQL migration/test/rollback commands succeeded. Rental occupancy guards activate with Phase 5.
- [x] 3d.5 Admin queue and approve/reject/suspend/restore endpoints, permission-gated and audited with status histories; tests pass. Reject/suspend reasons required.
- [x] 3d.6 `ListingSearch` and public listing endpoints with eligibility filtering, room/bed support, exact-address hiding, search/filter/sort, Scribe/OpenAPI export, and feature tests. University radius query applies bounded coordinate ranges before Haversine distance; MySQL-compatible expressions and coordinate/FK indexes reviewed. Rental availability filtering activates with Phase 5.
- [x] 3d.7 Public property data is exposed through eligible listings only; feature tests confirm public property collection and detail routes are absent.
Acceptance (3d): scenarios 1, 6, 8, 12, 21, 22 pass; OpenAPI shows these endpoints.

**Batch 3e: universities, faculties, nearby places, categories**
Depends on: 3d (public API) and C.
- [x] 3e.1 Migration #24 `universities`, `faculties`; permission-gated admin CRUD, deactivate-only behavior, localized public catalogs, and university/faculty filters. Owner-reported MySQL migration/test/rollback commands succeeded.
- [x] 3e.2 Migration #25 `student_profiles`, tenant profile read/update, `/me` integration, completeness from the configured field list, privacy and university/faculty validation. Owner-reported MySQL migration/test/rollback commands succeeded.
- [x] 3e.3 Migration #26 `nearby_places`, `property_nearby_places`, localized public catalog, permission-gated admin CRUD, configured category validation, property associations, and listing detail output. Owner-reported MySQL migration/test/rollback commands succeeded.
- [x] 3e.4 Listing search filters by university radius using a coordinate bounding box plus Haversine distance; hidden addresses use location coordinates and never return property coordinates. SQLite feature tests pass; MySQL-supported expressions and indexes reviewed.
- [x] 3e.5 D58 categories are seeded idempotently; obsolete baseline types are inactive but retained; active property types are exposed as the localized Category filter in listing search. Seeder idempotency and category filtering are feature-tested.

## Phase 4: Public website and search
Depends on: 3d, 3e public endpoints. Q4 is **decided** (Arabic + English with RTL, D54); D57 selects framework-native locale segments and server-side messages without a new package. Q33 remains open; the reversible default is one card per listing.
- [x] Locale routes `/en` and `/ar`, bilingual student-housing homepage, URL-backed search (keyword, property category, city, university radius, price range, rental period, bedrooms, amenities, available-on date), server-rendered listing cards, sorting, and pagination; SEO metadata, canonical URLs and hreflang are emitted. Placeholder copy is localized; no CMS dependency.
- [x] Listing detail includes rentable and unit information, property and unit amenities, owner display name/verification flag, deposit, availability dates, rooms/beds availability summary, nearby places, SEO title/description, canonical, OpenGraph and JSON-LD; an API-unavailable state is rendered instead of failing.
- [x] Location, university and category index/detail pages; static about, contact, FAQ, privacy and terms pages with placeholder content (CMS arrives in Phase 8); loading, empty, error and not-found states for locale and root routes; `sitemap.xml` and `robots.txt`.
- [x] Responsive + accessibility pass: logical-direction utilities and RTL layout, labelled form controls and search landmarks, visible focus rings and a skip link, contrast fixes, and non-color status text. Lighthouse (mobile emulation, local production build, 2026-11-19 baseline): `/en` performance **80**, accessibility **100**, best practices **100**, SEO **100**, LCP **3.1 s**, CLS **0**; `/ar` performance **70**, accessibility **100**, best practices **100**, SEO **100**, LCP **3.4 s**, CLS **0**. These are baselines, not promised targets.
**T:** backend feature tests cover the new amenity/availability filters and public listing fields; Vitest covers search query/URL and formatting helpers; Playwright covers "search → detail" and Arabic RTL (run against a temporary seeded MySQL database). **AC:** pages render server-side with metadata; Lighthouse baseline recorded above (not a promised number).

## Phase 5: Bookings → rentals → payments and commissions
Depends on: 3d, 3e, P4 (public listing pages). Requires the queue worker and scheduler in CI and deployment (`DEPLOYMENT.md`), and a private disk.
- [x] 5.0 Private disk (D55): add a named `private` disk (`PRIVATE_DISK`, `config/filesystems.php`, `.env.example`; root outside `public`, no URL serving). **AC:** no public or signed URL reaches it; contracts/exports use it only through authorized streaming. **T:** a file on `private` is unreachable by URL (scenarios 10, 17 preparation).
- [x] 5.1 Favorites (migration #12) and viewing appointments (#14, with `booking_id`). **T:** IDOR, overlap check, scenario 3.
- [x] 5.2 Database notifications (#17 `notifications`) for booking/rental/payment events. **T:** dispatch after commit.
- [x] 5.3 `bookings` (#13) + `BookingService`: create (lock listing, Available check, student profile rule, duplicate guard 409), accept/reject/cancel by owner/student/admin, expiry job (`cancelled` + `expired`). **AC:** state machine `§4.2`; D8 holds at accept. **T:** concurrent duplicate booking, transitions, expiry, scenarios 2, 3, 11, 14.
- [x] 5.4 `rentals` (#27) + completion transaction (lock order D51): create rental with price snapshot, cancel competing bookings, system-pause the listing, histories; derived availability (`RentableAvailability`) used by search and dashboards; rental activation/ending jobs; cancel/end endpoints. **AC:** one non-terminal rental per rentable (DB-enforced); two concurrent completions → one winner, `409 rentable_occupied`; Available/Reserved/Occupied counts correct per unit, room, bed. **T:** concurrency, occupancy matrix for all three modes, scenarios 15, 22.
- [x] 5.5 `rental_contracts` (#28) on the private disk: upload (real-type check, hash), version/supersede, authorized streaming, admin review, audited admin access. **AC:** no URL ever reaches a private file. **T:** scenarios 10, 17.
- [x] 5.6 `rent_payments` (#29): schedule generation (idempotent, Q25 default), report-paid, owner confirm/reject, admin record, `collected_via_platform` only via `payments.record_platform`, overdue job. **AC:** state machine `§4.3`; currency equals the rental's; job idempotent when run twice. **T:** transitions, job, scenario 15.
- [x] 5.7 `commissions` (#30) + `CommissionService` reading `commission.*` settings; collect/waive. **AC:** nothing generated while settings are unset (dashboard warning); one row per (rental, payer); amounts are snapshots. **T:** generation with each setting shape, idempotency, permissions.
- [x] 5.8 `refunds` (#31): request (platform-collected only), approve/reject/process, cumulative cap under lock. **T:** scenario 16 incl. concurrent requests.
- [x] 5.9 Owner/student dashboards with metrics; admin read endpoints for bookings, rentals, payments, commissions, refunds (permissions in `ROLES…`). **Status 2026-11-20:** backend implemented and routed; SQLite feature tests pass (`Phase5BookingFlowTest`); MySQL run/rollback, concurrency on MySQL, mutation checks and website UI still pending. Scheduler: `bookings:expire`, `rentals:activate`, `rentals:end`, `payments:mark-overdue` in `routes/console.php`. Website: tenant/landlord dashboards (bookings, rentals, payments, notifications, favorites, overview) + booking/favorite panel on listing page added (tsc/eslint/vitest pass; `next build` not verified: Google Fonts unreachable in sandbox). Also added: viewings, contract upload/download, refund request UI. Admin UI (bookings, rentals, payments, refunds, commissions) added. Not done: e2e tests, MySQL run.
**T (phase):** negative scenarios 14–17, 22; full happy path E2E booking → accepted → completed → payment reported → confirmed. **AC:** per-currency summaries; no float money anywhere; OpenAPI updated.
**Closed 2026-11-21:** `migrate:fresh --seed`, `pest` and `npm run build` ran without errors on the owner's MySQL environment. Follow-ups (not blockers): Playwright E2E for the booking flow; manual browser pass; overview dashboards show only non-zero metrics (full admin dashboard is 7.1).

## Phase 6: Communication, reviews, support, maintenance (executed in 3 stages)
Depends on: P5. Decide Q11/Q28 (providers) before bulk email/push goes live; until then `log` drivers. Each stage ships backend + website + tests and ends in a stable, green state before the next begins.

### Stage 6A — Communication
- [x] 6.1 Conversations/messages (#16): participant policy, cursor pagination, throttling. **T:** scenario 4, 13. **6.1-A backend re-implemented 2026-11-29** (migrations #16 rewritten, models, `ConversationService`, `ConversationPolicy`, `ConversationController`, routes, `ConversationMessageTest`); owner verification passed. **6.1-B website re-implemented 2026-11-29** (earlier attempt removed: it replaced the dashboard home pages and used a wrong API contract): `lib/api/messaging.ts`, `Conversations.tsx` (list + thread, cursor "load older", mark read, 20 s polling), `ContactOwner.tsx` on the listing page, `/tenant|landlord/conversations` routes, i18n en/ar, `messagingApi.test.ts`. `tsc`, ESLint and Vitest (37) passed; owner verified website.
- [x] 6.2 Notification management (#35): templates (placeholder whitelist, EN/AR), targeted/bulk broadcasts (queued, recipients guard, delivery history), system alerts (`alerts.receive`). **T:** scenario 26, idempotent resend, template validation. **Closed 2026-11-30 (owner: `NotificationManagementTest` green).** Backend implemented 2026-11-29 (4 migrations, `NotificationBroadcastService`, `BroadcastAudienceResolver`, `SystemAlertService`, `SendNotificationBroadcast` job, `notifications:dispatch-scheduled` command, admin endpoints, `NotificationManagementTest`); Only `database` (and, since 6.3, `push` through `PushSender`) is delivered; `email` deliveries are recorded as `skipped` (Q11). Admin screens belong to 7.3 (no website work in 6.2).
- [x] 6.3 Device tokens (#36): `POST/GET/DELETE /devices`, encrypted token + hash, `PushSender` interface with `log`/`null` driver. **AC:** API contract only; no mobile code. **T:** ownership 404, idempotency. **Implemented 2026-11-30** (migration, `DeviceToken` model, `DeviceTokenService`, `DeviceTokenController`, `PushSender` + `LogPushSender`/`NullPushSender` bound from `config/push.php`, `DeviceTokenTest`); marked closed for task sequencing per owner direction. The broadcast `push` channel now delivers through `PushSender` when `notification.push_enabled` is true.
**Stage AC:** messaging and notification screens for student/owner/admin; every admin action audited; Pest + `npm run build` green.

### Stage 6B — Trust and moderation
- [x] 6.4 Abuse reports (#18c `abuse_reports`) (earlier attempt removed on 2026-11-29 because its migration failed on MySQL: NOT NULL column with `ON DELETE SET NULL`): listing/property/review/user, admin queue. **T:** one open report per target, handling workflow. **Closed 2026-12-03** after owner-reported successful migration and Pest tests.
- [x] 6.5 Reviews (#32): create (rental required), moderate/hide/restore/delete, public listing reviews, rating summary. **T:** scenario 25, visibility, reported reviews. **Closed 2026-12-03** after owner-reported successful migration and tests.
- [x] 6.6 Maintenance (#33): create, comment/attachments (private disk), status flow, assignment rules, per-property history. **T:** scenario 18, state machine. **Closed 2026-12-03** after owner-reported successful migration and tests.
- [x] 6.7 Support cases (#34): tickets, complaints, disputes, internal notes, assignment limited by permission, history. **T:** scenario 19, per-type permission scoping. **Closed 2026-12-03** after owner-reported successful tests (including `SupportCaseTest`) and successful `npm run build`. A manual browser check remains an optional follow-up.
**Stage AC:** review form on ended rentals, public rating summary on listing pages, admin moderation queue; every admin action audited; Pest + `npm run build` green.

### Stage 6C — Operations and support
**Stage AC:** owner/student/admin screens for both modules; per-type permission scoping; every admin action audited; Pest + `npm run build` green.

**AC (phase):** each module has admin list/detail + owner/student endpoints per `API_SPECIFICATION.md`; every admin action audited.

## Phase 7: Full admin dashboard, reports/export, admin staff
Depends on: P5, P6 (data), 3d (audit/settings). Record the XLSX and PDF library choices (section C of `DECISIONS…`) first.
- [x] 7.1 Admin dashboard and growth analytics (live aggregates + short cache; per-currency revenue only with `dashboard.financial`). **T:** numbers against fixtures, permission split. **Backend done 2026-12-09:** `GET /admin/dashboard` adds `by_display_status`, `recent_activity` (D77) and a 60 s cache; new `GET /admin/dashboard/growth`; `tests/Feature/Api/V1/AdminDashboardTest.php` (5 tests), full suite 229 passed. **Stage D done 2026-12-09:** the admin Overview shows a live block (KPIs, growth chart day/week/month, recent activity, revenue per currency) from both endpoints; the design cards below it stay mock and labelled (D71). Checked in the browser as admin and support agent; `tsc` and `npm run build` pass.
- [x] 7.2 User management (done 2026-12-09, A–E): create (invite flow, `pending`), edit, suspend/block/activate/deactivate mapping, delete + anonymization job (migration #45, retention settings), verification workflow (#38) incl. student and property verification, activity view and `login_history`/`user_activities` (#37). **T:** scenarios 24, 29; anonymization idempotent; obligations guard.
  - Execution split (2026-12-09): **7.2-A** list/detail + suspend/activate/block/unblock — **backend done 2026-12-09; Stage D done 2026-12-09** (admin Users/Owners/Students pages now live: `components/admin/people/LivePeople.tsx`) (`Admin/UserController`, `UserStatusService`, `tests/Feature/Api/V1/AdminUserTest.php`; also fixed `EnsureUserIsActive` 500 for suspended cookie sessions). **7.2-B** create (invite, `pending`, set-password email) + edit (role change rules) — **backend done 2026-12-09** (`UserAccountService`, `UserInvitedNotification`, reset-password activates invited accounts); **Stage D done 2026-12-09** (`components/admin/people/UserForm.tsx`: Add student/owner/user and Edit in the live People screens). **7.2-C** delete + anonymization job — **backend done 2026-12-09** (Q26 answered → D78; `DELETE /admin/users/{id}`, `UserAccountService::delete/anonymize`, daily `users:anonymize`, migration #45); **Stage D done 2026-12-09** (Delete button in the user drawer, `users.delete`). **7.2-D** `login_history`/`user_activities` + activity views — **backend done 2026-12-09** (migrations #37, `LoginHistoryRecorder` in login/logout/token/reset/lock-out/suspend, `UserActivityRecorder` on booking/review/maintenance/support-case creation, `GET /admin/users/{id}/activity`, `GET /admin/login-history`, daily `activity:prune`); **Stage D done 2026-12-09** (Activity section in the user drawer; live "Sign-ins" view on Activity Logs — the "Admin actions" view there is still mock). **7.2-E** verification requests/documents (users and properties) — **backend done 2026-12-09** (D79; migration #38, `VerificationService`, student/owner/admin endpoints, documents purged at anonymization); **Stage D partial 2026-12-09:** admin review in the user drawer (approve / reject / ask for more / open documents). Student and owner upload: "Verification" card on both profile pages (D80, done 2026-12-09). Property ownership: live "Ownership verification" queue at the top of the (still mock) admin Properties screen (`properties.verify`); move into the live property drawer in 7.3. Stage D for each: People screens (still mock).
- [x] 7.3 Admin screens for properties/units/occupancy/bookings/rentals/payments/commissions/refunds/maintenance/reviews/support/notifications on the website (Next.js admin dashboard, permission-aware navigation; guards are UX only).
  - 7.3-A properties — **done 2026-12-09**: live list + drawer (`components/admin/props/LiveProperties.tsx`), approve / reject / revoke (`properties.approve`), feature (`properties.feature`), ownership proofs in the drawer and as a queue (`properties.verify`).
  - 7.3-B requests & rentals — **done 2026-12-09**: `components/admin/props/LiveBookings.tsx` on `/admin/requests` (bookings: accept/reject/cancel with optional note, accepted → create rental; `bookings.manage`) and `/admin/rentals` (end, cancel with reason code from D63; `rentals.manage`; contracts list/download/approve/reject inside the drawer). Viewing requests are not shown: no admin appointments API.
  - 7.3-C money — **done 2026-12-10**: `components/admin/money/LiveMoney.tsx` on `/admin/payments` (A rent payments: summary, record, mark platform-collected; B commissions: collect, waive, adjust; C refunds: approve, reject, mark refunded) and `/admin/revenue` (commission summary, aging, top payers, records). Names come from `/admin/rentals` (rows carry only `rental_id`).
  - 7.3-D viewings — **done 2026-12-10** (D81): backend read-only `GET /admin/appointments[/{id}]` (`Admin/AppointmentController`, `tests/Feature/Api/V1/AdminAppointmentTest.php`, 3 tests); the admin Requests screen has a Bookings / Viewings switch with a read-only viewing drawer.
  - 7.3-E notifications — **done 2026-12-10**: `components/admin/ops/Notifications.tsx` now uses the broadcast API (compose, schedule, cancel, deliveries). Alert subscriptions are wired in the 7.7 settings step; notification templates (matrix 6.20) still have no screen. Not shown (no admin API yet): occupancy, per-room/bed prices, related requests; property create/edit/archive and units/rooms/beds stay for a later 7.3 step (matrix 3.15–3.16).
- [x] 7.4 Analytics and exports (#39) — **done 2026-12-10** (backend: `AnalyticsService`, `ReportExportService`, `GenerateReportExport` job, `report_exports` migration, `exports:expire`; tests `AdminAnalyticsTest` (4) + `AdminReportExportTest` (7); libraries D82. Frontend: live `/admin/analytics` with report tabs, range/interval, CSV/Excel/PDF export buttons and "My exports" (D81)).: six analytics endpoints with date filters, `POST /admin/exports`, queued generation, private disk, expiry job, CSV neutralization. **AC:** CSV streamed in chunks; XLSX/PDF via the recorded libraries; per-currency totals. **T:** scenarios 20, 27; large dataset chunk test; expired export 410.
- [x] 7.5 Staff accounts and roles — **done 2026-12-10** (`StaffService`, `RoleService`, `StaffController`, `RoleController`; `AdminStaffTest` 5 tests incl. scenario 23; frontend live `/admin/admins` with staff list, invite, roles, suspend/activate, activity, permission matrix grouped by section (D81)). Original scope: `/admin/staff`, `/admin/roles`, `/admin/permissions`, anti-escalation, last-owner protection, staff activity logs. **T:** scenario 23; seeded staff roles behave as specified.
- [x] 7.6 File management catalog — **done 2026-12-10** (`FileCatalog`, `FileController`, `files:cleanup-orphans` weekly Sun 04:00; `AdminFileTest` 3 tests; frontend new `/admin/files` page (D81) under System). Original: (`/admin/files`) + orphan-cleanup command. **T:** per-kind delete rules; no private URLs in responses.
- [x] 7.7 Settings screens — **done 2026-12-10** (frontend only; backend registry/endpoints already existed: live `/admin/settings` with tabs Platform, Bookings & rentals, Commission, Notifications (+ my alert subscriptions), Files & data, Security, My profile (`/me`, `/me/password`); design fields without a key shown disabled "not available yet" (D81): support hours, default visitor language, daily digest, admin 2FA, IP allow-list, session timeout, Arabic display name). Original: (general, booking, rental, notification, files, retention, commission, security subset). **T:** registry validation, audit.
**AC (phase):** all 16 requirement modules reachable by a permitted staff role; negative scenarios 20, 23, 24, 27, 29 automated.
**Phase 7 closed — owner accepted 2026-12-10.**

## Phase 8: CMS and marketing
Depends on: P4, P7. Record the Markdown renderer dependency (PD3) first.
- [x] 8.1 CMS (#40) — **done 2026-12-10** (migration `create_cms_tables`, `CmsPage`/`Faq`/`Banner`/`ContactMessage`, public `CmsController`, admin page/FAQ/banner/contact controllers, `CmsSeeder` (4 system pages as drafts + design FAQs), `CmsTest` 6 tests; website: privacy/terms/about/contact show published CMS text (404 → design placeholder), contact info from public settings, home FAQs from the API, real contact form; admin Content screen live). Original: pages (system pages protected), FAQs, banners/promos (images through `ImageProcessor`), contact messages + public form (throttle, honeypot); website pages consume the API and replace Phase 4 placeholders. **T:** draft not public, localization, upload security.
- [x] 8.2 Campaigns (#41) — **done 2026-12-10** (`campaigns` table + `properties.featured_until/featured_campaign_id`, `CampaignService` (start/end/tick, row-locked), `campaigns:tick` every 5 min, search ranks only unexpired featured first, `CampaignTest` 3 tests; admin Marketing screen live (Campaigns tab), property drawer feature dialog with end date/campaign). Original: 8.2 Campaigns (#41) and featured scheduling (#44: `featured_until`, `featured_campaign_id`, expiry job). **T:** schedule/expiry, search ordering.
- [x] 8.3 Coupons and redemptions — **done 2026-12-10** (`coupons`, `coupon_redemptions`, `commissions.coupon_id/discount_amount`; `CouponService::redeem` locks commission then coupon; `CouponTest` 4 tests incl. scenario 28 and cross-student limits; admin Coupons tab; student "Platform fee" card with coupon field on the dashboard). Original: 8.3 Coupons and redemptions (#42; `commissions.coupon_id/discount_amount` in #44): redeem against a `due` commission under row lock. **T:** scenario 28, limits under concurrency.
- [x] 8.4 Referral program (#43) — **done 2026-12-10** (`referral_codes`, `referrals`; `ReferralService` (lazy codes, sign-up capture, self-referral rejection, qualification hook on rental create/start, reward coupon); settings group `referral`; `ReferralTest` 6 tests; signup referral field + `?ref=` link, student "Invite a friend" card, admin Referrals tab with rules editor). Original: 8.4 Referral program (#43): codes, referral qualification (setting), reward coupon issuance, self-referral rejected. **T:** scenario 28.
- [x] 8.5 Campaign analytics — **done 2026-12-10** (`CampaignAnalyticsService`, `GET /admin/marketing/campaigns/{id}/analytics`, `CampaignAnalyticsTest` 2 tests incl. per-currency totals; admin campaign "Results" drawer). Original: 8.5 Campaign analytics (redemptions, discount totals, attributed bookings/rentals). **T:** per-currency totals.
**Phase 8 closed — owner accepted 2026-12-10 (D86).**

## Phase 9: Hardening and launch
- [x] Security review (OWASP checklist), authorization test sweep over **all** negative scenarios 1–29, dependency audit, private-file access review (no public path to any private file) — **done 2026-12-10** (97 sub-clauses mapped, 40 new tests in `Phase9NegativeScenariosTest.php`, map in `audit/PHASE9_NEGATIVE_SCENARIOS.md`; `composer audit` 0 after patch updates of laravel/framework, symfony/*, nesbot/carbon; `npm audit --omit=dev` 0; local disk no longer serves signed storage routes; guessed private-file URLs → 403/404 tested; website security headers in `next.config.ts`; CSP is a follow-up)
- [-] Performance & index review with `EXPLAIN` on search, dashboards, rentals/payments queries; export load test — **EXPLAIN review done 2026-12-10** (public search 62→~20 queries: review summary one grouped query, no per-listing `information_schema` check; new indexes for admin list sorts and dashboard property count). Export load test not run (needs production-sized data).
- [-] Accessibility audit; AR/RTL review; backup/restore drill (database **and** private disk); monitoring/logging; queue worker and scheduler supervision; retention jobs enabled with confirmed values (Q26) — **2026-12-10:** retention jobs scheduled with D78 defaults (D87); automated scan of public pages, sign-in/sign-up and admin in AR/EN (lang/dir, one h1, alt text, named controls, labelled inputs): no issues; supervision, monitoring and backup/restore steps written in `RUNBOOK.md`. Open: restore drill on the production host, manual screen-reader/keyboard pass.
- [ ] Production deploy per `DEPLOYMENT.md` (owner; checklist in `RUNBOOK.md` §1)
DoD: all negative scenarios automated; restore tested; runbook written; open questions Q18/Q19/Q26 answered or their defaults explicitly accepted.
**Phase 9 code work accepted by the owner 2026-12-10 (D88).** Restore drill and production deploy remain owner launch steps (`RUNBOOK.md` §1).

## Stage R: Business-model restructure (owner decisions D89–D110, 2026-12-27)
**Accepted 2026-12-31 (D115).** Evidence: closure report `docs/STAGE_R_CLOSURE_REPORT.md`; after it D111–D114 (backend `d49a478`, `20d6125`; website `bb11202`, `468a6c9`, `8a8d009`, `6975e49`); backend suite 397/397 on 2026-12-31 (after the demo-seeder month fix `e461293`).
Subscriptions replace commission; sale and commercial shops join rent; property and listing are separated; advertiser identity verification is mandatory; forms autosave. Detailed tasks, contracts to define, touched files and tests: `docs/STAGE_R_RESTRUCTURE_PLAN.md`. Runs before the production launch steps (D109, hold confirmed by the owner 2026-12-27). Each module is split into backend (-A/-B) and website (-C/-D) tasks, one per session; acceptance per module.
- [x] R0 Preconditions — **done 2026-12-27**: owner confirmed all data is fake and may be dropped/rebuilt (D100), the launch hold (D109) and the D110 defaults; workspace `CLAUDE.md` sequence updated to Stage R at the owner's request.
- [x] R1 Accounts gate (done 2026-12-27; contract `API_SPECIFICATION.md` §11.1) — Seeker/Advertiser sign-up, "advertise a property" for seekers, mandatory advertiser identity verification (server gate + site-wide banner + notification/email), home-page redirect with safe return path (D105–D107, D110 (4)).
- [x] R2 Browser autosave (done 2026-12-27) — shared draft hook; sign-up, verification text, booking request, support case, profile edit (D108; wizard autosave lands in R3).
- [x] R3 Property / listing separation (done 2026-12-27: backend `0be5f24`, website `152b20e`; contract §11.3; `next build` and browser pass done in R9) — property type categories and type-specific fields, hidden 1:1 unit, listings with purpose (sale/rent) and audience (family/student/commercial), rooms/beds inside one listing, statuses incl. `expired`/`closed`, one active sale + one active rent per property, listing-only review with post-moderation, property approval removed, ownership badge, sale viewing flow, new wizard with server drafts, public search/detail for sale and shops (D93, D101–D104, D110 (1)(2)(3)).
- [x] R4 Remove commission (done 2026-12-27: backend `b1f8280`, website `152b20e`) — commissions, refunds, `collected_via_platform`, `payments.record_platform`, commission settings/analytics/UI; coupons disabled until R8; referrals paused (D89, D91).
- [x] R5 Subscriptions (done 2026-12-27: backend `6f37f29` + `ebadc65`, website `792f586`; contract §11.4) — plans (admin-managed, seeded), subscription requests with receipt and manual approval, quotas, Free 4-month expiry, upgrade/downgrade/expiry/grace, reminders, public plans page, "My subscription", admin screens, subscription revenue (D90, D92, D98, D99, D110 (5)).
- [x] R6 Featured and priority (done 2026-12-27: backend `9d1cb4c`, website `2fafd11`; contract §11.5) — listing-level featured with plan credits and admin/campaign featuring, featured block (4, rotated, filtered), priority tier in the default sort (D94, D95).
- [x] R7 Statistics and support priority (done 2026-12-27: backend `f8d44a2`, website `2fafd11`; contract §11.6) — daily unique views, favorites/requests counts, per-plan stats screens, support case priority (D96, D97).
- [x] R8 Coupons on subscriptions (done 2026-12-27: backend `8e1637d`, website `2fafd11`; contract §11.7) — coupon redemption against subscription requests; referral rewards stay paused (D91).
- [ ] R9 Closure (implemented 2026-12-27: website copy `e473fc0`, docs/OpenAPI/checks, `STAGE_R_CLOSURE_REPORT.md`; **owner acceptance pending**) — copy changes (D109), docs/OpenAPI/matrix updated, full backend suite, `tsc` + `next build`, recorded browser pass per module (D73), owner acceptance.

## Later phases
Payment gateway, e-signature, agencies/co-owners, ~~subscriptions~~ (Stage R), saved searches, real-time messaging, staff 2FA: each starts with a design update to these docs and a decision recorded in `DECISIONS_AND_OPEN_QUESTIONS.md`.
