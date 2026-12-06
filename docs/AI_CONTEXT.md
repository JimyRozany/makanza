# AI Context — Student Housing Platform

> Keep this file short. It is the quick-start context for AI coding sessions; detailed truth lives in the linked project docs and source code.

## Product
Student-housing marketplace: Owners list properties, units/rooms/beds; Students search, favorite, book, rent, and manage rental-related records. Admin/staff operate the platform. Mobile app is developed separately; do not implement mobile code.

## Stack
- Backend: Laravel REST API, PHP, MySQL 8, Sanctum, Spatie Permission, Pest, Scribe/OpenAPI
- Website: Next.js App Router, React, TypeScript, Tailwind, React Hook Form, Zod, TanStack Query
- API prefix: `/api/v1`

## Architecture rules
- Laravel is the source of truth for business rules, state transitions, validation, and authorization.
- Modular monolith; thin controllers → Form Requests → Policies → Service (only for multi-step/transactional flows) → API Resources.
- No Repository pattern.
- API remains client-agnostic; no mobile implementation.
- Use existing conventions and components. Do not introduce dependencies or abstractions without a recorded reason.

## Critical constraints
- Read `docs/AI_AGENT_GUIDE.md` and `docs/AI_WORKFLOW.md` first.
- Follow `docs/IMPLEMENTATION_PLAN.md` status; do not trust README status over the detailed plan.
- Never invent secrets, environment values, business rates, limits, provider choices, or retention values.
- Money uses DECIMAL + currency, never float; never combine different currencies.
- Private files stay on the private disk and are delivered only through authorized streaming endpoints.
- Authorization must be server-side and object-scoped; protect against IDOR and privilege escalation.
- Migrations are append-only after merge. MySQL 8 is a required verification target, SQLite alone is insufficient.
- Do not claim tests/builds passed unless actually run.

## Source-of-truth order
1. Existing code and database state for what is actually implemented.
2. `docs/IMPLEMENTATION_PLAN.md` for task completion and next work.
3. Relevant detailed docs: `ARCHITECTURE.md`, `DATABASE.md`, `API_SPECIFICATION.md`, `ROLES_AND_PERMISSIONS.md`, `DECISIONS_AND_OPEN_QUESTIONS.md`.
4. `README.md` for high-level overview only.

If sources conflict, do not silently reconcile: report the conflict, inspect evidence, and record the resolution in the appropriate docs.

## Status snapshot
As of 2026-11-21: Phase 4 is complete. Phase 5 (bookings, rentals, payments, commissions, refunds, dashboards, website UI) is marked complete in the implementation plan and was reported verified with MySQL `migrate:fresh --seed`, Pest, and `npm run build`. Follow-ups remain: Playwright booking-flow E2E, manual browser pass, and fuller dashboard metrics (part of Phase 7.1). Phase 6 is in progress: 6.1-A (messaging backend) re-implemented on 2026-11-29 after a `migrate:fresh` failure caused by the earlier Phase 6 files (removed); see `AI_PROGRESS.md`.


## Quick links
- `docs/AI_AGENT_GUIDE.md` — coding rules and project-specific gotchas
- `docs/AI_WORKFLOW.md` — low-token task execution and handoff protocol
- `docs/AI_TASK_TEMPLATE.md` — fill this for each assigned micro-task
- `docs/AI_PROGRESS.md` — latest progress snapshot
- `docs/AI_HANDOFF.md` — current continuation instructions
- `docs/IMPLEMENTATION_PLAN.md` — detailed phase checklist and status
