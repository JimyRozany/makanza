# AI Agent Guide

# AI Execution Protocol (read first)

This repository uses a low-token, task-based AI workflow. Before coding, read `docs/AI_CONTEXT.md`, `docs/AI_WORKFLOW.md`, `docs/AI_PROGRESS.md`, and `docs/AI_HANDOFF.md`, then the assigned task and only the relevant project specifications. Do not read every document or inspect the whole codebase by default.

- Implement **one assigned execution task only**; a whole phase is not a single task.
- Start implementation promptly; avoid long plans, repeated summaries, and unrelated exploration.
- Save changed files and update `AI_PROGRESS.md` / `AI_HANDOFF.md` at logical checkpoints, not only at the end.
- If the task is too large for the session, split it and deliver a usable partial checkpoint before continuing.
- Do not start another task when the assigned one is complete or usage is running low.
- Deliver only changed/new files in original paths (patch preferred; small ZIP otherwise). Never return the full project archive.
- Report exact tests/commands run and results; never claim an unrun check passed.
- The implementation plan is the authoritative task-status source. README is overview only. Verify handoff notes against code and plan.
- Before stopping, update progress/handoff and provide status, changed files, verification, remaining work, and one exact next task.

Detailed transfer/checkpoint rules are in `docs/AI_WORKFLOW.md`; task format is in `docs/AI_TASK_TEMPLATE.md`.

---

Read `README.md` and the relevant docs **before** changing code. This repo is a **student housing platform** and covers **Laravel + MySQL + Next.js only**. Never add mobile code; the API stays client-agnostic (push is a server-side adapter plus a device-token contract).

## Working rules
1. Inspect existing code before creating files; don't overwrite working features.
2. Implement one coherent phase/feature at a time from `docs/IMPLEMENTATION_PLAN.md`.
3. Build only the phase/task you were given, in plan order. Payments, commissions, contracts, verification, reviews, support, marketing and exports are **now in scope**, in their phases (5–8); still don't build ahead of the plan, and still don't build what is listed under "Still later" (payment gateway, e-signature, agencies, subscriptions).
4. No new dependency or abstraction without a concrete need; mention it in the final report.
5. Never invent env values, secrets, or business values (commission rates, limits, retention periods, provider names, category lists): use settings/placeholders and record them as open questions; check `DECISIONS_AND_OPEN_QUESTIONS.md`, and if undecided use the documented default and say so.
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

## Lessons from earlier phases (read before writing code)
- Non-fillable attributes (`status`, `landlord_id`) are silently ignored by `update()`/`create()`; in tests use `forceFill(...)->save()` and assert the change happened, or the test passes vacuously.
- After `save()`, call `refresh()` before returning a resource if the response relies on database defaults.
- Role/permission/active-user middleware must run before route-model binding (configured in `bootstrap/app.php`); keep it that way or users get 404 instead of 403.
- Landlord resources are resolved through ownership-scoped bindings (`landlordProperty`, `landlordUnit`); reuse them for images and listings.
- **Run migrations and the test suite on MySQL 8, not only SQLite** (CI is planned to; its workflow file was not part of the 2026-11-14 verification upload; locally export `DB_CONNECTION=mysql` and the `DB_*` variables). SQLite does not enforce MySQL rules, e.g. error 1215: a foreign key on the base column of a *stored generated column* cannot use `ON DELETE CASCADE`/`SET NULL` (use `RESTRICT`). This broke `property_images` in 3c. Also check `migrate:rollback` works.
- Security tests must be mutation-checked: temporarily disable the protection and confirm the test fails. (A first "decompression bomb" test passed for the wrong reason until its assertion checked the exact error message.)
- `assertJsonPath` treats dots as nesting: for error keys such as `images.0` read `$response->json('errors')['images.0']`.
- Generated columns: use `CASE WHEN ... THEN ... ELSE NULL END`, not `IF()`, so migrations run on MySQL and SQLite.
- Aggregates on relations that have a default `orderBy` need `->reorder()` first (MySQL `ONLY_FULL_GROUP_BY`).
- The shell used by tooling may be `/bin/sh`: avoid `{a,b}` brace expansion and `<<<` in scripts.

## Money, files and the new modules (read before Phases 5–8)
- **Payments are record-keeping only.** No payment gateway, no card data, no provider SDK. `rent_payments.collected_via_platform` is true only when staff with `payments.record_platform` set it; commissions are a separate ledger; refunds only for platform-collected payments. Money is DECIMAL + currency, never float, never summed across currencies.
- Commission/limit/retention values come from `settings`; if unset the feature is off or uses the documented fallback. Never hard-code them.
- Private files (contracts, verification documents, maintenance/support attachments, exports) live on the private disk and are served only by authorized streaming endpoints. Never create a public URL or symlink for them.
- Availability/occupancy and the client's property status are **derived**; don't add stored counters or status columns without a recorded reason.
- Lock in the global order (property → unit → room → bed → listing → booking → rental → payment/commission). Scheduled jobs must be idempotent.
- Role keys stay `tenant`/`landlord`; UI says Student/Owner. Admin routes are guarded by permissions only; never grant a permission the caller lacks (anti-escalation).
- A new library (XLSX, PDF, Markdown renderer, push SDK) needs its reason recorded in `DECISIONS_AND_OPEN_QUESTIONS.md` section C first.
- Abuse reports use the `abuse_reports` table and `reports.*` permissions; analytics use `analytics.*`/`exports.*`.

## Database
- Migrations are append-only after merge (never edit an existing one; use a new migration); follow the register and execution order in `DATABASE.md §9`. Numbers are identifiers, not execution order.
- Foreign keys on base columns of stored generated columns must be `RESTRICT` (MySQL error 1215); keep the one-active-per-rentable guards as `CASE WHEN` generated columns with UNIQUE indexes.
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
The negative scenarios in `ROLES_AND_PERMISSIONS.md §7` (1–29) stay automated; every new module adds its IDOR and private-document tests. Mutation-check security tests. Pest feature tests for every endpoint's happy path, validation, 401/403/404, and relevant business rules; the negative scenarios in `ROLES_AND_PERMISSIONS.md §6` stay automated. Frontend: Vitest + Testing Library for components/forms; Playwright for key flows.

## Documentation
Update affected docs whenever architecture, schema, API, permissions, or decisions change.
