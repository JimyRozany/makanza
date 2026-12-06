# Makanza — Backend / Target Frontend Integration Map

**Purpose:** navigation and implementation planning for connecting the Laravel backend to the Figma-built Next.js frontend.  
**Audit basis:** static inspection of the supplied backend, documentation, and target frontend archives.  
**Workspace paths:** backend/docs are under `files/`; target frontend is `jebril frontend/makanza`.  
**Important:** this is an initial audit map, not a claim that every route or screen was runtime-tested. Verify the exact endpoint contract and current files before each task.

## 1. Correct project boundaries

| Area | Correct path | Role |
|---|---|---|
| Laravel backend | `files/backend` | API, domain rules, authorization, database |
| Project docs | `files/docs/docs` and `files/docs` | roadmap, API contract, decisions, handoff |
| Target Next.js frontend | `jebril frontend/makanza` | Figma-built website to integrate |
| Experimental/test frontend | Not the target | Used by the owner to test backend endpoints; do not integrate it |

Do not treat the experimental frontend as the product UI.

## 2. Current project status from the supplied roadmap

The supplied `IMPLEMENTATION_PLAN.md` and AI progress/handoff documents report Phases 1–6 implemented and Phase 7 next. Phase 7 is gated by recording PD1 (XLSX library) and PD2 (PDF library) in `files/docs/DECISIONS_AND_OPEN_QUESTIONS.md`.

Official Phase 7 work:
- **7.1** Admin dashboard and growth analytics.
- **7.2** User management.
- **7.3** Connect admin screens to backend APIs.
- **7.4** Analytics and exports.

There are also follow-up verification items recorded outside the Phase 7 closure (for example manual browser verification of support screens and booking-flow E2E/manual pass). Do not silently erase these.

## 3. Integration status legend

- **Integrated / present:** frontend API calls and UI usage were found in the static source review.
- **Partial:** some pieces exist, but coverage or screen usage is incomplete.
- **Backend available; UI not connected:** backend controllers/routes exist, but the target frontend admin area is still primarily mock/local-data driven.
- **Missing / future:** no complete backend/frontend path was established in the static review.
- **Verify:** archive inspection alone cannot establish runtime behavior or exact API compatibility.

## 4. Public website

| Feature | Backend evidence | Target frontend evidence | Status / next action |
|---|---|---|---|
| Public listings/search | Catalog listing endpoints and listing resources | `src/lib/api/listings.ts`, `useListings.ts`, search/listing pages | Present; verify filters, pagination, empty/error states against API spec |
| Listing details | Catalog listing endpoint/resources | listing detail routes/components | Present; verify all detail fields and availability rules |
| Reference data (locations, types, amenities, currencies) | Catalog controllers and admin catalog controllers | API client/reference-data usage in public and owner flows | Present in core flows; verify localization and inactive-reference display |
| Favorites | Tenant favorite controller | listing/favorite UI and portal APIs | Present; test auth and optimistic/error states |
| Public reviews | Review API/resources | listing/public review UI integration | Present in part; verify published-only behavior and pagination |
| Static pages / content | Static/placeholder pages; CMS is Phase 8 | about/contact/privacy/terms pages | Placeholder/static; do not build CMS in Phase 7 |

## 5. Authentication and profiles

| Feature | Backend evidence | Frontend evidence | Status / next action |
|---|---|---|---|
| Sign in / sign up / sign out | Auth controllers, Sanctum/session setup | `src/lib/api/auth.ts`, auth routes and guards | Present; run browser login/role redirect checks |
| Password reset / email verification | Auth endpoints and email link handling | auth pages and flows | Present; verify real mail/config environment |
| `/me` and profile basics | Auth profile controller | account/profile UI | Present |
| Owner profile update | Roadmap records `GET/PUT /landlord/profile` not built; `/me` profile read-only | owner profile UI may show editable-looking fields | Backend gap; do not fake persistence. Confirm whether this follow-up is still open before scheduling |
| Student profile / verification | Tenant student profile and verification-related backend features | student profile setup/account screens | Partial; map fields and workflow against API contract before extending |

## 6. Student portal

| Feature | Backend evidence | Target frontend evidence | Status / next action |
|---|---|---|---|
| Dashboard overview | Tenant dashboard controller | student dashboard/home | Present; verify metrics and loading/error handling |
| Bookings | Tenant booking controller | `src/lib/api/bookings.ts` and student dashboard components | Present; verify all state transitions and conflict responses |
| Viewing appointments | Tenant appointment controller | student request/booking UI | Present in core flow; verify cancel/reschedule behavior |
| Rentals | Tenant rental controller | student portal API/sync and screens | Present; test lifecycle states |
| Payments | Tenant rent payment controller | student money/payment screens | Present; currency display must remain grouped per currency |
| Refund requests | Tenant refund controller | refund UI/API usage | Partial; verify end-to-end, eligibility, and validation |
| Contracts | Tenant contract controller; private authorized file access | contract-related UI/API references | Partial; verify upload/download authorization and private file behavior |
| Maintenance requests | Tenant maintenance controller | student maintenance UI | Present/partial; verify attachments and status history |
| Notifications | Notification controller | student notification UI/API | Present |
| Messaging | Conversation controller | `src/lib/api/messaging.ts`, conversations/contact-owner components and routes | Present; verify polling, cursor pagination, mark-read and error states |
| Favorites | Tenant favorite controller | favorites UI | Present |

## 7. Owner portal

| Feature | Backend evidence | Target frontend evidence | Status / next action |
|---|---|---|---|
| Dashboard overview | Landlord dashboard controller | owner dashboard/home | Present; verify API metrics |
| Properties / units / rooms / beds | Landlord property/unit/room/bed controllers | owner property and occupancy UI, owner API/sync | Present; inspect full hierarchy carefully |
| Property images | Landlord property image controller | owner image management UI | Present; verify cover/reorder/delete and limits |
| Listings / approval workflow | Landlord listing controller | owner listing screens/wizard | Present; verify pending/approved/rejected and pause behavior |
| Bookings | Landlord booking controller | owner booking screens/actions | Present |
| Viewing appointments | Landlord appointment controller | owner appointment screens | Present |
| Rentals | Landlord rental controller | owner operations UI | Present |
| Payments / commissions | Landlord payment and commission controllers | owner money screens/API | Present; never aggregate unlike currencies |
| Contracts | Landlord contract controller | contract UI/API references | Partial; verify private access and lifecycle |
| Maintenance | Landlord maintenance controller | owner operations UI | Present/partial; verify assignment/status/actions |
| Notifications | shared notification controller | owner notifications UI/API | Present |
| Messaging | Conversation controller | shared messaging API/components | Present |
| Owner profile edit | No dedicated profile update route according to roadmap | profile/account screen | Backend gap; no fabricated save operation |

**Known risk to verify:** `src/lib/owner/sync.ts` was observed selecting one unit per property for mapping. The database hierarchy is property → unit → room → bed. Confirm whether the UI intentionally selects one unit or whether additional units are being hidden. Do not “fix” without tracing the consuming screens and data contract.

## 8. Admin portal — highest-priority integration gap

### 8.1 Current frontend architecture

The admin pages exist under:
- `src/app/[lang]/admin/**`
- `src/components/admin/**`
- `src/lib/admin/**`

The static audit found that the admin state/data path is largely local/mock:
- `src/lib/admin/store.ts`
- `src/lib/admin/api.ts`
- `src/lib/admin/data.ts`
- `src/components/admin/AdminPortal.tsx`

`createAdminDB()` and localStorage-backed state are used for admin data. Admin selectors/helpers operate on this local dataset rather than consistently calling the Laravel API. Therefore, the presence of a page does **not** mean the feature is integrated.

### 8.2 Admin screen inventory and integration direction

| Admin screen / route | Backend availability found | Frontend status | Planned action |
|---|---|---|---|
| Overview `/admin` | Admin dashboard controller exists; Phase 7.1 analytics still planned | Mock/local dashboard data | Connect after confirming dashboard response contract and required metrics |
| Analytics `/admin/analytics` | Full analytics endpoints are Phase 7.4 planned | Mock/local | Backend analytics first; then connect UI |
| Admins `/admin/admins` | Staff/role management is Phase 7.2 planned | Mock/local | Implement staff and role APIs before UI |
| Owners / Students / Users | User-management and verification work is Phase 7.2 | Mock/local | Implement user lifecycle APIs and then connect |
| Properties | Admin property controller exists | Mock/local admin data | Connect listing/property/unit workflows; verify permissions and hierarchy |
| Requests / bookings | Admin booking controller exists | Mock/local | Connect booking list/detail/actions |
| Rentals | Admin rental controller exists | Mock/local | Connect rental views/actions |
| Payments | Admin rent-payment controller exists | Mock/local | Connect payment records |
| Revenue / commissions | Admin commission controller exists | Mock/local | Connect commissions; preserve per-currency totals |
| Refunds | Admin refund controller exists | Mock/local | Connect refund review/actions |
| Maintenance | Admin maintenance request controller exists | Mock/local | Connect queue/details/status |
| Reviews | Admin review controller exists | Mock/local | Connect moderation actions and permission gates |
| Complaints / support | Admin support-case and abuse-report controllers exist | Mock/local | Connect tickets/complaints/reports; respect private-message access decision |
| Notifications | Admin notification broadcast/template/alert controllers exist | Mock/local | Connect templates, broadcasts, delivery history |
| Locations | Admin location/catalog controllers exist | Mock/local | Connect reference-data management |
| Logs | Admin audit-log controller exists | Mock/local | Connect audit log viewer and filters |
| Content / Marketing | CMS and marketing are Phase 8 | Mock/local | Keep out of Phase 7 unless plan is explicitly revised |
| Settings | Settings backend exists for selected settings; full admin settings surface needs mapping | Mock/local | Map each setting to typed backend registry; never expose secrets |

### 8.3 Admin integration rules
- Replace mock sources incrementally, one module per task.
- Do not remove the mock store wholesale until each consuming screen has a verified API replacement.
- Reuse the existing admin page/components and visual design unless the task requires a change.
- Use real permission-aware navigation and API error/loading states.
- UI visibility is not authorization; Laravel must enforce every permission.
- Do not assume that an existing backend controller exposes every action shown in the UI. Inspect routes, Form Requests, Resources, Policies, and tests.

## 9. Cross-cutting risks to address during relevant tasks

1. **Silent empty fallbacks:** `student/sync.ts` and `owner/sync.ts` use safe wrappers that can substitute empty arrays when API calls fail. Ensure the UI distinguishes a real empty result from an API/network/authorization failure.
2. **Owner hierarchy mapping:** verify the `owner/sync.ts` unit-selection behavior against property → unit → room → bed.
3. **Search filtering:** some search filtering is client-side after listings load, while backend filters exist. Treat as an optimization/contract review, not an automatic blocker.
4. **API base URL:** frontend client defaults to localhost if `NEXT_PUBLIC_API_URL` is unset. Confirm environment configuration in the intended runtime; do not hardcode deploy values.
5. **Stale README:** frontend README describes a prototype/no-backend state despite API integration code. Update only when a documentation task is assigned.
6. **Archive hygiene:** backend archive contained a real `.env` file. It was not inspected. Never include it in future archives; if it contained real credentials, rotate them. Frontend archive included `.git`; exclude it from routine task bundles.

## 10. Recommended execution order

### Before Phase 7
1. Run the Phase 6.7 manual browser verification and booking-flow E2E/manual follow-ups if still outstanding.
2. Resolve PD1 and PD2 in `DECISIONS_AND_OPEN_QUESTIONS.md`. Compare options against existing installed packages and project constraints; owner approves. No dependency installation without approval.

### Phase 7
1. **7.1 Admin dashboard and growth analytics** — backend aggregates/cache/permissions/tests; split backend and frontend as needed.
2. **7.2 User management** — user lifecycle, verification, staff/roles/permissions, activity history; split by cohesive subtask.
3. **7.3 Admin UI integration** — one domain module at a time, not the entire admin portal in one task.
4. **7.4 Analytics and exports** — date-filtered analytics and export generation/download; XLSX/PDF choices must already be approved.

### Existing student/owner integrations
Fix verified gaps only after mapping exact API/UI mismatch. Do not destabilize already-working flows while integrating admin.

## 11. Suggested task slicing for admin UI (Phase 7.3)

Create a task per coherent module, for example:
- 7.3-A properties and occupancy
- 7.3-B bookings and rentals
- 7.3-C payments, commissions, refunds
- 7.3-D maintenance, reviews, support
- 7.3-E notifications and audit logs
- 7.3-F staff/users (only after 7.2 APIs are ready)

Each task must list exact pages, API endpoints, permissions, tests, and acceptance criteria after inspecting the current source. Do not bundle all modules into one Claude Code request.

## 12. Verification limitation

This map came from static source inspection of supplied ZIPs. The audit did not run Laravel migrations/tests, Next.js typecheck/build, or browser E2E. The earlier project status document reports owner-run successful tests/build at checkpoints, but those results are not independently reproduced by this audit. Treat runtime verification as a separate step.
