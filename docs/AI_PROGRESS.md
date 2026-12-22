# AI Progress Snapshot

**Last updated:** 2026-12-07
**Project:** Student Housing Platform
**Current phase:** Phase 6 complete; Phase 7 is next after recording the XLSX/PDF library decisions.

## Stage A — Phase 1–6 frontend integration (2026-12-07)
- **Owner listing review UX (2026-12-22, owner request):** Backend: rejecting a property or revoking its approval returns its `pending_review` listings to `draft` (`ListingWorkflowService::returnPendingToDraftForProperty`, audit `listing.returned_to_draft`); the owner gets a notification (`Notifier`, data `property_id`/`listing_id`) for property approved/rejected/revoked and listing approved/rejected/suspended; `GET /admin/properties` rows carry `pending_listings_count` (new `Property::listings()` HasManyThrough). Owner UI (`PropertyDetail.tsx`): new Listings card on Overview (status per listing, reviewer note, next step, Send / Send again / Publish again / View on MAKANZA, "Add photos" when the property has none), Arabic messages for `images`, `rentable_unavailable`, `invalid_transition`, `property_not_approved`; timeline "Submitted" from listing `submitted_at`, "Approved" done when decided; settings/wizard texts describe the one-submit flow; notifications link to the property page (`sync.ts`). Admin UI (`LiveProperties.tsx`): "To review" tab and "N listing(s) to review" badge, list reloads after decisions, approve disabled with a note when the property has no photos, Arabic approve errors. Tests: full backend 347/347; `tsc` 0. Browser (seeded landlord/admin): Listings card on properties 6 and 2, "Add photos" path, Arabic `rentable_unavailable` toast, admin badge/tab on property 5, approve disabled for a property without photos. Not checked in the browser: the notification list entries.
- **Listing submit with pending property (2026-12-22, owner decision "الحل ١"):** an owner submit no longer leaves listings as silent drafts. Backend `ListingWorkflowService::submit` accepts a `pending` property (still 422 `property_not_approved` for `rejected`); approve/resume/restore still need `approved`. Frontend: wizard (`lib/owner/create.ts`) and property Submit (`usePropActions.tsx`) no longer swallow `property_not_approved`; `lib/owner/sync.ts` shows a pending property with unsubmitted listings as `draft` (Submit button) instead of "Awaiting MAKANZA review". Flow now: owner submits once → admin approves property, then "Approve & publish" on the listing in the same drawer. Tests: `ListingWorkflowTest` + `Phase9NegativeScenariosTest` 55/55; `tsc` 0. Docs: API_SPECIFICATION, ROLES_AND_PERMISSIONS §21, PHASE9_NEGATIVE_SCENARIOS 21.b. Not run: browser check (owner test property belongs to the owner's own account). Open: a pending_review listing of a property the admin rejects stays pending_review (not editable) until the property is approved again.
- **3.17 admin listing moderation (2026-12-22):** fixes "ads not published after approval": approving a property does not publish its listings — each listing needs `POST /admin/listings/{id}/approve`, which no frontend code called, so submitted listings stayed `pending_review` (dev data: listing #8). The admin property drawer (`props/LiveProperties.tsx`) now has a Listings section (matched by the property's unit ids; the admin listing resource has no property id and the index no property filter) with Approve & publish / Reject {reason} for `pending_review` (`listings.moderate`); approve is disabled while the property is not approved. Files: `src/lib/api/admin.ts` (`adminListings`, `listingModeration`), `src/lib/admin/labels.ts` (`LISTING_API_ST`). Verified: `tsc` 0; backend `tests/Feature/ListingWorkflowTest.php` 11/11 pass; resource keys checked against the TS type. **Not run:** browser check as admin (no dev servers were running); ESLint has no config. Gaps: no list-level indicator of which approved property has listings awaiting review; suspend/restore not wired.
- **Phase 8 close-out (2026-12-10):** backend `php artisan test` 300/300 pass (101 s); website `tsc` 0, `npm run build` OK with the API stopped (fix: privacy/terms/about/contact `force-dynamic`, as the property page). Decisions recorded as D85. Both repos pushed. Awaiting owner acceptance of Phase 8.
- **8.5 campaign analytics (2026-12-10):** backend + `CampaignAnalyticsTest` (2 pass). Admin campaign cards get a "Results" drawer (needs `marketing_analytics.view`; the Campaigns tab itself needs `campaigns.manage`, so a role with analytics only sees no tab — content_manager has both). Impressions/clicks/attributed sign-ups shown disabled "not available yet" (D84/Q32). Browser (AR): the ended test campaign still reports its 1 featured property via the audit trail. `tsc` 0.
- **8.4 referrals (2026-12-10):** backend + `ReferralTest` (6 pass); 60 booking/rental/register/coupon tests + 28 settings tests green. Reward terms are settings (`referral.reward_*`), unset = no coupon — the roadmap names no reward value; the owner sets it in Marketing → Referrals → rules. Frontend: signup "Referral code (optional)" for students (pre-filled by `/signup?ref=CODE`), student dashboard "Invite a friend" card (code, copy code/link, counts, reward coupons), admin Referrals tab (list/filters/CSV + rules editor for `settings.manage`). Browser: student card in AR (code `T6MXRJUK` created for `tenant@`), `/en/signup?ref=BADCODE1` pre-filled and refused with focus on the field (no account created), admin tab + rules editor load. `tsc` 0.
- **8.3 coupons (2026-12-10):** backend + `CouponTest` (4 pass); 41 commission-related tests green. Admin Marketing → Coupons tab (list/filters/CSV, create/edit, drawer with latest uses, disable). Student dashboard "Platform fee" card (only when a commission is due) with a coupon field. Browser: admin created `BROWSER20` (20%, 5 uses); as `tenant@` an unknown code showed "not valid", `BROWSER20` took 250 → 200 EGP; then the demo commission was restored and the test coupon deleted. Concurrency is covered by the row-lock order + UNIQUE `commission_id`; SQLite tests check limits sequentially (no parallel test). `tsc` 0.
- **8.2 campaigns + featured scheduling (2026-12-10):** backend + `CampaignTest` (3 pass) + `PublicListingSearchTest` green; permissions `campaigns.manage`, `coupons.manage`, `referrals.view`, `marketing_analytics.view` seeded (content_manager: campaigns + marketing analytics). Admin Marketing screen live (Campaigns tab; reach/clicks/channel/audience/attributed sign-ups shown disabled "not available yet", D84). Browser as admin: created → started a featured campaign, featured property 5 under it from the property drawer, ended the campaign → placement removed (property back to unfeatured as before). The ended test campaign stays in the dev DB. `tsc` 0.
- **8.1 CMS (2026-12-10):** backend tables/APIs/tests (`CmsTest` 6 pass); website pages read the CMS server-side; admin Content screen live. Browser as admin: privacy page published (AR rendered, EN raw `<b>` escaped) then reverted to an empty draft; home FAQs come from the API; contact form → 201, shows in admin, open → read, marked replied; FAQ reorder round trip. Banners: API + admin screen only — the design has no banner area on the website (BACKEND READY / WEBSITE SURFACE MISSING). `tsc` 0.
- **6.20 notification templates (2026-12-10, D83):** `components/admin/ops/Templates.tsx` (Templates view in the Notifications center). Browser as admin: 6 system templates listed; `{{ bogus }}` rejected with the backend 422 message; unchanged save 200. `tsc` 0. No backend change.
- **7.7 settings (2026-12-10):** `components/admin/system/LiveSettings.tsx` replaces the mock: generic editor per registry group (typed inputs, saves changed keys only, confirm, Laravel 422 shown), alert subscriptions, profile + password. Browser as admin: all 7 tabs load (every request 200); `booking.expiry_days` 14→15→14 saved; 0 rejected with the backend message. `tsc` 0.
- **7.6 files (2026-12-10):** read-only catalog over the six file tables (union, no paths/URLs), per-kind delete rules, orphan cleanup command (weekly). Tests: `AdminFileTest` 3 pass. Browser as admin: new System → Files page lists 14 dev files; delete offered only on the 4 property photos; dev dry run: 0 orphans. `tsc` 0.
- **7.5 staff & roles (2026-12-10):** `/admin/staff` (list/show/invite/update/suspend/activate/roles/activity) and `/admin/roles` + `/admin/permissions` with anti-escalation (D50). Spatie `Role::users()` resolves against the request's default guard (`sanctum`, no provider), so role holder counts read the pivot table. Tests: `AdminStaffTest` 5 pass (scenario 23). Browser as admin: staff list, permission matrix (36 sections), role change on Demo Moderator saved and reverted. `tsc` 0.
- **7.4 analytics & exports (2026-12-10):** six `GET /admin/analytics/{report}` endpoints, `POST/GET /admin/exports`, download (409/410), expiry command; seeded `analytics.*`, `exports.*`, `staff.manage`, `files.*` (finance gets `analytics.financial`, `exports.create`). Installed `shuchkin/simplexlsxgen` + `mpdf/mpdf` (D82). Tests: 11 + large-dataset chunk test (1,200 rows) pass. Dev smoke: all six reports, CSV/XLSX/PDF ready. Browser as admin: every tab renders live figures; CSV export → Ready in My exports; download 200. `tsc` 0.
- **7.3-E admin notifications (2026-12-10):** `/admin/notifications` live. Browser as admin: composed an in-app notice to one picked user (tenant4) → toast "queued", list shows it Sent to 1 recipient, drawer deliveries Sent 1. `tsc` 0.
- **7.3-D admin viewings (2026-12-10):** new read-only `GET /admin/appointments[/{id}]` + `AdminAppointmentTest` (3 passed). `/admin/requests` → Bookings / Viewings switch; browser as admin: 4 viewings listed, viewing 4 drawer shows student, listing, time (Africa/Cairo), proposer, note; no actions. `tsc` 0.
- **7.3-C admin money (2026-12-10):** `/admin/payments` → `LivePaymentsScreen`, `/admin/revenue` → `LiveRevenueScreen`. Browser as admin: 4 rent payments with student/property names, summary 9,500 paid / 15,000 outstanding / 9,500 overdue EGP; record form blocks without date and method (not saved); 1 commission (250 EGP due); 1 refund (requested). `tsc` 0. Not clicked through: record, collect/waive/adjust, refund decisions.
- **7.3-B admin requests & rentals (2026-12-09):** `/admin/requests` → `LiveRequestsScreen`, `/admin/rentals` → `LiveRentalsScreen` (`props/LiveBookings.tsx`). Browser as admin: 7 bookings listed, booking 5 drawer shows student contact, status `completed` → rental #1, no actions (correct, not pending/accepted); 3 rentals listed, rental 1 drawer shows Cancel/End, cancel form lists the 6 reason codes and blocks without a reason (not saved). `tsc` 0, build 0. Not clicked through: accept/reject/cancel/complete, end/cancel saving, contract review (dev DB has no pending booking or contract).
- **7.3-A admin properties (2026-12-09):** `/admin/properties` and `/admin/properties/{id}` now render `LivePropertiesScreen` (live list, stats, tabs by `display_status`, drawer with owner/type/area/units/amenities/ownership proofs; approve/reject/revoke, feature/unfeature). Browser as admin: 5 properties listed; property 5 drawer shows Feature/Reject/Approve, empty reject reason → "This field is required." (not saved); property 2 Feature → Remove feature (restored), Revoke shown, approved ownership proof listed. `tsc` 0, build 0.
- **7.2-E ownership queue (2026-12-09):** live "Ownership verification" section on the admin Properties screen (`properties.verify`, pending `property_ownership` requests), shared `admin/verify/VerificationList.tsx` (also used by the user drawer). Browser: landlord@ sent `ownership-deed.pdf` for Nasr City Studios from the profile card → admin saw it in the queue and approved → queue empty; user drawer re-checked after the refactor. `tsc` 0, build 0.
- **7.2-E Stage D upload (2026-12-09, D80):** `VerificationCard` on student and owner profiles. Browser: tenant4 sent `card-both-sides.pdf` → new "Waiting for review" request above the `needs_info` one; a second send → "A request is already waiting for review."; landlord@ sees identity / property ownership with both properties listed; Arabic RTL layout checked. `tsc` 0, build 0.
- **7.2-E Stage D partial (2026-12-09):** "Verification requests" section in the admin user drawer (`users.verify`): status, documents (private download), approve / ask for more / reject. Backend: `filter[subject_type|subject_id]` + documents in list. Browser: tenant4 submitted a PDF (request 1) via API as the student; admin opened the document (200) and asked for more info → "More info requested" with the note. Student/owner upload screens do not exist in the target frontend → BACKEND READY / FRONTEND SCREEN MISSING. `tsc` 0, build 0, suite 256/2063.
- **7.2-E backend (2026-12-09):** owner decisions D79 (owner endpoint, property verified = latest approved ownership request, PDF/JPEG/PNG ≤5 MB ×5). `verification_requests`/`verification_documents` (#38), `VerificationService`, `/tenant` + `/landlord/verification-requests`, admin queue with approve/reject/request-info and audited document download; pending accounts allowed; documents deleted at anonymization. 6 new tests; suite 256 passed. Dev DB migrated.
- **7.2-C Stage D (2026-12-09):** Delete button in the user drawer (`users.delete`; confirm with optional reason; 409 obligations listed). Browser as admin: Demo Tenant refused (rentals, commissions due); test account `invite.check@example.test` (id 12) deleted, list 5 → 4. `tsc` 0, build 0.
- **7.2-C backend (2026-12-09):** owner answered Q26 (D78: anonymize 365, login history 180, activity 365, exports 7 days; documents kept while the account exists) — now registry defaults. `DELETE /admin/users/{id}` (`users.delete`; 409 obligations; tokens revoked; audit `user.deleted`), `users:anonymize` daily 02:45, `users.anonymized_at` (#45). 4 new tests; suite 250/1998. Dev DB migrated.
- **7.2-D Stage D (2026-12-09):** user drawer shows an Activity section (`users.view_activity`, 20 per page, "Show more"); Activity Logs screen has a live "Sign-ins" view (`login_history.view`, latest 200) next to the still-mock "Admin actions" view. Browser: admin sign-in row shown; activity of tenant4 shows its two status changes (fixed a double-load in dev mode). `tsc` 0, build 0.
- **7.2-D backend (2026-12-09):** `login_history` + `user_activities` tables (#37), recording of auth events (login, logout, failed with hashed unknown email, token_issued, token_revoked on suspend/block, password_reset, locked_out) and first domain activities; `GET /admin/users/{id}/activity` (merged feed), `GET /admin/login-history`; `activity:prune` daily (inert until `retention.*` set). Seeded `login_history.view`. 7 new tests; suite 246/1973. Dev DB migrated + permission reseeded.
- **7.2-B Stage D (2026-12-09):** invite and edit forms in the live People screens (`UserForm.tsx`; buttons only with `users.create`/`users.update`). Browser as admin: duplicate email → field error; invite `invite.check@example.test` → Pending row + toast (log mailer); role change on Demo Tenant → 409 obligations message, nothing changed; name edit saved. `tsc` 0, build 0. Next: 7.2-D (or 7.2-C after Q26).
- **7.2-B backend (2026-12-09):** `POST /admin/users` (invite → `pending`, set-password email via the website reset page; setting the password activates it) and `PATCH /admin/users/{id}` (name/phone/locale/role; role change blocked by active obligations, 409). 4 new tests; suite 239/1918. Next: 7.2-B Stage D (add/edit in the People screens).
- **7.2-A Stage D (2026-12-09):** admin Users/Owners/Students pages switched to live `LivePeople.tsx` (list, filters, detail drawer, suspend/activate/block/unblock by permission). Browser as admin: list, suspend (reason + history) then activate on `tenant4@makanza.local` (restored to active), Owners in AR/RTL, Students. `tsc` 0, build 0. Next: 7.2-B.
- **7.2-A backend (2026-12-09):** `GET /admin/users`, `GET /admin/users/{id}`, `POST …/suspend|activate|block|unblock` (status history with reason, audit, token revocation). Fixed `EnsureUserIsActive`: a suspended/blocked cookie-session user got 500 (TransientToken delete) → now 403. 6 new tests; suite 235/1886. 7.2 split into A–E (plan). Next: 7.2-A Stage D or 7.2-B.
- **7.1 Stage D (2026-12-09):** admin Overview connected — new live block (`components/admin/overview/live.tsx`, client in `lib/api/admin.ts`) above the mock design cards (still labelled). Browser: admin sees KPIs, growth (30 days/12 weeks/12 months), recent activity; support agent sees no revenue/activity (permissions). `tsc` 0, build 0. 7.1 marked done. Next: 7.2.
- **7.1 backend (2026-12-09):** admin dashboard completed (derived property status counts, recent activity from audit logs with `audit_logs.view` — D77, 60 s cache per D53) and new `GET /admin/dashboard/growth` (day/week/month). 5 new tests; suite 229/1835 passed. Commits before this: frontend `mohamed-gamal` branch, backend repo `main` c2c1b82. Next: Stage D for 7.1 (connect admin overview screen).
- **Stage B accepted (2026-12-09, D76):** owner accepted the Phase 1–6 closure report. Stage C (Phase 7 backend) may start; PD1/PD2 library approval first for 7.4 exports.
- **G14 decision (2026-12-09):** owner chose "treat 404 as no public reviews". `lib/owner/sync.ts` maps only a 404 from `GET /listings/{slug}/reviews` to an empty list; other errors still show. Rechecked in the browser as landlord: no banner; tsc 0. Next: owner acceptance of Stage B.
- **4b Stage B browser pass (2026-12-09):** recorded per module (closure report §5b): public 17, student 19, owner 16, admin 21 + support-agent gates. Fixed G15 (backend `/logout` 500 for SPA sessions; test added; suite 224/224) and G16 (missing D71 mock labels on admin Admins/Settings/Revenue). G14 shows on every owner page. Write flows not covered. Next: owner decision on G14, then Stage B acceptance.
- **4a Stage B closure fixes (2026-12-09):** G1 (wizard area = API locations, no silent fallback), G2 (`/me` non-401 ≠ guest), G4 (no optimistic rental), G5 (agreement row removed, `ended` label), G7 (all reviews, no silent 10 cap), D74 (priority hidden; dev `maintenance.categories` set, 422 verified). `tsc` + build passed. New gap G14 (owner reviews via public endpoint 404). Next: 4b.
- **4 Stage B closure report (2026-12-08):** written (`PHASE1-6_STAGE_B_CLOSURE_REPORT.md`): 91 rows dispositioned, 0 verified; backend 223/223, `tsc` and `npm run build` passed. Owner: closure pass first (D72), D-N → manual checklist (D73), D-L option 1 (D74), missing screens deferred (D75). Not accepted yet. Next: 4a.
- **3.1 admin API layer + Phase 6 admin screens (2026-12-07, D71):** COMPLETE in code. New `lib/api/admin.ts`; live Reviews (6.11), Maintenance (6.16), Complaints & support (6.18) and a new Abuse Reports queue (6.06). Typecheck passed; backend tests 20/20; API and browser checks recorded in AI_HANDOFF. Matrix rows now PARTIALLY INTEGRATED (assign is "to me" only; no staff list endpoint).
- **D-A decided (2026-12-07, D71):** Stage A admin scope = Phase 6 Stage AC only (6.11 reviews, 6.16 maintenance, 6.18 support, 6.06 abuse-report queue); other admin screens deferred to 7.3/7.7 and stay visible with mock labels. Docs only, no code. Next: 3.1.
- **INTEGRATION-01 audit (revision 2, 2026-12-07):** COMPLETE for the audit scope. Matrix: `PHASE1-6_FRONTEND_BACKEND_INTEGRATION_MATRIX.md`; report: `PHASE1-6_INTEGRATION_AUDIT_REPORT.md`; evidence: `audit/phase1-6/`. 91 capabilities: 0 integrated and verified, 35 partially integrated, 9 ready to integrate, 15 mock only, 20 backend ready / screen missing, 7 waiting for backend phase, 5 blocked by owner decision. Verification run: backend `php artisan test` on in-memory SQLite (204 passed, 1607 assertions); frontend `tsc --noEmit` passed. No application code changed. Backend defects BE-1 to BE-6 recorded (not fixed).
- **INT-01 honest errors and results (2026-12-07):** COMPLETE in code; manual API/UI check pending. Frontend only:
  - Dashboard loads report the sections that failed, and the new `LoadState` component shows them (loading, full error with retry, `account_pending`, failed-sections banner).
  - `fetchListing` returns null only on 404; other errors show an error page or retry.
  - Favorites, reviews and profile errors are now shown.
  - Success toasts now wait for the API: student profile, profile setup, add room, request accept/reject, maintenance note/resolve, wizard listing submit, maintenance photo upload.
  - Verification: `tsc --noEmit` passed; backend `PublicListingSearchTest` 6/6 passed (404 contract).
  - Not run: `next build` and browser checks (no servers running).
  - Not changed: PaymentModal (D-K) and the `'Resolved'` note (INT-05).
- **INT-02 student profile save (2026-12-07):** COMPLETE in code; the manual API/UI check is pending. Frontend only.
  - The Profile page uses API universities and faculties and saves with `PUT /tenant/student-profile`.
  - Setup uses API universities.
  - The Profile header shows `is_complete`.
  - A booking refused with `student_profile_required` links to the profile.
  - Verification: `tsc` passed; backend filter `StudentProfile|Universit|CatalogPublic|Faculty` 16/16 passed.
  - Not run: browser checks and `next build`.
- **INT-03 owner listing and hierarchy persistence (2026-12-07):** COMPLETE in code for the parts that have a screen; manual API/UI check pending. Frontend only.
  - Submit after approval works.
  - `pending_review` listings are no longer PATCHed.
  - The Availability tab saves through listing PATCH; fields with no API field are marked "not stored".
  - Room edit is persisted.
  - Property restore button added.
  - Verification: `tsc` passed; backend filter `ListingWorkflow|PropertyManagement|PropertyImage` 50/50 passed.
  - BACKEND READY / FRONTEND SCREEN MISSING: room/bed restore, unit archive/restore, per-listing archive.
- **INT-04 bookings and viewings actions (2026-12-07):** COMPLETE in code; manual API/UI check pending. Frontend only.
  - Status mapping: `completed`, `no_show`, and `expired` derived from `cancel_reason_code`.
  - Student: detail view, cancel of accepted bookings and confirmed viewings, confirm of owner-proposed viewings, two new error messages.
  - Owner: cancel of accepted bookings and confirmed viewings; `proposed_by` guard.
  - Verification: `tsc` passed; backend filter `Phase5BookingFlow|Phase5Appointment` 24/24 passed.
- **INT-05 maintenance gaps (2026-12-07):** PARTIAL. Frontend only; manual API/UI check pending.
  - Done: `room_id`/`bed_id` sent on create; attachment list and download (student and owner); owner file attach; file type/size checks and hints; the made-up `'Resolved'` note removed (a resolution note is now required); assignee shown.
  - Not done: the assign control (no design and no staff-list endpoint for landlords; owner decision needed).
  - Verification: `tsc` passed; backend filter `Maintenance` 3/3 passed. The backend has no attachment tests.
- **INT-06 notifications (2026-12-07):** COMPLETE in code; manual API/UI check pending. Frontend only.
  - Uses the server unread count.
  - Pagination with "Load older notifications".
  - Owner deep links (list pages) and categories; student refund category.
- **INT-07 search on server filters (2026-12-07):** COMPLETE in code; manual API/UI check pending. Frontend only.
  - Search uses `GET /listings` with filters, sort and server pagination ("Show more"); the count comes from `meta.total`.
  - The 1000–15000 default price window is removed. University, location and amenity options come from the API.
  - Filters with no backend field are shown disabled; they are not faked on the client.
  - Verification: `tsc` passed; backend `PublicListingSearch` 6/6 passed. Browser check not run (no servers running).
- **INT-08 property images (2026-12-07):** COMPLETE in code; manual API/UI check pending. Frontend only.
  - Hints and file checks match the API: JPG/PNG/WebP, 5 MB, 800×600, 20 per upload, 30 per property.
  - Alt-text editor (`PATCH …/images/{id}`). Dead `uploadLocalDemo` removed. The wizard copy is honest. A refused wizard upload is reported without losing the saved property.
  - Verification: `tsc` passed; backend `PropertyImage` 29/29 passed. Browser check not run.
- **BE-1+BE-2 admin support authorization (2026-12-07, D59):** COMPLETE. Backend only.
  - BE-1: admin show/download no longer use the party-scoped bindings; staff with the type's view permission can open any case.
  - BE-2: admin write routes need a manage permission (assign: `support.assign`); parties get 403 for any id.
  - Verification: `SupportCaseTest` 9/9 (6 new tests fail on the old code); full suite 210/210; Pint run.
- **BE-3 landlord dashboard booking scope (2026-12-07, D59):** COMPLETE. Backend only.
  - `Landlord/DashboardController` counts bookings by property owner (`listing.unit.property.landlord_id`), not by listing creator.
  - Verification: new `LandlordDashboardTest` 1/1 (fails on the old code: 2 pending instead of 1); full suite 211/211; Pint passed.
- **INT-09 dashboards (2026-12-07):** COMPLETE in code; manual API/UI check pending.
  - Owner overview counts and the student next-payment card come from `/landlord/dashboard` and `/tenant/dashboard`; a failed load is named, not faked.
  - Backend: new `TenantDashboardTest` (contract test, no app code change).
  - Verification: `tsc` passed; dashboard tests 4/4; full suite 213/213. Browser check not run.
- **2.3h owner payment schedule edit (5.22) (2026-12-07):** COMPLETE in code; browser check pending. "Edit" action on `due` rows of the owner Payments table opens a due date / amount / note form (`PATCH /landlord/rent-payments/{id}`); server 422 field errors and codes (`invalid_transition`, `invalid_amount`) are shown as returned. New backend contract test for the PATCH. `tsc` passed; `Phase5BookingFlowTest` 18/18. Last approved 2.3 item (D70).
- **2.3g student refunds (5.26) (2026-12-07):** COMPLETE in code; browser check pending. Refund list + request form on the student payment detail, only for paid platform-collected payments (D34). Backend refund test extended to cover the tenant refund list. `tsc` passed; `Phase5BookingFlowTest` 17/17.
- **2.3f owner viewing actions (5.11) (2026-12-07):** COMPLETE in code; browser check pending. Owner request drawer: "Viewing done" / "Student didn't come" for confirmed viewings after their start, "Suggest another time" for student-proposed viewings (optionally declining the original). New backend test (owner propose → confirm → complete/no-show). `tsc` passed; `Phase5AppointmentAdminTest` 10/10; full suite 222/222.
- **2.3e abuse report (6.05) (2026-12-07):** COMPLETE in code; browser check pending. "Report" flag button on real listings and a "Report" link on each listing review (not on your own review); sheet with the 5 backend reasons and optional details; 409 `duplicate_open_report` shown as "already reported". Property and user targets have no screen surface yet. `tsc` passed; `AbuseReportTest` 4/4.
- **2.3d contracts (5.16) (2026-12-07):** COMPLETE in code; browser check pending. Contract list/upload/download on the student rental page and owner rental drawer. `tsc` passed; `Phase5BookingFlowTest` 17/17.
- **2.3c support cases (6.17) (2026-12-07):** COMPLETE in code; browser check pending. Shared Help & support screen for students and owners. `tsc` passed; `SupportCaseTest` 9/9.
- **2.3b student review form (6.07) (2026-12-07):** COMPLETE in code; browser check pending. Reviews of the place and landlord on the rental detail. `tsc` passed; `ReviewTest` 4/4.
- **2.3 screens approved (D70); 2.3a conversations inbox (6.02) (2026-12-07):** COMPLETE in code; browser check pending. Shared Inbox for student and owner. `tsc` passed; `ConversationMessageTest` 10/10.
- **2.2 reset-password and verify-email (2026-12-07, D68/D69):** COMPLETE in code; browser/live API check pending. New pages + redirects; `/verify` marked not available with a real resend-email link. `tsc` passed; new reset-password test; full suite 221/221.
- **INT-11 / D67 backend-less features (2026-12-07):** COMPLETE in code (copy only). Review reply, roommates, phone change and receipt/data export marked "Not available yet"; recorded as FR-1–FR-4 under D67. `tsc` passed. **INT-11 (D61–D67) is complete in code; browser checks pending.**
- **INT-11 / D66 one unit per property (2026-12-07):** COMPLETE in code; browser check pending. Property detail notice lists other units. `tsc` passed.
- **INT-11 / D65 messaging buttons (2026-12-07):** COMPLETE in code; browser check pending. Student message → real conversation (reuse or open); owner message modals → contact details only. `tsc` passed. No inbox screen exists.
- **INT-11 / D63 rental cancel reasons (2026-12-07):** COMPLETE in code; browser check pending. Shared `RENTAL_CANCEL_REASON` list; owner picks a reason; student can cancel `upcoming` rentals. `tsc` passed; new tenant-cancel test; full suite 220/220; Pint passed.
- **INT-11 / D62 student-visible notes (2026-12-07):** COMPLETE in code (copy only). Booking/viewing note and maintenance notes are labelled as visible to the student. `tsc` passed; browser check pending.
- **INT-11 / D61 rent payment flow (2026-12-07):** COMPLETE in code; browser check pending.
  - Student reports a payment (`report-paid`) from the payment detail; owner confirms or rejects (note required) in a review modal. Fake owner "record payment" and local partial status removed; partial status hidden from filters, code kept.
  - Verification: `tsc` passed; new reject contract test; full suite 219/219; Pint passed. No ESLint config exists in the frontend.
- **Group 1 owner decisions (2026-12-07):** D-C, D-D, D-E, D-G, D-I, D-J, D-K decided and recorded as D61–D67. Frontend work pending (INT-11).
- **BE-6 abuse-report error envelope (2026-12-07, D59):** COMPLETE. Backend only.
  - Admin resolve/dismiss of a closed report returns `422` with `code: invalid_transition` through `ApiException` (was `abort(422)`, which rendered `code: validation_failed`).
  - Verification: new `AbuseReportTest` case (fails on the old code); full suite 218/218; Pint passed. No frontend caller (admin console is mock-only, D-A).
- **BE-4 property `available` display status (2026-12-07, D59, rule D60):** COMPLETE. Backend only.
  - `display_status` is `available` when an approved active property has at least one free place (no upcoming/active rental), else `rented`; the admin filter uses the same scope.
  - Verification: new `PropertyDisplayStatusTest` 3/3 (2 fail on the old code); full suite 217/217; Pint passed.
- **BE-5 owner resume after admin suspend (2026-12-07, D59):** COMPLETE. Backend only.
  - Owner `resume` returns `422 invalid_transition` when an admin suspend paused the listing; admin `restore` is the only way back.
  - Admin `restore` now checks the latest pause action, so an owner edit after the suspend no longer blocks it.
  - Verification: new `ListingWorkflowTest` case (fails on the old code: 200 instead of 422); `ListingWorkflowTest` 11/11; full suite 214/214; Pint run.
- **INT-10 demo/sample labels (2026-12-07):** COMPLETE in code; browser check pending. Frontend only (copy plus the wizard photo guard).
  - Demo/sample tags removed from screens that show API data (owner and student payments, owner overview rent card, reviews, property performance, student landlord card, site banner/footer).
  - Wizard "Use sample photos (demo)" removed; the wizard uploads only device-picked photos, never bundled stock images.
  - Local-only actions keep honest wording (review replies, profile photos, bed price without listing, schematic map). Message modals, phone SMS, verify code, admin mock labels unchanged (D-D, D-B/D-F, D-A).
  - Verification: `tsc` passed. No frontend test runner/ESLint; `npm run build` not run. Browser check not run.
  - The no-op "Mark as unread" is removed.
  - Verification: `tsc` passed; backend filter `otification` 10/10 passed.
- Phase 7 is ON HOLD until the owner accepts the Phase 1–6 integration closure report.

## Completed phases / batches
- Phase 1–5: complete as recorded in `IMPLEMENTATION_PLAN.md` (Phase 5 verified by the owner on MySQL: `migrate:fresh --seed`, Pest, `npm run build`).

## Phase 6 reset (2026-11-29)
`php artisan migrate:fresh` failed after the earlier Phase 6 attempt. Root cause found by static review: the `abuse_reports` migration declared `reporter_id` as NOT NULL with `ON DELETE SET NULL` (MySQL rejects it); the participants migration also typed `last_read_message_id` as a timestamp and the conversation tables deviated from `DATABASE.md §3`. A stray `routes/api.php` (never loaded by `bootstrap/app.php`) held the Phase 6 routes. **All earlier backend Phase 6 files were deleted** (conversations, abuse reports, the extra `Tenant/NotificationController` + `NotificationResource`, their migrations, factory, test, routes) and Phase 6 restarts in order.

## Demo data (2026-11-29)
`DevDemoDataSeeder` added (local/testing only, called from `DatabaseSeeder`); accounts and contents in `docs/DEMO_DATA.md`; `DevDemoDataSeederTest` added. Written without a PHP vendor/DB in the AI session (`php -l` only): run it on the owner's machine.

## Phase 6 status
- **6.1-A Backend messaging — CLOSED 2026-11-29** (owner verified backend).
- **6.1-B Website messaging UI — IMPLEMENTED (2026-11-29).** Earlier website files were repaired/removed (tenant/landlord dashboard home pages had been replaced, duplicate SubNav items, wrong endpoints, stray unused `TenantNotifications`/`LandlordNotifications`). `tsc --noEmit`, ESLint on changed files and Vitest (8 files, 37 tests) pass in the AI session; `npm run build` and a manual browser pass are pending on the owner's machine.
- **6.1 CLOSED 2026-11-29** (owner verified backend and website).
- **6.2 Notification management — CLOSED 2026-11-30** (owner: tests green). Admin screens are 7.3.
- **6.3 Device tokens — CLOSED (2026-12-02)** (implementation completed 2026-11-30; task sequencing marked complete per owner direction; API contract only, no mobile or website work).
- **6.4 Abuse reports — CLOSED (2026-12-03).** **6.5 Reviews — CLOSED (2026-12-03).** **6.6 Maintenance — CLOSED (2026-12-03).** **6.7 Support — CLOSED (2026-12-03; owner reports tests passed).**

Owner runs 2026-11-30 found and fixed NotificationManagementTest issues (template create defaults, `StudentProfile` assignment, and nullable broadcast audience fields). The owner now reports tests green.

## 6.3 files
Added: `database/migrations/2026_11_30_100000_create_device_tokens_table.php`, `config/push.php`, `app/Models/DeviceToken.php`, `app/Contracts/PushSender.php`, `app/Services/Push/{LogPushSender,NullPushSender}.php`, `app/Services/DeviceTokenService.php`, `app/Http/Requests/StoreDeviceTokenRequest.php`, `app/Http/Resources/DeviceTokenResource.php`, `app/Http/Controllers/Api/V1/DeviceTokenController.php`, `tests/Feature/Api/V1/DeviceTokenTest.php`.
Modified: `routes/api/v1.php`, `AppServiceProvider` (`PushSender` binding, `myDevice` owner-scoped binding), `NotificationBroadcastService` (push channel delivery).

## 6.4 files
Added: `database/migrations/2026_12_02_100000_create_abuse_reports_table.php`, `app/Models/AbuseReport.php`, `app/Http/Requests/StoreAbuseReportRequest.php`, `app/Http/Resources/AbuseReportResource.php`, `app/Http/Controllers/Api/V1/AbuseReportController.php`, `app/Http/Controllers/Api/V1/Admin/AbuseReportController.php`, `tests/Feature/Api/V1/AbuseReportTest.php`.
Modified: `routes/api/v1.php`, `docs/IMPLEMENTATION_PLAN.md`, `docs/DATABASE.md`, `docs/AI_PROGRESS.md`, `docs/AI_HANDOFF.md`.

## 6.5 files
Added: `database/migrations/2026_12_03_100000_create_reviews_table.php`, `app/Models/Review.php`, review requests/resources/controllers/service, `tests/Feature/Api/V1/ReviewTest.php`, website review API/dashboard/admin/listing integrations.
Owner-reported migration and Pest/build verification passed; no migration or test was run in this AI session.

## 6.6 files
Added: `database/migrations/2026_12_03_100100_create_maintenance_requests_table.php`, maintenance enum/models/comments/attachments, requests/resources/service/controllers, `tests/Feature/Api/V1/MaintenanceRequestTest.php`, tenant/landlord/admin website maintenance integrations.
Owner-reported migration and Pest/build verification passed.

## 6.7 files
Added: `database/migrations/2026_12_03_100200_create_support_cases_table.php`, support enums/models/messages/attachments, requests/resources/service/controllers, `tests/Feature/Api/V1/SupportCaseTest.php`, tenant/landlord/admin website support integrations.
Owner migration and test verification passed (owner-reported).
Owner's first `SupportCaseTest` run found `SupportCaseController::store()` declared `SupportCaseResource` while returning the resource response (`JsonResponse`). Corrected the return type; rerun the focused test locally.
The support routes also used mismatched route parameter names (`supportAdminCase`/`supportAdminAttachment`) against the model-bound controller parameters. Admin support routes now use `supportCase` and `supportAttachment`, and both download actions use matching attachment parameter names.
The assignment flow now normalizes the support type before permission matching and loads `assignedTo` before serializing the response, so assignment cannot return a null assignee payload.
Admin support mutations were rebuilt to resolve `supportCaseId` explicitly instead of relying on implicit route binding. Owner reports the tests now pass; the focused run in this session was 3 tests, 25 assertions. Owner also confirms `npm run build` succeeds; a manual browser pass was not reported.

## Local listings visibility
The public listing query filters out properties without images, even when property, unit and property-type records exist. `DevDemoDataSeeder` now creates/restores a local generated cover image for demo published listings, including when its demo marker already exists. Owner should run `php artisan db:seed` in the local backend environment, then check `GET /api/v1/listings` and the website home/search.

## 6.2 files
Added: migrations `2026_11_29_1000{00,01,02,03}_*` (templates, broadcasts, deliveries, alert_subscriptions); `config/notifications.php`; models `NotificationTemplate/NotificationBroadcast/NotificationDelivery/AlertSubscription`; `app/Support/{NotificationPlaceholders,SystemAlerts}.php`; services `BroadcastAudienceResolver`, `NotificationBroadcastService`, `SystemAlertService`; `app/Jobs/SendNotificationBroadcast.php`; requests `SaveNotificationTemplateRequest`, `StoreBroadcastRequest`; resources `NotificationTemplate/NotificationBroadcast/NotificationDelivery`; controllers `Admin/{NotificationTemplate,NotificationBroadcast,AlertSubscription}Controller`; `NotificationTemplateSeeder`; `tests/Feature/Api/V1/NotificationManagementTest.php`.
Modified: `routes/api/v1.php`, `routes/console.php` (scheduled dispatch), `AppServiceProvider` (`broadcasts` limiter), `RoleAndPermissionSeeder` (4 permissions), `DatabaseSeeder`.

## 6.1-B files
Added: `src/lib/api/messaging.ts`, `src/features/dashboard/Conversations.tsx`, `src/features/dashboard/ContactOwner.tsx`, `src/app/(dashboard)/{tenant,landlord}/conversations/page.tsx`, `src/__tests__/messagingApi.test.ts`.
Modified: `src/app/(dashboard)/{tenant,landlord}/page.tsx` (restored to Overview), `src/features/dashboard/{ui,i18n,BookingActions}.tsx`.
Removed: `TenantConversations.tsx`, `landlord/LandlordConversations.tsx`, both `ConversationsPage.tsx`, `TenantNotifications.tsx`, `LandlordNotifications.tsx`.

## 6.1-A files
Added: `database/migrations/2026_11_24_100000_create_conversations_table.php`, `…100100_create_conversation_participants_table.php`, `…100200_create_messages_table.php`; `app/Models/{Conversation,ConversationParticipant,Message}.php`; `database/factories/ConversationFactory.php`; `app/Policies/ConversationPolicy.php`; `app/Services/ConversationService.php`; `app/Http/Requests/Tenant/{StoreConversationRequest,StoreMessageRequest}.php`; `app/Http/Resources/{ConversationResource,MessageResource}.php`; `app/Http/Controllers/Api/V1/ConversationController.php`; `tests/Feature/Api/V1/ConversationMessageTest.php`.
Modified: `routes/api/v1.php`, `app/Providers/AppServiceProvider.php` (policy + `myConversation` participant-scoped binding), docs.

## Known blockers / notes
- Q11/Q28 providers undecided: keep `log` drivers.
- Mobile implementation is out of scope.

## Update instructions
After every AI task, update this file with evidence-backed status; details go in `AI_HANDOFF.md`.
- **Phase 8 accepted (2026-12-10, D86):** owner accepted 8.1–8.5 and the D85 choices. Next: Phase 9.
- **Phase 9 pre-decisions (2026-12-10, D87):** Q18 default accepted (commission settings set before launch), Q19 record-keeping only, Q26 D78 values confirmed. Phase 9 can start.
- **Phase 9 (2026-12-10, in progress):** negative scenarios 1–29 fully automated (97 clauses, +43 tests); dependency audit clean after patch updates; local disk serving off; website security headers; EXPLAIN review → review-summary query fix + 5 indexes; `RUNBOOK.md` (launch checklist, supervision, backup/restore, monitoring, headers). Backend 344/344, frontend build OK. Open: restore drill and production deploy (owner), export load test, manual a11y pass, CSP.
- **Phase 9 accepted (2026-12-10, D88):** code work accepted; launch steps (restore drill, deploy, settings, CMS content) are owner-run per `RUNBOOK.md` §1.
