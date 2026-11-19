# Gap Analysis: Admin Requirements vs. Current Plan and Implementation

Source of requirements: `docs/ADMIN_REQUIREMENTS.md` (16 modules, verbatim from the client, not edited).
Product identity: **student housing platform** (the plan was a generic property rental marketplace).

## 0. How this analysis was done, and its limits

**Verified against the code on 2026-11-14.** The first pass of this analysis had no access to `backend/` or `website/`, so every statement about Phases 1–3c was tagged unverified. The repository has since been checked (section 4): migrations, `route:list`, seeders, policies, all 102 Pest tests (SQLite and MySQL 8.0), 23 Vitest tests, ESLint, `tsc` and Pint. **Code wins over docs**; every difference found is listed in section 3 (items 11 onward) and corrected in the other docs. Two things could **not** be verified from the upload: the repository-level CI workflow (not part of the upload) and the contents of any developer database (the project owner confirmed that all existing property data is test data, D56).

Batch C implementation was added on 2026-11-18: user statuses, property approval, rental modes, rooms/beds, hierarchy admin routes, and a refreshed 42-path Scribe export. The updated `PropertyAuthorizationTest` passes on SQLite; the remaining Batch C tests and MySQL/rollback verification have not been run. Section 4 below is the earlier Phase 1–3c verification and is not evidence that Batch C is complete.

Status legend: **Implemented** (built per the docs) · **Planned** (in the active plan as required) · **Partially planned** (partly in the plan or partly built; the gap is described) · **Missing** (not in the active plan, including items previously listed as Later/Deferred) · **Contradicts current plan** (the plan states the opposite, or a different model/status set).
Phase codes: **C** = new compatibility batch (additive changes to 3b) · 3d · 3e · 4 · 5 · 6 · 7 · 8 · 9 (see `IMPLEMENTATION_PLAN.md`).


**Totals (126 services):** Implemented: 5 · Planned: 0 · Partially planned: 33 · Missing: 68 · Contradicts current plan: 20


Notes on reading the table:
- Roles keep the keys `tenant` / `landlord`; UI and docs say Student / Owner (decision D23 below in `DECISIONS_AND_OPEN_QUESTIONS.md`).
- "Existing assets" were checked against the code (section 4); where the code differs from the first assumption it is stated in the row or in section 3.
- The word "reports" already meant *abuse reports* in the plan (`reports` table, `reports.view/handle`). The client's "Reports & Data Export" is a different thing; it uses `analytics.*` / `exports.*` permissions and the abuse table is named `abuse_reports` (not yet created).

## 1. Requirement-by-requirement table


### 1. Dashboard Overview & Analytics

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Dashboard Statistics | Partially planned | `GET /admin/dashboard`, permission `dashboard.view` (spec only) | Define widget set; add `dashboard.financial`; aggregate queries + short cache | 7 |
| Total Students | Partially planned | `users` + role `tenant` (Phase 2) | Count `tenant` users by status; UI label "Student" | 7 |
| Total Property Owners | Partially planned | `users` + role `landlord`, `landlord_profiles` | Count `landlord` users by status; UI label "Owner" | 7 |
| Total Properties | Partially planned | `properties` (3b), `properties.view_all` | Split by `approval_status`, `status`, derived Available/Rented | 7 |
| Available Units | Missing | `property_units` (3b) | Needs rooms/beds (C) and rentals (5); availability is derived, counted per rentable | 7 (data: C, 5) |
| Occupied Units | Missing | `property_units` (3b) | Same as above; occupancy = active rentals | 7 (data: C, 5) |
| Booking Statistics | Contradicts current plan | `rental_requests` design (never built) | Renamed `bookings`; exactly 5 statuses (no `expired`) | 5, 7 |
| Revenue Statistics | Contradicts current plan | none (payments deferred, "no payment code") | Revenue = collected commissions per currency; rent volume reported separately | 5, 7 |
| Recent Activities | Partially planned | `audit_logs`, `status_histories` (designed) | Permission-filtered feed over audit logs + status histories | 3d, 7 |
| Growth Analytics | Missing | `created_at` columns | Time-bucketed aggregates; snapshot table only if profiling demands | 7 |

### 2. User Management

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Students Management | Partially planned | `users`, role `tenant`, planned `GET /admin/users` (`users.view`) | Add `student_profiles`; filters by university/faculty/status | 3e, 7 |
| Owners Management | Partially planned | `landlord_profiles`, planned admin users list | Owner filters, verification badge | 7 |
| User Details | Partially planned | planned `GET /admin/users/{id}` | Add profile, status history, verification, activity summary | 7 |
| Create User | Missing | `app:create-admin` (CLI only) | `POST /admin/users` (`users.create`), invite/reset-link flow, status `pending` | 7 |
| Edit User | Missing | `PATCH /me` only | `PATCH /admin/users/{id}` (`users.update`); role-change rules; audited | 7 |
| Activate / Deactivate User | Partially planned | Active-user middleware, `users.manage`, planned suspend/activate | "Deactivate" = set `suspended` with reason; `deactivated` kept as legacy value | C, 7 |
| Delete User | Missing | `users.deleted_at` | Soft delete + anonymization job per retention setting; blockers return 409; `users.delete` | 7 |
| User Verification | Missing | `landlord_profiles.verification_status` (reserved, unused) | `verification_requests` + private-disk documents; student verification | 7 |
| User Status | Contradicts current plan | `users.status` = active|suspended|deactivated | Additive enum extension: add `pending`, `blocked`; keep `deactivated` | C |
| User Activity History | Missing | `audit_logs` (admin actions only), `users.last_login_at` | `user_activities` + `login_history`; `GET /admin/users/{id}/activity` | 7 |

### 3. Property Management

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Properties List | Implemented | `GET /admin/properties` (3b, `properties.view_all`) | Add filters `approval_status`, `is_featured`, derived status | C |
| Property Details | Partially planned | `GET /admin/properties/{id}` (units, amenities, landlord) | Add images, approval fields, rooms/beds, occupancy, verification, reports | C, 7 |
| Add Property | Contradicts current plan | Landlord create (3b); admin was read-only by decision | `POST /admin/properties` (`properties.manage`) reusing the same service; owner chosen explicitly | C |
| Edit Property | Contradicts current plan | Landlord update; `PropertyPolicy::manage` | `PUT/PATCH /admin/properties/{id}`; extend `PropertyPolicy::manage` in one place | C |
| Delete Property | Contradicts current plan | Landlord archive/restore; `deleted_at` reserved for admin removal | Admin archive + soft delete; blocked while listings/rentals are non-terminal | C |
| Approve / Reject Property | Missing | Listing moderation pattern (planned `ListingWorkflowService`) | `properties.approval_status` + approve/reject endpoints (`properties.approve`) | C |
| Property Verification | Missing | deferred "future verification" | `verification_requests` (subject = property) + documents on private disk | 7 |
| Property Status | Contradicts current plan | `properties.status` = active|archived only | Keep `status`; add `approval_status`; Available/Rented derived; Inactive = archived | C |
| Featured Properties | Missing | deferred "paid/featured promotion" | `properties.is_featured`; search puts featured first; scheduling in Phase 8 | C, 8 |
| Reported Properties | Partially planned | planned `reports` (listing|user) | Table named `abuse_reports`; add `property` reportable type; admin queue | 6 |

### 4. Units, Rooms & Beds Management

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Units Management | Contradicts current plan | Landlord unit CRUD (3b); admin read-only | Admin write via `units.manage`; add `rental_mode` | C |
| Rooms Management | Missing | none | New `rooms` table; landlord + admin endpoints | C |
| Beds Management | Missing | none | New `beds` table; landlord + admin endpoints | C |
| Unit Availability | Missing | unit `status`; planned listing `available_from/until` | Derived Available / Reserved / Occupied from rentals | 5 |
| Room Pricing | Missing | price lives on `rental_listings` (3d) | Price per rentable on its listing; admin review view; no duplicate price column | 3d, 7 |
| Bed Pricing | Missing | same | Same | 3d, 7 |
| Occupancy Management | Missing | `property_units.max_occupants` | `rentals.occupants_count`; occupancy endpoints per unit/room/bed | 5 |
| Availability Updates | Missing | none | Rental start/end/cancel transitions update derived state, history, notifications | 5 |

### 5. Booking & Rental Management

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Booking Requests | Partially planned | `rental_requests` design (Phase 5) | Rename to `bookings`; admin list via `bookings.view_all` (legacy `requests.view_all` kept) | 5 |
| Booking Details | Partially planned | same | Add student snapshot, rentable, owner | 5 |
| Booking Status | Contradicts current plan | `pending|accepted|rejected|cancelled|expired` | Five statuses; expiry becomes `cancelled` + reason code `expired` | 5 |
| Booking Approval | Contradicts current plan | Landlord accepts; D8 "accepted = intent only"; admin read-only | Admin override (`bookings.manage`); D8 superseded at completion only | 5 |
| Rental Records | Missing | leases deferred | `rentals` created when a booking completes | 5 |
| Rental Details | Missing | leases deferred | Rental detail endpoints for student, owner, admin | 5 |
| Rental Period | Missing | listing `rental_period` | `start_date`/`end_date` + price snapshot | 5 |
| Contract Management | Missing | private disk planned (D20), lease docs deferred | `rental_contracts` on private disk, authorized streaming, admin review | 5 |
| Rental Cancellation | Missing | none | Cancel with reason, actor, history | 5 |
| Rental History | Missing | `status_histories` | History endpoint; rentals never deleted | 5 |

### 6. Payments & Financial Management

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Payments Overview | Contradicts current plan | none; "No payment code in the MVP" | Record-keeping `rent_payments`; admin overview | 5 |
| Student Rent Payments | Contradicts current plan | none | Schedule rows per rental; student reports paid; owner/admin confirms | 5 |
| Payment Records | Contradicts current plan | none | Filters by student, property, rental | 5 |
| Outstanding Payments | Contradicts current plan | none | Derived: `due` + `overdue` per currency | 5 |
| Overdue Payments | Contradicts current plan | scheduler planned (Phase 5, expiry job) | Scheduled overdue-detection job (idempotent) | 5 |
| Platform Commission | Contradicts current plan | Q1 was open; deferred | Calculation from settings (payer, fixed/percent, trigger); nothing generated until configured | 5 |
| Commission Records | Contradicts current plan | `commissions` listed as future | Separate ledger: payer `student|owner`, status `due|collected|waived` | 5 |
| Commission Collection | Contradicts current plan | none | Collect/waive actions with reason, audited (`commissions.manage`) | 5 |
| Refund Management | Contradicts current plan | `refunds` listed as future | `refunds`; only for payments with `collected_via_platform = true` | 5 |
| Financial Reports | Missing | none | Per-currency aggregates + export | 7 |

### 7. Maintenance Management

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Maintenance Requests | Missing | none | `maintenance_requests` (+ attachments on private disk) | 6 |
| Request Details | Missing | none | Detail with property/unit/room/bed, requester, history | 6 |
| Request Status | Missing | `status_histories` | Pending → In Progress → Resolved | Rejected | 6 |
| Assign Maintenance | Missing | none | `assigned_to` (staff or owner), audited | 6 |
| Maintenance History | Missing | none | Per-property history endpoint | 6 |
| Maintenance Reports | Missing | none | Counts by type/status/period + export | 7 |

### 8. Reviews & Ratings Management

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Property Reviews | Missing | "reviews/ratings" listed under Later | `reviews` (subject property), tied to a completed rental | 6 |
| Owner Reviews | Missing | same | `reviews` (subject user with role owner) | 6 |
| User Reviews | Missing | same | `reviews` (subject user) | 6 |
| Review Moderation | Missing | none | Moderator queue, `reviews.moderate` | 6 |
| Delete / Hide Review | Missing | none | `published ⇄ hidden`; soft delete; audited | 6 |
| Reported Reviews | Partially planned | planned `reports` (polymorphic) | `abuse_reports.reportable_type = review` | 6 |

### 9. Complaints & Support Management

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Support Tickets | Missing | none | `support_cases` type `ticket` | 6 |
| Complaints Management | Missing | none | `support_cases` type `complaint` | 6 |
| Complaint Details | Missing | none | Parties, related booking/rental/property | 6 |
| Complaint Status | Missing | `status_histories` | Open → In Progress → Resolved → Closed | 6 |
| Dispute Management | Missing | none | `support_cases` type `dispute` (student vs owner), outcome note | 6 |
| Assign Support Agent | Missing | Spatie staff roles (future) | `assigned_to` limited to staff holding the matching permission | 6 |
| Support History | Missing | `status_histories`, `audit_logs` | `support_case_messages` incl. internal notes + status history | 6 |

### 10. Notifications Management

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Send Notifications | Partially planned | Laravel `notifications` (database channel, Phase 5) | Admin send endpoint (`notifications.send`) | 6 |
| Targeted Notifications | Missing | none | Audience filter (role, user ids, university, status) | 6 |
| Push Notifications | Missing | "push providers" under Later | `device_tokens` + API contract only; provider behind an interface; mobile app is built elsewhere | 6 |
| Notification History | Partially planned | `notifications` table | `notification_broadcasts` + `notification_deliveries` | 6 |
| Notification Templates | Missing | none | `notification_templates` (key, channel, locale, placeholders) | 6 |
| System Alerts | Partially planned | domain events → notifications (planned) | Staff alert subscriptions via `alerts.receive` | 6 |

### 11. Locations & Universities Management

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Universities Management | Missing | none | `universities` + admin CRUD (deactivate, never delete) | 3e |
| Faculties Management | Missing | none | `faculties` under a university | 3e |
| Cities & Areas | Implemented | `locations` hierarchy + admin CRUD (3a) | Nothing structural | — |
| Locations Management | Implemented | `properties.location_id`, lat/lng (3b) | Nothing structural | — |
| Nearby Places | Missing | none | `nearby_places` + `property_nearby_places` | 3e |
| Categories Management | Implemented | `property_types` + admin CRUD (3a) | Seed set decided in D58; public search labels and filters by Category | 3e.5 |

### 12. Content Management – CMS

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Static Pages Management | Partially planned | public static page routes (Phase 4, hard-coded) | `cms_pages`; Phase 4 ships placeholder content | 8 |
| About Us | Partially planned | static route | CMS page key `about` | 8 |
| Contact Us | Missing | static route only | Contact details via settings; `contact_messages` form (throttled) | 8 |
| Privacy Policy | Partially planned | static route | CMS page key `privacy` | 8 |
| Terms & Conditions | Partially planned | static route | CMS page key `terms` | 8 |
| FAQs Management | Partially planned | `faq` route (Phase 4) | `faqs` table + admin CRUD | 8 |
| Banners Management | Missing | none | `banners` (public disk image, placement, schedule) | 8 |
| Promotional Content | Missing | none | `banners.type = promo` | 8 |

### 13. Marketing & Promotions

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Promotional Campaigns | Missing | none | `campaigns` | 8 |
| Discount Coupons | Missing | none | `coupons` + `coupon_redemptions`; target = commission discount (default) | 8 |
| Featured Listings | Missing | deferred "paid/featured promotion" | Property-level featured flag with schedule and campaign link | 8 |
| Referral Program | Missing | none | `referral_codes`, `referrals`; reward = auto-issued coupon | 8 |
| Campaign Analytics | Missing | none | Redemption/attribution metrics; impressions/clicks deferred (open question) | 8 |

### 14. Reports & Data Export

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Users Reports | Missing | none ("reports" in the plan = abuse reports) | `/admin/analytics/users` | 7 |
| Properties Reports | Missing | none | `/admin/analytics/properties` | 7 |
| Occupancy Reports | Missing | none | `/admin/analytics/occupancy` | 7 |
| Booking Reports | Missing | none | `/admin/analytics/bookings` | 7 |
| Financial Reports | Missing | none | `/admin/analytics/financial` (finance permission) | 7 |
| Maintenance Reports | Missing | none | `/admin/analytics/maintenance` (+ complaints) | 7 |
| Date Filters | Missing | none | `filter[from]`, `filter[to]` on every analytics and export endpoint | 7 |
| Export Reports | Missing | private disk planned | `report_exports`, queued jobs, CSV/XLSX/PDF, private disk, authorized download | 7 |

### 15. Admin Users & Permissions

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| Admin Accounts | Partially planned | `platform_owner` via CLI; "advanced admin roles" under Later | `/admin/staff` endpoints; staff are users holding a staff role | 7 |
| Roles Management | Partially planned | Spatie tables, permission `roles.manage` (named) | Role CRUD endpoints; protected system roles | 7 |
| Permissions Management | Partially planned | Spatie, granular names (3a tests) | Permission catalog endpoint; assign subsets; anti-escalation rule | 7 |
| Role Assignment | Partially planned | Spatie `model_has_roles` | Assign/revoke endpoints; last `platform_owner` protected | 7 |
| Access Control | Implemented | permission middleware + policies, tested (Phase 2, 3a) | Add new permission names; keep "permission only, not role" rule | C onward |
| Admin Activity Logs | Partially planned | `audit_logs` designed (Phase 6) | Moved to 3d; staff activity filter | 3d, 7 |
| Login History | Missing | `users.last_login_at` | `login_history` table via auth events listener | 7 |

### 16. System Settings & Security

| Requirement | Status | Existing assets to reuse | What must change | Phase |
|---|---|---|---|---|
| General Settings | Partially planned | `settings` table designed (Phase 6) | Moved to 3d; typed registry with defaults | 3d, 7 |
| Platform Commission Settings | Contradicts current plan | none; commercial features deferred | `commission.*` keys; unset = no commission generated | 3d, 5 |
| Booking Settings | Partially planned | `request expiry 14 days` (D9), `listing.reedit_requires_review` | `booking.*` keys | 3d, 5 |
| Rental Settings | Missing | none | `rental.*` keys (allowed periods, overdue grace, ...) | 3d, 5 |
| Notification Settings | Missing | none | `notification.*` keys | 3d, 6 |
| File Management | Partially planned | `config/media.php`, private disk (planned), orphan cleanup (future) | Admin file catalog over image/document stores; orphan cleanup command | 7 |
| Audit Logs | Partially planned | `audit_logs` designed; 3a entries waiting | Moved to 3d; viewer endpoint (`audit_logs.view`) | 3d, 7 |
| Security Settings | Partially planned | configurable rate limits, session config (env) | Small runtime subset in settings; the rest stays env/config (open question) | 3d, 7 |
| System Configuration | Partially planned | env + `settings` | Public-settings endpoint for the site; no secrets in `settings` | 3d, 7 |

## 2. Impact on completed work

Principles: schema changes are **new, append-only migrations**; no existing migration is edited. No breaking schema change is required. The only behavior-changing point is widening `PropertyPolicy::manage` for admins (tests that asserted "admin cannot write" flip). This section was verified against the code on 2026-11-14 (section 4).

Tables not yet created (per the docs) are **not** affected because they can still be defined correctly: `rental_listings`, `favorites`, `rental_requests` (now `bookings`), `viewing_appointments`, `conversations*`, `messages`, `notifications`, `reports` (now `abuse_reports`), `audit_logs`, `settings`. The 2026-11-18 Batch C implementation also adds `rooms`, `beds`, and `status_histories` to the implemented table set; those changes are not yet test-verified. Other implemented tables: users, Spatie tables, landlord_profiles, currencies, locations, property_types, amenities, properties, property_units, property_amenities, unit_amenities, property_images, framework tables.

### Phase 1 – Foundation (done)
- **Tables / models / policies:** none affected.
- **Endpoints:** the shared error format stays; new error codes are added (additive, listed in `API_SPECIFICATION.md §1`). `GET /api/v1/health` unchanged.
- **Tests:** none need to change. New CI needs: scheduler/queue smoke tests (Phase 5), MySQL 8 job already exists.
- **Config:** new env placeholders (`PRIVATE_DISK`, queue/schedule requirements pulled forward to Phase 5; see `DEPLOYMENT.md`).
- **Change type:** additive.

### Phase 2 – Users, roles, permissions (done; verified; the email-links task is closed, the manual login → dashboard check and the owner profile endpoints are still open)
- **Tables:** `users.status` ENUM gains `pending` and `blocked` (keeps `deactivated`). Additive on MySQL (`ALTER ... MODIFY`). On SQLite (used by the test suite) Laravel rebuilds the table for a column change, so run the migration and `migrate:rollback` on both drivers. Spatie tables: no schema change, only data (new permissions and staff roles through idempotent seeders). `landlord_profiles`: unchanged.
- **Models:** `User` status enum/cast gains two cases; new `StudentProfile` (3e). `LandlordProfile` unchanged.
- **Middleware / policies (verified):** the non-`active` check is **duplicated in four places**: `EnsureUserIsActive`, `LoginController`, `TokenController` (each throws `account_suspended` for any status other than `active`) and the `User`/`UserStatus` helpers. C.1 must change all of them: `blocked` → `403 account_blocked`; `pending` → may log in but only reach `/me`, profile and verification routes, other routes `403 account_pending`; `suspended` and `deactivated` keep `403 account_suspended`. The middleware order in `bootstrap/app.php` (access middleware before `SubstituteBindings`) must not change. The migration `down()` must remap `pending`/`blocked` rows before shrinking the ENUM (MySQL error 1265 otherwise).
- **Endpoints:** `POST /register` unchanged (still creates `active`; `pending` only for admin-created accounts or when setting `registration.requires_approval` is on, default off). `/me` gains `status` and `student_profile` (additive).
- **Seeders:** role/permission seeder extended with new permission names and staff roles (`support_agent`, `moderator`, `finance`, `content_manager`); `platform_owner` keeps "all permissions". `app:create-admin` unchanged.
- **Tests (verified):** `RolesAndPermissionsNegativeScenariosTest` (5 tests, scenarios 5, 7, 9) and `AuthTest` keep passing unchanged: no test hard-codes the permission list, the role list or the allowed `users.status` values, and `deactivated` appears in no test. New status-matrix tests are added. `EmailLinksTest` (3 tests) passes on SQLite and MySQL.
- **Frontend (verified):** the words "Tenant"/"Landlord" appear only in `(dashboard)/tenant|landlord/{layout,page}.tsx` titles and the `RegisterForm.tsx` options ("Rent a property" / "List my property"). **No Vitest test asserts them** (the 23 tests assert role keys and the paths `/tenant`, `/landlord`, which do not change), so no Vitest test changes. The website `User.status` type (`src/types/auth.ts`), `lib/auth/access.ts` (any non-`active` user is sent to `/login`) and `LoginForm.tsx` (handles only `account_suspended`) must learn the new statuses and codes. There is no i18n setup yet (Arabic + English with RTL is decided, D54).
- **Change type:** additive (enum values, labels, seed data).

### Phase 3a – Reference data (done)
- **Tables:** none changed. `property_types` is reused as "property categories". `locations` is referenced by the new `universities.location_id`.
- **Seeders (verified):** `RoleAndPermissionSeeder` seeds exactly 15 permissions and 3 roles; `ReferenceDataSeeder` seeds 5 currencies, 5 active student-housing property types and 14 amenities; the dev seeders create 3 users and 8 locations and **no properties**. Q5's category set is recorded in D58. Legacy property-type rows are deactivated rather than deleted so existing property references remain valid.
- **Endpoints / permissions:** unchanged. New permissions (`universities.manage`, `nearby_places.manage`) follow the same pattern; the granular-permission tests are extended, not rewritten.
- **Open item closed later:** "Audit-log entries for admin catalog changes" is completed in 3d, when `audit_logs` exists.
- **Change type:** additive.

### Phase 3b – Properties and units (done)
- **Tables:**
  - `properties`: add `approval_status`, `approval_reviewed_by`, `approval_reviewed_at`, `approval_rejection_reason`, `is_featured`, `featured_at`. Rows that exist at migration time are backfilled to `approved` so nothing disappears; new rows default to `pending` (D30).
  - `property_units`: add `rental_mode` (default `whole_unit`).
  - New: `rooms`, `beds`.
  - `property_amenities`, `unit_amenities`: unchanged.
- **Models / factories:** `Property`, `PropertyUnit` casts and enums; new `Room`, `Bed`. New columns are **not** fillable from owner payloads (except `rental_mode` on units). Factories default `approval_status` to `approved` so existing tests keep their meaning; explicit `pending`/`rejected` states are added.
- **Policies (verified):** `PropertyPolicy::manage` is today `hasRole('landlord') && landlord_id === user.id`; `PropertyUnitPolicy::manage` delegates to it; 16 controller calls (landlord property, unit, image) use `authorize('manage', …)`; route bindings `landlordProperty`/`landlordUnit` live in `AppServiceProvider`. It becomes: (landlord role AND owner) **or** user with `properties.manage`; **the role check stays in the owner branch** (a tenant owning a row stays denied, tested). Landlord routes stay behind `role:landlord` plus ownership-scoped binding (not-yours = 404; an admin calling a landlord route gets 403 from the role check), so scenario 1 stays valid. Admin routes use an unscoped binding and the same policy. `RoomPolicy`/`BedPolicy` delegate to it through the parent property.
- **Endpoints:** every existing 3b route keeps path, rules and status codes; responses gain fields (additive). `PUT/PATCH /landlord/units/{id}` may carry `rental_mode` (guarded by `422 rental_mode_conflict`). New endpoints: rooms, beds, admin property write, approve/reject, feature.
- **Open 3b items stay in 3d** and are widened: archiving a property pauses its active listings; archiving a unit, room or bed is blocked while it has a non-terminal listing or rental.
- **Tests that change (verified; exact names):**
  1. `PropertyAuthorizationTest` › `admin read access to properties is permission gated and read-only` (lines 122–148): lines 144–146 assert `POST /admin/properties` and `DELETE /admin/properties/{id}` return **405**; they flip to 403 without `properties.manage` and 2xx with it. Rename the test.
  2. `PropertyAuthorizationTest` › `the policy is the single ownership rule: owner landlord only` (line 109): still passes; add the admin-with-`properties.manage` case and rename.
  3. `PropertyImageAuthorizationTest` › `platform owners can see images through the read-only admin view` (line 111): title only; admin image tests are new.
  4. `PropertyManagementTest` › `landlord creates a property owned by themselves and ignores client-supplied ownership and status` (line 29) and `landlord creates units with amenities and unit names are unique per property` (line 136): extend (not broken) with `approval_status`/`is_featured` payloads ignored, the `pending` default and `rental_mode`.
  5. Exact-JSON-shape tests: **none exist** (only the subset-tolerant `assertJsonStructure` at `PropertyManagementTest.php:228`); default-value tests: none for the new columns.
  6. Unchanged and must stay green: `PropertyAuthorizationTest` scenario 1 (property and unit) and `guests get 401 and tenants and platform owners get 403 on landlord endpoints` (a `platform_owner` stays 403 on `/landlord/*` through the role middleware), `PropertyImageAuthorizationTest` landlord/403/401 tests, all 22 `PropertyImageTest` tests. Scenario 1 is duplicated for rooms and beds (new tests).
  Support files: `database/factories/PropertyFactory.php` (default `approval_status = approved`, plus `pending()`/`rejected()` states).
- **Change type:** additive schema; behavior-changing only for item 3.

### Phase 3c – Property images (done)
- **Tables:** none. The `RESTRICT` rule on `property_images.property_id` (MySQL error 1215) stays.
- **Services / policies:** `PropertyImageService` and `ImageProcessor` are reused unchanged for admin image management (`/admin/properties/{id}/images`, needs `properties.manage`). The image policy follows `PropertyPolicy::manage`, so admins with the permission gain image rights (behavior widening).
- **Tests (verified):** none change; image tests hard-code `Storage::fake('public')` while `PropertyImageService` reads `config('media.disk')`, so the service can be reused for another disk but the tests only cover `public`. Add admin-image and room/bed-association tests; keep mutation checks.
- **Notes:** D20 is activated: private documents (contracts, verification files, maintenance attachments, exports) live on a separate private disk and are never served by URL.
- **Change type:** additive.

## 3. Disagreements found (between documents, and between documents and code)

This section lists doc-vs-doc inconsistencies (items 1–10, first pass) and code-vs-doc differences found by the verification (items 11 onward). Everything is corrected in this change set unless noted.

1. `IMPLEMENTATION_PLAN.md` legend says "everything below is `[ ]`" while Phases 1, 2, 3a–3c carry `[x]` items. Legend corrected.
2. `DATABASE.md` header says "design only; no migrations exist yet" while "Implemented so far" lists nine implemented tables. Header corrected.
3. `DATABASE.md §9` puts `rental_listings` (#10) before `property_images` (#11), but 3c shipped without `rental_listings`. **Verified:** the 14 real migration files (all dated 2026-11-03) end with `property_images`; numbers are kept as identifiers and the execution order is stated in §9.
4. `IMPLEMENTATION_PLAN.md` Phase 3 contains stale unchecked bullets ("Migrations 4–11", "Property/unit CRUD…", "Image upload…") that duplicate work already done under 3a–3c. They are folded into the new batch structure.
5. `DECISIONS_AND_OPEN_QUESTIONS.md` has two `D13` rows; the Scribe decision became `D22`. **Verified:** no code, test, config or website file cites `D13` or any other D-number, so nothing to update in code.
6. `README.md` stated 101 Pest tests. **Verified:** the real count is **102** (SQLite and MySQL 8.0), including `EmailLinksTest` (3 tests, passing). README and plan corrected; the email-links task is `[x]`.
7. `API_SPECIFICATION.md §1` said the OpenAPI export is `docs/openapi.json` with a CI staleness check. **Verified:** Scribe writes `backend/storage/app/private/scribe/openapi.yaml` + `collection.json`, serves `/docs`, `/docs.openapi`, `/docs.postman`, and the export is **stale** (13 paths). No staleness check exists in `backend/`/`website/`; the repo-level CI was not in the upload. Spec corrected; regeneration is task C.9 (reported, not changed).
8. `API_SPECIFICATION.md §5` and `§6` have prose paragraphs in the middle of tables, so the rows after them (listing endpoints, `GET/PUT /admin/settings`, `GET /admin/audit-logs`) do not render as table rows. Fixed by restructuring.
9. `FEATURES_AND_ROADMAP.md` lists audit logs and settings in the MVP admin scope while the plan placed `audit_logs`/`settings` in Phase 6 and 3a was blocked on them. Resolved by moving both to 3d.
10. `ROLES_AND_PERMISSIONS.md` says the admin is "view only" for properties/units/images and has no `*.manage` permission for them; superseded by the requirements (D31).
11. **User status is checked in four places**, not one middleware (`EnsureUserIsActive`, `LoginController`, `TokenController`, `User`/`UserStatus` helpers). Plan C.1 widened.
12. **`PropertyPolicy::manage` includes the `landlord` role check**, not only ownership. Docs corrected; C.7 keeps it.
13. **`/me` already returns `status`, `role`, `roles`**; `PATCH /me` accepts only `name, phone, locale` (no `avatar`); `PUT /me/password` returns 200. API spec corrected.
14. **Error codes** `conflict` and `http_error` exist and were missing from the spec list.
15. **`GET/PUT /landlord/profile` does not exist** although the spec listed it under Phase 2. Now an open task in the plan.
16. **No `private` disk and no `PRIVATE_DISK` variable exist**; the `local` disk (root `storage/app/private`) is the only private store. D55 decides a named `private` disk in Phase 5.0. DEPLOYMENT.md annotated.
17. **DATABASE.md pivot FKs**: `amenity_id` is `RESTRICT`, not `CASCADE`. Corrected.
18. **Migration `down()` for `users.status`** must remap new values or MySQL rollback fails (error 1265; reproduced in a throwaway migration, not kept).
19. **Not verifiable from the upload:** repository-level CI workflow; contents of any developer database.

## 4. Code verification results (2026-11-14)

Environment: PHP 8.3.6, MySQL 8.0.46, SQLite (in-memory, as `phpunit.xml`), Node 22; dependencies installed from `composer.lock` / `package-lock.json` (Laravel 13.39, Sanctum 4.3, spatie/laravel-permission 8.3, Scribe 5.11, Next 16.4, React 19.3, Vitest 5.1). No application code, migration, test or seeder was changed.

### 4.1 The 12 checklist items

| # | Check | Result |
|---|---|---|
| 1 | Tables that must not exist | **Confirmed absent.** 14 migrations; the last is `property_images`. |
| 2 | `users.status` | `ENUM('active','suspended','deactivated')`, default `active`, indexed. Extension tested: up works on SQLite (rebuild keeps data/FKs/index) and MySQL; `down()` must remap new values. |
| 3 | `PropertyPolicy`, bindings, callers | `hasRole('landlord') && landlord_id === user.id`; `PropertyUnitPolicy` delegates; 16 `authorize('manage')` calls; bindings in `AppServiceProvider`. |
| 4 | Seeder permission names | 15 permissions exactly as documented; **`requests.view_all` is seeded** (kept as alias of `bookings.view_all`); 3 roles only. |
| 5 | Negative-scenario and granular tests | No exact permission lists, no "admin cannot write" assertion in `RolesAndPermissionsNegativeScenariosTest`; the admin-cannot-write assertions are in `PropertyAuthorizationTest` (§2, Phase 3b). |
| 6 | Defaults and exact-JSON tests | None exist for new columns; only subset `assertJsonStructure`. |
| 7 | `D13` in code | No D-number is cited anywhere in code. |
| 8 | Scribe export and CI | `storage/app/private/scribe/openapi.yaml`, stale (13 paths); CI not verifiable. |
| 9 | Register flow, `deactivated` | Register creates `active`; `deactivated` exists only in the enum. |
| 10 | Website labels | Not in any Vitest test; only in titles/layouts and `RegisterForm`. |
| 11 | Private disk | Not configured (`local`, `public` only); `MEDIA_DISK=public`. |
| 12 | Image tests and disk | Tests use `Storage::fake('public')`; the service uses `config('media.disk')`. |

### 4.2 Test runs

| Run | Result |
|---|---|
| Pest, SQLite | 102 passed, 773 assertions |
| Pest, MySQL 8.0.46 | 102 passed, 773 assertions |
| `EmailLinksTest` | 3/3 on both |
| MySQL `migrate:fresh --seed`, `migrate:rollback`, `migrate` | all succeeded |
| Vitest | 23 passed (6 files) |
| ESLint / `tsc --noEmit` / Pint | pass / pass / pass (140 files) |
| Prettier (website, `prettier --check .`) | **fails on 2 pre-existing files**: `src/__tests__/authApi.test.ts`, `src/__tests__/xsrf.test.ts` (not changed here; formatting-only fix for a later code task) |
| Playwright, manual login → dashboard | not run |

### 4.3 Real data check
No database was supplied. The seeders create no properties; the project owner confirmed that all existing data is test data, so existing properties are backfilled to `approved` (D56).
