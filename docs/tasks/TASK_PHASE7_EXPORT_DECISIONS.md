# Task: Phase 7 Preflight — Recommend XLSX/PDF Export Dependencies

- **Task ID:** PREP-7-EXPORT-DECISIONS
- **Status:** NOT STARTED
- **Scope:** Documentation / dependency review only
- **Workspace:** `/home/mohamed/Projects/Makanza`

## Objective
Prepare evidence-based recommendations for PD1 (XLSX export) and PD2 (PDF export), which the official implementation plan requires to be recorded before Phase 7. Do not install packages or implement export functionality.

## Read only these sources first
1. `files/docs/DECISIONS_AND_OPEN_QUESTIONS.md` — section C (PD1 and PD2).
2. `files/docs/docs/IMPLEMENTATION_PLAN.md` — Phase 7, especially 7.4.
3. `files/docs/docs/AI_WORKFLOW.md` — low-token execution and no unapproved dependencies.
4. `files/backend/composer.json` and `files/backend/composer.lock` — inspect installed PHP packages; do not dump the entire lockfile.
5. `files/backend/config/filesystems.php`, relevant export/report code if any, and the existing queue/job conventions only if needed.
6. `files/backend/CLAUDE.md` and `files/backend/AGENTS.md` for backend rules.
7. The target frontend is `jebril frontend/makanza`, but this preflight should not need broad frontend inspection.

## Required investigation
### PD1 — XLSX
- Check whether an already-installed package or Laravel/native capability satisfies XLSX generation.
- Compare at most 2–3 realistic options, including memory behavior for large exports, streaming/chunk support, maintenance/compatibility with the project's PHP/Laravel versions, and licensing.
- Recommend one option, explain trade-offs, and identify any required approval.

### PD2 — PDF
- Check whether an already-installed package or existing infrastructure satisfies PDF generation.
- Compare at most 2–3 realistic options for HTML-to-PDF summary reports, compatibility with the actual deployment environment, external binary/runtime requirements, fonts/Arabic/RTL support, and licensing.
- Recommend one option, explain trade-offs, and identify deployment implications.

## Hard constraints
- Do not install, update, remove, or modify any dependency.
- Do not edit `composer.json`, `composer.lock`, npm manifests, or lockfiles.
- Do not implement endpoints, jobs, exports, migrations, UI, or tests.
- Do not make the final decision on behalf of the owner.
- Do not assume that a package is installed; verify from the project files/environment.
- Do not read `.env` or reveal secrets.
- Do not perform a full repository scan.

## Deliverable
Create a short report at:
`files/docs/PHASE7_EXPORT_LIBRARY_RECOMMENDATION.md`

The report must contain:
- Current installed package evidence (package + version, if verified).
- PD1 comparison and recommendation.
- PD2 comparison and recommendation.
- Operational/deployment risks, especially Arabic/RTL PDF rendering.
- Clear owner approval questions, with the exact decision wording to copy into `DECISIONS_AND_OPEN_QUESTIONS.md`.
- Explicit statement that no packages were installed and no application code was changed.

Do not edit `DECISIONS_AND_OPEN_QUESTIONS.md` yet. Wait for owner approval.

## Verification
No tests are expected because this is a documentation-only investigation. Confirm that no dependency manifests or application source files changed.

## Final response format
- Status: COMPLETE / PARTIAL / BLOCKED
- Findings for PD1 and PD2
- Recommended choices and why
- Owner decisions still required
- Files created
- Confirmation that no dependencies or application code were changed
- Next action: wait for owner approval, then record PD1/PD2 and begin Phase 7 according to the roadmap
