# Phase 1–6 integration — Stage B closure report

- **Date:** 2026-12-08
- **Task:** 4 (audit report §5) — Stage B closure report, then owner acceptance.
- **Sources:** `PHASE1-6_FRONTEND_BACKEND_INTEGRATION_MATRIX.md` (row notes are the evidence), `PHASE1-6_INTEGRATION_AUDIT_REPORT.md`, `AI_PROGRESS.md`, `AI_HANDOFF.md`, `../DECISIONS_AND_OPEN_QUESTIONS.md` (D59–D71).
- **Status of this report:** **ACCEPTED by the owner 2026-12-09 (D76)** after the closure pass (D72). Phase 7 (Stage C) may start; PD1/PD2 still need owner approval.

## 1. Verdict

All Stage A tasks in the execution order (INT-01 to INT-11, 1.1–1.7, 2.1–2.3, 3.1) are done in code. Every one of the 91 rows now has a documented status and a closure disposition (§3).

The strict definition in matrix §9 is **not met yet**:
1. **No row is INTEGRATED AND VERIFIED.** Almost every task was checked with typecheck, backend tests and, for some, real API calls, but almost none had a recorded browser check. The verification standard itself is still open (**D-N**).
2. **Three decisions are still open:** D-H (doc paths), D-L (maintenance categories/priority), D-N (verification standard). D-F is only partly decided.
3. **Some known gaps remain inside rows marked PARTIALLY INTEGRATED** (§4). None of them shows fake data as saved, but several are correctness or honesty issues.

So the owner can either accept now with these deviations recorded, or ask for a short closure pass first (§6).

## 2. Status count (recounted 2026-12-08 from the matrix rows)

The matrix §1 table is from the first audit and is stale; this is the current count.

| Status | Ph 2 | Ph 3 | Ph 4 | Ph 5 | Ph 6 | FE-only (X) | Total |
|---|---|---|---|---|---|---|---|
| INTEGRATED AND VERIFIED | 0 | 0 | 0 | 0 | 0 | 0 | **0** |
| PARTIALLY INTEGRATED | 12 | 11 | 0 | 21 | 16 | 0 | **60** |
| READY TO INTEGRATE | 0 | 1 (3.04) | 0 | 1 (5.28) | 0 | 0 | **2** |
| MOCK ONLY / DISCONNECTED | 0 | 6 | 0 | 5 | 1 | 0 | **12** |
| BACKEND READY / FRONTEND SCREEN MISSING | 1 | 3 | 1 | 2 | 2 | 0 | **9** |
| WAITING FOR BACKEND PHASE | 1 | 0 | 0 | 0 | 1 | 5 (X.01–X.05) | **7** |
| BLOCKED BY OWNER DECISION | 0 | 0 | 0 | 1 (5.24) | 0 | 0 | **1** |
| **Total** | 14 | 21 | 1 | 30 | 20 | 5 | **91** |

Two statuses are out of date in the matrix and are corrected by disposition below: **5.28** was wired by INT-09 (now partially integrated), and **5.24** was decided by D64 (deferred, no UI now).

## 3. Closure disposition of every row

| Disposition | Rows | Basis |
|---|---|---|
| **A. Integrated in code — waiting for a recorded check** | 2.01–2.12, 3.01–3.03, 3.06–3.13, 5.01–5.06, 5.08–5.14, 5.16, 5.18–5.22, 5.26, 5.28, 5.30, 6.01–6.03, 6.05–6.09, 6.11–6.18 (61 rows) | INT-01…INT-11, 1.x, 2.x, 3.1. Known gaps inside some rows: §4. |
| **B. Deferred to Stage D (roadmap 7.3/7.7) — admin** | 3.14–3.21, 5.07, 5.15, 5.17, 5.23, 5.25, 5.27, 5.29 (D71); 6.19, 6.20 (plan 6.2 → 7.3) (17 rows) | Screens stay visible with their mock/demo labels (D71). |
| **C. Deferred by owner decision** | 5.24 commissions (D64: free at launch, no commission UI); 3.04 currencies (D14: EGP only; low priority) | 5.24: decided. 3.04: proposed deferral, owner to confirm. |
| **D. No web screen needed** | 2.13 mobile token, 6.04 device tokens | D2/D3, mobile phase 6.3. |
| **E. Screen missing — needs owner approval (D-F) or deferral** | 3.05 other public catalogs; 4.01 location/university/category pages | Phase 4 pages existed only in the experimental site. |
| **F. Waiting for backend / future request** | 2.14 landlord public profile (open Phase 2 backend item); 6.10 owner review reply (FR-1); X.01 roommates (FR-2); X.02 phone SMS (FR-3); X.03 admin analytics/users/revenue/content/marketing (Phases 7–8); X.04 exports (7.4) / receipts (FR-4) | D67; roadmap. All shown as "Not available yet" or with mock labels. |
| **G. Waiting for decision D-L** | X.05 maintenance priority (frontend-only field; hidden in admin since 3.1) | D-L. |

## 4. Known gaps still inside "integrated in code" rows

Checked against the code on 2026-12-08 where marked ✔; the rest are from the row notes and were not re-checked.

| # | Row | Gap | Kind |
|---|---|---|---|
| G1 | 3.01 | ✔ The owner wizard matches property type and location by regex and **silently falls back to the first entry** (`lib/owner/create.ts:15,17`), so a property can be saved with the wrong `property_type_id` / `location_id`. | Correctness — recommended fix |
| G2 | 2.04 | ✔ Any `/me` error (network, 5xx) turns the user into a guest (`AppProvider.tsx` `.catch(() => setUser(null))`). | Honest errors (X1 rule) — recommended fix |
| G3 | 2.02 | Login: suspended/blocked are handled ✔; `account_pending` after login is handled only by the dashboards (INT-01). Other errors may still read as "wrong password". | Honest errors — check |
| G4 | 5.06 | "Record rental" adds an optimistic rental using rent, deposit and bed values the backend ignores (audit note, not re-checked). | Local data shown as saved — recommended fix |
| G5 | 5.12 | ✔ `agreementSigned` is hard-coded `false`; `ended` shows as completed (`student/sync.ts:26`). Contracts (5.16) now exist, so the static row is misleading. | Label — recommended fix |
| G6 | 5.18 | `due` and `pending_confirmation` share the "pending" pill; the detail note explains it ✔. | Label — minor |
| G7 | 6.08, 6.09 | Public/owner review lists: errors hide the section or are swallowed; only 10 reviews per listing load. | Honest errors + silent cap (X1, X4) — recommended fix |
| G8 | X4 | Silent caps: `apiAll` 500 rows, home page / "similar places" 250 listings, notifications page size 50 with "load older". | Silent cap — document or show "more" |
| G9 | X3 | Local-only edits still on screen: property type / phone / Arabic name (3.07), student email / Arabic name / address / emergency contact (2.07), rental drawer dates/rent/notes (5.14). Some are labelled "not saved", not all were re-checked. | Local data — check labels |
| G10 | 6.01 | After "Contact owner" nothing links to the new thread, although the inbox (6.02) now exists. | Small UX — optional |
| G11 | 3.13 | Listing detail shows only the cover image (the public resource has no gallery). | Backend contract limit — accept |
| G12 | various | Sub-features with no screen (need D-F approval or deferral): owner → student review (6.07); report entry for `property`/`user` targets (6.05); owner maintenance assign (6.15, also no staff list endpoint); support `category` / `against_user_id` (6.17); room/bed restore, unit archive, listing archive (3.09, 3.11); booking `stay_length_periods` field (5.02); `commissions.due` and `appointments.upcoming` dashboard keys (5.28). | Missing screens — defer recommended |
| G13 | 6.16, 6.18 | Admin assign is "to me" only (no Phase 1–6 staff list endpoint); property/review targets show as `#id` (resources carry no names). | Backend contract limit — accept |
| G14 | 6.09 | Found in 4a: the owner portal reads reviews through the public `GET /listings/{slug}/reviews`, which returns **404 for a published listing that is not publicly visible** (e.g. its unit is rented). The portal shows "Some data could not be loaded: reviews" (dev DB: the Maadi listing). **4b: the banner shows on every one of the 16 owner pages.** Pre-existing; there is no owner reviews endpoint in Phases 1–6. **Owner decision (2026-12-09): treat a 404 for such a listing as "no public reviews".** `lib/owner/sync.ts` now maps only `ApiError` 404 from that call to an empty list; every other error is still recorded and shown. Rechecked: the endpoint still returns 404 for the Maadi listing, and the owner overview and reviews pages load with no banner (reviews: "No reviews yet"); tsc passes. | **Fixed (frontend)** — an owner reviews endpoint stays a later-phase option |
| G15 | 2.03 | Found in 4b: `POST /logout` returned **500 for every cookie (SPA) session** (`TransientToken::delete()` does not exist), so "Sign out" left the server session alive while the UI showed a guest. **Fixed** (backend): only a `PersonalAccessToken` is deleted; the session is always ended. New test `AuthTest` "logout of a cookie (SPA) session…". Live: logout 204, then `/me` 401. | Fixed 2026-12-09 |
| G16 | D71 | Found in 4b: admin Admins & permissions, System settings and Revenue used mock data without the D71 mock label (Settings even implied saving). **Fixed:** `MockTag` added ("Mock settings · not saved to the API" on Settings). | Fixed 2026-12-09 |
| G17 | 4.x | Search page heading is the fixed "Places to stay in Beni Suef" while the dev data is Cairo/Giza/Faiyum; admin overview greets the mock name "Mostafa" (page is labelled mock). | Label — minor |

### 4a closure fixes (2026-12-09)

| Gap | Fix | Files |
|---|---|---|
| G1 | The wizard's area field lists the API's active locations (`/locations`, non-country, "City — District"); the location id is required (step validation and draft save). No silent first-type/first-location fallback: an unmatched type or location stops the save with a clear message. | `components/owner/wizard/Steps.tsx`, `wizard/store.ts`, `NewProperty.tsx`, `lib/owner/create.ts` |
| G2 | `/me` on start-up: only 401 means guest. Other failures set `sessionError`; RoleGate (and so every portal) shows "We could not check your sign-in — Try again" instead of the sign-in card. `refreshUser` keeps the user on non-401 errors. | `components/providers/AppProvider.tsx`, `dashboard/RoleGate.tsx`, `account/VerifyEmail.tsx` |
| G4 | "Record rental" no longer adds an optimistic local rental or changes the bed locally; it waits for `POST /landlord/bookings/{id}/complete`, reloads, then closes. Rent and deposit fields are read-only, with a hint that the API takes them from the listing. | `components/owner/ops/overlays.tsx` |
| G5 | The static "Agreement signed" row is removed from the student and owner rental views (the rental resource has no agreement field; owner was hard-coded "Yes", student "No"). `RENTAL_STATUS.completed` (API `ended`) is labelled "Ended" / "منتهي". | `components/student/RentalHistory.tsx`, `components/owner/ops/shared.tsx`, `lib/portal/labels.ts`, `lib/student/sync.ts` (comment) |
| G7 | Public listing page: when `meta.count` exceeds the first 10, a "Show all N reviews" button loads every page (up to 500). The owner portal loads every page for **each** published listing (before: the first 10 of one listing per property), dedupes by review id; failures stay in the portal's LoadState. | `lib/api/listings.ts`, `components/property/PropertyView.tsx`, `lib/owner/sync.ts` |
| D74 | Priority hidden in student (list filter, column, form, detail) and owner (filter chips, card pill, drawer select, sort) maintenance. `maintenance.categories` set on the **dev DB** via `PUT /admin/settings` (admin) to `electricity, plumbing, furniture, ac, internet, cleaning, other`; verified: a student POST with `roof` → 422 "category not configured". Production needs the same setting (owner/admin step; the admin settings screen is still mock). | `components/student/Maintenance.tsx`, `components/owner/Maintenance.tsx` |

Checks: `npx tsc --noEmit` exit 0; `npm run build` exit 0. Browser (landlord): wizard area list shows the 7 API locations, an empty area blocks "Continue" with "Choose the area."; owner maintenance shows no priority. **Not run:** G2 (needs a failing `/me`), G4 (no accepted booking to complete in the dev DB), G7 "Show all" (no publicly visible listing with reviews in the dev DB); full property save through the wizard. No backend code changed (backend suite not re-run).

## 5. Tests and checks recorded

| Check | Result | When |
|---|---|---|
| Backend full suite `php artisan test` | **Passed** — 223 tests, 1780 assertions | 2026-12-08 |
| Frontend `npx tsc --noEmit` | **Passed** (exit 0) | 2026-12-08 |
| Frontend `npm run build` | **Passed** (exit 0, no errors or warnings; first recorded production build) | 2026-12-08 |
| Real API checks (SPA cookie login) | Recorded for 3.1 admin routes (200/403/422 paths) in `AI_HANDOFF.md`; earlier tasks recorded backend feature tests only | 2026-12-07 |
| Browser checks | Recorded only for 3.1 (admin reviews, maintenance, reports, support lists; review and maintenance drawers). **Every other row: not run** ("Not yet checked in the browser" in its note) | 2026-12-07 |
| Frontend automated tests | None exist (no runner; D-N) | — |
| Backend full suite after G15 fix | **Passed** — 224 tests, 1783 assertions | 2026-12-09 |
| Frontend `tsc` + `npm run build` after 4a/4b | **Passed** (exit 0, no warnings) | 2026-12-09 |
| Browser pass per module (D73) | **Recorded** — see §5b | 2026-12-09 |

### 5b. Recorded browser pass (4b, D73) — 2026-12-09

Method: real Laravel API (`php artisan serve`) + Next dev server, in-app browser. Each page was loaded with the seeded account for its role and checked for: page heading, data loaded (no stuck "Loading"), failure banners, mock label, console errors / unhandled rejections. Sign-in, sign-out and role switches went through the real `/login` and `/logout`.

| Module | Account | Pages checked | Result |
|---|---|---|---|
| Public site (4.x, 3.13, 3.16) | guest | home, about, how-it-works, search (4 places, filters from API), student-housing, list-property, contact, signin, signup, forgot-password, terms, privacy, 2 listing details, unknown listing (not-found page), booking without a listing | All load, no errors. G17 (heading). |
| Auth (2.02, 2.03) | tenant | wrong password → "Email or password is incorrect."; correct password → `/dashboard`; logout | Login OK. **Logout was 500 → fixed (G15)**, now 204 + `/me` 401. |
| Student portal (2.07, 5.x, 6.x) | tenant | dashboard, accommodation (+ my-home redirect), requests + B-7, rental history + rental 3, payments + P-1, maintenance + #1 + new, messages, notifications, profile, saved, settings, support, roommates (19) | All load with live data, no failure banner, no console errors. Arabic: dashboard, payments, maintenance render `dir=rtl`. |
| Role guards (2.06) | tenant / landlord | tenant on `/owner`, `/admin`; landlord on `/dashboard` | "This area is for … accounts" card each time. |
| Owner portal (3.x, 5.x, 6.x) | landlord | overview, properties + #1 + #2 + new, requests, rentals, tenants, payments, maintenance (no priority — D74), reviews, messages, notifications, profile, settings, support (16) | All load with live data; **every page showed the G14 "reviews" banner** (fixed after the pass by the owner's G14 decision; overview and reviews rechecked with no banner). No console errors. |
| Admin console (3.x admin, 6.x ops) | admin | 21 sections | Live: reviews, reports, maintenance, complaints/support. Mock with label: overview, analytics, users, students, owners, properties, requests, rentals, payments, notifications (demo-sending note), marketing (inline notes), content, locations, logs; **admins, settings, revenue had no label → fixed (G16)**. Mock property detail with a real id shows "Property not found" (expected: mock ids). |
| Admin permissions (6.x) | support agent | reviews, reports, maintenance, support | reviews and reports → "No access" (403); maintenance and support load. |

**Not covered by 4b** (remaining manual checks): write flows per row (booking request → accept → record rental (G4), viewings, payments report/confirm, contracts, refunds, messages send, maintenance create/comment/attach, reviews create, abuse report submit, support case create/reply, profile and password change, property wizard full save, admin hide/restore was checked in 3.1); G2 failure path; G7 "Show all"; email links (2.10, 2.11). The dev DB lacks rows for several of them (no accepted booking, no public listing with reviews, no abuse reports or support cases).

## 6. What the owner needs to decide

1. **Accept now or after a closure pass?**
   - *Accept now with deviations:* rows in §3-A stay PARTIALLY INTEGRATED; the browser checks and §4 gaps move into a backlog that runs alongside Phase 7.
   - *Closure pass first (recommended):* (a) decide D-N as a manual checklist per module; (b) fix G1, G2, G4, G5, G7 (small, frontend only); (c) run and record one browser pass per module with the seeded accounts; then accept and start Phase 7.
2. **D-L** maintenance categories: recommended option 1 (admin sets `maintenance.categories` to the frontend list; priority stays hidden).
3. **D-H** documentation paths: recommended to fix references in docs only (the real paths are `files/docs/*.md` and `files/DECISIONS_AND_OPEN_QUESTIONS.md`).
4. **§3-C / §3-E / G12:** confirm deferral of 3.04, 3.05, 4.01 and the G12 sub-features (recommended: defer; none blocks a Phase 1–6 user flow).

## 7. Owner acceptance

- Decision (2026-12-08): **not accepted yet — closure pass first (D72).** D-N decided as a manual checklist (D73), D-L option 1 (D74), §3-C/§3-E/G12 deferred (D75). D-H is still open (docs only).
- Next: ~~4a fix G1, G2, G4, G5, G7~~ (done 2026-12-09, see §4; new G14 needs a decision) → ~~4b recorded browser pass per module (D73)~~ (done 2026-12-09, §5b; G15/G16 fixed) → ~~owner decision on G14~~ (2026-12-09: 404 = no public reviews; fixed) → ~~owner acceptance~~ **(accepted 2026-12-09, D76)**.
- **Accepted 2026-12-09 (D76).** Carried forward, not blockers: write flows not browser-checked (§5b), deferred screens (D75), D-H open, `maintenance.categories` to set in production.
