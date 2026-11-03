# Implementation Plan

Status legend: `[ ]` not started · `[-]` in progress · `[x]` completed · `[!]` blocked.
A task is `[x]` only when implementation, validation, authorization, tests, docs, and acceptance criteria are all addressed. Current state: **everything below is `[ ]`.**

## Phase 1: Foundation and setup
Depends on: nothing.
- [x] Scaffold Laravel in `backend/` (latest stable compatible with installed PHP); configure MySQL, `.env.example`
- [x] Scaffold Next.js (App Router, TS, Tailwind) in `website/`; `.env.example`
- [x] `/api/v1` route file, request-id middleware, consistent error/pagination format (see API spec)
- [x] Sanctum + CORS + session config per `ARCHITECTURE.md §4` (chosen topology recorded)
- [x] Pest, Pint, ESLint, Prettier, Vitest, Playwright baseline; CI workflow running them
- [x] OpenAPI generation setup (e.g. Scribe or l5-swagger; choose one and record in decisions)
- [x] Health endpoint `GET /api/v1/health`

Acceptance: both apps boot; `php artisan migrate` works on MySQL; one passing Pest and one Vitest test; error format verified by test.
DoD: docs updated; CI green; no secrets committed.

## Phase 2: Users, roles, permissions
Depends on: P1.
- [x] Migrations: users, Spatie tables, landlord_profiles
- [x] Register (tenant/landlord only), login, logout, `me`, email verify, password reset, token endpoint
- [x] Active-user middleware; rate limits on auth routes
- [x] Role/permission seeders; dev accounts; `app:create-admin`
- [x] Next.js auth pages (login, register, forgot/reset password, verify email), server session helper, role-based dashboard guards and redirects
- [x] Email links (password reset, verification) point to the website, not the API (`AppServiceProvider`; `EmailLinksTest` written but **not yet run**; run `php artisan test`)
Tests: auth flows, suspended user blocked, privilege escalation via payload rejected, wrong-role 403s.
Acceptance: all negative scenarios 5, 7, 9 from `ROLES_AND_PERMISSIONS.md` pass (covered by `RolesAndPermissionsNegativeScenariosTest`).
Phase 2 is closed once `EmailLinksTest` passes locally and login → dashboard is checked manually against a running API.

## Phase 3: Locations, properties, units, listings
Depends on: P2.
- [ ] Migrations 4–11 (see DATABASE.md order); models, enums, factories
- [ ] Reference data CRUD (admin) + public read endpoints
- [ ] Property/unit CRUD with policies; archive behavior
- [ ] Image upload/reorder/cover/delete (storage abstraction, validation)
- [ ] Listing workflow service with transitions, history, audit; moderation endpoints
- [ ] Public listing query (published-only visibility)
Tests: ownership/IDOR, listing state machine incl. illegal transitions, one-active-listing-per-unit, upload validation, public visibility.
Acceptance: scenarios 1, 6, 8, 12 pass; OpenAPI shows these endpoints.

## Phase 4: Public website and search
Depends on: P3 public endpoints.
- [ ] Layout, homepage, search with filters/sort/pagination (URL-persisted)
- [ ] Listing detail page, SEO metadata, canonical, sitemap, robots, JSON-LD
- [ ] Location and category pages; static pages; loading/empty/error/not-found states
- [ ] Responsive + accessibility pass (keyboard, contrast, labels)
Tests: search query/filter/sort backend feature tests; component tests; E2E "search → detail".
Acceptance: pages render server-side with metadata; Lighthouse baseline recorded (not a promised number).

## Phase 5: Tenant and landlord workflows
Depends on: P3, P4.
- [ ] Favorites; rental request service (lock + unique), response/cancel, expiry job + scheduler entry
- [ ] Viewing appointments with overlap check
- [ ] Notifications (database channel) for request/appointment/listing events
- [ ] Landlord and tenant dashboards with metrics
Tests: concurrent duplicate request, state transitions, notification dispatch, scenarios 2, 3, 11.
Acceptance: full request→accept→appointment happy path E2E.

## Phase 6: Communication and administration
Depends on: P5.
- [ ] Conversations/messages (participant policy, pagination, throttling)
- [ ] Admin: dashboard, user management, moderation queue UI, reports, audit-log viewer, settings
Tests: scenario 4, audit entries on admin actions, report workflow.

## Phase 7: Stabilization and launch
- [ ] Security review (OWASP checklist), authorization test sweep, dependency audit
- [ ] Performance & index review with `EXPLAIN` on search
- [ ] Accessibility audit; backup/restore drill; monitoring/logging; production deploy per `DEPLOYMENT.md`
DoD: all negative scenarios automated; restore tested; runbook written.

## Later phases
Commercial modules, leases, verification, agencies, analytics: each starts with a design update to these docs and a decision recorded in `DECISIONS_AND_OPEN_QUESTIONS.md`.
