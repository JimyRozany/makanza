# Audit C — Phase 5 (bookings, appointments, rentals, contracts, rent payments, commissions, refunds, dashboards, notifications)

Read-only audit. BE = `files/backend`, FE = `jebril frontend/makanza/src`. Paths are relative to those roots.
Routes file = `routes/api/v1.php`. Controllers = `app/Http/Controllers/Api/V1/...`. All Phase 5 validation is **inline `$request->validate()`**; there are no Phase 5 Form Request classes (`app/Http/Requests/{Tenant,Landlord,Admin}` hold none).

## 0. Shared facts

- Middleware groups: everything in `auth:sanctum, active` (v1.php:142). Tenant group `role:tenant` (v1.php:507). Landlord group `role:landlord, throttle:writes` (v1.php:426), so **reads are throttled too**. Admin routes use `permission:*` per route (v1.php:285-341).
- Scoped bindings (AppServiceProvider.php): tenantBooking:134 (tenant_id), tenantRental:136 (student_id), tenantRentPayment:138, tenantContract:140, tenantAppointment:142 (tenant_id), tenantRefund:144; landlordBooking:163 (listing.unit.property.landlord_id), landlordRental:166 (owner_id), landlordRentPayment:168, landlordContract:170, landlordAppointment:172. A foreign id gives **404**.
- Pagination envelope: `{data, meta{current_page,per_page,total,last_page}, links{next,prev}}` (app/Support/ApiResponse.php:14-28). per_page defaults to 20 and is capped at 50 (ApiResponse.php:32-35).
- FE `apiAll` pages with per_page=50 and stops at maxPages=10 (lib/api/client.ts:122-133). Over 500 rows are **silently truncated**.
- Error envelope `{message, code, errors}` mapped to `ApiError(status, code)` (client.ts:19-23, 99-102).
- **Swallowed errors (CLAUDE.md violation):** `safe = p.catch(() => [])` in lib/student/sync.ts:111 and lib/owner/sync.ts:67. A failed bookings/rentals/payments/notifications fetch shows an empty list instead of an error.
- Enums (app/Enums):
  - BookingStatus: pending|accepted|rejected|cancelled|completed. `active()` = pending, accepted (BookingStatus.php:14-27).
  - AppointmentStatus: proposed|confirmed|completed|cancelled|no_show. `isOpen` = proposed, confirmed (AppointmentStatus.php:13-16).
  - RentalStatus: upcoming|active|ended|cancelled. `isNonTerminal` = upcoming, active.
  - RentPaymentStatus: due|pending_confirmation|paid|overdue|cancelled.
  - CommissionStatus: due|collected|waived.
  - RefundStatus: requested|approved|rejected|processed.
  - Contract status is a plain string: uploaded|approved|rejected|superseded (ContractService.php:54-67, 106).
- Tests: there are only two Phase 5 test files, tests/Feature/Phase5BookingFlowTest.php (BF) and tests/Feature/Phase5AppointmentAdminTest.php (AA). **No test hits any `/dashboard` endpoint** (grep in tests/ finds nothing).
- No FE test runner exists, so no endpoint qualifies as INTEGRATED AND VERIFIED.

## 1. Bookings

| Endpoint | Route | Controller / rules | Resource | Authz / errors |
|---|---|---|---|---|
| GET /tenant/bookings | v1.php:514 | Tenant/BookingController@index:18. `filter.status` is a BookingStatus enum; `sort` is one of created_at\|-created_at\|expires_at\|-expires_at (:20-23) | BookingResource (paginated) | own only (`user()->bookings()`) |
| POST /tenant/bookings | :515 throttle:writes | @store:48. `listing_id` req exists; `message` ≤2000; `desired_move_in` Y-m-d, after_or_equal:today; `occupants` 1-255; `stay_length_periods` 1-65535 (:50-56) | 201 BookingResource | BookingService::create:35. 422 codes: `listing_unavailable` (not published / own listing / rentable occupied / outside available_from..until) :42-59; `student_profile_required` :242; `student_not_verified` :249; `too_many_active_bookings` :255. **409 `duplicate_active_booking`** on a unique violation :89 |
| GET /tenant/bookings/{id} | :516 | @show:38 (loads histories, rental) | BookingResource with `history`, `rental_id` | scoped 404 |
| POST /tenant/bookings/{id}/cancel | :517 | @cancel:64. Body is **`reason`** (nullable, ≤500) :66. Only pending or accepted, else 422 `invalid_transition` :68-69. reason_code is fixed to `student_cancelled` :72 | BookingResource | |
| GET /landlord/bookings | :430 | Landlord@index:19. Filters `filter.status`, `filter.listing_id` | paginated | landlord_id via property |
| GET /landlord/bookings/{id} | :431 | @show:38 | with history | scoped 404 |
| POST /landlord/bookings/{id}/accept | :432 | @accept:46. Body is **`note`** (≤500), stored as `response_note`, which the student sees | BookingResource | pending→accepted only, else 422 `invalid_transition` (BookingService:351) |
| POST …/reject | :433 | @reject:53. Body `note` | | pending→rejected only |
| POST …/cancel | :434 | @cancel:60. Body **`note`**. Only from `accepted` (:64-66). reason_code is `owner_cancelled` | | |
| POST …/complete | :435 | @complete:71. **`start_date`** and **`end_date`** required (Y-m-d, end ≥ start); `occupants_count` 1-255 (:73-77) | **201 RentalResource** | accepted only, else 422; **409 `rentable_occupied`** :157, :214; 422 `listing_unavailable` :160, `invalid_dates` :166, `invalid_duration` :272/275, `invalid_occupants` :289. Rent/deposit/rentable come from the listing, not the request |
| GET /admin/bookings, /{id} | :285-287 | Admin/BookingController@index:18. Filters status, student_id, property_id, created_from/to | | `permission:bookings.view_all\|requests.view_all` |
| POST /admin/bookings/{id}/accept\|reject\|cancel\|complete | :289-294 | same bodies as landlord (`note`; complete uses start_date/end_date/occupants_count). Admin cancel works from any active status; reason `admin_cancelled` (:68) | | `permission:bookings.manage` |

- BookingResource keys (Http/Resources/BookingResource.php:21-57): id, status, listing{id,slug,title}, rentable{type,id}, student{id,name,university,faculty,verification_status,email,phone}, message, desired_move_in, occupants, stay_length_periods, expires_at, response_note, responded_at, cancel_reason_code, cancel_note, cancelled_at, completed_at, rental_id (only when loaded), history (only when loaded), created_at.
  - Student email and phone are shown only when status is accepted or completed (:18).
- Other cancel reason codes:
  - `rentable_taken`: competing bookings are cancelled when another booking completes (:319).
  - `expired`: set by the expiry job (:228). **No separate `expired` status exists**; it is `cancelled` with `cancel_reason_code='expired'`.
- Tests:
  - BF: "happy path: book, accept, complete, report paid, confirm" :57; "duplicate active booking returns 409" :79; "student profile is required to book by default" :87; "second completion for the same rentable cannot create another rental" :92; "IDOR…" :113; "role gates…" :131; "only the owner can accept, and only pending bookings…" :139; "expiry job cancels past-due pending bookings…" :149.
  - AA: "admin: view vs manage permissions split on bookings and rentals" :103.

### FE (bookings)

- Wrappers (lib/api/bookings.ts):
  - createBooking:22 → BookingFlow.tsx:115. Sends listing_id, message, desired_move_in, occupants. **No `stay_length_periods`**. The name/phone collected in the form go nowhere.
  - tenantBookings:24 → student/sync.ts:113.
  - tenantBooking:25 **UNUSED**.
  - cancelTenantBooking:26 → student/store.ts:79. Called with **no reason**, so `{reason: undefined}`.
  - landlordBookings:35 → owner/sync.ts:69.
  - acceptBooking/rejectBooking:36-37 → overlays.tsx:27 (requestCall).
  - **cancelLandlordBooking:38 UNUSED** (no UI).
  - completeBooking:40 → overlays.tsx:374.
  - Admin booking endpoints: **no wrapper**.
- BookingFlow error mapping (BookingFlow.tsx:131-135) handles duplicate_active_booking, student_profile_required, listing_unavailable and appointment_conflict. **Missing:** `student_not_verified` and `too_many_active_bookings`. These fall back to the raw message.
- **Status mapping mismatches:**
  - student/sync.ts:43: `pending→new`, **`completed→accepted`**. Also `cancelled` with reason `expired`/`rentable_taken` is shown as `cancelled`; the FE has an `expired` tab but never uses cancel_reason_code.
  - owner/sync.ts:50: same mapping (`completed→accepted`).
- History: index does not load `histories`, so `b.history` is always absent in list data (student/sync.ts:48 falls back to created_at). The FE never calls show.
- **Cancel rule mismatch:**
  - FE `canCancel` = new or under_review only (lib/student/api.ts:72). The BE also allows the student to cancel an **accepted** booking (Tenant/BookingController.php:68), so the button is hidden for accepted bookings.
  - Owner cancel of an accepted booking is not exposed at all.
- Owner request drawer (overlays.tsx):
  - "Accept" passes the textarea labelled **"Private note (only you see this)"** (:146) as `note` (:159 → :89 → requestCall). The BE stores it as `response_note`, which the **student sees** (student/sync.ts:53). **Privacy/UX mismatch.**
  - "Save note" (:130) is **local-only** `actions.mutate`, lost on the next reload.
  - "Mark under review" (:160, apply :88 with `call=null`) is **local-only**. The BE has no `under_review` booking status.
  - The success toast fires **before** the API result (:91). On failure a second error toast appears and the data reloads.
- RejectModal (overlays.tsx:170-190) is optimistic `mutate` plus a real `rejectBooking(id, reason||note)` / `cancelLandlordAppointment` (:186). The "Request rejected" toast is unconditional (:189).
- ContactModal (:221) is a **fake send** ("Message sent through MAKANZA (demo)").

Status:
- Tenant create/list/cancel: **PARTIALLY INTEGRATED**. Real API, but completed→accepted mapping, accepted-cancel hidden, missing error codes, swallowed list errors.
- Tenant show: **READY TO INTEGRATE** (wrapper exists, unused).
- Landlord list/accept/reject: **PARTIALLY INTEGRATED** (private note leaks as response_note; local-only under_review/save-note; optimistic toasts).
- Landlord cancel: **READY TO INTEGRATE** (wrapper exists, no UI action).
- Landlord complete: **PARTIALLY INTEGRATED** (see Rentals).
- Admin bookings: **MOCK ONLY / DISCONNECTED** (admin console is the mock AdminDB, lib/admin/store.ts:4-11).

## 2. Viewing appointments

| Endpoint | Route | Rules | Notes |
|---|---|---|---|
| GET /tenant/appointments | v1.php:518 | Tenant/AppointmentController@index:17, `filter.status` | own (tenant_id) |
| POST /tenant/appointments | :519 | @store:38. Rules :61-68: **listing_id** req; **booking_id** nullable exists; **starts_at** req date; **ends_at** req date after:starts_at; timezone; note ≤500 | 201. AppointmentService::propose (AppointmentService.php:~20-80). 422 `listing_unavailable` (not published / own listing); `invalid_appointment` (end ≤ start, or start not in future); `invalid_booking` (foreign/inactive booking); **409 `appointment_conflict`** on overlap with a proposed or confirmed slot (assertNoOverlap :~228) |
| GET /tenant/appointments/{id} | :520 | @show:33 | scoped 404 |
| POST /tenant/appointments/{id}/confirm | :521 | @confirm:46, no body | Only `proposed`, and **only the party that did NOT propose** (AppointmentService confirm: :88-93 `invalid_transition`) |
| POST /tenant/appointments/{id}/cancel | :522 | @cancel:51, body **`reason`** ≤500 | proposed or confirmed (isOpen) |
| GET /landlord/appointments | :436 | Landlord@index:17 | ordered starts_at asc |
| POST /landlord/appointments | :437 | @store:34. listing_id, booking_id, **tenant_id**, starts_at, ends_at, timezone, note (:36-44) | Must own the listing, else 404 (:47-49). Needs booking_id (active, same listing) or tenant_id (`invalid_tenant`/`invalid_booking`) |
| POST /landlord/appointments/{id}/confirm | :438 | @confirm:56 | same "other party" rule |
| POST …/cancel | :439 | @cancel:61, body `reason` | |
| POST …/complete, …/no-show | :440-441 | @complete:68, @noShow:73, no body | Owner only, status confirmed, start time passed (closeAs :~150-170), else 422 |

- AppointmentResource keys (AppointmentResource.php:18-36): id, status, listing{id,slug,title}, booking_id, tenant{id,name}, proposed_by, starts_at, ends_at, timezone, note, cancellation_reason, confirmed_at, completed_at, cancelled_at, created_at.
- Admin appointment endpoints: none in routes.
- Tests (AA): "student proposes, only the other party confirms, parties can cancel" :48; "overlap rejected, past slot rejected, validation enforced" :59; "IDOR on show, confirm and cancel" :69; "owner cannot propose on another owner listing; student cannot use foreign booking" :81.

### FE (appointments)

- Wrappers (lib/api/bookings.ts):
  - createAppointment:28 → BookingFlow.tsx:121. Sends starts_at, a 1-hour ends_at and the browser timezone. OK.
  - tenantAppointments:30 → student/sync.ts:114.
  - **confirmTenantAppointment:31 UNUSED**. A student cannot confirm an owner-proposed slot.
  - cancelTenantAppointment:32 → store.ts:80, no reason sent.
  - landlordAppointments:43 → owner/sync.ts:70.
  - confirmLandlordAppointment / cancelLandlordAppointment:44-45 → overlays.tsx:28.
- No wrapper for: landlord store (owner-proposed viewing), complete, no-show, tenant show.
- **Mapping:**
  - student/sync.ts:44: proposed→`under_review`, confirmed→`accepted`, **completed→`accepted`**, **no_show→`expired`**.
  - owner/sync.ts:51: proposed→`new`, same for the others.
- Owner "Accept" on a viewing calls confirm **without checking `proposedBy`** (owner/sync.ts:162 stores it; no UI reads it). Accepting an owner-proposed appointment would return 422.
- Owner "Reject" maps to **cancel** of the appointment (overlays.tsx:28).
- Student canCancel hides cancel for **confirmed** viewings (lib/student/api.ts:72), but the BE allows cancelling confirmed ones.

Status:
- Tenant propose/list/cancel: **PARTIALLY INTEGRATED**.
- Tenant confirm: **READY TO INTEGRATE**.
- Landlord list/confirm/cancel: **PARTIALLY INTEGRATED**.
- Landlord propose / complete / no-show: **BACKEND READY / FRONTEND SCREEN MISSING** (no owner propose-viewing or close-viewing UI; the drawer has only accept/review/reject).

## 3. Rentals

| Endpoint | Route | Rules | Notes |
|---|---|---|---|
| GET /tenant/rentals, /{id} | v1.php:523-524 | Tenant/RentalController@index:18 (`filter.status`), @show:34 (histories) | |
| POST /tenant/rentals/{id}/cancel | :525 | @cancel:41. **`reason_code` required string ≤30 (free text, no enum)**; `note` ≤500 (:43-46) | **Only `upcoming`**, else 422 (:48-50) |
| GET /landlord/rentals, /{id} | :442-443 | Landlord@index:17, @show:34 | owner_id |
| POST /landlord/rentals/{id}/end | :444 | @end:41, no body | active only (RentalService.php:40-42) |
| POST /landlord/rentals/{id}/cancel | :445 | @cancel:46, `reason_code` req ≤30, `note` | upcoming or active (RentalService.php:57). Cancels future due/pending_confirmation payments (:70-81) |
| GET /admin/rentals, /{id} | :296-298 | Admin@index:17. Filters status, student_id, owner_id, property_id, period_from/to | `rentals.view_all` |
| POST /admin/rentals/{id}/end\|cancel | :301-303 | same bodies | `rentals.manage` |

- RentalResource keys (RentalResource.php:21-60): id, status, booking_id, listing{id,slug,title}, property{id,title}, unit_id, rentable{type,id}, student{id,name}, owner{id,name}, start_date, end_date, occupants_count, price{amount,currency}, rental_period, deposit{amount,currency}|null, activated_at, ended_at, cancellation_reason_code, cancellation_note, cancelled_at, history (only when loaded), created_at.
- **Allowed reason_code values: NOT DEFINED in BE.** It is any string of up to 30 characters (Tenant/RentalController.php:44; Landlord:49; Admin:58).
- Tests: BF IDOR :113 (rentals); AA "view vs manage permissions split on bookings and rentals" :103 (admin end/cancel). **No test for tenant rental cancel.**

### FE (rentals)

- Wrappers (lib/api/portal.ts):
  - tenantRentals:80 → student/sync.ts:113.
  - landlordRentals:94 → owner/sync.ts:70.
  - endRental:95 → overlays.tsx:302.
  - cancelLandlordRental:96 → overlays.tsx:303, with a **hard-coded `reason_code: 'owner_cancelled'`** and notes as `note`.
  - No wrapper for tenant cancel, rental show, or admin.
- Mapping: `ended→completed` (student/sync.ts:26, owner/sync.ts:167).
  - `agreementSigned` is **hard-coded `false`** for students (student/sync.ts:26) and **`true`** for owners (owner/sync.ts:167). It does not derive from contract status.
- RentalDrawer (overlays.tsx:281-334):
  - End date, monthly rent and notes edits plus arbitrary status changes (all RENTAL_STATUS options) are applied via **local `mutate`**, then a reload discards them.
  - Only "completed" (→ end) and "cancelled" (→ cancel) hit the API.
  - Choosing "completed" on an upcoming rental gives a BE 422.
- NewRentalModal (overlays.tsx:338-405):
  - Calls `completeBooking` (:374) with start/end/occupants_count. OK.
  - It also adds an **optimistic fake rental** using the form's bed, monthlyRent and deposit (:378-385). The BE ignores these (it takes price and rentable from the listing).
  - The success toast is unconditional.
  - The bed/student selects are cosmetic; only the linked booking matters.
- Student: no rental cancel UI (student/RentalHistory.tsx has no cancel action).

Status:
- Tenant list: **PARTIALLY INTEGRATED** (swallowed errors, agreementSigned fake).
- Tenant cancel / show: **BACKEND READY / FRONTEND SCREEN MISSING** (no cancel control in RentalHistory/Accommodation).
- Landlord list/end/cancel: **PARTIALLY INTEGRATED** (hard-coded reason_code; local-only field edits).
- reason_code vocabulary: **BLOCKED BY OWNER DECISION** (BE has no enum).
- Admin rentals: **MOCK ONLY / DISCONNECTED**.

## 4. Contracts

| Endpoint | Route | Rules | Notes |
|---|---|---|---|
| GET /tenant/rentals/{id}/contracts | v1.php:532 | Tenant/ContractController@index:18 | paginated ContractResource, version desc |
| POST /tenant/rentals/{id}/contracts | :533 throttle:uploads | @store:25, multipart **`file`** required (:27) | ContractService::upload:23. MIME must be in setting `files.contract_mime_types`, else 422 `invalid_contract_type` (:27-30). Size checked against `files.contract_max_kb`, else 422 `contract_too_large` (:35-37). Earlier versions become `superseded` (:54-55) |
| GET /tenant/contracts/{id}/download | :534 | @download:34 → PrivateFile::contract (Support/PrivateFile.php:14-26), streamed, private | scoped 404 |
| Landlord equivalents | :455-457 | Landlord/ContractController :18/:25/:34 | |
| GET /admin/rentals/{id}/contracts | :299 | Admin@index:19 | `rentals.view_all` |
| GET /admin/contracts/{id}/download | :306 | @download:26 (audit logged) | `contracts.view` |
| POST /admin/contracts/{id}/approve | :308-310 | @approve:33, `note` nullable | `contracts.review`; only `uploaded` (ContractService:106-107) |
| POST /admin/contracts/{id}/reject | | @reject:40, **`note` required** | |

- ContractResource keys (ContractResource.php:16-27): id, rental_id, original_name, mime_type, size_bytes, sha256, version, status, reviewed_at, review_note, uploaded_by, created_at.
- Tests: BF "contracts live on the private disk and are streamed only to parties" :196; "private disk is not web-served" :222. No admin approve/reject test found in Phase 5 files (NOT DETERMINED elsewhere).
- FE: **no wrapper, no caller** (grep `contracts` in src finds only admin mock). `openPrivateFile` exists (client.ts:139) but is not used for contracts. The UI only shows a static "Agreement signed Yes/No" row (student/RentalHistory.tsx:105; owner/ops/shared.tsx:66).

Status:
- Tenant/landlord contracts: **BACKEND READY / FRONTEND SCREEN MISSING**.
- Admin contracts: **BACKEND READY / FRONTEND SCREEN MISSING** (admin console mock has no contract review screen).

## 5. Rent payments

| Endpoint | Route | Rules | Notes |
|---|---|---|---|
| GET /tenant/rent-payments | v1.php:535 | Tenant/RentPaymentController@index:17. filter.rental_id, filter.status, filter.due_from/due_to | ordered due_date asc |
| GET /tenant/rent-payments/{id} | :536 | @show:40 | |
| POST /tenant/rent-payments/{id}/report-paid | :537 | @reportPaid:45. **`paid_at` nullable date, `method` nullable string ≤30 (free text, no enum), `reference` nullable ≤100** (:47-51) | due or overdue → **pending_confirmation**, else 422 (RentPaymentService.php:28-29). Notifies owner `payment.reported` |
| GET /landlord/rent-payments, /{id} | :458-459 | Landlord@index:17 (status, rental_id), @show:36 | owner_id |
| POST /landlord/rent-payments/{id}/confirm | :460 | @confirm:41, **no body** | pending_confirmation → paid only (Service :52-53) |
| POST /landlord/rent-payments/{id}/reject | :461 | @rejectReport:46, **`note` required ≤500** | pending_confirmation → due. Clears paid_at, method and reference (:74-86) |
| PUT/PATCH /landlord/rent-payments/{id} | :462 | @update:53. `due_date` Y-m-d, `amount` decimal regex, `note` (all sometimes) | `due` only, else 422; 422 `invalid_amount` if ≤0 (:139-147) |
| GET /admin/rent-payments, /summary, /{id} | :313-316 | Admin@index:18. Filters status, collected_via_platform, student_id, property_id, due_from/to. summary:49 returns `data[] {currency, paid, outstanding, overdue}` | `payments.view` |
| POST /admin/rent-payments/{id}/record | :318 | @record:70. **`paid_at` req, `method` req ≤30, `reference`, `note`** | `payments.record`. due/overdue/pending_confirmation → paid (:99-100) |
| POST /admin/rent-payments/{id}/mark-platform-collected | :320 | @markPlatformCollected:82 | `payments.record_platform`; paid only |

- RentPaymentResource keys (RentPaymentResource.php:16-37): id, rental_id, kind (rent\|deposit\|fee per migration), period{start,end}, due_date, amount{amount,currency}, status, paid_at, method, reference, collected_via_platform, reported_at, confirmed_at, overdue_at, note, refunded_amount (only when refunds loaded, always on these routes), created_at.
- **Partial payments: do NOT exist in the BE.**
  - There is no paid amount field (no `paid_amount` or `partial` in migrations).
  - Status is all-or-nothing, and confirm/record take no amount.
- Tests:
  - BF happy path :57 (report-paid + confirm); "overdue job marks unpaid past-due payments once" :158; IDOR :113.
  - AA "admin payments: record requires permission and cannot overpay a paid row" :156.
  - **No landlord reject-report or PATCH test found.**

### FE (rent payments)

- Wrappers (lib/api/portal.ts):
  - tenantPayments:81 → student/sync.ts:113.
  - **reportPaid:82 UNUSED**. The student UI says there is no online payment (student/Payments.tsx:161) and offers no "I paid" action.
  - landlordPayments:97 → owner/sync.ts:70.
  - confirmPayment:98 → overlays.tsx:487.
  - **rejectPaymentReport:99 UNUSED.**
  - No wrapper for landlord PATCH, payment show, or admin.
  - Type `ApiRentPayment` omits `refunded_amount`, `period.end` usage, etc. (portal.ts:58-62).
- **Status mapping:**
  - student/sync.ts:38: `pending_confirmation→pending` and `due→pending`. The note text distinguishes them.
  - owner/sync.ts:177: same, with `apiStatus` kept.
  - `cancelled` rows are filtered out (student :148, owner :173).
  - `amountPaid` is synthesised as the full amount if paid, else 0.
  - `receipt: paid` (student :39).
- **PaymentModal (overlays.tsx:454-519) fakes partial payments.**
  - The form collects rental, period, **amount**, paid date, **method** and notes.
  - It only proceeds if a pending_confirmation row exists for that rental and period (:484-485).
  - It then calls `confirmPayment(id)` with **no body** (:487), so amount, date, method and notes are discarded.
  - It also runs a local `mutate` that sets `amountPaid += amount` and **`status = 'partially_paid'`** when short (:488-497), or creates a fake `isDemo: true` row.
  - The toast "Payment recorded · Partially Paid" is unconditional (:504).
  - The reload then overwrites everything with the BE state.
  - The "Amount paid" field and "Remaining for this month" hint (:520-523) are fake.
- Labels: FE PAYMENT_METHOD = cash, bank_transfer, instapay, vodafone_cash, other (lib/portal/labels.ts:43-49). The BE accepts any ≤30-character string, so this is compatible but not enforced.
- Demo tags remain on API-backed screens:
  - student/Payments.tsx:43 "Demo payment records"; :140; :176 "Demo receipt"; :178 receipt download toast "will be available with the backend".
  - owner/Payments.tsx:6 comment "All marked as demo data" and :46 `<DemoTag/>`.
  - owner/Overview.tsx:135 "Demo data"; student/Overview.tsx:147.

Status:
- Tenant list: **PARTIALLY INTEGRATED**.
- Tenant report-paid: **READY TO INTEGRATE** (wrapper exists; no UI; the design text says the owner records payments).
- Tenant show: **READY TO INTEGRATE**.
- Landlord list/confirm: **PARTIALLY INTEGRATED** (PaymentModal fakes amount and partial status).
- Landlord reject-report: **READY TO INTEGRATE** (wrapper, no UI).
- Landlord PATCH schedule: **BACKEND READY / FRONTEND SCREEN MISSING**.
- Admin rent payments (index/summary/show/record/mark-platform-collected): **MOCK ONLY / DISCONNECTED** (admin Money screen is mock: components/admin/screens/Money.tsx:65-66 "all records are mock data"; admin RentPaymentStatus = paid|partially_paid|pending|overdue in lib/admin/types.ts:35).

## 6. Commissions and refunds

| Endpoint | Route | Rules | Notes |
|---|---|---|---|
| GET /tenant/commissions | v1.php:540 | Tenant/CommissionController@index:16, `filter.status` | payer_type=student, payer_id=me |
| GET /landlord/commissions | :463 | Landlord@index:16 | payer_type=owner |
| GET /admin/commissions, /summary, /{id} | :323-326 | Admin@index:18 (status, `payer_type` student\|owner). summary:40 returns `data[] {currency, status, count, amount}` | `commissions.view` |
| POST /admin/commissions/{id}/collect | :328-332 | @collect:61, `note` nullable | `commissions.manage`; due only (CommissionService:150-153) |
| POST …/waive | | @waive:68, **`reason` required** | |
| PATCH /admin/commissions/{id} | | @update:75, **`amount` required** decimal regex, `note` | |
| GET /tenant/refunds | :538 | Tenant/RefundController@index:18 | requested_by=me |
| POST /tenant/rent-payments/{id}/refunds | :539 | @store:34, **`amount` req decimal, `reason` req ≤500** | 201. RefundService::request:22. 422 `refund_not_allowed` (not platform-collected :31, or not paid :34); `invalid_amount` :39; `refund_exceeds_payment` :45 |
| GET /admin/refunds, /{id} | :334-336 | Admin@index:17 | `refunds.view` |
| POST /admin/refunds/{id}/approve | :338-341 | `note` nullable | `refunds.manage`; requested only (:111) |
| POST …/reject | | **`note` required** | |
| POST …/process | | `reference` nullable ≤100 | approved only (:83) |

- CommissionResource keys (:16-28): id, rental_id, payer_type, payer_id, amount{}, status, calculation, due_date, collected_at, collection_note, waived_at, waive_reason, created_at.
- RefundResource keys (:16-25): id, rent_payment_id, amount{}, reason, status, decision_note, decided_at, processed_at, processing_reference, created_at.
- Tests:
  - BF "refunds: only platform-collected payments, cumulative cap, staff permission required" :240; "commissions: none without settings, one row per payer with snapshot, idempotent" :263.
  - AA "refund approve/process lifecycle…" :115; "commissions collect/waive once, permission gated" :141.
- FE: **no wrappers or callers** for commissions or refunds (grep finds only admin mock).
  - Admin mock CommissionStatus = collected|pending|overdue|void|waived (lib/admin/types.ts:37), vs BE due|collected|waived.
  - The admin "Other records" tab says refunds are "not part of the current roadmap" (Money.tsx:~90), which **contradicts** the BE implementing refunds in Phase 5.

Status:
- Tenant/landlord commissions index: **BACKEND READY / FRONTEND SCREEN MISSING**.
- Tenant refunds (index/store): **BACKEND READY / FRONTEND SCREEN MISSING**.
- Admin commissions: **MOCK ONLY / DISCONNECTED** (a screen exists, Money "com" tab, but it runs on mock data with mismatched statuses).
- Admin refunds: **BACKEND READY / FRONTEND SCREEN MISSING** (the tab is a placeholder empty state).

## 7. Dashboards

| Endpoint | Route | Response `data` keys |
|---|---|---|
| GET /tenant/dashboard | v1.php:510 → Tenant/DashboardController:19 | `bookings{pending,accepted,rejected,cancelled,completed}`, `rentals{upcoming,active,ended,cancelled}`, `appointments{upcoming}`, `payments{due,overdue,next:{id,due_date,amount{amount,currency},status}\|null}`, `commissions{due:[{currency,count,amount}]}` (:50-71) |
| GET /landlord/dashboard | :429 → Landlord/DashboardController:22 | `properties{total,by_approval}`, `rentables{unit,room,bed:{total,available,reserved,occupied}}`, `listings{<status>:n}`, `bookings{<status>:n}`, `appointments{upcoming}`, `payments{due,overdue,pending_confirmation}` (:91-101) |
| GET /admin/dashboard | :193 `permission:dashboard.view` → Admin/DashboardController:22 | `users{students,owners}`, `properties{total,by_approval}`, `rentables{…}`, `bookings{…}`, `listings{published,pending_review}`. With `dashboard.financial` it adds `revenue{by_currency:[{currency,collected,count}]}` and `warnings[]` (e.g. `commission_settings_unset`) (:57-92) |

- BE note: landlord dashboard counts bookings by `listing.created_by = user` (Landlord/DashboardController.php:66). Every other landlord scope uses `property.landlord_id`, so the counts can diverge for admin-created listings. Flag for BE owner; not changed.
- Tests: **none**.
- FE: **no caller** of any `/dashboard` endpoint (grep). Overviews compute KPIs client-side from synced lists (student/Overview.tsx, owner/Overview.tsx) and keep "Demo data" tags. The admin overview is fully mock (components/admin/overview/data.ts).

Status:
- Tenant/landlord dashboard: **READY TO INTEGRATE** (screens exist and currently derive from lists).
- Admin dashboard: **MOCK ONLY / DISCONNECTED**.

## 8. Notifications

- Routes:
  - GET /notifications v1.php:146.
  - POST /notifications/read-all :147 (throttle:writes).
  - POST /notifications/{uuid}/read :148-149.
- Controller (NotificationController.php):
  - index:12. `filter.unread` boolean; per_page per ApiResponse (default 20, max 50). Response `data[] {id, type, title, body, data{…rest}, read_at, created_at}` (:20-28). `meta{current_page, per_page, total, last_page, **unread_count**}` (:29-33). **No `links` key.**
  - markRead:37 is scoped to own notifications, 404 otherwise, and returns `{data:{id,read_at}}`.
  - markAllRead:46 returns `{data:{unread_count:0}}`.
  - There is no "mark unread" endpoint.
- Payload: PlatformNotification `toArray` = type, title, body + data (app/Notifications/PlatformNotification.php:24-31). Database channel only.
- Emitted `type` values and data keys:

  | Type | Recipient | Source | Data |
  |---|---|---|---|
  | `booking.created` | owner | BookingService:78-84 | booking_id, listing_id |
  | `booking.accepted`, `booking.rejected` | tenant | :359-365 | booking_id |
  | `booking.cancelled` | tenant | :132, :324 | booking_id |
  | `rental.created` | tenant and owner | :208-209 | rental_id |
  | `rental.started` | tenant | RentalService:30 | rental_id |
  | `rental.ended` | tenant | :47 | rental_id |
  | `rental.cancelled` | tenant and owner | :85-86 | rental_id |
  | `appointment.proposed`, `appointment.confirmed`, `appointment.cancelled` | other party | AppointmentService:69-75, :99-105, :131-137 | appointment_id |
  | `payment.reported` | owner | RentPaymentService:42 | rent_payment_id, rental_id |
  | `payment.confirmed` | student | :64 | rent_payment_id |
  | `payment.report_rejected` | student | :88 | rent_payment_id |
  | `payment.overdue` | student | :182 | rent_payment_id |
  | `refund.approved`, `refund.rejected` | requester | RefundService:122-128 | refund_id |
  | `refund.processed` | requester | :94-96 | refund_id |
  | `system_alert.<key>` | | SystemAlertService:27 | |
  | `broadcast` | | NotificationBroadcastService:154 | broadcast_id |

  - Listing workflow `listing.*` strings are audit actions, **not notifications** (no Notifier in ListingWorkflowService).
  - No contract, commission or maintenance notification is emitted by Notifier. Maintenance may use other paths: NOT DETERMINED, out of scope.
- Tests: BF "notifications are own-only and can be marked read" :183; Api/V1/NotificationManagementTest.php (broadcast/templates/alerts).

### FE (notifications)

- Wrappers (lib/api/portal.ts):
  - fetchNotifications:75 uses `apiAll(..., maxPages=3)`, so **at most 150 notifications**. Unread is counted locally; `meta.unread_count` is ignored.
  - readNotification:76 → owner/Notifications.tsx:37, student/store.ts:106.
  - readAllNotifications:77 → owner/Notifications.tsx:40, student/store.ts:110.
- Student `notifCat` (student/sync.ts:87-94):
  - `payment.overdue` → rent_reminder; other payment.* → payment_update; rental, booking, appointment → rental. OK.
  - **`refund.*`, `broadcast`, `system_alert.*` → system.** Acceptable but there is no refund category.
- Student `notifLink` (:95-103):
  - rent_payment_id → `payments/{id}`; rental_id → `rental-history/{id}`; booking_id → `requests/b-{id}`; appointment_id → `requests/v-{id}`.
  - **`refund_id` and `broadcast_id` give no link.**
  - `booking.created` carries listing_id, but that type goes to owners only.
- Owner categories (owner/sync.ts:206-209):
  - booking|appointment → booking; payment; maintenance; `property|listing` → approval (**no BE emits listing.* notifications**).
  - **`rental.*` and `refund.*` → system.**
  - **`href: null` always**, so owner notifications are not deep-linked.
- Student "Mark as unread" (student/Notifications.tsx:71) is **local-only**. The store ignores unread (store.ts:104-106) and the BE has no endpoint.

Status: **PARTIALLY INTEGRATED**. Real list/read/read-all, but a 150-item cap, ignored unread_count, a local-only mark-unread, no owner deep links, and errors swallowed by `safe()`.

## 9. Consolidated status table

| Capability | Proposed status | Reason |
|---|---|---|
| Tenant booking create | PARTIALLY INTEGRATED | real POST; 2 error codes unmapped; stay_length not sent |
| Tenant booking list | PARTIALLY INTEGRATED | completed→accepted, expired not derived, swallowed errors |
| Tenant booking show | READY TO INTEGRATE | wrapper unused |
| Tenant booking cancel | PARTIALLY INTEGRATED | real; FE hides it for accepted; no reason sent |
| Landlord booking list/accept/reject | PARTIALLY INTEGRATED | private note sent as student-visible response_note; local under_review/notes; optimistic toasts |
| Landlord booking cancel | READY TO INTEGRATE | wrapper exists, no UI action |
| Landlord booking complete → rental | PARTIALLY INTEGRATED | real call plus fake optimistic rental with ignored rent/deposit/bed |
| Admin bookings (6 endpoints) | MOCK ONLY / DISCONNECTED | admin console uses mock AdminDB |
| Tenant appointment propose/list/cancel | PARTIALLY INTEGRATED | completed→accepted, no_show→expired; confirmed can't be cancelled in UI |
| Tenant appointment confirm/show | READY TO INTEGRATE | wrapper (confirm) unused; show has no wrapper |
| Landlord appointment list/confirm/cancel | PARTIALLY INTEGRATED | no proposed_by guard; reject maps to cancel |
| Landlord appointment propose/complete/no-show | BACKEND READY / FRONTEND SCREEN MISSING | no UI |
| Tenant rentals list | PARTIALLY INTEGRATED | agreementSigned hard-coded false; ended→completed |
| Tenant rental show/cancel | BACKEND READY / FRONTEND SCREEN MISSING | no cancel control |
| Landlord rentals list/end/cancel | PARTIALLY INTEGRATED | reason_code hard-coded `owner_cancelled`; local-only edits |
| Rental cancel reason_code vocabulary | BLOCKED BY OWNER DECISION | BE accepts any ≤30-character string; no enum documented |
| Admin rentals | MOCK ONLY / DISCONNECTED | mock |
| Contracts tenant/landlord (index/store/download) | BACKEND READY / FRONTEND SCREEN MISSING | no wrapper/UI |
| Contracts admin (index/download/approve/reject) | BACKEND READY / FRONTEND SCREEN MISSING | no admin review screen |
| Tenant rent payments list | PARTIALLY INTEGRATED | pending_confirmation and due both → pending; demo tags |
| Tenant report-paid / show | READY TO INTEGRATE | wrapper unused (report-paid); no show wrapper |
| Landlord payments list/confirm | PARTIALLY INTEGRATED | PaymentModal fakes amount and partially_paid |
| Landlord payment reject-report | READY TO INTEGRATE | wrapper unused |
| Landlord payment PATCH | BACKEND READY / FRONTEND SCREEN MISSING | no edit-schedule UI |
| Admin rent payments (5) | MOCK ONLY / DISCONNECTED | Money screen mock; partially_paid status not in BE |
| Tenant/landlord commissions index | BACKEND READY / FRONTEND SCREEN MISSING | no screen |
| Admin commissions (6) | MOCK ONLY / DISCONNECTED | mock with pending/overdue/void statuses |
| Tenant refunds index/store | BACKEND READY / FRONTEND SCREEN MISSING | no screen |
| Admin refunds (5) | BACKEND READY / FRONTEND SCREEN MISSING | placeholder tab says "not on roadmap" |
| Tenant/landlord dashboard | READY TO INTEGRATE | overview screens exist, computed locally |
| Admin dashboard | MOCK ONLY / DISCONNECTED | mock overview |
| Notifications list/read/read-all | PARTIALLY INTEGRATED | 150 cap, unread_count ignored, local mark-unread, owner href null |

## 10. Decisions or open questions for the owner

1. Rental cancel `reason_code` allowed values (BE free text).
2. Whether students should get a "report paid" action. It is in the BE, but the FE copy says the owner records payments.
3. The owner "Record payment" UX. The BE has no partial payments and no owner-initiated record; only admin `record` exists. The modal's amount and method fields should be removed or redefined.
4. Whether the owner's "private note" may be sent as the student-visible `response_note`.
5. Screens for contracts, refunds, commissions and appointment close-out. These need approval because they are missing screens.
