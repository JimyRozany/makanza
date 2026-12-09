# Audit D — Phase 6 (conversations, devices, reports, reviews, maintenance, support, notification mgmt)

Read-only audit. BE = `/home/mohamed/Projects/Makanza/files/backend`, FE = `/home/mohamed/Projects/Makanza/jebril frontend/makanza/src`.
All routes are inside `Route::middleware(['auth:sanctum','active'])` (routes/api/v1.php:142) unless noted. Admin routes at v1.php:191 group have NO role middleware; gating is per-route `permission:` middleware.
No FE test runner exists, so nothing qualifies as INTEGRATED AND VERIFIED.
The admin console (`components/admin/**`, `lib/admin/**`) makes **zero** API calls. `lib/admin/store.ts:4-5` says it is a "generated mock AdminDB … persisted … in localStorage (demo only; becomes API calls later)". grep for `lib/api|apiAll|apiData|fetch(` in lib/admin and components/admin returned nothing.

---
## 1. Conversations (Phase 6.1)

| # | Endpoint | Route (v1.php) | Controller | Validation | Response | AuthZ | Tests |
|---|---|---|---|---|---|---|---|
| C1 | GET /conversations | :152 | ConversationController::index :24 | `per_page` (ApiResponse::perPage) | paginated ConversationResource: `id, listing{id,title,slug}, counterpart{id,name}, last_message(MessageResource), last_message_at, unread_count, created_at` (Resources/ConversationResource.php:24-32) | scoped to the caller's active participant rows (:28) | ConversationMessageTest:39, :63 |
| C2 | POST /conversations | :153 `role:tenant, throttle:writes` | ::store :39 | Tenant/StoreConversationRequest.php:17-18 `listing_id` required int; `body` required string max:2000 | 201 if created, 200 if reused (:47); ConversationResource | role:tenant → 403 for landlord (test :80-81). Listing must be Published, otherwise 404 `not_found` (ConversationService.php:26-31). Messaging yourself → 422 (:32-34). Reuse key is (rental_listing_id, tenant_id) (:38-50); the first body is always posted, including on reuse (:60) | :39 (reuse idempotent), :70 (validation/visibility/role), :84 (401), :159 (429) |
| C3 | GET /conversations/{id}/messages | :154 | ::messages :50 | `per_page` (default 30), `cursor` (Laravel cursorPaginate; test :126 uses `?cursor=`) | `{data: MessageResource[], meta:{per_page,next_cursor,prev_cursor}}` (:57-64). MessageResource: `id, conversation_id, sender_id, is_mine, body, created_at` (MessageResource.php:16-21). Newest first (:54) | `myConversation` binding: participants only, else 404 (AppServiceProvider.php:108-110). Policy `view` (Policies/ConversationPolicy.php:11) | :89, :105, :115 |
| C4 | POST /conversations/{id}/messages | :155 throttle:writes | ::send :67 | StoreMessageRequest.php:16 `body` required max:2000 | 201 MessageResource | binding + policy `send` (:16) | :130, :159 |
| C5 | POST /conversations/{id}/read | :156 | ::read :76 | inline :79 `message_id` sometimes/nullable int | `{data:{conversation_id,last_read_message_id}}` (:83-86) | policy `markRead` (:21). A foreign message_id → 422 (ConversationService.php:85) | :137 |

**Frontend**
- Wrappers: `lib/api/messaging.ts:11-16`.
- `startConversation` → `components/property/ContactOwnerModal.tsx:37`, opened from `PropertyView.tsx:57`. It sends `{listing_id, body}`, which matches the backend. FE-only rules: minimum 5 characters (`ContactOwnerModal.tsx:21`; backend has no minimum) and no 2000-character maximum on the client. Role gate is `user.role !== 'student'` (:35). Errors are surfaced through `ApiError.field()` (:39). The success toast is real. It does not use the response: there is no navigation to a thread, and no 200-vs-201 (reuse) messaging.
- `fetchConversations`, `fetchMessages`, `sendMessage`, `markConversationRead` are **UNUSED** (the only grep hits are their definitions).
- Small mismatch: `ApiConversation.last_message` is typed `{body,created_at}|string|null` (messaging.ts:6). The backend returns a full MessageResource or null.
- `fetchMessages` sends only `per_page`, has no `cursor` parameter, and types the response as `{data}` without `meta.next_cursor`.
- **No inbox/thread screen exists.** Nothing under `app/[lang]` matches messages, inbox, conversation or chat (find on app dirs).
- **Demo "send message" buttons (fake):**
  - `components/student/home/landlord.tsx:57`: "Message sent (demo)" via useFakeLoad. A student messaging their landlord should be possible through POST /conversations only if a listing_id is known.
  - `components/owner/ops/overlays.tsx:221` (ContactModal, owner → student): "Message sent through MAKANZA (demo)".
  - `components/owner/Maintenance.tsx:209` (owner → student contact modal): same demo toast. Owners cannot open conversations (role:tenant, v1.php:153). They could only reply to an existing conversation via C4, so these need an existing conversation id. Mapping a student to a conversation is NOT DETERMINED in the FE.
  - `components/pages/ContactForm.tsx:31`: "Message sent (prototype)" (public contact form, not Phase 6).
- **Status**
  - C2: **PARTIALLY INTEGRATED**. The real call is wired, but there is no thread follow-up and no FE length limit.
  - C1, C3, C4, C5: **BACKEND READY / FRONTEND SCREEN MISSING**. Wrappers exist but there is no inbox/thread screen.
  - Owner/student demo message modals: **MOCK ONLY / DISCONNECTED**.

---
## 2. Device tokens (Phase 6.3)
- GET/POST/DELETE /devices at v1.php:159-161 → DeviceTokenController.php:20/28/35.
- StoreDeviceTokenRequest.php:18-22: `platform` in ios/android/web, `token` 8..4096, `device_name`, `app_version`, `locale` in en/ar.
- Response DeviceTokenResource.php:16-18: `id, platform, device_name, app_version, locale, last_used_at, created_at` (token never exposed).
- `myDevice` binding is owner-only → 404 (AppServiceProvider.php:113-114). DELETE returns 204.
- Tests: DeviceTokenTest:26, 43, 55, 66, 79, 97, 103.
- FE: no reference to `/devices` (grep). The controller doc says it is the "API contract for the mobile app" (DeviceTokenController.php:15).
- **Status: BACKEND READY / FRONTEND SCREEN MISSING**. Mobile-only by design, so no web screen is expected; the owner should confirm.

---
## 3. Abuse reports (Phase 6)

| Endpoint | Route | Controller | Rules | Response / errors | Tests |
|---|---|---|---|---|---|
| POST /reports | v1.php:164 throttle:writes | AbuseReportController::store :15 | StoreAbuseReportRequest.php:19-22: `reportable_type` in listing,property,review,user; `reportable_id` int; `reason` in spam,fraud,inaccurate,inappropriate,other; `details` ≤2000. The target must exist (:33-36) | 201 AbuseReportResource (`id, reportable_type, reportable_id, reason, details, status, reporter, handled_by, handled_at, resolution_note, created_at, updated_at`, AbuseReportResource.php:16-27). One-open rule: an existing open/reviewing report by the same reporter on the same target → 409 `duplicate_open_report` (controller :16-29, :36-41) | AbuseReportTest:13, :33 |
| GET /admin/reports, /admin/reports/{id} | :195-196 `permission:reports.view` | Admin/AbuseReportController::index :15 (filters status, reportable_type :18-19), show :34 | — | **Side effect:** GET show moves `open` → `reviewing` (:36-38) | :54 |
| POST /admin/reports/{id}/resolve, /dismiss | :199-200 `permission:reports.handle` | resolve :45 (`note` required ≤2000 :48), dismiss :67 (`note` nullable :70) | Allowed only from open/reviewing, else `abort(422,'invalid_transition')` (:51-52, :73-74). Note that this is not the standard ApiException envelope | | :54 |

- FE: no user-facing "report" button anywhere outside admin (grep for report/flag/بلّغ found only maintenance and rules icons). The admin `db.reports` data is mock (`lib/admin/data.ts:105`, used by `components/admin/people/shared.tsx:21` and `overview/parts.tsx:79`).
- **Status**
  - POST /reports: **BACKEND READY / FRONTEND SCREEN MISSING**.
  - Admin queue: **MOCK ONLY / DISCONNECTED**. The admin surfaces show mock "reports" but have no dedicated reports queue screen. Whether a screen exists for it is NOT DETERMINED beyond the users "reported" tab.

---
## 4. Reviews (Phase 6)

| Endpoint | Route | Controller | Rules | Response | AuthZ / rules | Tests |
|---|---|---|---|---|---|---|
| GET /reviews (own authored) | v1.php:167 | ReviewController::index :17 (`author_id = me` :20) | — | paginated ReviewResource: `id, rental_id, author{id,name}, reviewable_type, reviewable_id, rating, comment, status, created_at, updated_at` (ReviewResource.php:16-28) | own only | ReviewTest:88 |
| POST /reviews | :168 | ::store :28 | StoreReviewRequest.php:18-22: `rental_id`, `reviewable_type` in property,user; `reviewable_id`, `rating` 1..5, `comment` ≤2000 | 201 | Rental must be Active or Ended, else 403 `review_not_allowed` (ReviewService.php:24-25). The caller must be the rental's student or owner (:28-31). A student may review the `property` (its property_id) or the `user` (owner_id). An owner may review only the `user` = student (:33-41). Duplicate → 409 `duplicate_review` (:57-59) | :39, :68 |
| PUT/PATCH /reviews/{id} | :169 | ::update :35 | UpdateReviewRequest.php:17-18 `rating` sometimes 1..5, `comment` | ReviewResource | not the author → 404 (ReviewService.php:75); not published → 422 `invalid_transition` (:77-78) | :88 |
| DELETE /reviews/{id} | :170 | ::destroy :42 | — | `{data:null, meta:{deleted:true}}` (:46) | not the author → 404 (:91) | :88 |
| GET /listings/{slug}/reviews (public, throttle:api) | :124 | Catalog/ListingController::reviews :72 | `per_page` | paginated ReviewResource plus `meta.average, meta.count, meta.distribution` (:105-109). Only published reviews with `reviewable_type=property` (:85-88) | public | ReviewTest:88 |
| GET /admin/reviews, /{id} | :203-204 `permission:reviews.view` | Admin/ReviewController::index :17 (filter status published/hidden, reviewable_type, reported :20-22), show :38 | | ReviewResource | | :110 |
| POST /admin/reviews/{id}/hide, /restore; DELETE /admin/reviews/{id} | :207-209 `permission:reviews.moderate` | hide :43 (HideReviewRequest.php:17 `reason` required ≤500), restore :48, destroy :53 | | | hide is only for published (ReviewService.php:101-102); restore only for hidden (:115-116) | :110 |

**Frontend**
- `fetchListingReviews` (`lib/api/listings.ts:97-99`, per_page 10, reads meta.average and meta.count) is used in two places:
  - `components/property/PropertyView.tsx:29`. An error becomes `setReviews(null)`, which silently hides the section: no error state. It never reads `distribution`, and only the first 10 reviews are fetched with no pagination.
  - Owner portal `lib/owner/sync.ts:193-203`: one call per published listing. Errors are swallowed (`.catch(() => null)`, :200), only the first 10 reviews are kept, and `response: null` is hard-coded (:202). Reviews of the owner as a `user` are not shown; the backend has no "reviews about me" endpoint (GET /reviews is author-scoped, ReviewController.php:20).
- `ownReviews` (portal.ts:62) is **UNUSED**.
- **No create/edit/delete review form** anywhere: student `RentalHistory.tsx` and `home/landlord.tsx` have no review UI (grep).
- `components/owner/Reviews.tsx` owner "Respond" reply:
  - It is local-only via `actions.mutate`, with the toast "Response published (demo)" (:108-113).
  - The backend has **no review reply/response field or endpoint** (ReviewResource keys above; no route).
  - The header labels the list "· sample" (:38) even when the data is live.
- Admin `components/admin/ops/Reviews.tsx` is mock. FE `ReviewStatus` = published/pending/reported/hidden (`lib/admin/types.ts:41`), while the backend has only published/hidden (+ soft delete).
- **Status**
  - Public listing reviews (PropertyView): **PARTIALLY INTEGRATED**. Errors are hidden and there is no pagination.
  - Owner Reviews list: **PARTIALLY INTEGRATED**. Errors are swallowed, there are 10 per listing, and replies are fake.
  - Owner reply: **WAITING FOR BACKEND PHASE**. No contract exists, so this is BLOCKED BY OWNER DECISION if replies are not on the roadmap.
  - POST/PUT/DELETE /reviews and GET /reviews: **BACKEND READY / FRONTEND SCREEN MISSING**.
  - Admin reviews moderation: **MOCK ONLY / DISCONNECTED** (screen exists → READY TO INTEGRATE).

---
## 5. Maintenance (Phase 6)

Backend contract
- Statuses: `pending, in_progress, resolved, rejected` (index filters: Tenant/MaintenanceRequestController.php:24, Landlord:26, Admin:26).
- **No priority field** in the request rules or resource. MaintenanceRequestResource.php:16-48 keys: `id, rental_id, property_id, unit_id, room_id, bed_id, student, category, title, description, status, assigned_to, assigned_at, resolution_note, rejection_reason, resolved_at, comments[{id,author,body,created_at}], attachments[{id,original_name,mime_type,size_bytes,width,height,created_at}], created_at, updated_at`.
- **Create** (StoreMaintenanceRequest.php:20-25):
  - Fields: `rental_id` required, `category` required string max:30, `title` ≤190, `description` ≤5000, `room_id`, `bed_id` (nullable).
  - **Category** is validated against the configurable setting `maintenance.categories` only when that setting is non-empty (:29-36). The registry default is `null` (Support/SettingsRegistry.php:64), so **any string ≤30 is accepted by default**. The FE CATS list (`electricity, plumbing, furniture, ac, internet, cleaning, other`, lib/student/sync.ts:69) is not a backend enum. It will break if an admin configures different category keys.
  - Rental must be the caller's and Active, else 403 `maintenance_not_allowed` (MaintenanceService.php:36-37). Room/bed must belong to the rental, else 422 `maintenance_target_invalid` (:46-56).
- **Attachment**:
  - Multipart field `file` required (Tenant ctrl :68, Landlord :94, Admin :86).
  - Max size `config('media.max_size_kb', 5120)` KB (MaintenanceService.php:100; config/media.php:15) → 422 `maintenance_attachment_too_large`.
  - Allowed types: JPEG/PNG/WebP (re-processed) and PDF, else 422 `invalid_attachment_type` (:111-128).
- **Transitions** (MaintenanceService.php:202-224):
  - start: pending → in_progress.
  - resolve: in_progress → resolved. Body `note` required ≤2000 (ResolveMaintenanceRequest.php:17).
  - reject: pending or in_progress → rejected. Body `reason` required ≤500 (RejectMaintenanceRequest.php:17).
  - Invalid transitions → 422 `invalid_transition`.
- **Assign** body `assignee_id` (AssignMaintenanceRequest.php:17). Allowed only while pending or in_progress (:178-179). The assignee must be the owner or staff with maintenance.manage, else 422 `maintenance_assignee_invalid` (:186).
- **Manage check** (assertCanManage :237-245): maintenance.manage, OR property landlord, OR the assignee → else 403.
- Comment body `body` ≤2000 (StoreMaintenanceCommentRequest.php:17).

| Endpoint group | Routes | Binding / gate | Tests |
|---|---|---|---|
| Tenant index/store/show/comments/attachments/download | v1.php:526-531 (`role:tenant` group :507) | `tenantMaintenance` = student_id is me (AppServiceProvider.php:146-147); attachment binding :148-150 → 404 | MaintenanceRequestTest:42 (create/comment, 403 non-active), :106 (404 not-yours). **Attachments/download untested** (0 matches for "attachments") |
| Landlord index/show/start/resolve/reject/assign/comments/attachments/download | v1.php:446-454 (`role:landlord, throttle:writes` group :426; note that the whole landlord group, including GETs, carries throttle:writes) | `landlordMaintenance` = property.landlord_id is me (:175-177), attachment :178-180 | :67 (start/resolve/reject-422/assign). Attachments untested |
| Admin index/show/download/comments/attachments | v1.php:212-216 `permission:maintenance.view_all` | unscoped implicit binding | :67 (index, reject). No test that staff without permission is denied |
| Admin start/resolve/reject | :219-221 `permission:maintenance.manage` | | :67 |
| Admin assign | :224 `permission:maintenance.assign` | | NOT COVERED for admin route (landlord assign covered) |

**Frontend**
- Wrappers: `lib/api/portal.ts:39-58`.
- Student:
  - List: `tenantMaintenance()` in `lib/student/sync.ts:114` via `safe()`, which **converts API failure into `[]`** (:111). This is against the workspace rule.
  - Create: `components/student/Maintenance.tsx:187` → `lib/student/store.ts:84-97` `createTenantMaintenance({rental_id, category, title, description})`, which matches the backend.
  - The **priority** picker (Maintenance.tsx:127, filter :68, column :94) is FE-only. It is not sent, and sync hard-codes `priority:'medium'` (sync.ts:77). The priority filter is meaningless.
  - **Space** is appended into the description text (store.ts:88-90) instead of `room_id`/`bed_id`, which the backend supports.
  - **Photos**: uploaded through `attachTenantMaintenance`, field `file` (portal.ts:43-45; matches). Upload failures are **swallowed** (`.catch(() => undefined)`, store.ts:94). The FE accepts any `image/*` (Maintenance.tsx:161) while the backend accepts only jpeg/png/webp/pdf ≤5 MB, and the hint says "JPG or PNG" (:250). There is no FE size check.
  - Detail `images` is always `[]` (sync.ts:77), so attachments are never shown. The tenant **download** endpoint is not wrapped (UNUSED).
  - Unknown categories are coerced to `other` (sync.ts:76).
  - Follow-up → `commentTenantMaintenance` (store.ts:100, Maintenance.tsx:305-309); errors are surfaced. OK.
  - FE title minimum 4 and description minimum 15 are FE-only (Maintenance.tsx:174-176). The title max of 190 is not enforced client-side.
- Owner `components/owner/Maintenance.tsx`:
  - `maintenanceTransition(id, action, {note, reason})` (portal.ts:56-57). resolve sends `{note}` and reject sends `{reason: note}` (:108-109). **The keys match the backend.**
  - Optimistic `actions.mutate` is applied before the call (:110). `actions.remote` reloads from the API even on failure (lib/owner/store.ts:95-97), so the state self-corrects, and the error toast is shown.
  - `resolve()` quick action (:125-136):
    - It calls start then resolve when the FE status is `new`, and sends a fallback note `'Resolved'` when the user typed nothing (:133). That fabricates a resolution note the user never wrote.
    - It closes the overlay and toasts "Marked as resolved" **before** the API result (:134-136).
    - On failure it toasts the error.
  - **Priority** setter (:115) is local-only and lost on reload (sync maps `priority:'medium'`, lib/owner/sync.ts:184).
  - Notes:
    - `addNote` posts a landlord comment (:121). The backend comment is **visible to the student**; the source comment at :120 acknowledges this. The UI still offers kind `internal` and maps own comments to `internal` (lib/owner/sync.ts:187). That is a misleading privacy label: the backend has no internal maintenance notes.
    - The toast fires before the result (:122).
  - **Assign** (landlord :451), landlord **attachments** upload/download (:453-454) and **show** are UNUSED in the FE. No wrapper exists.
  - The landlord list is loaded with `safe()`, so errors become an empty list (lib/owner/sync.ts:67,70).
- Admin `components/admin/ops/Maintenance.tsx` is mock: imports only `lib/admin/*`, and its model has `priority` and `escalated` (`lib/admin/types.ts:114-117`), which do not exist in the backend.
- **Status**
  - Tenant list/create/comment: **PARTIALLY INTEGRATED**. Failures are swallowed, priority is fake, room/bed are not sent, attachments are not displayed or downloadable.
  - Tenant attachments upload: **PARTIALLY INTEGRATED**. Errors are swallowed and the type mismatch remains.
  - Tenant download: **READY TO INTEGRATE**. The detail screen exists.
  - Landlord list/start/resolve/reject/comment: **PARTIALLY INTEGRATED**. Priority is fake, the "internal" label is wrong, the resolve note is fabricated, and failures are swallowed on load.
  - Landlord assign/attachments/download: **READY TO INTEGRATE**. The owner Maintenance screen exists, but it has no assign control; whether an assign UI exists is NOT DETERMINED.
  - Admin maintenance: **MOCK ONLY / DISCONNECTED**. The screen exists, so it is READY TO INTEGRATE.

---
## 6. Support cases (Phase 6)

User routes (v1.php:173-179), SupportCaseController:
- index :20: opener or against_user.
- store :34. StoreSupportCaseRequest.php:19-26:
  - `type` in ticket,complaint,dispute; `subject` ≤190; `description` ≤5000.
  - `category` nullable ≤30. It is validated against the `support.categories` setting only when that setting is non-empty (:31-35), and the default is null (SettingsRegistry.php:65).
  - `rental_id`, `booking_id`, `property_id`, `against_user_id` are nullable.
  - A **dispute requires `rental_id`** (:36-38). The opener must be the rental's student or owner → 403 `support_not_allowed`, and against_user is derived automatically (SupportCaseService.php:36-43). An unknown against_user_id → 422 `support_target_invalid` (:44-45).
- show :41, `canAccess` → 404.
- message :52: body ≤2000; `is_internal` is forced to false.
- attachment :70: `file` and `support_case_message_id`. Same 5 MB jpeg/png/webp/pdf rules (SupportCaseService.php:108-136).
- reopen :93: only the opener, only from resolved → in_progress (:168-174).
- download :98.
- Bindings: `supportCase` and `supportAttachment` are scoped to opener or against_user (AppServiceProvider.php:151-160).
- SupportCaseResource.php:22-57 keys: `id, reference, type, category, subject, description, status, opened_by, against_user, rental_id, booking_id, property_id, assigned_to, assigned_at, resolution_note, resolved_at, closed_at, messages[{id,author,body,is_internal,created_at}], attachments[{id,support_case_message_id,original_name,mime_type,size_bytes,created_at}], created_at, updated_at`.

Admin routes:
- index :227 and show :228, download :229, all under `permission:tickets.view|complaints.view|disputes.view`. index is type-filtered by permission (Admin/SupportCaseController.php:33-39); show and download do a per-type check → 403 (:51-58, :132-139).
- **BUG (backend, untested):**
  - Admin `show` (:49) and `download` (:130) type-hint `SupportCase $supportCase` and `SupportCaseAttachment $supportAttachment`. They therefore reuse the **user-scoped** bindings `supportCase` and `supportAttachment` (AppServiceProvider.php:151-160), which have no `request()->is('api/v1/admin/*')` branch, unlike landlordProperty at :118.
  - A staff member who is not the opener or counterparty therefore gets **404 on GET /admin/support-cases/{id} and on the admin download**.
  - SupportCaseTest has no admin show, index or download test.
- Status values: open, in_progress, resolved, closed (UpdateSupportStatusRequest.php:18).

**Admin write routes: authorization location**
These are v1.php:231-235, with only `throttle:writes` (+`throttle:uploads` on attachments). They use a raw `{supportCaseId}` and `SupportCase::query()->findOrFail(...)` in the controller (:66, :85, :99, :109).

| Route | Where authZ is enforced | Effect for unauthorized caller | Test covering unauthorized caller |
|---|---|---|---|
| POST /admin/support-cases/{id}/messages | `SupportCaseService::addMessage` SupportCaseService.php:73-75: `canAccess` (opener/against_user, :240-247) OR `canManageType` (tickets/complaints/disputes.manage, :249-257), else `abort(404)`. Internal note requires canManageType → 403 `support_internal_not_allowed` (:76-77) | Unrelated user or staff without `*.manage` → 404. **The opener/counterparty (e.g. a tenant) CAN post through the admin route** (non-internal), and a staff post auto-moves open → in_progress (:91-92) | NOT COVERED |
| POST /admin/support-cases/{id}/status | `updateStatus` SupportCaseService.php:179-181: `canManageType`, else `abort(403)` | 403 (no 404 for existence; any authenticated user learns whether the id exists: 404 vs 403) | NOT COVERED |
| POST /admin/support-cases/{id}/assign | `assign` SupportCaseService.php:208-210: `hasPermissionTo('support.assign')`, else `abort(403)`. Assignee must hold the type's manage permission → 422 `support_assignee_invalid` (:223-224) | 403 (same existence oracle) | NOT COVERED |
| POST /admin/support-cases/{id}/attachments | `upload` SupportCaseService.php:99-101: canAccess OR canManageType, else `abort(404)` | 404. The opener/counterparty CAN upload via the admin route | NOT COVERED |

- Tests in SupportCaseTest.php:
  - :41 'tickets and complaints can be opened and disputes derive both rental parties'
  - :72 'dispute requires the rental and unresolved parties cannot use another rental'
  - :97 'type-scoped staff can assign message resolve reopen and close without leaking internal notes': positive path only, with staff holding tickets.view, tickets.manage and support.assign.
- **No negative test** for any of the 4 admin write routes. Also untested: admin index, show and download, both attachment routes, and user download. Attachments have 0 matches in the test file.

**Frontend**
- No support-case wrapper or screen. grep for `support-cases` → none.
- `components/owner/Settings.tsx:97` "Contact support" → "Support request opened (demo)" toast.
- Admin `components/admin/ops/Complaints.tsx` uses the mock `Ticket` type (`lib/admin/types.ts:123-126`):
  - categories payment/listing/behaviour/account/bug/safety
  - status open/in_progress/**escalated**/resolved (no `closed`)
  - a `priority` field
  - no `type` (ticket/complaint/dispute)
  None of these match the backend.
- **Status**
  - User support: **BACKEND READY / FRONTEND SCREEN MISSING**. The owner settings button is a demo toast.
  - Admin support: **MOCK ONLY / DISCONNECTED**. The screen exists but its model diverges. It should not be integrated until the admin show/download binding bug is fixed: **BLOCKED** (backend defect), not an owner decision.

---
## 7. Notification management (admin)

| Endpoint | Route | Controller | Rules | Response | Tests |
|---|---|---|---|---|---|
| GET/POST /admin/notification-templates, GET/PUT/PATCH /{template} | v1.php:256-259 `permission:notification_templates.manage` | NotificationTemplateController index :17 (filter key, locale en/ar, channel database/email/push :19), show :32, store :37 (201), update :48 | SaveNotificationTemplateRequest.php:26-31: on create, `key` in NotificationPlaceholders::KEYS, `channel` database/email/push, `locale` en/ar (on update all three are prohibited); `subject` ≤190, `body` ≤5000, `is_active` | NotificationTemplateResource.php: `id, key, channel, locale, subject, body, is_system, is_active, allowed_placeholders, updated_at` | NotificationManagementTest:35, :140 |
| GET /admin/notifications/broadcasts, /{id}, /{id}/deliveries | :262-264 `permission:notifications.view` | NotificationBroadcastController index :22 (status draft/scheduled/queued/sending/sent/failed/cancelled :24), show :32, deliveries :37 (status queued/sent/failed/skipped :39) | — | NotificationBroadcastResource: `id, title, body, template_id, audience, channels, status, scheduled_at, started_at, finished_at, recipients_count, error, created_by, created_at`. NotificationDeliveryResource: `id, user_id, channel, status, error, notification_id, sent_at` | :35, :51, :112 |
| POST /admin/notifications/broadcasts | :267 `permission:notifications.send`, `throttle:broadcasts` | store :47 → **202** | StoreBroadcastRequest.php:23-35: `title` ≤190, `body` ≤5000, `template_id`, `audience` (object) `{roles[] in TARGETABLE_ROLES, user_ids[] ≤1000, university_id, status}`, `channels[]` in database/email/push, `scheduled_at` after:now | Broadcast | :51, :74, :86, :101, :131 |
| POST /admin/notifications/broadcasts/{id}/cancel | :268 `permission:notifications.send` | cancel :57 | — | Broadcast | :112 |
| GET/PUT /admin/alert-subscriptions | :271-272 `permission:alerts.receive` | AlertSubscriptionController show :19, update :24 | `subscriptions` required array of booleans keyed by alert key. Unknown keys → 422 (:26-34) | `{data:[...]}` mapped from SystemAlerts::KEYS (:51) | :167 |

**Frontend `components/admin/ops/Notifications.tsx`:**
- **Pure mock.** The data source is `db.broadcasts` (:128), generated in `lib/admin/data.ts:284`.
- The composer pushes a local record with a hard-coded timestamp (:57).
- Cancel sets the status to `'draft'` locally (:137); the backend status would be `cancelled`.
- FE `Channel` = in_app/sms/email and `Audience` = all/students/owners/selected (`lib/admin/types.ts:44-45`). The backend uses channels database/email/push (no sms) and an audience object `{roles,user_ids,university_id,status}`.
- No templates UI and no alert-subscriptions UI were found (grep for notification-templates and alert-subscriptions → none).
- **Status**
  - Broadcasts list/compose/cancel: **MOCK ONLY / DISCONNECTED**. The screen exists, and the payload mapping (channels and audience) needs adaptation.
  - Deliveries: **MOCK ONLY / DISCONNECTED**. Mock `readRate` exists, but there is no per-delivery view. NOT DETERMINED.
  - Templates and alert-subscriptions: **BACKEND READY / FRONTEND SCREEN MISSING**.

---
## Cross-cutting findings
1. `safe()` in `lib/student/sync.ts:111` and `lib/owner/sync.ts:67` turns every Phase 6 list failure (maintenance, notifications) into an empty list. This violates the "do not silently convert API failures" rule.
2. The FE has no inbox. Three "send message" modals are demo toasts (`student/home/landlord.tsx:57`, `owner/ops/overlays.tsx:221`, `owner/Maintenance.tsx:209`).
3. Priority (maintenance) and reply (reviews) are FE-only concepts with no backend contract.
4. Backend defect: admin support-case show and download use the user-scoped route bindings (AppServiceProvider.php:151-160 vs Admin/SupportCaseController.php:49,130). It is untested.
5. The admin support write routes rely solely on service-level checks. Opener and counterparty can use the admin message and attachment routes. The 403-vs-404 split on status and assign leaks whether an id exists. There are no negative tests.
6. Abuse report admin errors use `abort(422,'invalid_transition')` (Admin/AbuseReportController.php:52,74) rather than the standard ApiException `code` envelope. The FE handling is NOT DETERMINED, since there is no FE.
