# AI Agent Guide

Read `README.md` and the relevant docs **before** changing code. This repo covers **Laravel + MySQL + Next.js only**. Never add mobile code.

## Working rules
1. Inspect existing code before creating files; don't overwrite working features.
2. Implement one coherent phase/feature at a time from `docs/IMPLEMENTATION_PLAN.md`.
3. Don't build future features (leases, payments, verification, agencies) early.
4. No new dependency or abstraction without a concrete need; mention it in the final report.
5. Never invent env values, secrets, or business decisions; check `DECISIONS_AND_OPEN_QUESTIONS.md`, and if undecided use the documented default and say so.
6. Report incomplete work honestly. Never claim tests passed unless you ran them.
7. Update the checklist (`[ ] [-] [x] [!]`). Mark `[x]` only when implementation, validation, authorization, tests, docs, and acceptance criteria are done.
8. If you deviate from the architecture, explain why and update the docs in the same change.

## Laravel
- Standard Laravel structure; thin controllers → Form Request → Policy → (Service if multi-step) → API Resource.
- **No Repository pattern.** Services only for transactional multi-model workflows.
- Backed Enums for statuses; transitions via methods that throw on illegal moves.
- `$fillable` explicit; never `$request->all()` into models; no `unguard`.
- Authorize every route with a Policy; scope queries by ownership; return 404 for not-yours.
- Transactions + `lockForUpdate()` for state changes; dispatch events after commit.
- Responses only through API Resources; errors via the shared handler (`code`, `message`, `errors`, `request_id`).
- Eager load to prevent N+1; paginate every list.
- Audit sensitive/admin actions with `AuditLogger`.

## Database
- Migrations are append-only after merge; follow the order in `DATABASE.md`.
- Foreign keys, unique constraints, and indexes as specified; DECIMAL for money, never float.
- Update `DATABASE.md` and factories/seeders with every schema change.

## API
- Follow `API_SPECIFICATION.md` conventions exactly; no duplicate endpoints for one operation.
- Any contract change updates the spec, OpenAPI export, Resources, and tests together.

## Next.js
- App Router; Server Components by default; `"use client"` only where needed.
- Feature folders under `src/features/*`; API calls only through `lib/api`.
- Forms: React Hook Form + Zod; show server `errors` mapped per field.
- Never store tokens in localStorage; never trust client role data; route guards are UX only.
- Provide loading/empty/error states; semantic, keyboard-accessible UI; responsive.
- Public pages: metadata, canonical, no invented structured data.

## Security checklist (every change)
Validation · authorization (object-level) · mass assignment · file upload checks · rate limiting · no sensitive data in logs/responses · no secrets in repo.

## Testing expectations
Pest feature tests for every endpoint's happy path, validation, 401/403/404, and relevant business rules; the negative scenarios in `ROLES_AND_PERMISSIONS.md §6` stay automated. Frontend: Vitest + Testing Library for components/forms; Playwright for key flows.

## Documentation
Update affected docs whenever architecture, schema, API, permissions, or decisions change.
