# Stage R — Business-model restructure plan

**Created:** 2026-12-27 · **Status:** R0–R2 done 2026-12-27; R3–R9 done 2026-12-27 (closure report `STAGE_R_CLOSURE_REPORT.md`, waiting for owner acceptance) · **Decisions:** D89–D110 (`../DECISIONS_AND_OPEN_QUESTIONS.md` §A3) · **Roadmap entry:** `IMPLEMENTATION_PLAN.md` → "Stage R".

What changes: subscriptions replace commission; sale and commercial shops join rent; the property (asset) is separated from the listing (offer) in creation, verification and review; advertiser identity verification becomes mandatory; forms autosave. Paths: backend = `files/backend/`, website = `jebril frontend/makanza/src/`.

## 1. How to execute
- **One task per session** (IDs `R1-A`, `R3-C`, …). Read §1–§2, the task, and only the files it lists. `-A/-B` = backend, `-C/-D` = website.
- **Contracts first.** Each backend task writes its exact endpoints, payloads, error codes and columns into `API_SPECIFICATION.md` and `DATABASE.md` with the code. A website task integrates only what a finished backend task shipped (no invented fields).
- **Data.** D100: Stage R can rebuild data (`migrate:fresh --seed`) only after R0 confirms that every database is test-only. Use new forward migrations, and each one must roll back (DoD: MySQL 8 and SQLite).
- **Definition of done** stays as in `IMPLEMENTATION_PLAN.md`: validation, policy and permission, mass-assignment guard, audit for admin and sensitive actions, API spec and OpenAPI (`.scribe/`, `php artisan scribe:generate`), tests.
- **Verify** every task:
  - Backend: `php artisan test --filter=<area>`, then the full suite at the end of the module.
  - Website: `npx tsc --noEmit`, `npm run build`, plus a recorded browser check against the real local API (D73).
- **Docs.** Update `AI_PROGRESS.md` and `AI_HANDOFF.md` after every task. Tick `IMPLEMENTATION_PLAN.md` only with evidence.
- **API clients.** The API is client-agnostic (D2, mobile app built elsewhere), so every breaking change goes into an "API changes — Stage R" list in `API_SPECIFICATION.md`.

## 2. Target model

### 2.1 Accounts (R1)
- **Role keys stay** (D23): `tenant` = Seeker, `landlord` = Advertiser.
- **Becoming an advertiser.** A seeker can enable advertising: the `landlord` role is added, the user keeps `tenant`, and a `LandlordProfile` is created (D105).
- **Advertiser gate.** It allows an action only when `landlord_profiles.verification_status = verified`.
  - Otherwise: 403 `identity_unverified`.
  - Gated actions: listing submit, resume and renew; subscription requests; feature a listing; owner messages; booking accept and complete; viewing confirm.
  - Never gated: drafts, property CRUD, profile, verification.
  - `users.status` stays `active` (D110 (4)).

### 2.2 Property = the asset (R3)
- **Types.** `property_types` gets `category` ∈ `residential|commercial` and `allows_room_rental` (bool).
  - Seed: apartment (residential, rooms yes), studio (residential, rooms no), villa (residential, rooms yes), shop (commercial, rooms no).
  - The old types (`shared_room`, `private_room`, `shared_bed`, and the inactive legacy ones) are removed by the reseed (D100) or deactivated (D13).
- **`properties` columns.**
  - Removed: `approval_status`, `approval_reviewed_*` and `approval_rejection_reason` (D103).
  - Featured columns move to listings in R6. Keep them until R6 so that search does not break between modules.
- **Unit.** `property_units` stays a **hidden 1:1** record (D110 (2), D66). It holds the specs:
  - Existing: `bedrooms`, `bathrooms`, `area_sqm`, `floor`, `furnishing`, `rental_mode`.
  - New: `floors_count` (villa), `frontage_width_m`, `utilities` (json: electricity, water, bathroom), `allowed_activity`.
  - Validated per category: a shop has no bedrooms or furnishing; residential has no frontage or activity.
- **Rooms and beds.** Kept for rent-student `per_room` and `per_bed`. Add `price_amount` to `rooms` and `beds`: the price of each place now lives on the place, not in one listing per place.
- **Verified property.** It is true when the latest `property_ownership` request is approved (D79). Exposed as `property.verified` on public and owner resources (badge, D103).

### 2.3 Listing = the offer (R3)
- **Table.** Keep the `rental_listings` table and the `RentalListing` model name in R3. A rename is pure churn; it can be its own mechanical task later if wanted.
- **New columns:**
  - `purpose` ∈ `sale|rent`.
  - `audience` ∈ `family|student|commercial` (null for sale).
  - `price_amount`: the sale price, or the monthly rent. For per_room and per_bed it is the lowest place price, kept in sync.
  - Sale only: `price_negotiable` (bool), `payment_method` ∈ `cash|installments|both`, `installment_details` (text).
  - Rent: `deposit_amount` (kept), `min_duration_months`, `available_from` (kept), `included_utilities` (json).
  - `expires_at` (Free plan).
  - `edited_needs_review` (bool) and `edited_at`: post-moderation (D103). The unused `listing.reedit_requires_review` setting is retired.
- **Removed columns:**
  - `rentable_type`, `rentable_id`, `active_unit_id`, `active_room_id`, `active_bed_id` (D93 supersedes D26).
  - `rental_period`, because rent is monthly only. Also remove the `rental.allowed_periods` setting.
- **Uniqueness.** One non-terminal listing per purpose per property, using two STORED generated columns with UNIQUE indexes in the D26 style (no string concatenation): `active_sale_unit_id` and `active_rent_unit_id`. Non-terminal = `draft|pending_review|published|paused|expired`.
- **Allowed combinations** (D102), checked on the server from the type:
  - Residential: sale, or rent with audience `family` or `student`.
  - Commercial: sale, or rent with audience `commercial`.
  - `per_room` and `per_bed` only when the audience is `student` and the type has `allows_room_rental`. Every other case is `whole_unit`.
- **Statuses** (D102):

```
draft ──submit*──▶ pending_review ──admin approve──▶ published ──owner pause──▶ paused ──resume*──▶ published
  ▲                     │ admin reject                │  │  Free plan: expires_at reached → expired ──renew*──▶ published
  └──── owner edit ─────┘──▶ rejected ──edit──▶ draft │  └─ owner: sold/rented, or system: no free place (D110 (3)) → closed
any non-terminal ──owner──▶ archived                  └─ published edit: price/availability live; other fields live + edited_needs_review
* = advertiser gate (R1) + plan quota (R5). Renew without changes goes straight to published; with changes it goes to pending_review.
```
- **Quota** (D93): counts `published` and `pending_review` only.

### 2.4 Bookings and viewings (R3)
- **Rent listings** keep the booking flow (D27/D28). For `per_room` and `per_bed`, `POST /tenant/bookings` also names the place (room or bed) of the listing's unit. Bookings and rentals already store `rentable_type`/`rentable_id`, and the rentals' active-place UNIQUE columns stay.
- **Completing a booking** closes the listing only when no free place remains (D110 (3)). This replaces `systemPauseForRental` for multi-place listings.
- **Sale listings** refuse bookings (422 `listing_not_rentable`). Viewing appointments and conversations work. The owner's phone is shown after the owner accepts the viewing (D104).
- **Student profile requirement** (D110 (1)): `booking.require_student_profile` applies to `audience=student` only.

### 2.5 Subscriptions (R5)
- **`plans`**: key, name_en, name_ar, price_amount, currency_code, listings_limit, featured_credits, priority_tier, stats_level (`none|basic|detailed|advanced`), support_level (`normal|priority|premium`), listing_duration_days (Free = 120, otherwise null), is_default, is_active, sort_order.
  - Seeded with the D92 figures.
  - No delete; deactivate instead (D13 style).
- **`subscriptions`**: user_id, plan_id, status (`active|grace|ended`), starts_at, ends_at, grace_ends_at, next_plan_id (scheduled downgrade), activated_by_request_id.
  - Free = no row. A resolver returns the default plan.
- **`subscription_requests`**: user_id, plan_id, kind (`new|renewal|upgrade|downgrade`), amount, currency_code, payment_method, payment_reference, receipt on the private disk (D55 rules: PDF/JPEG/PNG ≤5 MB), status (`pending|approved|rejected|cancelled`), reviewed_by/at, rejection_reason. Coupon columns come in R8.
- **Money rules:**
  - Upgrade amount = (new price − old price) × remaining days / 30, rounded to the currency; the end date does not change.
  - A downgrade sets `next_plan_id` and applies at `ends_at`.
- **Settings:** `subscription.payment_methods` (label and account per method, set by an admin), `subscription.grace_days` = 3, `subscription.reminder_days` = 3.
- **Scheduler** (`routes/console.php`): `subscriptions:remind`, `subscriptions:expire` (grace, then Free, then the D98 pause), `listings:expire` (Free 4 months).
- **Permissions:** `plans.manage`, `subscriptions.view_all`, `subscriptions.review`. Finance gets view and review; `platform_owner` gets all.

## 3. Modules and tasks (order per D109)

### R0 — Preconditions (owner) — DONE 2026-12-27
Owner confirmed: all data is fake, databases and tables may be dropped and rebuilt (D100); launch hold (D109); D110 defaults approved; workspace `CLAUDE.md` updated to Stage R.
- Confirm D100: no real or production data in any database.
- Confirm the launch hold (D109): the production steps in `RUNBOOK.md` §1 wait for Stage R.
- The workspace `CLAUDE.md` "Mandatory project sequence" still says Stage A is current and Phase 7 is on hold, while D76, D86 and D88 closed them. The owner updates it (or approves an edit) to point at Stage R.

### R1 — Accounts gate (D105, D106, D107, D110 (4))
**R1-A backend**
- Gate middleware or policy helper (e.g. `EnsureAdvertiserVerified`, alias registered in `bootstrap/app.php`). Apply it to the gated landlord routes in `routes/api/v1.php` (landlord group, lines ~587-668) and to owner sends in the conversations routes.
- `POST /me/advertiser` (enable advertising, idempotent, audited): add the `landlord` role and call `UserAccountService::ensureLandlordProfile`.
- `/me` (`app/Http/Resources/UserResource.php`) exposes:
  - `roles[]`.
  - The advertiser verification summary: profile status, plus the latest `owner_identity` request status (pending, needs_info, rejected) for the banner.
- Notification and email `identity_verification_required` after advertiser registration and after enabling advertising (seed it in `NotificationTemplateSeeder.php`). Sent from `Auth/RegisterController.php` and from the enable endpoint.
- Dual-role audit:
  - `RentalListingPolicy`, `PropertyPolicy` ("non-tenant with permission" logic) and the bindings in `AppServiceProvider.php` must behave for a user holding both roles.
  - Add tests for a dual-role user.
- Tests:
  - New `AdvertiserGateTest`: 403 on every gated action when unverified; drafts and property CRUD allowed; verified passes.
  - Enable-advertiser.
  - Update `AuthTest`, `VerificationRequestTest` and `Phase9NegativeScenariosTest` where affected.

**R1-C website**
- **Sign-up** (`components/account/SignUp.tsx` lines 87-95): the toggle becomes Seeker / Advertiser ("باحث عن عقار" / "معلن"). University data becomes optional: sign-up no longer forces `/profile-setup`.
- **Redirects** (D107) go to `href('/')`, and admins go to `/admin`:
  - `SignIn.tsx:39`, `SignUp.tsx:58`, `VerifyEmail.tsx:37`, `Verify.tsx:72`, `ProfileSetup.tsx:60`.
  - Add a `next` return path for users sent to sign-in from a protected page (`components/dashboard/RoleGate.tsx`).
  - Accept only same-site relative paths under `/{lang}/`, never `//` or a scheme (open-redirect guard).
- **Session:** `lib/auth.ts` `SessionUser` / `roleFromApi` and `lib/api/auth.ts` `toSession` carry `roles[]` and the verification summary.
- **Dual role:** the account menu in `components/layout/Chrome.tsx` (uses of `DASHBOARD_PATH`, lines 58, 122, 145, 161) offers both dashboards.
- **Banner** (not dismissable): new `components/layout/VerifyBanner.tsx`.
  - Shown in the header (`Chrome.tsx`, next to the DemoBar slot, lines ~61-106) and in the portal shells: `components/owner/OwnerPortal.tsx` ~185, and `components/portal/StudentPortal.tsx` ~223 for dual-role users.
  - The text follows the status. The call to action opens the owner profile verification card (`components/portal/VerificationCard.tsx`, used in `components/owner/Profile.tsx:122`).
- **"Advertise a property"** on the seeker profile (`components/student/Profile.tsx`) calls the enable endpoint, then `refreshUser`.
- **Handle 403 `identity_unverified`** with a toast and a call to action in `components/owner/props/usePropActions.tsx`, the `ListingsCard` in `PropertyDetail.tsx` (~367) and the owner booking and viewing actions.

### R2 — Browser autosave (D108)
**R2-C website.** No backend.
- **`lib/drafts.ts`:**
  - Key `mkz_draft_{uid|guest}_{form}`, value `{v, savedAt, data}`, TTL 7 days, an `exclude` list, debounced writes.
  - Same try/catch pattern as `lib/owner/store.ts`.
  - `clearDrafts(uid)` is called on sign-out (`components/account/useSignOut.ts` and `AppProvider.signOut`) and on successful submit.
- **Hook** `useFormDraft(formKey, value, setValue, {exclude})` plus a `DraftRestoredNotice` ("رجّعنا آخر مسودة" / "ابدأ من جديد").
- **Apply to:**
  - `components/account/SignUp.tsx`: exclude password fields; guest key, cleared after register.
  - `components/portal/VerificationCard.tsx`: text only, never files.
  - `components/booking/BookingFlow.tsx`.
  - The user support-case form (D70 screen).
  - `components/student/Profile.tsx` and `components/owner/Profile.tsx`.
- **Never stored:** passwords, ID files, national ID numbers.
- The property and listing wizard is done in R3-C, because it is rebuilt there.

### R3 — Property / listing separation, sale and shops (D93, D101–D104, D110 (1)(2)(3))
**R3-A backend schema and catalog**
- **Migrations:**
  - Type columns, unit spec columns, room and bed prices.
  - Remove property approval.
  - Listing columns and generated columns as in §2.3. Update the `ListingStatus` enum with `expired` and `closed`.
  - Remove the `rental_period` enum.
- **Seeds:**
  - `ReferenceDataSeeder.php` gets the new types.
  - `DevDemoDataSeeder.php` is rebuilt with: a sale apartment, a family rent, a student per-bed rent, and a shop for rent and for sale.
  - Factories: `PropertyFactory` (drop the approval states), `RentalListingFactory`, `RoomFactory`, `BedFactory`.
- Update the `PropertyApprovalStatus` enum usage, `Property::display_status` (D60) and `RentableAvailability.php` for the hidden unit.
- Update `DATABASE.md`.

**R3-B backend services and API**
- **Landlord property create and update** (`Landlord/PropertyController.php`, `Requests/Landlord/SavePropertyRequest.php`, `SaveUnitRequest.php`) with per-category validation.
  - Remove the property approval flows: `PropertyApprovalService.php` approve, reject, revoke and resubmit; `returnPendingToDraftForProperty`; `pausePublishedForProperty`.
  - Remove the admin approve, reject and revoke routes, and the landlord `resubmit` route.
  - Admin routes reuse the Landlord controllers: check both roles.
- **Listings** (`ListingWorkflowService.php`, `Landlord/ListingController.php`, `CreateListingRequest.php`, `SaveListingRequest.php`):
  - Purpose and audience matrix.
  - Transitions as in §2.3.
  - Gate hook from R1, and a quota hook (no-op until R5).
  - Post-moderation flag on published edits.
  - Close as sold or rented.
  - Drop `assertModeMatches` per rentable and replace it with mode checks per listing.
- **Admin listings** (`Admin/ListingController.php`): filter `edited_needs_review=1`, and an action to clear the flag.
- **Public** (`Catalog/ListingController.php`, `Queries/ListingSearch.php`, `PublicRentalListingResource.php`):
  - New filters: `purpose`, `audience`, `category`, and type.
  - Drop the approval and rentable-match conditions from the base filter.
  - Per-place availability for room and bed listings.
  - Sale fields, shop fields, and `property.verified`.
- **Bookings** (`BookingService.php`, `Tenant/BookingController.php` request):
  - Rent only; place selection; D110 (1) and (3).
  - Viewings for sale listings (`AppointmentService.php`).
- **Tests to rewrite or extend:** `ListingWorkflowTest`, `PublicListingSearchTest`, `PropertyManagementTest`, `PropertyAuthorizationTest`, `PropertyDisplayStatusTest`, `Phase5BookingFlowTest`, `Phase5AppointmentAdminTest`, `DevDemoDataSeederTest`, and `Phase9NegativeScenariosTest` (update `audit/PHASE9_NEGATIVE_SCENARIOS.md`).

**R3-C website: advertiser wizard and management**
- **New flow** in `components/owner/NewProperty.tsx` and `components/owner/wizard/{store.ts,Steps.tsx,PhotoManager.tsx}`, on the existing design:
  - Property step: pick the type, and only that category's fields show.
  - Listing step: purpose → audience → only the matching fields.
  - Rooms and beds only for rent-student with a type that allows them.
- **Server draft after step 1:** create the property and a draft listing. Photos upload straight to the draft through `lib/api/owner.ts` `uploadImages`, instead of the data URLs in `WzPhoto.src`.
- The other wizard fields autosave with the R2 hook.
- `lib/owner/create.ts` becomes a step-wise save.
- **Management screens:**
  - `lib/owner/sync.ts` (`propStatus` without `approval_status`; listings per purpose) and `lib/owner/types.ts`.
  - `components/owner/Properties.tsx` and `PropertyDetail.tsx`: tabs, `ListingsCard`, an "edited — needs review" notice, close as sold or rented.
  - `props/usePropActions.tsx`: no resubmit or property approval.
  - `props/RoomsTab.tsx`: place prices.
- **Labels:** `lib/portal/labels.ts` `PROPERTY_TYPE` takes the new keys and category; `PRICING_MODE`; `PROPERTY_STATUS` help text no longer says "students". Also the `PROPERTY_TYPE` uses in `components/student/RentalHistory.tsx:83` and `Accommodation.tsx:55`.

**R3-D website: public and admin**
- **Search:** `components/search/SearchView.tsx`, `FilterPanel.tsx`, `lib/filters.ts` (purpose, audience, type and category; price labels "السعر" vs "/شهر"; `RTYPE_OF` and `TYPES` in `lib/data.ts` replaced), and `lib/api/listings.ts` `toListing`.
- **Cards and detail:** `components/ui.tsx` `PropertyCard`, and `components/property/PropertyView.tsx`.
  - Sale shows price, negotiable and payment method, with "Request a viewing" and "Contact" but no booking.
  - Shop fields.
  - Verified-property badge.
- **Booking:** `components/booking/BookingFlow.tsx` is rent only, with place selection.
- **Admin** `components/admin/props/LiveProperties.tsx`:
  - Remove property approve, reject and revoke.
  - Listing review queue with an "edited — needs review" filter.
  - Keep `LiveOwnership.tsx` and the feature controls until R6.
  - `lib/api/admin.ts`: `propertyApproval` removed.

### R4 — Remove commission, refunds and platform collection (D89, D91)
**R4-A backend**
- **Delete:** the `Commission` model, enum, service, factory and resource; the Admin, Landlord and Tenant `CommissionController`; `Refund` with its service, controllers, resource, factory and enum. Drop the tables (forward migration).
- **Remove `BookingService::complete()` → `commissions->generateForRental`.**
- **Remove** `RentPaymentService::markCollectedViaPlatform`, the `collected_via_platform` column and filter (`Admin/RentPaymentController.php`, `RentPaymentResource.php`), and the `fee` kind if it only served commission (check).
- **Permissions:** remove `commissions.*`, `refunds.*`, `payments.record_platform` and `settings.commission.manage` from `RoleAndPermissionSeeder.php` (the finance role).
- **Settings:**
  - Remove `commission.*` (`app/Support/SettingsRegistry.php` lines 15-20) and `SettingsController@commission`/`@updateCommission`.
  - Remove the `commission` entry from the morph map (`AppServiceProvider.php`).
- **Admin dashboard:** remove the `commission_settings_unset` warning and the commission revenue (`Admin/DashboardController.php`, `Tenant/DashboardController.php`).
- **Analytics:** remove the commission series, rows and CSV from `AnalyticsService.php`; campaign redemptions via commissions in `CampaignAnalyticsService.php`; exports.
- **Account deletion:** remove the due-commission blocker in `UserAccountService.php` (D38).
- **Coupons:** stop redemption (`Tenant/CouponController.php`, route `tenant/coupons/redeem`). The coupon CRUD stays for R8. `coupon_redemptions.commission_id` is reworked in R8.
- **Referrals paused** (D91): a `referral.enabled` setting (default off). While it is off, `RegisterRequest` prohibits `referral_code` (422 `referrals_paused`, consistent with D85 "refused, not ignored") and `ReferralService` qualifies nothing.
- **Tests:** remove or replace the commission, refund and coupon-redeem tests (`Phase5BookingFlowTest`, `SettingsTest`, `AdminDashboardTest`, `CouponTest`, `CampaignAnalyticsTest`, `ReferralTest`, `Phase9NegativeScenariosTest` + map).

**R4-C website**
- **Student side:**
  - Remove `components/student/money/CommissionCard.tsx` and `ReferralCard.tsx` and their uses in `components/student/Overview.tsx` (17-18, 103, 201-202).
  - Remove `lib/api/portal.ts` `tenantCommissions`, `redeemCoupon` and `myReferral`.
  - Remove the student refund-request UI.
- **Sign-up:** remove the referral field and `?ref` (`SignUp.tsx`, `app/[lang]/signup/page.tsx`, `lib/api/auth.ts` `RegisterInput`).
- **Admin money:**
  - `components/admin/money/LiveMoney.tsx`: remove commission tab B, the refunds section and "mark platform-collected". Hide `LiveRevenueScreen` until R5.
  - Nav entries in `components/admin/AdminPortal.tsx` 64 and 149.
  - `components/admin/money/common.tsx` and `tables.tsx`.
- **Other admin:**
  - Overview tiles and warning in `components/admin/overview/live.tsx` 82-110.
  - `components/admin/analytics/LiveAnalytics.tsx` 45 and 206-225.
  - `LiveSettings.tsx` commission tab and referral labels.
  - `LiveMarketing.tsx`: Coupons tab hidden until R8, Referrals tab hidden.
  - `lib/api/admin.ts` commission, refund and referral functions.
- **Old mock files** (`lib/admin/*`, `components/admin/screens/Money.tsx`, `overview/data.ts`, `parts.tsx`, …): delete only what nothing imports or routes to. Check the imports first.
- The "MAKANZA takes no commission" copy can stay (still true).

### R5 — Subscriptions (D90, D92, D98, D99, D110 (5))
**R5-A backend: data and catalog**
- Tables, models, enums and the seeder per §2.5.
- Effective-plan resolver.
- Settings and permissions.
- Public `GET /plans`.
- Admin plans list, create and update, plus deactivate.
- `API_SPECIFICATION.md` and `DATABASE.md`.

**R5-B backend: flows**
- **Advertiser:**
  - `GET /landlord/subscription`: plan, usage x/limit, credits, dates, pending request.
  - `POST /landlord/subscription-requests` (multipart receipt): gated (D106), proration, downgrade scheduling.
  - `GET` list and cancel of a pending request.
- **Admin:**
  - Requests queue with approve and reject (audit and notification) and an authorized receipt download.
  - Subscriptions list.
- **Quota** enforced at listing submit, resume and renew: 422 `plan_limit_reached` (fills the R3 hook).
- **Free:** `expires_at` set at publish; `listings:expire`; renew.
- **Expiry:** grace, then Free. The advertiser picks the listing to keep (`POST /landlord/subscription/keep-listing`); otherwise the most recently published stays. The others are paused and restored on renewal (D98). Reminders.
- **Revenue:** `Admin/DashboardController.php` and `AnalyticsService.php` financial report and export use approved subscription requests (per plan, per month, per currency, D35).
- **Tests:** proration, quota, Free expiry and renew, grace and keep-listing, downgrade at period end, permissions, receipt access (negative scenarios style).

**R5-C website: advertiser**
- Public plans page from the owner's design image (new route `/{lang}/plans`, approved in D109). It reads `GET /plans`.
- "My subscription" in the owner portal (new screen in the `OwnerPortal` design):
  - Current plan, usage, credits and end date.
  - Request form with the payment instructions, reference and receipt.
  - Request history.
  - The keep-listing choice on expiry.
- Show `plan_limit_reached` with an upgrade call to action in the listing actions.

**R5-D website: admin**
- Subscription requests queue (with receipt viewer).
- Plans management.
- Subscriptions list.
- The revenue page (`LiveMoney.tsx` `LiveRevenueScreen`) and overview tiles switch to subscriptions.

### R6 — Featured and priority (D94, D95)
**R6-A backend**
- **Listing columns:** `featured_until`, `featured_source` ∈ `credit|admin|campaign`, `featured_campaign_id`, and `priority_tier` (denormalized, updated when a subscription changes or ends).
- **Drop** the property featured columns.
- **Credit ledger** `listing_feature_uses`: subscription_id, listing_id, starts_at, ends_at.
- **Endpoints:**
  - `POST /landlord/listings/{id}/feature`: published listing, credit available, gated.
  - Admin feature and unfeature move from `Admin/PropertyController@feature`/`@unfeature` (and `PropertyApprovalService::setFeatured`) to listings.
  - `CampaignService.php` placements and `campaigns:tick` work on listings.
- **Search** (`ListingSearch.php`):
  - Default sort = `priority_tier` desc, then `published_at` desc.
  - A featured block (up to 4, random, same filters) as a separate endpoint or response meta. Choose and document it in the API spec.
- **Analytics:** update the featured reads in `AnalyticsService.php`.
- **Tests:** `PublicListingSearchTest`, `CampaignTest`, credits.

**R6-C website**
- Owner: "Feature this listing" with the remaining credits (`PropertyDetail.tsx` `ListingsCard`).
- Search: the featured block in `SearchView.tsx`. The sort label `rec` becomes the default order (`lib/filters.ts` `API_SORT`).
- `PropertyCard` badge from the listing.
- Home: featured sorting in `app/[lang]/page.tsx` ~29 and `components/home/HomeInteractive.tsx` ~22.
- Admin: `FeatureModal` in `LiveProperties.tsx` works on listings; the campaign placement UI in `LiveMarketing.tsx`.

### R7 — Statistics and support priority (D96, D97)
**R7-A backend**
- **View tracking** when a public listing detail is shown.
  - Dedupe table (listing_id, visitor_key, date, UNIQUE). `visitor_key` = HMAC of the user id or of a first-party random visitor cookie. **No raw IP.** Owner views are excluded.
  - Daily aggregate table.
  - Pruning with a retention value, proposed here for owner approval (e.g. `retention.listing_views_days` = 365, in line with D78).
- **Stats endpoints** gated by `stats_level`:
  - `GET /landlord/listings/{id}/stats`: basic or detailed.
  - `GET /landlord/stats`: advanced, with a period.
  - Favorites count from `favorites`; requests from bookings, viewings and conversations.
- **Support:** `support_cases.priority` ∈ `normal|priority|premium`, set at creation from the opener's plan (`SupportCaseService.php`). The admin list orders by priority (`Admin/SupportCaseController.php`). Tests in `SupportCaseTest`.

**R7-C website**
- Owner statistics (approved in D109): per-listing numbers and a 30-day chart in `PropertyDetail.tsx`, and an advanced comparison view in the owner portal.
- Admin support queue: priority badge and order.

### R8 — Coupons on subscriptions (D91)
- **R8-A backend:**
  - `coupons.target` becomes `subscription`, with `applies_months`.
  - `coupon_redemptions.subscription_request_id` replaces `commission_id`.
  - Redeem while creating a subscription request, under the lock order `subscription_request → coupon` (extend D51).
  - `Admin/CouponController.php` stops forcing `target=commission`.
  - Discount campaigns create subscription coupons.
  - `CampaignAnalyticsService.php` counts subscription redemptions.
  - Tests in `CouponTest` (limits, scenario 28 rewritten) and `CampaignAnalyticsTest`.
- **R8-C website:** a coupon field in the subscription request form; the Coupons tab in `LiveMarketing.tsx` comes back with subscription copy.
- Referrals stay paused until the owner decides the reward.

### R9 — Closure
- **Copy** (D109): remove the student-only wording.
  - `app/[lang]/page.tsx`: hero 75-77, 142, 219, 232, FAQ 41-42.
  - `app/[lang]/layout.tsx` metadata.
  - `components/layout/Chrome.tsx`: nav 39, footer 199, 207-212.
  - `components/pages/About.tsx`, `ListProperty.tsx`, `HowItWorks.tsx`, and the `AppProvider` toasts.
  - Keep the tagline "Find. Rent. Belong.".
- **Docs:** `API_SPECIFICATION.md` (including the API changes list), `DATABASE.md`, `ROLES_AND_PERMISSIONS.md`, `ARCHITECTURE.md`, regenerate the OpenAPI (`.scribe/`), the integration matrix and `RUNBOOK.md` (the launch checklist loses the commission settings and gains plans and payment instructions).
- **Checks:** full backend suite; website `tsc` and `next build`; a recorded browser pass per module (D73); a closure report, then owner acceptance.

## 4. Risks and notes
- **R3 has the largest blast radius.** Listings, bookings, rentals, search, maintenance, reviews and admin all reference rentables. Keeping the hidden unit (D110 (2)) and the table names limits it. Split R3-B further if a session gets too large.
- **R4 removes code that later modules touch.** Run R4 before R5 so that the revenue, coupon and analytics changes land on a clean base.
- **The admin unit, room, bed and image routes reuse the Landlord controllers.** Every R3 change there must be tested for both roles.
- **Unused settings to retire or wire:** `listing.reedit_requires_review` and `property.reedit_requires_review` (replaced by D103), `rental.allowed_periods` (D102). `registration.requires_approval` is untouched.
- **Mobile API contract:** record every breaking change (rentable fields removed, new purpose/audience fields, removed commission and refund endpoints).
- **Open values for the owner later, not blocking:**
  - The view-stats retention (R7-A).
  - Payment methods and numbers (an admin setting at launch).
  - The referral reward (after R5).
