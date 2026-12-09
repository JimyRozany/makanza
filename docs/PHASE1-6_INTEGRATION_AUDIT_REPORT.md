# Phase 1–6 Integration Audit — Delivery Report

- **Task:** INTEGRATION-01-PHASE1-6-MAP, revision 2 (audit and documentation only)
- **Date:** 2026-12-07
- **Status:** COMPLETE for the audit scope. Integration itself has not started and is waiting for owner approval.
- **Matrix:** `files/docs/PHASE1-6_FRONTEND_BACKEND_INTEGRATION_MATRIX.md` (91 capabilities)
- **Evidence appendices:** `files/docs/audit/phase1-6/{A,B,C,D}_*.md`

> **Phase 7 has not started and must remain on hold until the owner accepts the Phase 1–6 integration closure report.**

**Change confirmation:**
- No application code, dependency, manifest, lockfile, `.env` or database was touched.
- No new screens were created.
- No INT task was executed.

**Files written in this revision (all documentation):**
- the matrix (rewritten)
- this report
- the four evidence appendices
- short status notes in `AI_PROGRESS.md` and `AI_HANDOFF.md`

---

## 1. What was verified

| Check | How | Result |
|---|---|---|
| Backend route inventory | `php artisan route:list --path=api/v1 --json` (read-only) | 303 routes. Every Phase 1–6 route group is mapped in the matrix. |
| Backend contracts | For every endpoint group: route → controller → Form Request or inline `validate()` → Resource → policy, middleware, scoped binding → service error codes → tests. Each claim carries a file:line reference in the appendices. | Done for all Phase 1–6 groups. Phase 5 uses only inline validation (no Form Request classes). |
| Backend behaviour | `php artisan test --compact` on in-memory SQLite (`phpunit.xml:26-27`), with faked storage. The project database and files were not touched. | **204 tests passed, 1607 assertions** (about 70 s). This verifies the backend contracts that the tests cover. It does not verify the frontend. |
| Frontend type safety | `tsc --noEmit --incremental false -p tsconfig.json`. No build info is written: `tsconfig.tsbuildinfo` mtime was unchanged. | Passed (exit 0). |
| Frontend call paths | Every wrapper in `src/lib/api/*.ts` was traced to the components that call it. Mock, local-only and demo code paths were identified. | Done. See the matrix, the UNUSED markers and X1–X6. |
| Frontend vs backend mismatches | Field names, enum values, status mappings, error codes and limits were compared. | Listed per row. |
| Manual re-verification of key agent findings | Read the code directly. | All six re-checked findings hold: <br>1. `ProfileSetup` regex vs seed universities (`ProfileSetup.tsx:28-30`, `DevDemoDataSeeder.php:193-201`).<br>2. `dynamicParams=false` (`app/[lang]/layout.tsx:10`).<br>3. BE-1 user-scoped support bindings (`AppServiceProvider.php:151-161`, `Admin/SupportCaseController.php:49`).<br>4. Wizard submit errors swallowed vs `property_not_approved` (`create.ts:59`, `ListingWorkflowService.php:279`).<br>5. `display_status` never `available` (`Property.php:98`).<br>6. Owner "private note" sent as `note` (`overlays.tsx:146`) and the landlord dashboard `created_by` scope (`Landlord/DashboardController.php:66`). |
| Documentation paths | `find` over the workspace, excluding vendor, node_modules, .git and .next. | See D-H. `DECISIONS_AND_OPEN_QUESTIONS.md` **exists** at `files/DECISIONS_AND_OPEN_QUESTIONS.md`. The earlier report wrongly said it was missing; it is now corrected. |

## 2. What could not be verified, and why

| Item | Reason |
|---|---|
| Any row as **INTEGRATED AND VERIFIED** | The frontend has no test runner (`package.json` scripts: dev, build, start, typecheck). No browser or live-API pass was run, because it would need a running API with a seeded database. Running `migrate:fresh --seed` or creating sessions and records would change project data, which this task forbids. So no row could be marked verified. |
| Real HTTP round-trip (CORS, Sanctum stateful domains, cookies) | These are configured in `.env`, which was deliberately not read. |
| `npm run build` | Not run, because it writes `.next/`. Typecheck was run instead. The owner has previously reported that the build succeeds. |
| MySQL-specific behaviour | Tests ran on SQLite only. |
| Whether the wizard's sample photos meet the 800×600 minimum | Needs a runtime check. |
| Whether an assign control fits the owner Maintenance design | A design question, not a code question. |
| Backend behaviours that no test covers | See the "Backend test gaps" list in matrix §1. These were read statically only. |

## 3. Key findings, in brief
1. **Student and owner portals are genuinely API-backed, but have significant defects:**
   - failures shown as empty data (X1)
   - success shown regardless of the result (X2)
   - local-only edits (X3)
   - silent caps (X4)
2. **Flows that are effectively broken today, although the code is wired:**
   - **Student profile save** never succeeds: university matching fails, and the Profile page never sends PUT. Booking needs a complete profile.
   - **Listing submission** after a property is approved cannot be done from the UI.
   - **Owner "record payment"** fakes partial payments.
   - **Email links** for reset and verification return 404.
   - **Public search** ignores every backend filter and hides listings outside a 1000–15000 price window.
3. **The admin console is entirely mock**, and its data models diverge from the backend enums.
4. **Six backend defects or risks (BE-1 to BE-6)** and a list of untested backend paths. BE-1 (admin support case show/download returns 404 for non-party staff) has been confirmed.

## 4. Owner decisions

Each decision lists the problem, what it affects, the options with their impact, and a technical recommendation. **No decision has been taken.**

### D-A: Which admin screens belong to Stage A?
- **Problem:** the roadmap contradicts itself.
  - Phase 6 Stage AC (`IMPLEMENTATION_PLAN.md:149,152`) requires an admin moderation queue and admin maintenance/support screens.
  - Item 5.9 (`:131`) says admin UI was added, but in the experimental site.
  - Item 6.2 (`:140`) says "Admin screens belong to 7.3".
  - Item 7.3 (`:160`) lists every admin screen as Phase 7.
  - The target admin console is 100% mock and has no API client (X6).
- **Affected:**
  - `lib/admin/*`, `components/admin/**`, `app/[lang]/admin/**`
  - matrix rows 3.14–3.21, 5.07, 5.15, 5.17, 5.23, 5.25, 5.27, 5.29, 6.06, 6.11, 6.16, 6.18
- **Options:**
  1. **Defer all admin work to Stage D (7.3).** Stage A stays smaller and finishes sooner. The cost is that Phase 6 Stage AC stays formally unmet, and the closure report must record that deviation.
  2. **Pull in only what Phase 6 Stage AC names:** reviews moderation, maintenance, support, and the abuse-report queue. This meets the Phase 6 AC literally. It needs a minimal admin API layer plus mapping the mock models onto backend enums for those 3–4 screens (moderate effort). Support must wait for BE-1/BE-2.
  3. **Integrate every admin screen that has a Phase 1–6 backend:** properties/listings moderation, catalogs, bookings, rentals, payments, commissions, settings, audit. This is the largest scope, overlaps Phase 7.3/7.7, and delays Stage B closure.
- **Recommendation:** option 2. It follows the explicit Phase 6 acceptance criteria, keeps the 7.3 boundary for everything else, and limits the admin API layer to a small, reusable start.

### D-B: Email verification and password reset UX
- **Problem:**
  - The backend emails `{FRONTEND_URL}/reset-password?token&email` and `/verify-email?id&hash&expires&signature` (`AppServiceProvider.php:76-101`). Neither has a locale segment.
  - The target frontend serves only `/[lang]/*` with `dynamicParams=false`, so both links return 404.
  - The existing `/[lang]/verify` screen is a fake 6-digit **phone OTP** (`Verify.tsx`).
  - There is no phone or SMS verification backend in any phase.
- **Affected:**
  - `AppServiceProvider.php` (link format), `Verify.tsx`, `lib/api/auth.ts:50-53`, `next.config.ts`
  - rows 2.10, 2.11, 2.12, X.02
- **Options:**
  1. **Keep the backend links. Add frontend redirects** `/reset-password` → `/{lang}/reset-password` and `/verify-email` → `/{lang}/verify-email` in `next.config.ts`, plus two pages. Repurpose `/verify` as "check your email / resend". No backend change. Needs approval for new pages.
  2. **Change the backend link builder** to include the user's locale, plus two pages under `/[lang]/`. This is a backend change, and `EmailLinksTest` must be updated.
  3. **Keep the phone OTP** design. This needs a new backend capability (an SMS provider; Q11 is still undecided) and is out of Phase 1–6 scope.
- **Recommendation:** option 1. It needs no backend change and keeps D57 locale routing. The OTP screen should be replaced by email-link copy, or hidden.

### D-C: Commission visibility
- **Problem:** the decisions file and the UI copy contradict each other.
  - Q1 is answered as commission-based revenue, and D33 defines a commission ledger. Q18 (who pays, how much) is still open, so no commission is generated until the settings are filled.
  - The target UI states that "MAKANZA doesn't take commission" (`student/Payments.tsx:42`, `owner/Payments.tsx:45`).
  - `GET /tenant/commissions` and `GET /landlord/commissions` exist but have no screen.
- **Affected:** row 5.24; the Payments screens' copy.
- **Options:**
  1. **Show commissions** on the student and owner Payments screens. Copy must change. The commission lists stay empty until Q18 settings are filled.
  2. **Hide them for now.** Correct the copy so it doesn't deny commissions, and revisit when Q18 is decided.
  3. **Keep the current copy.** This contradicts D33 and leaves the users misinformed.
- **Recommendation:** option 2 now (fix the misleading copy). Show commissions once Q18 values are set.

### D-D: Owner-initiated messaging and demo "send message" buttons
- **Problem:**
  - The backend allows only students to open conversations (`role:tenant`, v1.php:153; `API_SPECIFICATION.md:350`).
  - The UI has owner → student "send message" modals (`overlays.tsx:221`, `owner/Maintenance.tsx:209`) and a student → landlord modal (`student/home/landlord.tsx:57`). All three are demo toasts.
- **Affected:** row 6.03; also 6.02.
- **Options:**
  1. **Remove or hide the owner modals.** The student modal reuses `POST /conversations` when a listing is known (rental → listing).
  2. **Owner modals open an existing conversation** with the student, through the inbox once it exists (D-F), and are disabled when no conversation exists. This needs a mapping from student to conversation.
  3. **A backend change** to let owners open conversations. That changes D10/6.1 and is a new business rule.
- **Recommendation:** option 1 now. Move to option 2 when the inbox screen is approved.

### D-E: One unit per property
- **Problem:**
  - The backend supports any number of units per property (D25; no limit in `SaveUnitRequest`/`UnitController`).
  - The frontend models exactly one: `lib/owner/sync.ts:60-61,84-89` picks `units.find(active) ?? units[0]`, and `create.ts:25` creates one.
  - As a result, other units, their rooms and beds, and their bookings and rentals are hidden or mapped with an empty property id.
- **Affected:**
  - `lib/owner/sync.ts`, `lib/owner/create.ts`, `components/owner/props/*`
  - rows 3.08, 3.09; owner-side 5.x mapping
- **Options:**
  1. **Make single-unit an explicit product rule.** The frontend still must not hide data that exists. Show a warning when more than one unit exists, and block creating extra units in the UI. Small change.
  2. **Extend the owner UI** to list and manage multiple units per property. This needs design work, possibly new UI (D-F).
- **Recommendation:** option 1 for Stage A, with a recorded decision. Choose option 2 only if multi-unit buildings are a launch need.

### D-F: Approval to create missing screens
- **Problem:** CLAUDE.md forbids new screens without approval. These capabilities have a backend but no target screen:
  - reset-password and verify-email pages (2.10, 2.11)
  - messaging inbox and thread (6.02)
  - review form on rental detail (6.07)
  - user support cases (6.17)
  - abuse-report action (6.05)
  - contracts section (5.16)
  - refunds (5.26)
  - payment schedule edit (5.22)
  - owner viewing propose and close-out (5.11)
  - location, university and category pages (4.01)
  - admin screens not covered by D-A
- **Options:** approve all; approve a subset; defer all.
- **Recommendation:** approve, in this order:
  1. reset and verify pages (they unblock account flows)
  2. inbox and thread (Stage 6A AC)
  3. review form (Stage 6B AC)
  4. user support (Stage 6C AC)
  5. contracts section
  6. abuse-report action

  The rest can be deferred. Each new screen should reuse existing components and the Figma visual language.

### D-G: Frontend features with no planned backend
- **Problem:** these surfaces imply capabilities that do not exist in any phase:
  - roommates (X.01)
  - phone verification (X.02)
  - owner review replies (6.10)
  - receipts and data export (X.04)
  - maintenance priority (X.05)
  - "mark unread"
  - "request permanent deletion" (`usePropActions.tsx:80`)
- **Options:**
  1. **Hide them** until planned.
  2. **Keep them, but clearly labelled demo** (current behaviour is inconsistent).
  3. **Add them to the roadmap** as new backend work (a scope change).
- **Recommendation:** option 1 for any action that pretends to persist (reply, priority, mark unread, delete request, receipts). Option 2 is acceptable for read-only placeholders (roommates). That keeps the CLAUDE.md rule "do not fake persistence".

### D-H: Documentation paths and stale documents
- **Problem (verified with `find`):**
  - Root `CLAUDE.md` and the task file reference `files/docs/docs/*.md` and `files/docs/DECISIONS_AND_OPEN_QUESTIONS.md`.
  - The actual locations are:
    - `files/docs/*.md` (no nested `docs/`)
    - `files/DECISIONS_AND_OPEN_QUESTIONS.md`
    - `files/GAP_ANALYSIS.md`
    - `files/README.md`
  - `IMPLEMENTATION_PLAN.md` uses `docs/...` relative to `files/`.
  - `MAKANZA_INTEGRATION_MAP.md` also says `files/docs/docs`.
  - Stale content:
    - `AI_CONTEXT.md` says Phase 6 is in progress.
    - The `AI_HANDOFF.md` header says 6.7 is awaiting verification, while the same file says it is closed.
    - Copies of the setup pack exist in `/home/mohamed/Projects/Makanza/space/`.
- **Options:**
  1. Fix the paths in `CLAUDE.md`, the integration map, the task file, and the stale headers.
  2. Move the files into a `files/docs/docs/` layout to match `CLAUDE.md`. This breaks the relative links in `IMPLEMENTATION_PLAN.md`.
- **Recommendation:** option 1. It is a docs-only edit, and the owner must approve editing `CLAUDE.md`.

### D-I: Notes labelled "private" or "internal" that the backend shares
- **Problem:**
  - The owner booking drawer labels the field "Private note (only you see this)" (`overlays.tsx:146`), but Accept/Reject send it as `note`. The backend stores it as `response_note`, which the student sees.
  - Owner maintenance notes are labelled "internal" (`lib/owner/sync.ts:187`), but backend maintenance comments are visible to the student. The backend has no internal maintenance notes.
- **Options:**
  1. **Relabel both as "message to the student"** (sent).
  2. **Do not send the private note** (keep it local, which is lost on reload), and add a separate "reply to student" field.
  3. **A backend change** to add owner-private notes (a new field, outside scope).
- **Recommendation:** option 1. It is honest and needs no backend change.

### D-J: Rental cancel `reason_code` vocabulary
- **Problem:**
  - Tenant, landlord and admin cancel all require `reason_code`, which is free text of up to 30 characters with no defined values (`Tenant/RentalController.php:44`, `Landlord:49`, `Admin:58`).
  - The frontend hard-codes `'owner_cancelled'`. Booking cancel codes are fixed by the backend.
- **Options:**
  1. The owner defines a short list, for example `student_request`, `owner_request`, `payment_issue`, `other` + note. The frontend offers it; the backend accepts it as-is (no backend change).
  2. Additionally make it a backend enum (a backend change plus tests).
  3. Keep one fixed code per role.
- **Recommendation:** option 1, recorded in `DECISIONS_AND_OPEN_QUESTIONS.md`. Consider option 2 later.

### D-K: Payment recording flow
- **Problem:**
  - Per D32, the backend models payments as record-keeping:
    - the student reports a payment (`report-paid`)
    - the owner confirms or rejects it
    - admin `record` exists with `payments.record`
    - there are **no partial payments**, and the owner has no direct "record" endpoint
  - The target UI says the owner records payments.
  - The owner "Record payment" modal collects amount, date and method, then discards them and fakes `partially_paid`.
  - The student has no report action.
  - Without a report from the student, the owner can never confirm anything.
- **Affected:** rows 5.19, 5.20, 5.21; `overlays.tsx:454-519`, `student/Payments.tsx`.
- **Options:**
  1. **Follow the backend flow:** a student "I've paid" action (method, reference, date), and owner confirm/reject in the Payments screen. Remove the amount field and partial status from the modal. No backend change.
  2. **Add an owner-side record endpoint and partial payments.** This is a new backend business rule (it changes D32 and the 5.6 state machine) and is out of Phase 1–6 scope.
  3. Owner records only through admin. Not practical.
- **Recommendation:** option 1.

### D-L: Maintenance categories and priority
- **Problem:**
  - The backend validates `category` only if the `maintenance.categories` setting is set; the default is null (`SettingsRegistry.php:64`). So any string is accepted.
  - The frontend has a fixed list (`student/sync.ts:69`).
  - Priority exists only in the frontend.
- **Options:**
  1. An admin sets `maintenance.categories` to the frontend list `electricity, plumbing, furniture, ac, internet, cleaning, other`. This is a configuration value, not code. Hide priority.
  2. Leave categories unset, and keep priority as a demo.
  3. A backend change to add a priority field.
- **Recommendation:** option 1. Priority stays hidden unless it is approved as a future backend feature.

### D-M: Backend defect fixes BE-1 to BE-6 and missing tests
- **Problem:**
  - BE-1: admin support show/download returns 404 for staff who are not a party to the case (confirmed).
  - BE-2: admin support write routes rely only on service checks; parties can use the admin routes; an id-existence oracle; no negative tests.
  - BE-3: landlord dashboard booking scope.
  - BE-4: `display_status` is never `available`.
  - BE-5: owner can resume a listing an admin suspended.
  - BE-6: abort envelope in abuse-report transitions.
  - Plus the untested paths listed in matrix §1.
- **Options:**
  1. Approve small backend fix tasks. These are Phase 1–6 corrections, not Phase 7. Each comes with a regression test.
  2. Defer them to Phase 9 hardening.
- **Recommendation:** option 1, ordered as:
  1. BE-1 and BE-2 (security and functionality; they block admin support)
  2. BE-3
  3. BE-5
  4. BE-4 and BE-6 (behaviour clarifications; BE-4 needs the owner to state the intended `available` rule, which this audit did not invent)

### D-N: Frontend verification standard
- **Problem:** with no frontend test runner, "verified" can only mean a recorded manual check against the real API. Adding Vitest or Playwright is a new dependency, which needs approval.
- **Options:**
  1. **Manual verification checklist per module.** The run is recorded in `AI_PROGRESS.md` and in the matrix: steps, account, result, date.
  2. **Approve a frontend test runner** (Vitest for the mapping and sync layer, and/or Playwright for E2E against a seeded local API).
- **Recommendation:** option 1 immediately, and consider option 2 for the sync and mapping layer. That is where most defects live, and it is cheap to unit-test.

## 5. Proposed execution order (after the decisions)

Tasks are small, one module each.
- **Group 0** needs no decision and could start on approval.
- **Groups 1–3** depend on the decisions shown.

| Order | Task | Rows | Needs |
|---|---|---|---|
| 0.1 | **INT-01: honest errors and results.** Remove `safe()` empty fallbacks and add an error state. `fetchListing` must tell 404 apart from other failures. Surface favorites, reviews and profile load errors. Stop the unconditional success toasts and the swallowed upload/submit errors. | X1, X2, 3.13 | — |
| 0.2 | **INT-02: student profile save.** University select from the API, faculty select from `/faculties`, PUT from the profile page and from setup, show `is_complete`. | 3.02, 3.03, 3.06 | — |
| 0.3 | **INT-03: owner listing and hierarchy persistence.** Submit after approval, no 422 on `pending_review` edits, persist Availability tab fields through `PATCH` listing, room update and restore, unit, property and listing archive/restore, show real backend errors. | 3.07, 3.09, 3.11 | — |
| 0.4 | **INT-04: bookings and viewings actions.** Tenant detail, cancel of accepted bookings and confirmed viewings, landlord cancel, tenant confirm of owner-proposed viewings, `proposed_by` guard, status mapping (completed, expired, no_show), the two missing error codes. | 5.02–5.05, 5.08–5.10 | — |
| 0.5 | **INT-05: maintenance gaps.** `room_id`/`bed_id`, attachment list and download, owner assign and attachments, file type and size hints, no fabricated `'Resolved'` note. | 6.12–6.15 | (D-L for categories) |
| 0.6 | **INT-06: notifications.** `unread_count`, pagination, owner deep links, categories. | 5.30 | — |
| 0.7 | **INT-07: search on server filters.** Send backend filters, sort and pagination. Remove the default price window and the hard-coded university/area values. | 3.12 | — |
| 0.8 | **INT-08: images.** Correct hints, alt-text PATCH, wizard copy. Remove the dead `uploadLocalDemo` function. | 3.10 | — |
| 0.9 | **INT-09: dashboards** (after the BE-3 fix if approved). | 5.28 | D-M |
| 0.10 | **INT-10: labels.** Remove "demo"/"sample" tags from live screens (copy only). | X5 | — |
| 1.1 | Payments flow: report-paid, confirm/reject, remove the fake partial payments. | 5.19–5.21 | D-K |
| 1.2 | Note labels for bookings and maintenance. | 5.04, 6.14 | D-I |
| 1.3 | Rental cancel (tenant) and reason codes (landlord). | 5.13, 5.14 | D-J |
| 1.4 | Commission copy and visibility. | 5.24 | D-C |
| 1.5 | Message modals. | 6.03 | D-D |
| 1.6 | Multi-unit warning or management. | 3.08 | D-E |
| 1.7 | Hide unplanned features. | 6.10, X.01–X.05 | D-G |
| 2.1 | Backend fixes BE-1/BE-2, then BE-3, BE-5, BE-4/BE-6, plus missing backend tests. | — | D-M |
| 2.2 | Reset-password and verify-email pages and redirects. | 2.10–2.12 | D-B, D-F |
| 2.3 | New screens in the approved order (inbox, review form, user support, contracts, abuse report, …). | 6.02, 6.07, 6.17, 5.16, 6.05, … | D-F |
| 3.1 | Admin API layer and the approved admin screens (support only after 2.1). | per D-A | D-A, D-M |
| 4 | Stage B closure report, then owner acceptance. | all | — |

## 6. Tests required per group

Every frontend task in every group needs:
- typecheck: `./node_modules/.bin/tsc --noEmit --incremental false`
- `npm run build`, run by the owner or with approval, since it writes `.next`
- a recorded manual pass against a seeded local API (D-N), covering:
  - the happy path
  - 422 field errors
  - 401/403/404
  - 409 where relevant
  - empty state vs error state
  - Arabic RTL
  - reload to confirm persistence

| Group | Backend tests to run (all exist; currently green) | Backend tests to add (needs D-M approval) | Frontend manual checks |
|---|---|---|---|
| Auth and profile (2.x, 3.06) | `AuthTest`, `EmailLinksTest`, `RolesAndPermissionsNegativeScenariosTest`, `StudentProfileTest` | `account_pending`, `account_blocked`, `POST /reset-password` | Login per role (Phase 2 open item); pending user sees an explicit state; profile save survives reload; reset and verify links open real pages (after D-B) |
| Catalogs and search (3.01–3.05, 3.12–3.13) | `CatalogPublicTest`, `UniversitiesTest`, `NearbyPlacesTest`, `PublicListingSearchTest` | `GET /listings/{slug}/reviews` | Each search filter maps to the API query; a listing outside 1000–15000 appears; an API outage shows the error state rather than 404 |
| Owner properties and listings (3.07–3.11) | `PropertyManagementTest`, `PropertyAuthorizationTest`, `PropertyImageTest`, `PropertyImageAuthorizationTest`, `ImageProcessingUnavailableTest`, `ListingWorkflowTest` | landlord resubmit, room/bed CRUD, unit `rental_mode_conflict` | Wizard → admin approval (via API/tinker by the owner) → submit → published; images uploaded and ordered; edits persist after reload |
| Bookings, viewings, rentals (5.01–5.15) | `Phase5BookingFlowTest`, `Phase5AppointmentAdminTest` | tenant rental cancel | Full flow: book → accept → complete → rental. Duplicate gives 409. Viewing propose/confirm by the other party. Cancel rules per status. |
| Payments, commissions, refunds, contracts (5.16–5.27) | `Phase5BookingFlowTest`, `Phase5AppointmentAdminTest` | landlord reject-report and PATCH, admin contract approve/reject | Report-paid → confirm/reject (after D-K); no fake partial state |
| Dashboards (5.28–5.29) | — | all three dashboard endpoints (+ BE-3 regression) | Overview numbers equal the API |
| Notifications (5.30, 6.19–6.20) | `NotificationManagementTest`, `Phase5BookingFlowTest` | — | `unread_count` badge, read/read-all, deep links |
| Messaging (6.01–6.03) | `ConversationMessageTest` | — | Contact owner creates or reuses a conversation; inbox (after D-F) |
| Reviews and abuse reports (6.05–6.11) | `ReviewTest`, `AbuseReportTest` | — | Review eligibility (active/ended rental); 409 duplicate |
| Maintenance (6.12–6.16) | `MaintenanceRequestTest` | attachment upload/download, admin assign | Create with room/bed; attachment visible and downloadable; transitions |
| Support (6.17–6.18) | `SupportCaseTest` | admin show/index/download (BE-1); negative tests on the 4 admin write routes (BE-2); attachments | After the BE fixes and D-F/D-A |
| Device tokens (6.04) | `DeviceTokenTest` | — | none (mobile) |

## 7. Next action

The owner reviews the matrix and this report, then decides D-A to D-N, at minimum D-K, D-I, D-J and D-M for the early groups. Then only the first approved task is executed. The recommended first task is **INT-01**, which needs no decision. Phase 7 stays on hold.
