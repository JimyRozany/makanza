# AI Handoff

**Last updated:** 2027-01-01
**Project state:** Phases 1–9 code accepted (D86, D88). **Stage R (D89–D110) and D111–D114 accepted by the owner on 2026-12-31 (D115).** Current work: the production launch checklist in `RUNBOOK.md` §1.

## Stage R handoff (2026-12-27) — decisions recorded, plan written
Done (docs only): D89–D110 in `DECISIONS_AND_OPEN_QUESTIONS.md` §A3 (subscriptions instead of commission, sale + shops, property/listing separation, mandatory advertiser identity verification, home redirect, autosave); `docs/STAGE_R_RESTRUCTURE_PLAN.md`; Stage R section in `IMPLEMENTATION_PLAN.md`; `FEATURES_AND_ROADMAP.md` updated.
R0 done (2026-12-27): owner confirmed all data is fake and databases/tables may be dropped and rebuilt (D100), the launch hold (D109) and the D110 defaults; workspace `CLAUDE.md` now points at Stage R.
R1 done (2026-12-27): advertiser gate (`403 identity_unverified`), `POST /me/advertiser`, `advertiser_verification` on the user resource, identity notification; website Seeker/Advertiser sign-up, home redirect with safe `next`, dual-role portals, `VerifyBanner`, "Advertise a property" card. Contract: `API_SPECIFICATION.md` §11.1.
R2 done (2026-12-27): `lib/drafts.ts` + `useFormDraft` on sign-up, verification, booking request, support case and both profiles.
R3 backend done (2026-12-27): property/listing separation, sale and shops, property approval removed (contract §11.3). Website R3-C/D in progress.
R4 backend done (2026-12-27): commission, refunds and platform collection removed; coupon redemption off until R8; referrals paused (`referral.enabled`). Owner runs on existing DBs: `php artisan migrate` (or `migrate:fresh --seed`, D100). Website R4-C in progress.
R5 backend done (2026-12-27): plans, subscription requests with receipts, admin activation, plan quota, Free 120-day expiry, grace/ended lifecycle, subscription revenue. Owner runs: `php artisan migrate` then `php artisan db:seed --class=PlanSeeder` (or `migrate:fresh --seed`, D100), and adds the scheduler entries (`subscriptions:remind`, `subscriptions:expire`, `listings:expire` already in `routes/console.php`). Set the payment methods in admin settings (`subscription.payment_methods`) before launch.
R6 backend done (2026-12-27): listing featuring with plan credits, admin/campaign featuring on listings, featured block `GET /listings/featured`, priority-tier default sort. Owner runs `php artisan migrate` (or `migrate:fresh --seed`).
R7 backend done (2026-12-27): listing view tracking (`POST /listings/{slug}/views`), plan-gated stats endpoints, support case priority.
R8 backend done (2026-12-27): subscription coupons (`coupon_code` on the quote and request, `applies_months` carry, release on reject/cancel).
R6–R8 website and R9 closure done (2026-12-27): see `STAGE_R_CLOSURE_REPORT.md`.
After R9 (2026-12-30/31): wizard UI changes, D111 listing contact numbers, the D112 admin property-types screen, the D113 admin listings / properties split and the D114 owner-typed facilities (`properties.custom_amenities`; owner runs `php artisan migrate`) (see AI_PROGRESS).
Stage R accepted 2026-12-31 (D115). Launch preparation started (see AI_PROGRESS "Launch preparation"): rehearsal, RUNBOOK seeding fix, website `.env.example`, security patch updates.
Website launch blockers fixed 2026-12-31 (see AI_PROGRESS): live admin areas/universities and Admin actions log, real admin identity and notifications, prototype labels and mock cards removed, support contact from settings. Arabic server guide: `docs/LAUNCH_GUIDE_AR.md`.
Next task: the owner runs `LAUNCH_GUIDE_AR.md` (= `RUNBOOK.md` §1) on the server, adds areas/universities, payment methods, support contact and the CMS legal pages, and records the restore drill.
Done after that on 2026-12-31 (see AI_PROGRESS): Arabic validation messages (`backend/lang/ar`, `lang/ar.json`; the API's `message`/`errors` follow `Accept-Language`), and the experimental website `files/website` removed at the owner's request; then 13 old reports (`TASK_REPORT.md`, `GAP_ANALYSIS.md`, `PHASE1-6_*`, `docs/audit/phase1-6/`, `docs/tasks/`, `AI_CONTEXT.md`) deleted. Older entries below still name them: they are in git history.
2027-01-01 (see AI_PROGRESS "Owner fixes and seeker identity gate"): six owner fixes and **D116** — seekers need an admin-approved identity (national ID front and back) before messaging owners, requesting viewings or booking; one approval counts for both roles. On the server: pull `stage-r` / `mohamed-gamal` (no migration needed), then check the featuring 404 with `php artisan route:list --path=feature` (3 routes expected).
Next task: the owner deploys these branches and continues `LAUNCH_GUIDE_AR.md` (= `RUNBOOK.md` §1).

## Phase 8 handoff (2026-12-10) — Marketing & CMS complete
Done: 8.1 CMS (pages/FAQs/banners/contact), 8.2 campaigns + scheduled featured placements, 8.3 coupons on student commissions, 8.4 referrals, 8.5 campaign analytics. Backend full suite 300/300; website `tsc` 0 and `npm run build` OK (built with the API stopped; privacy/terms/about/contact are per-request).
Owner runs (backend): `php artisan migrate`, `php artisan db:seed --class=RoleAndPermissionSeeder`, `php artisan db:seed --class=CmsSeeder` (existing DBs), keep the scheduler running (`campaigns:tick` every 5 min).
Owner to-do: write and publish About/Contact/Privacy/Terms (Content screen; legal text needs a lawyer); set referral reward terms in Marketing → Referrals → rules (unset = no reward coupon, D85); set support email/phone in Settings.
Open/limits: banners have no website placement in the design (BACKEND READY / WEBSITE SURFACE MISSING); impressions/clicks not tracked (Q32); coupon concurrency relies on row locks + UNIQUE `commission_id` (not exercised in parallel tests, SQLite).
Dev data left: one ended test campaign "Browser test campaign"; `tenant@` now has referral code `T6MXRJUK`. Demo commission #1 was restored after the coupon test.

## 6.3 handoff (2026-11-30)
Owner runs (backend dir): `composer dump-autoload && php artisan optimize:clear`, `php artisan migrate:fresh --seed`, `php artisan test --filter=DeviceTokenTest`, then `php artisan test` (the push-channel change touches `NotificationManagementTest`, so run the whole suite). Optional manual check: `POST /api/v1/devices` with a Sanctum token and `{"platform":"android","token":"some-long-token-1234"}`; calling it twice returns 201 then 200 with the same id.
Env: `PUSH_DRIVER=log` (default; `null` discards), `PUSH_MAX_DEVICES_PER_USER=20`. Real push provider is open question Q28 (plug it in by binding `App\Contracts\PushSender`).

## 6.4 handoff (2026-12-02)
Backend implementation is complete enough for owner verification: `POST /api/v1/reports`, admin report queue, show/start-review, resolve/dismiss, audit logging and one-open-report enforcement.
Owner runs (backend dir): `composer dump-autoload && php artisan optimize:clear`, `php artisan migrate:fresh --seed`, `php artisan test --filter=AbuseReportTest`, then `php artisan test`.
No website files were changed for this backend task. After owner verification, the next decision is whether 6.4 also needs report-entry buttons and the admin report queue screen in the website; the API contract and backend queue are now in place.

## 6.5 handoff (2026-12-03)
Implemented source:
- rental-linked create for active/ended rentals
- duplicate and subject authorization guards
- own list/edit/delete
- admin view/hide/restore/delete
- public listing review list and rating summary
- website tenant/landlord review form and admin review queue

Owner verification commands (backend): `composer dump-autoload && php artisan optimize:clear`, `php artisan migrate:fresh --seed`, `php artisan test --filter=ReviewTest`, then `php artisan test`.
Website owner commands: `npm run build` and focused browser/Playwright check for listing reviews and the admin review queue.

## 6.6 handoff (2026-12-03)
Implemented source:
- active-rental maintenance creation scoped to the student
- comments and private-disk image/PDF attachments
- pending/in-progress/resolved/rejected state transitions
- owner, assignee and staff manage rules
- owner/staff assignment
- tenant, landlord and admin website queues

Owner verification commands (backend): `composer dump-autoload && php artisan optimize:clear`, `php artisan migrate:fresh --seed`, `php artisan test --filter=MaintenanceRequestTest`, then `php artisan test`.
Website owner commands: `npm run build` and focused browser/Playwright check for tenant/landlord maintenance and `/admin/maintenance`.

## 6.7 handoff (2026-12-03)
Implemented source:
- ticket, complaint and dispute creation
- dispute parties derived from the rental
- public replies and staff-only internal notes
- private support attachments
- reopen from resolved and admin status/assignment
- tenant/landlord/admin support screens

Owner verification commands (backend): `composer dump-autoload && php artisan optimize:clear`, `php artisan migrate:fresh --seed`, `php artisan test --filter=SupportCaseTest`, then `php artisan test`. Owner reports tests passed.
Website owner commands: `npm run build` and focused browser/Playwright check for tenant/landlord support and `/admin/support`.
The first owner test run exposed a mismatched return type in `SupportCaseController::store()`; this was corrected to `JsonResponse`.
Route model-binding failures were removed by rebuilding admin support mutations to resolve `supportCaseId` explicitly.
`SupportCaseTest` passed locally: 3 tests, 25 assertions; owner reports the tests are now green. Owner confirms `npm run build` succeeds; a manual browser pass was not reported.

## Next task
Phase 6 is closed; owner reports the website build succeeds. A brief browser pass for 6.7 support screens is the only unconfirmed verification follow-up. Then record the XLSX and PDF library choices in the decisions document before starting Phase 7.1.

## Local listing visibility follow-up (2026-12-03)
Public search returns published listings only, and requires an active unit, active/approved property, active owner, and at least one property image. Local demo seeding previously created demo listings but no images, so the public endpoint filtered them all out. `DevDemoDataSeeder` now generates/restores a local demo cover for its published listings. Run `php artisan db:seed` from `backend/`, then verify `GET /api/v1/listings` and the website home/search. For manually created properties, publish a listing and upload at least one image.

## Stage A handoff — INTEGRATION-01 audit, revision 2 (2026-12-07)
Target frontend: `jebril frontend/makanza`. Read `docs/PHASE1-6_INTEGRATION_AUDIT_REPORT.md` first, then the matrix and the `docs/audit/phase1-6/` appendices.
Correction: `DECISIONS_AND_OPEN_QUESTIONS.md` exists at `files/DECISIONS_AND_OPEN_QUESTIONS.md` (revision 1 wrongly said it was missing).
Waiting for owner decisions D-A to D-N (report §4). Execution order: report §5. First task needing no decision: INT-01 (honest errors and results). No integration task has been started. Phase 7 stays on hold.

## Stage A handoff — INT-01 honest errors and results (2026-12-07)
Target frontend only (`jebril frontend/makanza/src`). No backend or dependency changes.

**New files**
- `components/dashboard/LoadState.tsx`
- `app/[lang]/property/[id]/error.tsx`

**Changed: loading and stores**
- `lib/api/client.ts`: adds `LoadFailure` and `tracked()`.
- `lib/{student,owner}/sync.ts`: each returns `{ db, failures }`.
- `lib/{student,owner}/store.ts`: state gains `loaded`, `errorCode` and `failures`; the student actions gain `reload`.
- `updateProfile` is now async and rethrows API errors.
- `createMaintenance` returns `{ id, failedPhotos }`.

**Changed: listing detail**
- `lib/api/listings.ts`: `fetchListing` returns null only on 404.
- `lib/api/useListings.ts`: `useListing` gains `error` and `retry`.
- `property/[id]/page.tsx`

**Changed: owner wizard**
- `lib/owner/create.ts` returns `{ id, submitFailed }`.

**Changed: components**
- `StudentPortal.tsx` and `OwnerPortal.tsx` wrap `{children}` in `LoadState`.
- Also changed: `BookingFlow.tsx`, `AppProvider.tsx` (`favsError`, `reloadFavs`), `Saved.tsx`, `PropertyView.tsx`, `student/Profile.tsx`, `student/Maintenance.tsx`, `ProfileSetup.tsx`, `RoomsTab.tsx`, `owner/ops/overlays.tsx`, `owner/Maintenance.tsx`, `NewProperty.tsx`.

**Still to verify by hand** (needs the servers running)
1. Stop the API, then open `/dashboard`, `/owner` and `/property/<slug>`. Each should show an error with a retry button.
2. A pending account should see the "under review" message.
3. Open an unknown slug. It should show the 404 page.
4. Make a profile save fail with a 422 (e.g. a name over 255 characters). The API message should appear and no "saved" toast.
5. Submit the wizard for a new property. It should show "Submitted for approval". `property_not_approved` is expected at this point and is not reported.

**Note:** the pre-existing uncommitted changes in the frontend repo mean `git diff` mixes INT-01 with earlier work.

**Next task:** INT-02 (student profile save), or the next decision-free task from report §5.

## Stage A handoff — INT-02 student profile save (2026-12-07)
Target frontend only. No backend or dependency changes.

**Changed files** (under `src/`)
- `lib/student/types.ts`: `Student.profile`. `undefined` means not loaded; `null` means no profile yet.
- `lib/student/sync.ts`: maps `/tenant/student-profile` into `Student.profile`.
- `lib/student/store.ts`: new `saveAcademicProfile` action.
- `lib/api/auth.ts`: `saveStudentProfile` fields are now optional.
- `components/student/Profile.tsx`: university and faculty selects from the API, year select, student ID; PUT on save; 422 errors mapped to their fields; `is_complete` pill.
- `components/account/ProfileSetup.tsx`: API universities; saves university and year.
- `components/student/Overview.tsx` and `components/portal/StudentPortal.tsx`: show the university name from the API.
- `components/booking/BookingFlow.tsx`: a `student_profile_required` refusal links to the profile.

**Still local-only (X3):** email, Arabic name, address and emergency contact. There is no API for them.

**Still to verify by hand**
1. In setup, pick a seeded university and finish. `GET /tenant/student-profile` should return it.
2. On the profile page, change the university. The faculty select should reload, and saving should persist after a reload.
3. Pick a faculty and an inactive university, or send a faculty from another university. The 422 error should show on the field.
4. Set `student_profile.required_fields` and try to book with an incomplete profile. The toast should link to the profile.

**Next task:** the next decision-free task in report §5 (INT-03).

## Stage A handoff — INT-03 owner listing and hierarchy persistence (2026-12-07)
Target frontend only. No backend or dependency changes.

**Changed files** (under `src/`)
- `lib/owner/sync.ts`
  - `propStatus`: an approved property with rejected listings → `rejected`; with draft listings → `draft`; with only paused listings → `unpublished`.
  - Adds `approvalStatus` to each property.
- `lib/api/owner.ts`: new `updateRoom`.
- `components/owner/props/usePropActions.tsx`
  - `EDITABLE_LISTING`.
  - Submit resubmits only when `approvalStatus` is rejected; nothing to submit → message.
  - New `restore` action.
  - The edit modal skips uneditable listings.
- `components/owner/PropertyDetail.tsx`
  - Restore button.
  - AvailabilityTab PATCHes the editable listings (`available_from`, `deposit_amount`, whole-place `price_amount`).
  - Minimum stay and utilities are disabled and marked "not stored".
- `components/owner/props/RoomsTab.tsx`
  - Room edit → `updateRoom` plus the room listing price.
  - Bathroom marked "not stored".
  - A bed status change says it is not stored.
  - Bed price is blocked for listings under review.

**Still to verify by hand**
1. Have an admin approve a property whose listings are drafts. The owner should see "Submit for approval", and the listings should become `pending_review`.
2. Save the Availability tab, then reload. The values should persist; listings under review should be untouched.
3. Edit a room, then reload. The name, capacity, furnishing and description should persist.
4. Archive a property, then Restore it. It should be active again, with its listings still paused.

**Decision needed:** the screens missing for room/bed restore, unit archive/restore and per-listing archive need owner approval before any UI is added.

**Next task:** INT-04 (report §5).

## Stage A handoff — INT-04 bookings and viewings actions (2026-12-07)
Target frontend only. No backend or dependency changes.

**Changed files** (under `src/`)
- Statuses and labels:
  - `lib/student/types.ts`, `lib/owner/types.ts`: `completed` and `no_show` statuses.
  - `lib/portal/labels.ts`: labels for both.
  - `components/student/Requests.tsx`, `components/owner/Requests.tsx`: tabs for both.
- `lib/student/sync.ts`
  - Status mapping, including expired from `cancel_reason_code`.
  - `apiStatus`, `proposedByMe` and `cancelNote` on each request.
  - `bookingRequest` is now exported.
- `lib/student/api.ts`: `canCancel` follows the API rule; new `canConfirm`.
- `lib/student/store.ts`: new `confirmViewing`.
- `components/student/Requests.tsx`
  - The detail screen loads `tenantBooking`.
  - Confirm button, cancel note, API cancel errors, completed timeline.
- `components/booking/BookingFlow.tsx`: messages for `student_not_verified` and `too_many_active_bookings`.
- Owner side:
  - `lib/owner/sync.ts`: status mapping and `proposedByMe`.
  - `components/owner/ops/overlays.tsx`: Cancel booking/viewing and the proposer guard.
  - `components/owner/ops/shared.tsx` and `components/owner/Maintenance.tsx`: the student's phone is also visible when the request is completed.

**Still to verify by hand**
1. Cancel an accepted booking as the student and as the owner.
2. The owner proposes a viewing: Accept is hidden, and the student sees "Confirm viewing".
3. A completed booking shows the Completed status, its history and a "View rental" link.
4. A booking expired by the job shows as Expired.
5. Close a viewing as no-show: it shows No-show.

**Still open**
- `stay_length_periods` is not sent (no form field).
- D-I: the private note label is still wrong.
- The owner's "Under review" and "Save note" actions are still local-only (X3).

**Next task:** INT-05 (report §5).

## Stage A handoff — INT-05 maintenance gaps (2026-12-07)
Target frontend only. No backend or dependency changes.

**Changed files** (under `src/`)
- `lib/api/portal.ts`
  - New `attachLandlordMaintenance` and `maintAttachmentPath`.
  - New `MAINT_FILE_TYPES` and `MAINT_FILE_MAX_BYTES` (jpeg/png/webp/pdf, 5 MB).
- `lib/student/types.ts`: `Maintenance.attachments` and `Rental.rentable`.
- `lib/student/sync.ts` and `lib/owner/sync.ts`: map attachments; the owner side also maps `assignedTo`.
- `lib/student/store.ts`: `createMaintenance` takes `inMyRoom` and sends `room_id` or `bed_id`.
- New component `components/portal/MaintAttachments.tsx`.
- `components/student/Maintenance.tsx`: file filter and hint, attachments on the detail screen, API error on submit.
- `components/owner/Maintenance.tsx`: resolution note required, attachments list and upload, assignee shown.

**Still to verify by hand**
1. Create a request for "my room/bed": the API record should have `room_id` or `bed_id`.
2. Add a photo over 5 MB or a GIF: it should be skipped with a message.
3. The owner attaches a PDF: the student can open it from the detail screen.
4. "Mark resolved" with an empty note: blocked with a message.

**Decisions needed**
- The assign control (landlords have no endpoint to list assignable staff; assigning to themselves would be the only option).
- D-L: categories and priority.
- D-I: the "Internal note" label is wrong because the note is visible to the student.

**Next task:** INT-06 (notifications).

## Stage A handoff — INT-06 notifications (2026-12-07)
Target frontend only. No backend or dependency changes.

**Changed files** (under `src/`)
- `lib/api/portal.ts`: `fetchNotificationsPage` and `NotifMeta` replace `fetchNotifications`.
- `lib/student/types.ts` and `lib/owner/types.ts`: new `notifMeta` field.
- `lib/student/sync.ts`: exports `toNotif`; refund → payment update.
- `lib/owner/sync.ts`: new `toOwnerNotif` (categories and href).
- `lib/student/store.ts`
  - `setNotifRead(id)` and async `readAll()` keep the unread count right.
  - New `loadMoreNotifications`.
- `lib/student/api.ts` and `lib/owner/api.ts`: unread counts come from the server meta.
- Screens:
  - `components/student/Notifications.tsx`: load more, "mark all" result, "Mark as unread" removed.
  - `components/owner/Notifications.tsx`: same.
  - `components/student/Overview.tsx`: updated call.

**Still to verify by hand**
1. With more than 50 notifications: the badge shows the total unread count, and "Load older" appends page 2.
2. The owner opens a `payment.reported` notification: it goes to the Payments list.
3. "Mark all as read": the badge goes to 0, and the counts stay right after a reload.

**Known limit:** a portal reload (after any action) keeps only page 1.

**Next task:** INT-07 (search on server filters).

## Stage A handoff — INT-07 search on server filters (2026-12-07)
Target frontend only. No backend or dependency changes.

**Changed files** (under `src/`)
- `lib/filters.ts`: rewritten.
  - `Filters` keeps only filters the API supports: `q`, `loc`, `uni`, `km`, `rtype`, `min`, `max`, `date`, `amen`.
  - New `filtersToApi` and `uniApplied`; new `KM_PRESETS` and `RTYPE_OF`.
  - `PRICE_MIN`/`PRICE_MAX` and the client-side `filterListings` are removed.
  - URL keys: `loc`, `uni`, `km`, `type` (unit|room|bed), `min`, `max`, `date`, `amen` (ids), `sort` (rec|low|high|recent).
- `lib/api/listings.ts`
  - New `searchListings(query, page, lang)` and `ListingQuery`.
  - New `UniversityRef` (with coordinates); reference fetchers accept `ApiOptions`.
  - Listings carry `locationId`.
- `lib/api/useListings.ts`: new `useListingSearch` (page 1 on every query change, `loadMore`, `retry`, error kept) and `useSearchRefs` (universities, locations, amenities; cached per language).
- `lib/data.ts`: `Listing.locationId`.
- Search screens
  - `components/search/SearchView.tsx`: server results, total, "Show more", 422 message, the 4 API sorts, and the verified chip disabled.
  - `components/search/FilterPanel.tsx`: API options, km distance, a location select, and price inputs without a slider. Unsupported filters are shown disabled.
- Home and layout
  - `components/home/SearchWidget.tsx`: API universities and locations. The number of people is not sent.
  - `app/[lang]/page.tsx`: university shortcuts come from the API. Type shortcuts use `rtype`. The furnished shortcut is replaced by beds. "Popular locations" is built from the listings' real locations.
  - `components/layout/Chrome.tsx`: the footer's hard-coded university links are replaced by type links.

**Decisions for the owner**
- D-O: no default search radius exists. A university picked from the home page or the widget asks the user to choose a distance. Is 1/2/5 km right?
- D-P: there is no API filter for furnishing, bills, verified, private/shared, free beds, gender, or the number of people (widget). Should they be added to the backend, or removed from the design?
- D-Q: `location_id` matches only the property's exact location. Choosing a city does not include its districts.

**Still to verify by hand**
1. Each filter changes the API query and the results. "Show more" appends page 2. The count equals `meta.total`.
2. A university without a distance shows the hint and no university filter is sent. With a distance, the results are limited.
3. Min price greater than max price is swapped. Empty price fields mean no limit.

**Known limits**
- The home page and "similar places" still use `fetchListings` (up to 250 rows).
- The schematic map places pins by a guessed area (sample pins, labelled as such).

**Next task:** INT-08 (images: correct hints, alt-text PATCH, wizard copy, remove the dead `uploadLocalDemo`).

## Stage A handoff — INT-08 property images (2026-12-07)
Target frontend only. No backend or dependency changes.

**Changed files** (under `src/`)
- `lib/api/owner.ts`: new `IMAGE_TYPES`, `IMAGE_MAX_BYTES`, `IMAGE_MAX_PER_UPLOAD`, `IMAGE_MAX_PER_PROPERTY`, `checkImageFiles` and `updateImageAlt`.
- `lib/owner/types.ts` (`Photo.alt`) and `lib/owner/sync.ts` (maps `alt_text`).
- `components/owner/props/PhotoManager.tsx`
  - `uploadLocalDemo` and its timers are removed.
  - Uploads are checked before sending. Skipped files are reported.
  - New alt-text editor; `alt` is set on the thumbnails.
  - Hint and `accept` follow the API.
- `components/owner/wizard/store.ts`: `simulateUpload` is replaced by `addPhotoFiles` (local preview, no fake progress, file checks, 20-photo cap). The "wait for uploads" check is removed.
- `components/owner/wizard/Steps.tsx`: honest toasts ("uploaded when you save"; skipped files; over the limit).
- `components/owner/wizard/PhotoManager.tsx`: hint, `accept` and header comment.
- `lib/owner/create.ts` and `components/owner/NewProperty.tsx`: a refused photo upload at save returns `photoError`. The property stays saved, and the owner is told why and to add the photos from the property page.

**Still to verify by hand**
1. Upload a 600×400 JPG: the API's 422 message is shown and nothing is added.
2. Upload a PDF or a file over 5 MB: it is skipped with a message and no request is sent.
3. Edit a photo description: it is saved and stays after a reload. Clearing it removes it.
4. Create a property in the wizard with a too-small photo: the property is saved and the photo warning is shown.

**Left for later**
- INT-10: the wizard "Use sample photos (demo)" button uploads stock images as real property photos.
- Not in scope: per-unit photos (`unit_id`) have no screen. Wizard type/area matching (`create.ts` `AREA_HINT`/`TYPE_HINT`) still guesses by regex.

**Next task:** INT-09 (dashboards; needs the BE-3 fix if D-M is approved).

## Decision recorded — D-M approved (2026-12-07)
- The owner approved D-M in full; recorded as **D59** in `DECISIONS_AND_OPEN_QUESTIONS.md`.
- Backend fix order: BE-1+BE-2 (admin support), BE-3 (landlord dashboard scope), BE-5 (owner resume after admin suspend), BE-4+BE-6.
- Each fix is its own task with a regression test. These are Phase 1–6 corrections; Phase 7 stays on hold.
- BE-4 is blocked until the owner states when a property is `available` (today `Property::getDisplayStatusAttribute` returns `rented` for every approved, active property).
- INT-09 (dashboards) runs after BE-3.

**Next task:** BE-1+BE-2 (admin support case authorization), or BE-3 first if the owner wants INT-09 sooner.

## Stage A handoff — BE-1+BE-2 admin support authorization (2026-12-07)
Backend only (approved by D59). No frontend, migration or dependency changes.

**Changed files** (under `files/backend/`)
- `routes/api/v1.php`
  - Admin show and download now use `{supportCaseId}` and `{supportAttachmentId}`, not the party-scoped `supportCase` / `supportAttachment` bindings.
  - Messages, status and attachments need `permission:tickets.manage|complaints.manage|disputes.manage`.
  - Assign needs `permission:support.assign`.
  - Pint reordered the imports.
- `app/Http/Controllers/Api/V1/Admin/SupportCaseController.php`
  - `show` and `download` load by id; new `authorizeView` checks the type's view permission.
  - `message` and `attachment` call the new `authorizeManage`, so the type's manage permission is required and being a party is not enough.
  - Pint formatting.
- `tests/Feature/Api/V1/SupportCaseTest.php`: 3 new tests (one with a 4-case dataset).
  - Staff who are not a party can view a case and download its attachment.
  - Parties get 403 on every admin write route, the same for a missing id, and nothing changes.
  - Staff with another type's manage permission cannot write.

**Contract notes**
- Admin URLs are unchanged; only the parameter names changed.
- The user routes `/support-cases/...` keep the party-scoped bindings.
- Staff holding a manage permission still get 403 for a case of another type and 404 for a missing id. This is accepted as staff-only.

**Verification**
- `php artisan test --compact tests/Feature/Api/V1/SupportCaseTest.php`: 9/9. The 6 new cases fail on the old code (404 for staff; 201 for a party message).
- Full suite: 210/210 passed.

**Next task:** BE-3 (landlord dashboard booking scope), then INT-09.

## Stage A handoff — BE-3 landlord dashboard booking scope (2026-12-07)
Backend only (approved by D59). No frontend, migration or dependency changes.

**Changed files** (under `files/backend/`)
- `app/Http/Controllers/Api/V1/Landlord/DashboardController.php`: booking counts use `whereHas('listing.unit.property', landlord_id = user)` instead of `listing.created_by`. This is the same scope as `Landlord/BookingController`.
- `tests/Feature/LandlordDashboardTest.php` (new). It counts bookings on the landlord's properties even when staff created the listing, and leaves out bookings on another landlord's property even when the landlord created that listing.

**Response contract:** unchanged. Only the counts in `data.bookings` change.

**Noted, not changed:** the listings count, the landlord listings index and the `landlordListing` binding all scope by `created_by`. They agree with each other, so they were left as is. If staff ever create listings for landlords, these would need the property scope too. That needs an owner decision.

**Verification:** `LandlordDashboardTest` 1/1 (fails on the old code). Full suite 211/211. Pint passed.

**Next task:** INT-09 (connect the student and owner dashboards to `/tenant/dashboard` and `/landlord/dashboard`).

## Stage A handoff — INT-09 dashboards (2026-12-07)
Frontend, plus one new backend test file. No backend app code, migration or dependency changes.

**Changed files**
- Frontend (under `jebril frontend/makanza/src/`)
  - `lib/api/portal.ts`: new `TenantDashboard`, `LandlordDashboard`, `tenantDashboard`, `landlordDashboard` and `placeTotals`.
  - `lib/owner/types.ts` and `lib/student/types.ts`: new `dashboard` field.
  - `lib/owner/sync.ts` and `lib/student/sync.ts`: load the dashboard as the `dashboard` section (`tracked`, null on failure).
  - `components/dashboard/LoadState.tsx`: new "dashboard summary" section label.
  - `components/owner/Overview.tsx`: occupancy, KPIs and to-dos come from the server. Labels are now "places", "Published listings", "Pending bookings", "draft listing". A new to-do: "payments to confirm". Figures show "—" when the dashboard did not load.
  - `components/student/Overview.tsx`: the rent card's next payment, overdue flag and due count come from the server. The `DemoTag` on that card is removed.
- Backend (under `files/backend/`)
  - `tests/Feature/TenantDashboardTest.php` (new, 2 tests): own payments only, earliest due as `next`, and `next` null when nothing is due.

**Still client-side (no API field)**
- Owner: rent collected and its 6-month chart, the maintenance to-do, active tenants, per-property occupancy cards.
- Student: paid and due totals for the active rental.

**BACKEND READY / FRONTEND SCREEN MISSING:** tenant `commissions.due` and `appointments.upcoming`; landlord `appointments.upcoming` (the KPI strip has 7 fixed slots).

**Still to verify by hand**
1. The owner overview numbers equal the `/landlord/dashboard` response.
2. Stop the dashboard endpoint, for example by renaming it locally: the banner names "dashboard summary" and the figures show "—".
3. The student rent card shows the earliest due or overdue payment.

**Next task:** INT-10 (remove the "demo"/"sample" labels, including the wizard "Use sample photos (demo)" button), or BE-5 as the next backend fix.

## Stage A handoff — INT-10 demo/sample labels (2026-12-07)
Frontend only. No backend, migration or dependency changes. Matrix X5, 3.10 and 6.10 updated.

**Changed files** (under `jebril frontend/makanza/src/`)
- `components/owner/wizard/Steps.tsx`: the "Use sample photos (demo)" button and its `sample` function are removed (and the unused `imgSrc` import).
- `components/owner/wizard/store.ts`: the photos-step check counts only device-picked (`local`) photos; message "Upload at least one photo of the property."
- `lib/owner/create.ts`: uploads only `local` photos, so bundled `/img/*.webp` images can never become real property photos.
- `components/owner/Payments.tsx`, `components/owner/ops/overlays.tsx`, `components/owner/Overview.tsx`, `components/owner/PropertyDetail.tsx`, `components/owner/Reviews.tsx`, `components/student/Payments.tsx`, `components/student/Accommodation.tsx`: demo/sample tags removed (API data). Student receipt note: "Payment record — not a tax invoice."
- `components/owner/Reviews.tsx`: the reply toast says it is shown on this screen only (no reply API, 6.10).
- `components/owner/props/usePropActions.tsx`: "(demo)" removed from the published-listing edit note (the PATCH is real).
- `components/owner/props/RoomsTab.tsx`: a bed price with no listing is no longer "saved locally": the field is restored and the toast says "Not saved". The local update now happens only when the listing PATCH is sent.
- `components/owner/Profile.tsx`, `components/student/Profile.tsx`: photo toasts say the photo is not saved to the account.
- `components/search/SearchMap.tsx`: zoom toast says zoom isn't available on the schematic map; note says "approximate pin positions".
- `components/layout/Chrome.tsx`: banner and footer no longer claim all listings are sample data.

**Kept on purpose (still fake/local, honest):** message modals (D-D), owner Settings demo actions (D-F), student phone-change SMS, `Verify.tsx` "type any 6 digits" (2.2), contact/list-property forms, homepage testimonials and sample price, "Sample hours", `PropertyView` "Sample listing" (non-API only), sign-in test accounts, design-system page, all admin mock labels (D-A).
**Left for 1.2 (D-I):** the owner maintenance note placeholder "Internal notes are private … (demo)" — the API shares those notes with the student.

**Verification:** `./node_modules/.bin/tsc --noEmit --incremental false -p tsconfig.json` passed. Not run: `npm run build`, browser checks (no frontend test runner or ESLint).

**Still to verify by hand**
1. Wizard photos step: no sample button; saving without a picked photo shows the new message; a saved property has only the picked photos.
2. Owner Payments, Reviews, Overview, property Performance and student Payments/Accommodation show no demo tags.
3. Rooms tab: changing the price of a bed with no listing restores the old price and says "Not saved".

**Next task:** BE-5 (the owner can resume a listing that an admin suspended).

## Stage A handoff — BE-5 owner resume after admin suspend (2026-12-07)
Backend only (D59). No migration, route, frontend or dependency changes.

**Changed files** (under `files/backend/`)
- `app/Services/ListingWorkflowService.php`:
  - New private `isSuspendedByAdmin()`: a paused listing counts as admin-suspended when its latest pause audit action (`listing.suspended`, `listing.paused`, `listing.system_paused`) is `listing.suspended`.
  - `resume()` locks the listing and refuses with the existing `422 invalid_transition` when it is admin-suspended.
  - `restore()` uses the same check. Before, it read the latest audit action of any kind, so an owner edit (`listing.updated`) after a suspend blocked the admin restore.
  - Pint also fixed one pre-existing brace/indent line in `pausePublishedForProperty` (formatting only).
- `tests/Feature/ListingWorkflowTest.php`: new test "owner cannot resume a listing an admin suspended, even after editing it, but the admin can restore it" (fails on the old code with 200 instead of 422).

**Verification:** `php artisan test --compact tests/Feature/ListingWorkflowTest.php` 11/11; full suite 214/214; `vendor/bin/pint --dirty --format agent` run.

**Frontend note:** the owner Resume action already shows the API error (INT-01); no copy says why. The audit report and matrix give no wording for "suspended by admin", so none was added.

**Next task:** BE-4 + BE-6 (BE-4 waits for the owner's rule for when a property is `available`), or Group 1 once the owner decides D-K / D-I / D-J.

## Stage A handoff — BE-4 property `available` display status (2026-12-07)
Backend only (D59). Owner rule recorded as D60. No migration, route, frontend or dependency changes.

**Changed files** (under `files/backend/`)
- `app/Models/Property.php`: new scope `withFreePlace()` (with private helper `takingRentals()`); `display_status` returns `available` or `rented` for approved active properties instead of always `rented`.
- `app/Http/Controllers/Api/V1/Admin/PropertyController.php`: `filter[display_status]=available` uses `withFreePlace()` (was `1 = 0`); `rented` uses its negation; `approved` is unchanged.
- `tests/Feature/PropertyDisplayStatusTest.php` (new, 3 tests): whole-unit, per-room and per-bed places with upcoming/active/ended rentals, archived bed ignored; inactive/pending/rejected unchanged; admin filter.

**Rule (D60):** a place is the unit (`whole_unit`), its active rooms (`per_room`) or the active beds in its active rooms (`per_bed`), in an active unit — the same places as `RentableAvailability::unitSummary`. Taken = an `upcoming` or `active` rental.
**Edge case (owner confirmed 2026-12-07, D60):** an approved property with no active place (no units yet) shows `rented`.
**Cost:** the accessor runs one `exists` query per approved active property in a list (fine at admin page sizes).

**Verification:** `php artisan test --compact tests/Feature/PropertyDisplayStatusTest.php` 3/3 (2 failed on the old code); full suite 217/217; `vendor/bin/pint --dirty --format agent` passed.

**Frontend:** the admin console is mock-only (D-A); the owner website maps its own property status from approval and listings, so nothing changed there.

**Next task:** BE-6 (admin abuse-report transition errors use `abort(422)` instead of the `ApiException` `code` envelope).

## BE-6 — abuse-report transition error envelope (2026-12-07)

Backend only (D59). No migration, route, frontend or dependency changes.

**Changed files** (under `files/backend/`)
- `app/Http/Controllers/Api/V1/Admin/AbuseReportController.php`: `resolve` and `dismiss` throw `ApiException('invalid_transition', 'Only an open or reviewing report can be resolved|dismissed.', 422)` instead of `abort(422, 'invalid_transition')`. Status, permissions and allowed transitions are unchanged.
- `tests/Feature/Api/V1/AbuseReportTest.php`: new test — resolve and dismiss on `resolved` and `dismissed` reports return 422 with `code: invalid_transition` and leave the status unchanged.

**Why:** `ApiExceptionHandler` maps a plain 422 `HttpException` to `code: validation_failed`, so clients could not tell this from a form error. Every other transition error already uses `ApiException`.

**Verification:** `php artisan test --compact tests/Feature/Api/V1/AbuseReportTest.php` 4/4; full suite 218/218; `vendor/bin/pint --dirty --format agent` passed.

**Frontend:** no caller of `/admin/reports` (admin console is mock-only, D-A).

**Backend defects BE-1 to BE-6 are now all fixed.**

**Next task:** Group 1 — owner decisions D-K, D-I, D-J, D-C, D-D, D-E, D-G — then 2.2, 2.3, 3.1 and the Stage B closure report.

## Group 1 owner decisions (2026-12-07)

Recorded as D61–D67 in `files/DECISIONS_AND_OPEN_QUESTIONS.md`; matrix §8 rows marked DECIDED. No code changed.
- **D61 (D-K):** student reports payment, owner confirms/rejects with a note. Hide partial payment in the UI but keep its code.
- **D62 (D-I):** relabel booking/maintenance notes as visible to the student.
- **D63 (D-J):** cancel reasons `changed_plans`, `found_other_place`, `financial`, `property_issue`, `owner_cancelled`, `other`; student cancel for `upcoming` rentals.
- **D64 (D-C):** free at launch: keep the "no commission" copy and the commission endpoints; no commission UI.
- **D65 (D-D):** student message button opens a real conversation; hide owner "send message" buttons.
- **D66 (D-E):** one unit per property; show a notice when more units exist.
- **D67 (D-G):** keep backend-less features visible as "not available yet"; record them as future requests.

**Next task:** INT-11, implement D61–D67 in the frontend, one decision at a time (D62 and D64 are copy-only; start with D61). D61 done below.

## INT-11 / D61 — rent payment flow (2026-12-07)

**Frontend** (under `jebril frontend/makanza/src/`)
- `lib/student/types.ts`, `lib/student/sync.ts`: `Payment.apiStatus` carries the backend status.
- `lib/student/store.ts`: `actions.reportPayment(id, {paid_at, method, reference})` → `POST /tenant/rent-payments/{id}/report-paid`, then reload; rejects with the API error.
- `components/student/Payments.tsx`: payment detail shows "I paid this" form for `due`/`overdue` (date ≤ today, method from `PAYMENT_METHOD`, reference ≤100); `pending_confirmation` shows a waiting notice. Empty-state copy no longer says the landlord records payments. `partially_paid` hidden from the status filter.
- `components/owner/ops/overlays.tsx`: `PaymentModal` is now "Review reported payment": lists `pending_confirmation` payments (optionally for one rental/period), shows the reported details, Confirm (`/confirm`) and Reject with a required note (`/reject`, ≤500). Toasts only after the API answers. The fake amount/method/partial local mutate is removed. Tenant drawer shows "Review reported payment" only when one exists.
- `components/owner/Payments.tsx`: "Record payment" buttons removed; header shows "Review reported (n)" when there are reported payments; row action "Review" for `pending_confirmation`; `partially_paid` hidden from the status filter; empty-state copy updated.
- Kept on purpose (D61): `partially_paid` in types, `PAYMENT_STATUS` labels, and the student current-period partial branch.

**Backend:** `tests/Feature/Phase5BookingFlowTest.php`: new test — reject needs a note, returns the payment to `due` with reference cleared and the note set, a second reject is `invalid_transition`, and the student can report again. Pint also normalised imports/quotes in that file (style only). No app code change.

**Verification:** `npx tsc --noEmit` passed; `Phase5BookingFlowTest` 16/16; full suite 219/219; Pint passed. ESLint is not configured in the frontend (not run). Browser check not run.

**Next task:** INT-11 continued — D62 (done below) and D64 (keep commission copy: no change needed), then D63, D65, D66, D67.

## INT-11 / D62 — notes the student can see (2026-12-07)

Frontend copy only (under `jebril frontend/makanza/src/`); no API or backend change.
- `components/owner/ops/overlays.tsx` (request drawer): "Private note (only you see this)" → "Note to the student (they will see it)", plus a hint: bookings send it with Accept/Reject, viewings only when declined (matches `requestCall`). The local "Save note" toast now says the draft stays on this screen and is sent with the decision.
- `components/owner/Maintenance.tsx`: owner comments → "Your note (student can see it)"; student comments → "Student" (were shown as "Resolution"); type button "Internal note" → "Note to student"; placeholder drops "private" and "(demo)".
- Admin console "internal note" labels are untouched (mock-only, D-A).

**Verification:** `npx tsc --noEmit` passed. Browser check not run.

**Next task:** INT-11 continued — D63 (done below). D64 needs no change.

## INT-11 / D63 — rental cancel reasons (2026-12-07)

**Frontend** (under `jebril frontend/makanza/src/`)
- `lib/portal/labels.ts`: `RENTAL_CANCEL_REASON` — `changed_plans`, `found_other_place`, `financial`, `property_issue`, `owner_cancelled`, `other` (EN/AR).
- `lib/api/portal.ts`: `cancelTenantRental(id, reason_code, note?)` → `POST /tenant/rentals/{id}/cancel`.
- `lib/student/types.ts`, `lib/student/sync.ts`: `Rental.cancelReason` from `cancellation_reason_code`.
- `lib/student/store.ts`: `actions.cancelRental(id, reason, note?)`, then reload; rejects with the API error.
- `components/student/RentalHistory.tsx`: rental detail shows a "Cancel rental" form for `upcoming` rentals (reason required, `owner_cancelled` not offered; note ≤500); cancelled rentals show "Reason: …" and the note.
- `components/owner/ops/overlays.tsx`: rental drawer shows a reason select when the status is changed to Cancelled (default `owner_cancelled`); the hard-coded reason is gone; the note field is labelled "Note to the student (optional)" in that case.

**Backend:** `tests/Feature/Phase5BookingFlowTest.php`: new test — tenant cancel needs `reason_code`, cancels an upcoming rental with reason and note, cancels its due payments, and an active rental returns `invalid_transition`. No app code change; the backend still accepts any reason text ≤30 (enforcing the list needs owner approval).

**Verification:** `npx tsc --noEmit` passed; `Phase5BookingFlowTest` 17/17; full suite 220/220; Pint passed. Browser check not run.

**Next task:** INT-11 continued — D65 (done below).

## INT-11 / D65 — message buttons (2026-12-07)

Frontend only (under `jebril frontend/makanza/src/`); no backend change.
- `lib/student/types.ts`, `lib/student/sync.ts`: `Rental.listingId` from `rental.listing.id`.
- `components/student/home/landlord.tsx`: the "Message landlord" modal sends for real: it looks up the student's conversation for that listing (`GET /conversations`) and replies (`POST /conversations/{id}/messages`, allowed for participants), or opens one (`POST /conversations`, published listings only). Toast only after success; a 404 says the listing is no longer public and suggests call/WhatsApp. `useMessageLandlord()(landlord, listingId)`; `LandlordCard` takes `listingId` and hides the button without it.
- `components/student/Accommodation.tsx`, `Overview.tsx`, `RentalHistory.tsx`: pass the rental's `listingId`.
- `components/owner/ops/overlays.tsx` (`ContactModal`) and `components/owner/Maintenance.tsx` (`MessageModal`, button now "Contact tenant"): the fake "Message sent (demo)" forms are removed; the modals show the student's phone (unchanged visibility rules) and say that students start in-app conversations. Contact icons changed from chat to phone (`Tenants.tsx` too).
- There is still no conversation inbox screen for students or owners (BACKEND READY / FRONTEND SCREEN MISSING; needs owner approval, D-F).

**Verification:** `npx tsc --noEmit` passed. Browser check not run.

**Next task:** INT-11 continued — D66 (done below).

## INT-11 / D66 — one unit per property (2026-12-07)

Frontend only (under `jebril frontend/makanza/src/`); no backend change.
- `lib/owner/sync.ts`, `lib/owner/types.ts`: `OwnerProperty.otherUnits` = names of the property's units other than the one shown (archived units excluded). The shown unit is unchanged (first active, else first).
- `components/owner/PropertyDetail.tsx`: when `otherUnits` is not empty, a notice under the status help names them and says this screen shows one unit per property, so their rooms, beds, prices and occupancy are not shown.
- Bookings/rentals/payments of other units still appear in their own lists (they come from list endpoints, not from the unit mapping).

**Verification:** `npx tsc --noEmit` passed. Browser check not run.

**Next task:** INT-11 continued — D67 (done below).

## INT-11 / D67 — features with no planned backend (2026-12-07)

Frontend copy only (under `jebril frontend/makanza/src/`); no backend change. Wording: "Not available yet" / "مش متاح لسه".
- `components/owner/Reviews.tsx` (6.10): reply modal opens with a "Not available yet" notice (reply stays on this screen only).
- `components/student/Roommates.tsx` (X.01): "Not available yet" notice; empty state no longer claims the student is alone (the sync always returns no roommates).
- `components/student/Profile.tsx` (X.02): phone hint and change modal say "Not available yet"; the fake "Verification code sent (demo)" toast is replaced by "Not sent — … not available yet".
- `components/student/Payments.tsx`, `components/student/Settings.tsx`, `components/owner/Settings.tsx` (X.04): receipt download and "Download my data" marked "Not available yet"; owner "Demo action — needs a backend" toast replaced.
- Recorded as future requests FR-1 to FR-4 in D67 (`files/DECISIONS_AND_OPEN_QUESTIONS.md`); data export remains roadmap 7.4.

**Verification:** `npx tsc --noEmit` passed. Browser check not run.

**INT-11 status:** D61–D67 all done in code (D64 needed no change). Browser checks for D61, D63, D65, D66 and D67 are still pending.

**Next task:** remaining Stage A rows 2.2, 2.3 and 3.1, then the Stage B closure report.

## 2.2 — reset password and verify email pages (2026-12-07)

Owner decisions: D68 (D-B: email link is the real verification; the SMS-code `/verify` screen stays, marked "not available yet") and D69 (D-F partial: two new pages approved).

**Frontend** (under `jebril frontend/makanza/`)
- New `src/app/[lang]/reset-password/page.tsx` + `src/components/account/ResetPassword.tsx`: email (prefilled from the link), new password, confirm → `resetPassword()` (`POST /reset-password` with `password_confirmation`). Success → sign-in; 422 messages shown; missing token → "send a new link".
- New `src/app/[lang]/verify-email/page.tsx` + `src/components/account/VerifyEmail.tsx`: forwards `id, hash, expires, signature` to new `verifyEmail()` (`GET /email/verify/{id}/{hash}` in `src/lib/api/auth.ts`), once; "verified" only on success, then `refreshUser()`; 403/404 → invalid/expired; other errors named.
- `next.config.ts`: `/reset-password` and `/verify-email` redirect to `/en/...` (query kept) because the backend links have no language prefix.
- `src/components/layout/Chrome.tsx`: both pages use the auth layout (no footer).
- `src/components/account/Verify.tsx`: "Not available yet" notice; fake "Number verified" / "New code sent" / "Demo: type any 6 digits" replaced; signed-in unverified users get "Resend the verification email" (`POST /email/verification-notification`).

**Backend:** `tests/Feature/Api/V1/EmailLinksTest.php`: new test for `POST /reset-password` (token from the notification, confirmation mismatch 422, wrong token 422 on `email`, success changes the password). No app code change.

**Verification:** `npx tsc --noEmit` passed; `EmailLinksTest` 4/4; full suite 221/221; Pint passed. Local backend and frontend servers were not running, so no live API or browser check was done.

**Next task:** 2.3 — new screens in the approved order (inbox, review form, user support, contracts, abuse report, …); each needs owner approval (D-F).

## 2.3 — approved new screens (D70) and 2.3a conversations inbox (2026-12-07)

**Approved (D70), in order:** inbox (6.02) → student review form (6.07) → support cases (6.17) → contracts (5.16) → abuse report (6.05) → owner viewing propose/complete/no-show (5.11) → student refunds (5.26) → owner payment schedule edit (5.22). Admin screens stay with D-A / 3.1.

**2.3a inbox — frontend** (under `jebril frontend/makanza/src/`)
- New `components/portal/Inbox.tsx` (shared, `role` prop): `GET /conversations` list (counterpart, listing, last message, unread badge), `GET /conversations/{id}/messages` (first 50, shown oldest→newest), `POST /conversations/{id}/read` on open, reply `POST /conversations/{id}/messages` (≤2000). Manual Refresh; no realtime. Errors shown with "Try again".
- New pages `app/[lang]/dashboard/messages/page.tsx` and `app/[lang]/owner/messages/page.tsx`.
- Nav: student portal "Messages" after "My Requests"; owner portal "Messages" in Operations after "Requests".
- Not done: unread badge in the nav (would need loading conversations in the portal shell); loading older messages beyond 50.

**Verification:** `npx tsc --noEmit` passed; backend `ConversationMessageTest` 10/10 (no backend change). Browser check not run.

**Next task:** 2.3b — student review form (6.07) (done below).

## 2.3b — student review form (6.07) (2026-12-07)

Frontend only (under `jebril frontend/makanza/src/`); no backend change.
- `lib/api/portal.ts`: `createReview`, `updateReview` (PATCH), `deleteReview` next to the existing `ownReviews`.
- `lib/student/types.ts`, `lib/student/sync.ts`: `Rental.propertyApiId`, `Rental.ownerApiId` from the rental resource.
- New `components/student/RentalReviews.tsx`, shown on the rental detail (`RentalHistory.tsx`) for active/completed rentals: one item for the place (`property`) and one for the landlord (`user`). Write / edit (published only) / delete (confirm dialog). Loads own reviews via `GET /reviews`; load failure shown with retry. API errors shown as returned.
- Not done: owner → student review UI (backend allows it; not in D70).

**Verification:** `npx tsc --noEmit` passed; backend `ReviewTest` 4/4. Browser check not run.

**Next task:** 2.3c — user support cases (6.17) (done below).

## 2.3c — support cases (6.17) (2026-12-07)

Frontend only (under `jebril frontend/makanza/src/`); no backend change.
- New `lib/api/support.ts`: list, show, open (`type`, `subject`, `description`, `rental_id` for disputes), reply, attach (multipart `file`), reopen, attachment download path.
- New `components/portal/Support.tsx` (shared): list table (reference, subject, type, status), new-request form, case view (description + non-internal messages, resolution note, reply box unless closed, files with private download and upload, reopen for the opener of a `resolved` case). Errors shown with retry; 422 field errors mapped to the form.
- New wrappers `components/student/SupportPage.tsx`, `components/owner/SupportPage.tsx` (pass the user's rentals for disputes) and pages `app/[lang]/dashboard/support`, `app/[lang]/owner/support`; nav item "Help & support" (help icon) in both portals.
- Not sent: `category` (backend list is a setting with no public endpoint), `against_user_id` (no user picker), `booking_id`/`property_id`.

**Verification:** `npx tsc --noEmit` passed; backend `SupportCaseTest` 9/9. Browser check not run.

**Next task:** 2.3d — contracts for tenant and landlord (5.16) (done below).

## 2.3d — rental contracts (5.16) (2026-12-07)

Frontend only (under `jebril frontend/makanza/src/`); no backend change.
- New `lib/api/contracts.ts`: `rentalContracts(role, rentalId)`, `uploadContract(role, rentalId, file)` (multipart `file`), `contractDownloadPath(role, id)`; role is `tenant` or `landlord`.
- New `components/portal/RentalContracts.tsx`: versions newest first with status (uploaded = waiting for review, approved, rejected + review note, superseded), private open via `openPrivateFile`, "Upload the signed contract" / "Upload a new version". No client-side type/size filter because the limits are admin settings with no public endpoint (default PDF only); 422 messages are shown.
- Mounted in `components/student/RentalHistory.tsx` (rental detail card) and `components/owner/ops/overlays.tsx` (rental drawer, `bare` section).
- Not changed: the static "Agreement signed" rows (owner always yes, student always no) — they don't come from contracts.

**Verification:** `npx tsc --noEmit` passed; `Phase5BookingFlowTest` 17/17 (includes the contract privacy test). Browser check not run.

**Next task:** 2.3e — abuse report (6.05).

## 2.3e — abuse report (6.05) (2026-12-07)

Frontend only (under `jebril frontend/makanza/src/`); no backend change.
- New `lib/api/reports.ts`: `createReport({reportable_type, reportable_id, reason, details?})` → `POST /reports`; reasons spam/fraud/inaccurate/inappropriate/other.
- New `components/portal/ReportModal.tsx` (rendered via `openModal`): reason select, optional details (≤2000), privacy hint; 409 `duplicate_open_report` → "already reported, still under review"; other errors shown in the sheet.
- `components/property/PropertyView.tsx`: flag button next to share/favourite (target `listing`, only when `p.apiId`), and a "Report" link under each review (target `review`, hidden on the signed-in user's own review). Signed-out → sign-in toast.
- Not covered: `property` and `user` targets (no screen entry point chosen).

**Verification:** `npx tsc --noEmit` passed; backend `AbuseReportTest` 4/4. Browser check not run.

**Next task:** 2.3f — owner viewing propose/complete/no-show (5.11).

## 2.3f — owner viewing propose / complete / no-show (5.11) (2026-12-07)

- Frontend (under `jebril frontend/makanza/src/`):
  - `lib/api/bookings.ts`: `proposeLandlordAppointment` (`POST /landlord/appointments`: `listing_id`, `booking_id` or `tenant_id`, `starts_at`, `ends_at`, optional `note`), `completeLandlordAppointment`, `noShowLandlordAppointment`.
  - `lib/owner/sync.ts`: viewing requests now carry `startsAt`, `endsAt`, `listingApiId`, `bookingApiId`, `tenantApiId`.
  - `components/owner/ops/overlays.tsx`: `RequestDrawer` shows "Viewing done" / "Student didn't come" (with confirm) for a confirmed viewing whose start has passed, a notice before that, and "Suggest another time" for a viewing the student proposed. New `ProposeViewingModal` (overlay `{k:'propose'}`): date + from/to + note; checkbox (default on) "Also decline the time the student asked for" calls the existing cancel endpoint after the new proposal succeeds. The backend does not auto-cancel the original.
- Backend: test only. New test in `tests/Feature/Phase5AppointmentAdminTest.php` (owner counter-proposal, student confirm, complete/no-show only after start, `invalid_transition`). Pint also removed unused imports and reordered imports in that file.

**Verification:** `npx tsc --noEmit` passed; `Phase5AppointmentAdminTest` 10/10; full backend suite 222/222. Browser check not run.

**Next task:** 2.3g — student refund requests (5.26).

## 2.3g — student refund requests (5.26) (2026-12-07)

- Frontend (under `jebril frontend/makanza/src/`):
  - New `lib/api/refunds.ts`: `tenantRefunds()` (`GET /tenant/refunds`), `requestRefund(paymentId, {amount, reason})` (`POST /tenant/rent-payments/{id}/refunds`).
  - `lib/portal/labels.ts`: `REFUND_STATUS` (requested, approved, rejected, processed = "Refunded").
  - `lib/student/types.ts` / `sync.ts`: `Payment.collectedViaPlatform`.
  - New `components/student/PaymentRefunds.tsx`, mounted in `PaymentDetail` (`components/student/Payments.tsx`): lists this payment's refunds (filtered client-side by `rent_payment_id`, since the index has no payment filter); the request form appears only for `paid` + `collected_via_platform`, capped at the amount minus non-rejected refunds; other paid payments show a "talk to your landlord" hint. Load errors have a retry; 422 errors are shown.
- Backend: test only. `tests/Feature/Phase5BookingFlowTest.php` refund test now asserts `GET /tenant/refunds` returns only the caller's refunds.

**Verification:** `npx tsc --noEmit` passed; `Phase5BookingFlowTest` 17/17. Browser check not run.

**Next task:** 2.3h — owner payment schedule edit (5.22).

## 2.3h — owner payment schedule edit (5.22) (2026-12-07)

- Backend contract (unchanged): `PUT|PATCH /api/v1/landlord/rent-payments/{id}` → `RentPaymentController@update` → `RentPaymentService::updateSchedule`. Fields (all `sometimes`): `due_date` (Y-m-d), `amount` (decimal string, ≤3 dp), `note` (nullable, ≤500). Only `due` payments: otherwise 422 `invalid_transition` (so `pending_confirmation`, `paid`, `overdue`, `cancelled` are not editable); amount ≤0 → 422 `invalid_amount`; another owner's payment → 404. Audited as `rent_payment.adjusted`.
- Frontend (under `jebril frontend/makanza/src/`):
  - `lib/api/portal.ts`: `updatePaymentSchedule(id, {due_date, amount, note})`.
  - `components/owner/ops/overlays.tsx`: new overlay `{ k: 'editPayment', id }` → `EditPaymentModal` (due date, amount, note; `Overlay` + `Field`); client checks mirror the API; 422 field errors under the fields, otherwise `message (code)`; calls `actions.remote(...)`.
  - `components/owner/Payments.tsx`: "Edit" button only when `apiStatus === 'due'`.
  - No `sync.ts` / `types.ts` change: `dueDate`, `amountDue` and `notes` (= API `note` for `due` rows) were already mapped.
- Backend: test only. `tests/Feature/Phase5BookingFlowTest.php` new test covers a successful edit, 422 validation, `invalid_amount`, other-owner 404 and `invalid_transition` after the student reports payment.

**Verification:** `npx tsc --noEmit` passed; `vendor/bin/pint` passed; `Phase5BookingFlowTest` 18/18. `npm run build` and browser check not run.

**Next task:** 3.1 — admin API layer and approved admin screens (needs decision D-A).

## D-A decided — admin scope for Stage A (2026-12-07)

- Owner decision **D71** (`DECISIONS_AND_OPEN_QUESTIONS.md`; matrix §8 D-A marked DECIDED):
  - **In Stage A:** admin review moderation (6.11, `admin/ops/Reviews.tsx`), admin maintenance (6.16, `admin/ops/Maintenance.tsx`), admin support cases (6.18, `admin/ops/Complaints.tsx`; BE-1/BE-2 already fixed), abuse-report queue (6.06; new screen approved, in the existing admin Ops design). Add a minimal admin API layer for these only; map the mock models to backend enums (no pending/reported reviews, no maintenance priority/escalated, support has `closed` and `type`).
  - **Deferred to Stage D (7.3/7.7):** 3.14–3.21, 5.07, 5.15, 5.17, 5.23, 5.25, 5.27, 5.29. These screens stay visible with their existing "mock/demo" labels; do not hide them.
- Context: the current `lib/admin/api.ts` is a local mock service layer (no HTTP); backend admin routes are in `routes/api/v1.php` from line 191.
- Docs only; no code changed.

**Next task:** 3.1 — admin API layer and approved admin screens per D71.

## 3.1 — admin API layer and Phase 6 admin screens (D71) (2026-12-07)

- Scope (D71): only 6.11 reviews, 6.16 maintenance, 6.18 support cases, 6.06 abuse reports. All other admin screens stay mock with their labels (Stage D, 7.3/7.7).
- Frontend (under `jebril frontend/makanza/src/`):
  - New `lib/api/admin.ts`: typed wrappers for `/admin/reviews`, `/admin/reports`, `/admin/maintenance-requests`, `/admin/support-cases` (lists via `apiAll`, actions return the updated resource).
  - New `components/admin/ops/live.tsx`: `useLive` (load/retry/replace), `LiveState` (reuses `LoadState`; 403 shows "No access"), `useStaff` (`/me` permissions + `apiId`; only hides buttons, Laravel decides), `TextPrompt` (required reason/note modal), `apiErrText`.
  - Rewritten on the API, same design (PageHead, StatCard, DataTable, drawer): `ops/Reviews.tsx`, `ops/Maintenance.tsx`, `ops/Complaints.tsx`. `MockTag` removed from these three.
  - New `ops/Reports.tsx` + `app/[lang]/admin/reports/page.tsx` + `AdminReports` in `screens/Ops.tsx`; sidebar item "Abuse Reports" (Operations); `AdminSection` gets `reports`; mock role-preview perms give it to the review role.
  - `lib/admin/labels.ts`: `REV_API_ST`, `SUP_ST`, `SUP_TYPE`, `ABUSE_ST`, `ABUSE_TARGET`, `ABUSE_REASON` (backend enum keys).
  - `lib/admin/api.ts`: removed the mock sidebar counts for complaints/reviews/maintenance. `AdminPortal.tsx`: quick action now opens unresolved support cases (no "escalated" status).
- Contract notes: resources carry ids, not names, for properties/review targets (shown as "#id"). There is no Phase 1–6 endpoint to list staff, so maintenance/support "assign" is "Assign to me" only. Maintenance comments are visible to student and owner (tenant/landlord controllers load them).
- Backend: no change.

**Verification:**
- `npx tsc --noEmit` passed.
- `php artisan test --filter='ReviewTest|AbuseReport|Maintenance|SupportCaseTest'`: 20 passed.
- Real API (local `artisan serve`, SPA cookie login): as `admin@makanza.local`, GET reviews / reviews?filter[reported]=1 / reports / maintenance-requests / support-cases = 200; hide without reason = 422 `validation_failed`; hide → restore round-trip OK (review #2 back to published); second restore = 422 `invalid_transition`; maintenance resolve without note = 422. As `support@makanza.local` (support_agent): reviews and reports = 403, maintenance and support = 200.
- Browser (dev server): `/en/admin/reviews` (list + drawer), `/en/admin/maintenance` (list + drawer with comments and actions), `/ar/admin/reports` (RTL, empty), `/en/admin/complaints` (empty) render with live data; no console errors after sign-in.
- Not run: `npm run build`; browser write actions (only API-level); report and support drawers (no rows in the dev DB).

**Next task:** 4 — Stage B closure report (every Phase 1–6 row with a documented status, open decisions D-H, D-L, D-N, missing screens, remaining manual checks), then owner acceptance. Optional before it: seed one abuse report and one support case to click through the 6.06/6.18 drawers.

## 4 — Stage B closure report (2026-12-08)

- New `docs/PHASE1-6_STAGE_B_CLOSURE_REPORT.md`: current status count (60 partially integrated, 2 ready, 12 mock, 9 screen missing, 7 waiting, 1 blocked; 0 verified), a closure disposition for all 91 rows, known gaps G1–G13, recorded checks, owner decisions. Matrix §1 marked stale with a pointer; decision rows D-F, D-L, D-N updated.
- Owner decisions: D72 (closure pass before acceptance), D73 (D-N: manual checklist per module), D74 (D-L: admin sets `maintenance.categories` to the frontend list; priority hidden), D75 (3.04, 3.05, 4.01 and G12 sub-features deferred). D-H still open (docs only).
- Verification: `php artisan test` 223 passed (1780 assertions); `npx tsc --noEmit` exit 0; `npm run build` exit 0 (first recorded production build). No code changed in this task.

**Next task:** 4a — closure fixes G1 (`lib/owner/create.ts:15,17` silent type/location fallback), G2 (`AppProvider.tsx` `/me` catch), G4 (optimistic rental in `NewRentalModal`), G5 (`student/sync.ts:26`), G7 (public and owner review lists: errors + 10 cap), plus D74 (hide priority; categories setting). Then 4b: recorded browser pass per module (D73), then owner acceptance of Stage B.

## 4a — Stage B closure fixes (2026-12-09)

Frontend only (no backend code). Details and file list: `PHASE1-6_STAGE_B_CLOSURE_REPORT.md` §4 "4a closure fixes".
- G1: wizard area select = `/locations` (id stored in `WzData.area`, required); `create.ts` throws `type_unmatched` / `location_unmatched` instead of falling back.
- G2: `AppProvider` adds `sessionError` + `retrySession`; RoleGate shows a retry card; `refreshUser` rethrows non-401.
- G4: `NewRentalModal` awaits `completeBooking`, no `actions.mutate`; rent/deposit read-only.
- G5: "Agreement signed" rows removed (student + owner); `RENTAL_STATUS.completed` label "Ended".
- G7: `fetchListingReviews(slug, all)`; public "Show all" button; owner sync reads every published listing.
- D74: priority hidden (student + owner maintenance). Dev DB `maintenance.categories` set via `PUT /api/v1/admin/settings` (admin); unknown category → 422. Production still needs the same setting.
- Verification: `tsc` 0, `npm run build` 0; browser: wizard area list + validation, owner maintenance without priority. Not run: G2, G4, G7 "Show all" (no suitable dev data).
- New G14: owner portal reviews use the public endpoint, which 404s for a published listing that is not public (rented) → "Some data could not be loaded: reviews". Pre-existing; needs an owner decision.

**Next task:** 4b — recorded browser pass per module (D73) with the seeded accounts; decide G14 (accept as a known limit, or show the 404 listing as "reviews not public" without the failure banner). Then owner acceptance of Stage B.

## 4b — Stage B recorded browser pass (2026-12-09)

Pass recorded in `PHASE1-6_STAGE_B_CLOSURE_REPORT.md` §5b (77 page loads across guest, tenant, landlord, admin, support agent; Arabic RTL spot check).
- G15 fixed (backend): `LoginController::logout` called `delete()` on Sanctum's `TransientToken` → 500 for every cookie session; now deletes only a `PersonalAccessToken`. Test: `AuthTest` "logout of a cookie (SPA) session ends the session without a token". Full suite 224/224; pint clean.
- G16 fixed (frontend): `MockTag` on admin `system/Admins.tsx`, `system/Settings.tsx`, `screens/Money.tsx` (Revenue).
- G14 confirmed on all 16 owner pages ("Some data could not be loaded: reviews").
- Not covered: write flows per row, G2 failure path, G7 "Show all", email links (see §5b list).
- `tsc` 0, `npm run build` 0.

**Next task:** owner decision on G14 (accept as a known limit / treat a 404 for a non-public listing as "no public reviews"), then owner acceptance of Stage B (closure report §7). Phase 7 stays on hold until accepted.

## G14 decision — owner reviews 404 (2026-12-09)
- Owner decision: a 404 from the public `GET /listings/{slug}/reviews` for a published but non-public listing means "no public reviews", not a load failure.
- Changed: `jebril frontend/makanza/src/lib/owner/sync.ts` (only `ApiError` status 404 → empty list; other errors still go to `failures` and the LoadState banner).
- Verified: `npx tsc --noEmit` passes; browser as the seeded landlord: the endpoint still returns 404 for the Maadi listing, `/en/owner` and `/en/owner/reviews` load with no banner ("No reviews yet"). The production build was not rerun for this one-file change.
- Closure report §4 (G14), §5b and §7 updated.

**Next task:** owner acceptance of Stage B (closure report §7). Phase 7 stays on hold until then.

## Stage B accepted (2026-12-09, D76)
- Owner accepted `PHASE1-6_STAGE_B_CLOSURE_REPORT.md`. Recorded in `DECISIONS_AND_OPEN_QUESTIONS.md` (D76), the report header and §7, `AI_PROGRESS.md` and the `IMPLEMENTATION_PLAN.md` status line.
- Carried forward (not blockers): write flows not browser-checked, deferred screens (D75), D-H open, `maintenance.categories` to set in production.

**Next task:** Stage C — Phase 7 backend, starting with 7.1 (admin dashboard and growth analytics) per `IMPLEMENTATION_PLAN.md`. Ask the owner for PD1 (XLSX) and PD2 (PDF) library approval before 7.4 exports or any dependency install.

## 7.1 backend — admin dashboard and growth (2026-12-09)
- Git: Stage A/B work committed before 7.1 — frontend repo branch `mohamed-gamal` (pushed), backend/docs repo `main` commit `c2c1b82` (pushed). 7.1 changes below are not committed yet.
- Changed: `backend/app/Http/Controllers/Api/V1/Admin/DashboardController.php` (adds `properties.by_display_status`, `recent_activity` only with `audit_logs.view` per D77, 60 s cache per D53; revenue block unchanged in shape), new `Admin/DashboardGrowthController.php`, `routes/api/v1.php` (`GET admin/dashboard/growth`, `dashboard.view`), new `tests/Feature/Api/V1/AdminDashboardTest.php`.
- Contract: `docs/API_SPECIFICATION.md` §6.1 rows updated (defaults 30 days / `day`; max 366 days for `day`, 1096 for `week`/`month`; series zero-filled, UTC).
- Verified: `vendor/bin/pint --dirty`; `php artisan test --compact` 229 passed / 1835 assertions. Not checked against the live dev API in a browser.
- Note: the cache means dashboard counts can lag up to 60 s after a change.

**Next task:** 7.1 Stage D — connect the admin Overview screen in `jebril frontend/makanza` (currently mock, D71) to `GET /admin/dashboard` and `/admin/dashboard/growth`; keep the mock label on anything the API does not cover. Then 7.2.

## 7.1 Stage D — admin Overview connected (2026-12-09)
- Frontend (`jebril frontend/makanza`, branch `mohamed-gamal`, not committed yet): `src/lib/api/admin.ts` (types + `adminDashboard`, `adminGrowth`), new `src/components/admin/overview/live.tsx` (`LiveOverview`: people, supply, bookings, collected commissions per currency, growth chart with day/week/month, recent activity), `src/components/admin/screens/Overview.tsx` (mounts it; the design cards below are now labelled "Everything below: mock data").
- Shows only what the API returns: revenue appears only with `dashboard.financial`, activity only with `audit_logs.view` (D77); a 403 on `/admin/dashboard` hides the live block; other errors show the standard LoadState retry.
- Verified: `npx tsc --noEmit` 0; `npm run build` 0 (143 pages); browser on the dev API as admin (EN) and support agent (AR, RTL). Not covered: the dashboard 60 s cache lag, a staff role with no `dashboard.view`.
- Remaining mock on the Overview: period comparisons, rent recorded, listings health, rental activity, geo, flags — they need later endpoints (7.3/7.4).

**Next task:** 7.2 — user management (backend first), per `IMPLEMENTATION_PLAN.md`.

## 7.2-A backend — admin users list/detail and status actions (2026-12-09)
- 7.2 split into A–E (see `IMPLEMENTATION_PLAN.md` 7.2). A is done in the backend; not committed yet.
- Changed: new `app/Http/Controllers/Api/V1/Admin/UserController.php`, `app/Services/UserStatusService.php`, `app/Http/Resources/Admin/UserResource.php`; `app/Models/User.php` (`statusHistories()` relation); `routes/api/v1.php` (6 routes, `users.view`/`users.manage`/`users.block`); `app/Http/Middleware/EnsureUserIsActive.php` (only delete a `PersonalAccessToken`; a suspended cookie-session user used to get 500); new `tests/Feature/Api/V1/AdminUserTest.php` (6 tests).
- Rules used (D36): suspend from active/pending; activate from suspended/deactivated/pending; block from any non-blocked; unblock → suspended. Suspend/block revoke all API tokens; cookie sessions end on the next request via the `active` middleware. Staff accounts answer 404 here (they belong to `/admin/staff`, 7.5).
- Verified: pint; `php artisan test --compact` 235 passed / 1886 assertions. Not checked in a browser (no frontend yet).
- Open for later sub-tasks: 7.2-C needs the anonymization retention period (Q26, undecided).

**Next task:** 7.2-A Stage D — connect the admin Students/Owners screens (`components/admin/screens/People.tsx`, mock) to the list/detail/status endpoints; or continue 7.2-B in the backend first (owner's choice).

## 7.2-A Stage D — admin People screens live (2026-12-09)
- Frontend (branch `mohamed-gamal`, not committed yet): `src/lib/api/admin.ts` (user client), `src/lib/admin/labels.ts` (`USER_API_ST`, `VERIFY_API_ST`), new `src/components/admin/people/LivePeople.tsx` (`LiveUsers`/`LiveOwners`/`LiveStudents`: stats, DataTable with status/verification tabs and filters, detail drawer with account history, actions shown only for `users.manage`/`users.block`; hidden sensitive fields say "Hidden for your role"), `src/app/[lang]/admin/{users,owners,students}/page.tsx` (use the live screens).
- The design's mock detail pages (`/admin/owners/{id}`, `/admin/students/{id}` with listings, rentals, ratings, commissions) are no longer linked from these lists; they stay in the code for 7.3 (no per-person aggregates in the API yet). The sidebar badge counts and global search still read the mock store (pre-existing).
- Lists load up to 500 users (`apiAll`, 10 pages × 50) and filter in the browser; switch to server paging if the user count grows.
- Verified: `tsc` 0, `npm run build` 0; browser as admin: Users list, drawer, suspend with reason → history entry → activate (test account restored to active), Owners (AR, RTL), Students; no console errors. Not checked in the browser: support agent (view-only) and block/unblock (covered by backend tests).

**Next task:** 7.2-B backend — `POST /admin/users` (invite, `pending`, set-password email) and `PATCH /admin/users/{id}` (role change rules).

## 7.2-B backend — invite and edit students/owners (2026-12-09)
- Not committed yet. Changed: `app/Http/Controllers/Api/V1/Admin/UserController.php` (`store`, `update`), new `app/Services/UserAccountService.php` (invite, acceptInvitation, update, `activeObligations()` — reusable for 7.2-C delete), new `app/Notifications/UserInvitedNotification.php`, `app/Http/Controllers/Api/V1/Auth/PasswordResetController.php` (calls `acceptInvitation` after a successful reset), `routes/api/v1.php` (`POST admin/users` `users.create`; `PATCH admin/users/{id}` `users.update`), `tests/Feature/Api/V1/AdminUserTest.php` (+4 tests).
- Design choices (no schema change): an account counts as invited when it has a `user.invited` audit entry; only those leave `pending` on password reset (DATABASE §4.8), so a registration awaiting approval stays pending. The invite email reuses the reset-password page and token (60 min expiry); expired → "Forgot password?". Email is not editable through PATCH (not in the spec's field list).
- Verified: pint; `php artisan test --compact` 239 passed / 1918 assertions. Invite email not checked in a real mailbox.

**Next task:** 7.2-B Stage D — "Add user" and "Edit" in the live People screens (`components/admin/people/LivePeople.tsx`), shown only for `users.create` / `users.update`; then 7.2-C (needs Q26 retention decision) or 7.2-D.

## 7.2-B Stage D — invite and edit forms (2026-12-09)
- Frontend (branch `mohamed-gamal`, not committed yet): `src/lib/api/admin.ts` (`inviteUser`, `updateUser`), new `src/components/admin/people/UserForm.tsx` (one modal for invite and edit: name, email on invite only, phone unless hidden for the role, email language, account type; 422 errors per field; 409 obligations listed in words), `src/components/admin/people/LivePeople.tsx` ("Add student/owner/user" in the page head with `users.create`; "Edit" in the drawer with `users.update`).
- Verified: `tsc` 0, `npm run build` 0; browser as admin on the dev API (log mailer): duplicate email shows "The email has already been taken."; invite creates a Pending row and a toast; role change on Demo Tenant shows "…upcoming or active rentals, commissions due." with no change; editing the invited test account's name saves.
- Dev DB now has a test account `invite.check@example.test` ("Invite Check Edited", pending). Delete it later if not wanted (7.2-C will add delete).
- Note: the history note for an invite is the backend text "invited" (not translated).

**Next task:** 7.2-D backend — `login_history` + `user_activities` (D39), `GET /admin/users/{id}/activity`, `GET /admin/login-history`. 7.2-C waits for the Q26 retention decision.

## 7.2-D backend — login history and user activity (2026-12-09)
- Not committed yet. New: migrations `2026_12_09_192817_create_login_history_table.php`, `2026_12_09_192818_create_user_activities_table.php` (DATABASE.md #37 columns/indexes); models `LoginHistory`, `UserActivity` (append-only); services `LoginHistoryRecorder`, `UserActivityRecorder` (hooks `created` of Booking, Review, MaintenanceRequest, SupportCase from `AppServiceProvider`); controller `Admin/UserActivityController`; tests `tests/Feature/Api/V1/AdminUserActivityTest.php` (7).
- Changed: `Auth/LoginController` (login, failed, logout), `Auth/TokenController` (token_issued, failed), `Auth/PasswordResetController` (password_reset), `UserStatusService` (token_revoked when suspend/block deleted tokens), `AppServiceProvider` (auth limiter records `locked_out`, then throws the same 429), `RoleAndPermissionSeeder` (+`login_history.view`), `routes/api/v1.php` (2 routes), `routes/console.php` (`activity:prune`, daily 02:30).
- Choices to confirm later: the first activity set is the four "created by the user" events above; failed sign-ins of suspended/blocked accounts are logged as `failed`; unknown emails are stored only as a SHA-256 hash.
- Dev DB: migrated (rollback + re-migrate checked on SQLite dev), `RoleAndPermissionSeeder` re-run. MySQL 8 migration not checked.
- Finding for 7.2-C: `retention.user_anonymize_after_days` already exists as a setting (unset = job does nothing), so delete + anonymization can be built now and stays inert until the owner sets the period (Q26).
- Verified: pint; `php artisan test --compact` 246 passed / 1973 assertions.

**Next task:** 7.2-D Stage D — activity tab in the user drawer and a login-history view (check which existing admin screen fits: Activity Logs); or 7.2-C backend (delete + anonymization job, inert until Q26).

## 7.2-D Stage D — activity and sign-ins on screen (2026-12-09)
- Frontend (branch `mohamed-gamal`, not committed yet): `src/lib/api/admin.ts` (`userActivity`, `loginHistory`), `src/lib/admin/labels.ts` (`LOGIN_EVENT`, `ACTIVITY_ACTION`), `src/components/admin/people/LivePeople.tsx` (`ActivityFeed` in the drawer), `src/components/admin/system/Logs.tsx` (Seg "Sign-ins" live / "Admin actions" mock).
- Sign-ins load the latest 200 rows (4 pages × 50) and filter in the browser; a 403 shows "No access".
- Open follow-up: connect "Admin actions" to the existing `GET /admin/audit-logs` (`audit_logs.view`); its resource returns `actor_id` only, so actor names need a small backend addition first. **Done 2026-12-31 (launch preparation):** connected on the website; names come from `/admin/staff` when the viewer has `staff.manage`, no backend change.
- Verified: `tsc` 0, `npm run build` 0; browser as admin: Sign-ins shows the admin's own sign-in; the drawer activity for tenant4 lists its two status changes with the reason. Not checked: a staff role without `users.view_activity`/`login_history.view` in the browser.

**Next task:** 7.2-C backend — `DELETE /admin/users/{id}` (soft delete, 409 with obligations via `UserAccountService::activeObligations`) + anonymization job (inert until `retention.user_anonymize_after_days` is set, Q26).

## 7.2-C backend — delete and anonymization (2026-12-09)
- Not committed yet. Owner answered Q26 → **D78**: `SettingsRegistry` defaults `retention.user_anonymize_after_days` 365, `login_history_days` 180, `activity_days` 365, `export_days` 7 (a stored null still turns a job off). Verification documents: kept while the account exists, removed at anonymization (for 7.2-E). `files.exports_retention_days` is a separate older key, still null — reconcile in 7.4.
- New: migration `2026_12_09_194128_add_anonymized_at_to_users_table.php` (#45); `tests/Feature/Api/V1/AdminUserDeleteTest.php` (4).
- Changed: `UserAccountService` (`delete()`, `anonymize()`), `Admin/UserController::destroy`, `routes/api/v1.php` (`DELETE admin/users/{user}`, `users.delete`, `throttle:writes`), `routes/console.php` (`users:anonymize` daily 02:45), `User` cast `anonymized_at`, `SettingsRegistry` defaults, `AdminUserActivityTest` (test renamed only).
- Choices to confirm later: owners cannot be deleted while any property is not archived; `reason` is optional; status is not changed on delete (soft delete alone blocks sign-in); avatar file not deleted (no avatar upload exists yet, path is cleared).
- Verified: pint; `php artisan test --compact` 250 passed / 1998 assertions; dev DB migrated.

**Next task:** 7.2-C Stage D — "Delete" button in the user drawer (`users.delete`, confirm with optional reason, show 409 obligations); then 7.2-E verification requests.

## 7.2-C Stage D — delete button (2026-12-09)
- Frontend (branch `mohamed-gamal`, not committed yet): `src/lib/api/admin.ts` (`deleteUser`), `src/components/admin/people/LivePeople.tsx` (Delete in the drawer foot, `TextPrompt` with optional reason, list reloads after delete), `src/components/admin/people/UserForm.tsx` (obligation labels moved to exported `obligationText`, shared by edit and delete).
- Dev DB: test account id 12 (`invite.check@example.test`) is now soft-deleted (anonymized after 365 days).
- Verified: `tsc` 0, `npm run build` 0, browser as admin (refusal and success). Not checked: Arabic text in the browser; a staff role without `users.delete`.

**Next task:** 7.2-E backend — verification requests + documents (`verification_requests`, private disk, approve/reject with `users.verify`/`properties.verify`; documents kept while the account exists, removed at anonymization per D78).

## 7.2-E backend — verification requests (2026-12-09)
- Not committed yet. Owner decisions recorded as **D79**.
- New: migration `*_create_verification_requests_table.php` (both tables, #38); models `VerificationRequest`, `VerificationDocument` (morph alias `verification_request`); `VerificationService` (submit, decide, purgeDocumentsOf); `StoreVerificationRequest`; `VerificationRequestResource`; controllers `Api/V1/VerificationRequestController` (student + owner) and `Admin/VerificationRequestController`; `PrivateFile::verification`; tests `tests/Feature/Api/V1/VerificationRequestTest.php` (6).
- Changed: `routes/api/v1.php` (2 tenant, 2 landlord, 6 admin routes), `EnsureUserIsActive` (pending may reach both verification endpoints), `AppServiceProvider` (morph alias), `UserAccountService::anonymize` (purges documents).
- Not done / follow-ups: no notification to the user after a decision (no template yet); property "verified" is not yet exposed on property/listing resources; MySQL 8 migration not checked.
- Verified: pint; `php artisan test --compact` 256 passed / 2058 assertions.

**Next task:** 7.2-E Stage D — check which target screens exist (admin verification queue, student/owner verification upload) and connect them; then 7.3.

## 7.2-E Stage D (partial) — admin verification review (2026-12-09)
- Not committed yet. Backend: `Admin/VerificationRequestController` (`filter[subject_type]`, `filter[subject_id]`, documents eager-loaded in list), test extended. Frontend (`mohamed-gamal`): `src/lib/api/admin.ts` (`verificationsOf`, `decideVerification`, `verificationDocumentPath`), `src/lib/admin/labels.ts` (`VREQ_ST`, `VREQ_TYPE`), `src/components/admin/people/LivePeople.tsx` (`VerificationPanel` + reject/ask prompts).
- Dev DB: verification request 1 (tenant4, `needs_info`, note "Browser check 7.2-E: back side missing"); tenant4 profile verification is now `pending`.
- Gaps: no screen for students/owners to upload documents (BACKEND READY / FRONTEND SCREEN MISSING); property ownership requests have no admin surface yet (properties drawer); no separate queue page (the Owners/Students "Awaiting verification" tab lists accounts by profile status).

**Next task:** owner decision on the missing upload screens (student profile / owner profile section); then 7.3.

## 7.2-E Stage D — student/owner upload (2026-12-09, D80)
- Not committed yet (frontend `mohamed-gamal`): new `src/lib/api/verification.ts`, `src/components/portal/VerificationCard.tsx`; mounted in `src/components/student/Profile.tsx` and `src/components/owner/Profile.tsx`.
- Dev DB: tenant4 now has request 2 (`pending`) besides request 1 (`needs_info`).
- Not checked in the browser: an owner submission end to end (UI options only); approve/reject buttons in the admin drawer. Property ownership requests still have no admin surface (properties drawer) — next small task.

**Next task:** admin review of property ownership requests in the admin property drawer (`properties.verify`); then 7.3.

## 7.2-E — property ownership queue (2026-12-09)
- Not committed yet (frontend `mohamed-gamal`): new `src/components/admin/verify/VerificationList.tsx` (shared list + `saveDecision`), new `src/components/admin/props/LiveOwnership.tsx` (`LiveOwnershipQueue`), `src/components/admin/screens/Properties.tsx` (mounts the queue under the page head), `src/components/admin/people/LivePeople.tsx` (uses the shared list), `src/lib/api/admin.ts` (`verificationQueue`).
- The rest of the admin Properties screen is still mock (matrix 3.14–3.16); in 7.3 the queue can move into the live property drawer.
- Dev DB: ownership request for Nasr City Studios (landlord@) is `approved`.
- 7.2 is complete (A–E); browser checks recorded above.

**Next task:** 7.3 — admin screens on live data (start with properties: list/detail/approve/reject/revoke, matrix 3.14).

## 7.3-A — admin properties live (2026-12-09)
- Not committed yet (frontend `mohamed-gamal`): new `src/components/admin/props/LiveProperties.tsx`; `src/lib/api/admin.ts` (`adminProperties`, `adminProperty`, `propertyApproval`, `propertyFeature`); `src/lib/admin/labels.ts` (`PROP_API_ST`); routes `app/[lang]/admin/properties/page.tsx` and `[id]/page.tsx` now use the live screen (old mock ids just show the list); the ownership queue moved from the mock `screens/Properties.tsx` into the live screen. No backend change.
- The mock `AdminProperties`/`AdminPropertyDetail` components stay in `screens/Properties.tsx` but are no longer routed.
- Not checked in the browser: approve / reject / revoke saving (only the reason check); a staff role without `properties.approve`.

**Next task:** 7.3-B — next admin screen on live data (bookings/requests, matrix rows for admin requests & rentals), or property create/edit/archive (3.15) if the owner prefers.

## 7.3-B — admin requests & rentals live (2026-12-09)
- Not committed yet (frontend `mohamed-gamal`): new `src/components/admin/props/LiveBookings.tsx`; `src/lib/api/admin.ts` (bookings, rentals, contracts calls); `src/lib/admin/labels.ts` (`BOOKING_API_ST`, `RENTAL_API_ST`, `CONTRACT_API_ST`); routes `app/[lang]/admin/requests/page.tsx` and `rentals/page.tsx`. No backend change.
- The mock `AdminRequests` / `AdminRentals` stay in `screens/Properties.tsx` but are no longer routed.
- Gaps: no admin appointments (viewing) API; admin rental cancel reuses the D63 reason codes.

**Next task:** 7.3-C — admin money screens on live data (rent payments 5.23, commissions 5.25, refunds 5.27).


## Phase 7 handoff — 7.3 to 7.7 complete (2026-12-10)
Done: 7.3 admin operations screens (properties review, requests/rentals, payments/revenue, viewings, notifications), 7.4 analytics + exports (D81/D82), 7.5 staff & roles (scenario 23), 7.6 file catalog + `/admin/files` page, 7.7 live settings. Verification: full backend suite 279/279 pass; frontend `tsc` 0 and `npm run build` OK; each part checked in the browser as the seeded admin.
Deploy notes: run `composer install` (new: `shuchkin/simplexlsxgen` MIT, `mpdf/mpdf` GPL-2.0-only) and `php artisan migrate` (`report_exports`) and `php artisan db:seed --class=RoleAndPermissionSeeder` (new `analytics.*`, `exports.*`, `staff.manage`, `files.*`); `storage/app/mpdf` writable; scheduler runs `exports:expire` (daily 03:00) and `files:cleanup-orphans` (weekly Sun 04:00); queue worker `--timeout=600`.
Open items for the owner: notification templates screen approved and built (D83, Templates view in Notifications); Phase 8 screens (content, marketing) stay mock; `composer audit` lists advisories in laravel/framework and symfony packages that predate Phase 7 (update separately); mPDF licence is GPL-2.0-only (fine for a server-side app that is not distributed).
Phase 7 accepted by the owner (2026-12-10). Next: Phase 8 (CMS and marketing) after the PD3 and Phase 8 scope decisions.
Phase 8 accepted by the owner (2026-12-10, D86), including the D85 choices. Next: Phase 9 (hardening and launch); answer or accept defaults for Q18/Q19/Q26 first.
Phase 9 DoD questions closed (D87): Q18 default accepted (launch checklist: set `commission.*`), Q19 no gateway at launch, Q26 D78 values confirmed (enable retention jobs). Next: Phase 9.

## Phase 9 — hardening (2026-12-10)
- Backend: `composer.lock` (laravel/framework 13.46, symfony 7.4.24+, carbon 3.15.2; no new packages), `config/filesystems.php` (`local.serve=false`), `Review::publishedSummaryForProperty` used by `PublicRentalListingResource` and `Catalog/ListingController@reviews`, `RentableAvailability` without `Schema::hasTable`, migration `add_phase9_performance_indexes` (properties.status; rentals start_date,id; rent_payments due_date,id; bookings created_at,id; commissions created_at,id), tests `Phase9NegativeScenariosTest.php` (43) + review-summary test.
- Frontend: `next.config.ts` security headers, `poweredByHeader: false`. Note `X-Frame-Options: DENY` blocks framing the site, even same-origin.
- Docs: `RUNBOOK.md` (new), `audit/PHASE9_NEGATIVE_SCENARIOS.md` (new), scenario 23 verb fixed to `PUT`.
- Deploy: run `php artisan migrate` (indexes).
**Next:** owner runs the launch checklist (`RUNBOOK.md` §1) incl. restore drill and production deploy; optional: CSP, export load test on production-sized data, manual screen-reader pass.
Phase 9 code work accepted by the owner (2026-12-10, D88). Next: owner launch checklist (`RUNBOOK.md` §1). Optional follow-ups: CSP, export load test, manual screen-reader pass; later phases per `IMPLEMENTATION_PLAN.md` need a design update and decision first.

## Stage A fix — 3.17 admin listing moderation (2026-12-22)
- Cause of "ads not published after approval": property approval and listing approval are separate API steps; the frontend only had property approval, so listings stayed `pending_review`.
- Frontend (not committed): `src/components/admin/props/LiveProperties.tsx` (Listings section in the property drawer, approve/reject), `src/lib/api/admin.ts`, `src/lib/admin/labels.ts`. No backend change.
- Verified: `tsc` 0; `ListingWorkflowTest` 11/11. Not run: browser check as admin.
**Next task:** browser check as admin on `/admin/properties` → open a property with a `pending_review` listing → Approve & publish → it appears on `GET /listings`. Optional: list-level "listings awaiting review" indicator; suspend/restore buttons.

## Listing submit with pending property (2026-12-22)
- Owner decision: listings go to review with their pending property (one owner submit). Admin approves the property, then the listing (drawer). Backend: `app/Services/ListingWorkflowService.php`, `tests/Feature/ListingWorkflowTest.php`. Frontend: `src/lib/owner/create.ts`, `src/lib/owner/sync.ts`, `src/components/owner/props/usePropActions.tsx`. Not committed.
**Next task:** browser check — owner creates and submits a property → admin approves property and listing → listing on the home page. Existing draft listings (#9, #10) are submitted with the property page's Submit button.

## Owner listing review UX (2026-12-22)
- Backend (not committed): `app/Services/ListingWorkflowService.php`, `app/Services/PropertyApprovalService.php`, `app/Models/Property.php`, `app/Http/Controllers/Api/V1/Admin/PropertyController.php`, `app/Http/Resources/PropertyResource.php`, `tests/Feature/ListingWorkflowTest.php`.
- Frontend (not committed): `src/components/owner/PropertyDetail.tsx`, `src/components/owner/NewProperty.tsx`, `src/lib/owner/sync.ts`, `src/lib/owner/types.ts`, `src/components/admin/props/LiveProperties.tsx`, `src/lib/api/admin.ts`.
- Notification texts are English (as all backend notifications); the owner UI shows them as sent.
**Next task:** owner checks the full flow in the browser (new property → submit → admin approves property then listing → notification → listing on the home page), then commit both repos.
