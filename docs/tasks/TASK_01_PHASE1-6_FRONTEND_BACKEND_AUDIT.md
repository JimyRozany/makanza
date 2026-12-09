# Task 01 — Audit Frontend Integration for Completed Backend Phases 1–6

- **Task ID:** INTEGRATION-01-PHASE1-6-MAP
- **Status:** NOT STARTED
- **Priority:** CURRENT — complete this before any Phase 7 work
- **Workspace:** `/home/mohamed/Projects/Makanza`

## Objective
Create an evidence-based integration matrix for all Laravel backend capabilities implemented through the end of Phase 6 and the target Figma-built Next.js frontend at `jebril frontend/makanza`.

This is an audit/planning task only. Do not start Phase 7. Do not modify application code.

## Correct frontend
The target product frontend is `/home/mohamed/Projects/Makanza/jebril frontend/makanza`, built by another developer from Figma. Integrate this frontend.

The owner's experimental/test frontend is not the target. Do not integrate or copy it.

## Read first — only these sources
1. Root `CLAUDE.md`.
2. `files/docs/docs/IMPLEMENTATION_PLAN.md` — exact Phase 1–6 scope.
3. `files/docs/docs/AI_PROGRESS.md`.
4. `files/docs/docs/AI_HANDOFF.md`.
5. `files/docs/docs/AI_CONTEXT.md` only to detect stale/conflicting notes.
6. `files/docs/DECISIONS_AND_OPEN_QUESTIONS.md` only if a relevant decision is encountered.
7. `files/backend/CLAUDE.md` and `files/backend/AGENTS.md`.
8. `files/docs/MAKANZA_INTEGRATION_MAP.md`.

Then inspect only the relevant routes/controllers/Form Requests/Resources/Policies/tests and target frontend pages/API clients. Do not scan or dump the entire repositories.

## Required deliverable
Create `files/docs/PHASE1-6_FRONTEND_BACKEND_INTEGRATION_MATRIX.md`.

For every backend feature explicitly included through Phase 6, record:
- Official phase and feature name.
- Backend status with code evidence.
- Exact HTTP method and route.
- Request validation and response resource/shape.
- Auth, role and permission requirements.
- Target frontend page/component path, or NONE.
- Frontend API client/hooks path, or NONE.
- Actual UI-to-API connection status.
- Missing fields/actions/state transitions/validation/loading/error/empty handling.
- Dependencies and blockers.
- Relevant tests and focused verification required.
- Recommended integration priority.

## Classifications
Use exactly:
- READY TO INTEGRATE
- PARTIALLY INTEGRATED
- MOCK ONLY / DISCONNECTED
- BACKEND READY / FRONTEND SCREEN MISSING
- WAITING FOR BACKEND PHASE
- BLOCKED BY CONTRACT

Trace the actual UI call path. A page or API wrapper alone is not proof of integration.

## Scope restrictions
- Only integrate capabilities already implemented through Phase 6; this task only audits them.
- Phase 7 is explicitly ON HOLD.
- Do not implement Phase 7 backend features.
- Do not invent endpoints, payloads, permissions, status transitions or business rules.
- Do not create frontend pages.
- Do not install/update dependencies or edit manifests/lockfiles.
- Do not edit application source code in this audit.
- Do not read `.env` or reveal secrets.
- Do not call localStorage/mock data a backend integration.

## Prioritization
Prioritize Phase 1–6 features that have both a real backend contract and an existing target frontend screen but are disconnected or partially connected. Use the official roadmap to classify every feature. Do not assume admin pages are Phase 1–6; Phase 7 admin work is out of scope unless the official plan explicitly includes it through Phase 6.

## Required matrix sections
1. Executive summary with counts by classification.
2. Phase-by-phase coverage for Phases 1–6.
3. Ordered implementation backlog, one small task per module.
4. Backend-ready features missing frontend screens.
5. Frontend screens waiting for later backend phases.
6. Contract blockers requiring owner decisions.
7. Verification plan and definition of integration complete.
8. Explicit statement: **Phase 7 has not started and must remain on hold until the owner accepts the Phase 1–6 integration closure report.**

## Final response
- Status: COMPLETE / PARTIAL / BLOCKED
- Matrix path
- Counts by classification
- First three recommended integration tasks
- Owner decisions required
- Confirm no application code/dependencies changed
- Next action: owner reviews matrix; then execute only the first approved integration task
