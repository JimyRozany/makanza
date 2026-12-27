# Makanza — Backend / Target Frontend Integration Map

**Purpose:** guide the integration of the Figma-built Next.js frontend with the Laravel backend. This is a static-audit navigation map, not a replacement for source code or official roadmap.

## Correct project boundaries

| Area | Path | Purpose |
|---|---|---|
| Laravel backend | `files/backend` | API, domain rules, authorization, database |
| Project docs | `files/docs/docs` and `files/docs` | roadmap, contracts, progress and decisions |
| Target frontend | `jebril frontend/makanza` | Figma-built product frontend to integrate |
| Experimental frontend | Not the target | Used by owner to test backend endpoints; do not integrate |

## Current status from the supplied static audit
The supplied `IMPLEMENTATION_PLAN.md`, progress and handoff documents report Phases 1–6 implemented and Phase 7 next. The current project objective is to integrate the frontend with completed backend functionality through Phase 6 BEFORE starting Phase 7.

The audit was static. It did not independently run Laravel tests, Next.js typecheck/build or browser E2E.

## Status classifications
- **READY TO INTEGRATE:** backend contract exists and target frontend surface exists.
- **PARTIALLY INTEGRATED:** some real API connection exists but required flows/actions are incomplete.
- **MOCK ONLY / DISCONNECTED:** screen exists but uses local/mock data or has no real API connection.
- **BACKEND READY / FRONTEND SCREEN MISSING:** backend feature exists but target frontend has no suitable screen.
- **WAITING FOR BACKEND PHASE:** frontend screen exists but required backend feature is not in completed Phase 1–6 or is explicitly future-phase work.
- **BLOCKED BY CONTRACT:** required API behavior, permission, status or payload is undefined/inconsistent.

Do not label a feature integrated just because a page or API wrapper exists. Trace the actual UI call path.

## Findings from the initial static review

### Public website
- Public listings/search, listing detail, reference data, favorites and public reviews have API client/UI integration in the target frontend.
- Verify filters, pagination, response field mapping, localization, authentication and error states against current backend contracts.

### Authentication and profiles
- Authentication and basic profile flows have real API client usage.
- The roadmap notes owner profile update may remain unavailable (read-only `/me` and no dedicated update route). Verify current routes before treating profile editing as integrated.

### Student portal
- Bookings, viewing appointments, rentals, payments, maintenance, notifications and favorites have API integration paths in the target frontend.
- Contracts and refunds require end-to-end verification.
- Messaging wrappers exist and some contact-owner flow calls startConversation; verify inbox fetching, message sending, read state and pagination in the actual screens.

### Owner portal
- Properties/units/rooms/beds, images, listings, bookings, appointments, rentals, payments/commissions, maintenance and notifications have integration paths.
- Contracts and profile editing need verification against exact routes.
- Static review flagged `src/lib/owner/sync.ts` selecting one unit per property in a mapping path. Verify whether this hides other units; do not change without tracing consumers.

### Admin portal
The admin frontend was found to rely heavily on local/mock state:
- `src/lib/admin/store.ts`
- `src/lib/admin/api.ts`
- `src/lib/admin/data.ts`
- `src/components/admin/AdminPortal.tsx`

Admin pages exist for overview, analytics, users, properties, bookings/requests, rentals, payments, revenue, maintenance, reviews, complaints/support, notifications, content, marketing, locations, logs and settings. Page existence does not prove API integration.

Backend admin APIs exist for some domains, but Phase 7 includes major admin dashboard, user-management and admin-integration work. Do not pull Phase 7 work into the current Phase 1–6 integration stage unless the official roadmap explicitly places a capability in Phase 1–6.

### Cross-cutting technical risks
- `student/sync.ts` and `owner/sync.ts` use safe wrappers that may turn API failures into empty arrays. Ensure real empty states are distinguishable from failures.
- Search filtering is partly client-side although backend filters exist; assess rather than automatically refactor.
- Frontend API base URL defaults to localhost if `NEXT_PUBLIC_API_URL` is absent; verify environment configuration.
- Frontend README may be stale and describe a prototype despite existing API calls.
- Backend archive supplied for audit contained `.env`; it was not inspected. Never include it in future archives; rotate credentials if real secrets were exposed. Frontend archive included `.git`; exclude from routine handoffs.

## Correct execution order — Phase 7 must wait

### Stage A — integrate completed backend Phases 1–6 (CURRENT)
1. Confirm the exact Phase 1–6 scope from the official implementation plan and current code.
2. Produce a complete matrix of each feature: backend route/method, validation, response, permissions, frontend page/component, API client, actual UI call path, status and tests.
3. Prioritize features already present in both backend and frontend but disconnected or partially connected.
4. Integrate one small module per task; test each against the real Laravel API.
5. Mark frontend-only features that need future backend work as WAITING FOR BACKEND PHASE.
6. Mark backend features without a screen as BACKEND READY / FRONTEND SCREEN MISSING. Ask the owner before creating new UI.
7. Do not implement Phase 7 during this stage.

### Stage B — close Phase 1–6 integration
Create a closure report covering all Phase 1–6 features, integration evidence, tests, missing screens, future-phase screens, contract blockers and remaining manual verification. Obtain owner acceptance.

### Stage C — Phase 7 backend
Only after owner acceptance of Stage B, implement Phase 7 in official roadmap order. Resolve PD1/PD2 with owner approval before export dependencies or implementation.

### Stage D — Phase 7 frontend
After each Phase 7 backend module has a stable contract and passing backend tests, connect the corresponding existing frontend screen. Create new screens only with owner approval.

## Integration task slicing
Create small tasks per domain, for example:
- Public listings/search and listing detail
- Authentication/profile
- Student bookings and viewing appointments
- Student rentals/payments/contracts/refunds
- Student maintenance/notifications/messaging
- Owner properties and property hierarchy/images
- Owner listings/bookings/appointments
- Owner rentals/payments/commissions/contracts
- Owner maintenance/notifications/messaging

The audit task must decide which of these are genuinely in Phase 1–6 and which are already complete. Do not assume from these examples.

## Definition of Phase 1–6 frontend integration complete
- Every backend feature explicitly included through Phase 6 has a recorded frontend status.
- Every in-scope feature with both a usable backend contract and an existing target frontend surface is connected.
- Relevant API, authorization and UI flows have focused verification.
- No mock/localStorage persistence is misrepresented as live backend integration.
- All missing screens, future-phase work and unresolved contract decisions are documented.
- Owner accepts the closure report.

## Stage R integration matrix (2026-12-27, D89–D110)
Backend contracts: `API_SPECIFICATION.md` §11.1–§11.7. Status: **INTEGRATED** = the target frontend calls the shipped endpoint; **BACKEND READY / FRONTEND SCREEN MISSING** = no approved screen yet (D109).

| Module | Backend (commit) | Website (commit) | Screens → endpoints | Status |
|---|---|---|---|---|
| R1 accounts gate | `6c9c58c` | `bccb577` | sign-up roles, "advertise a property", verification banner → `/register`, `/me`, `advertiser.verified` (403 `identity_unverified`) | INTEGRATED |
| R2 autosave | — (browser only) | `75e4b15` | sign-up, verification, booking, support, profile drafts (local) | INTEGRATED |
| R3 property / listing | `0be5f24` | `152b20e` | owner wizard, listings, public search/detail, admin listings/properties → §11.3 | INTEGRATED |
| R3 property types admin | `0be5f24` | — | `GET/POST/PATCH /admin/property-types` (type fields) | BACKEND READY / FRONTEND SCREEN MISSING |
| R4 remove commission | `b1f8280` | `152b20e` | commission UI removed everywhere | INTEGRATED |
| R5 subscriptions | `6f37f29`, `ebadc65` | `792f586` | `/plans` → `GET /plans`; owner My subscription → `/landlord/subscription`, `/quote`, `/subscription-requests`, `/keep-listing`; admin requests, plans, subscriptions, revenue → `/admin/subscription-requests`, `/admin/plans`, `/admin/subscriptions`, dashboard `revenue` | INTEGRATED |
| R6 featured / priority | `9d1cb4c` | `2fafd11` | search/home featured block → `GET /listings/featured`; owner Feature → `POST /landlord/listings/{id}/feature`; admin feature dialog → `/admin/listings/{id}/feature|unfeature`; default `sort=recommended` | INTEGRATED |
| R7 statistics / support priority | `f8d44a2` | `2fafd11` | listing page beacon → `POST /listings/{slug}/views`; owner stats tab and `/owner/stats` → `/landlord/listings/{id}/stats`, `/landlord/stats`; admin support priority → `filter[priority]` | INTEGRATED |
| R8 coupons on subscriptions | `8e1637d` | `2fafd11` | owner coupon field → `coupon_code` on quote/request; admin Subscription coupons → `/admin/coupons` (`applies_months`) | INTEGRATED |
| R9 copy | — | `e473fc0` | public copy (D109) | DONE |

Not integrated on purpose: referrals (paused, D91); payment gateway, annual billing, office/land types, company multi-staff (later, CLAUDE.md "After Stage R").
