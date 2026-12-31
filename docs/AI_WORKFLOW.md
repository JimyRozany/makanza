# AI Workflow — Low-Token Execution & Reliable Handoff

This workflow is designed for limited AI usage (including Claude Free in the browser), where project files are transferred as ZIP archives. The goal is to spend the session on implementation, preserve partial work, and make switching to another AI safe.


## 1. Operating principle
**The repository, Git history, and progress files are the source of truth—not the chat history.** Each session must have a narrowly scoped task and a recoverable delivery. Never attempt to finish an entire large phase in one prompt.

## 2. Source-of-truth order
1. Existing code (for implemented behavior).
2. `docs/IMPLEMENTATION_PLAN.md` (task status and order).
3. `docs/AI_PROGRESS.md` and `docs/AI_HANDOFF.md` (session state and next action; confirm against code/plan).
4. `docs/AI_CONTEXT.md` (quick project context).
5. Relevant detailed specifications only: API, architecture, database, permissions, decisions, and the applicable phase.
6. README only for high-level orientation. It must not override the implementation plan.

If a status mismatch is discovered, investigate and correct the relevant source document. Do not guess.

## 3. Task size and boundaries
- Work on **one execution task at a time**. Do not treat a whole phase as a task.
- A task must be deliverable within one limited AI session, ideally a coherent slice with a clear finish and verification.
- Split a task when it combines backend implementation, website UI, end-to-end integration, and broad testing, or when it requires unrelated files/modules.
- Keep the pieces cohesive: do not split a feature into arbitrary tiny edits that cannot be tested or delivered meaningfully.
- Use the project's phase/task numbering; add execution sub-IDs in the task bundle (for example `6.1-A Backend core`, `6.1-B Website integration`, `6.1-C Verification`) without rewriting the roadmap numbering unless a planning change is needed.
- Do not start the next task “because tokens remain.” Stop after the assigned task and leave a clean handoff.

## 4. Browser ZIP workflow (current workflow)
The user currently transfers project files to the AI using ZIPs. Keep ZIPs small and task-specific.

### User prepares an input bundle
Include only:
- `docs/AI_CONTEXT.md`
- `docs/AI_AGENT_GUIDE.md`
- `docs/AI_WORKFLOW.md`
- `docs/AI_TASK_TEMPLATE.md`
- `docs/AI_PROGRESS.md`
- `docs/AI_HANDOFF.md`
- the filled-in task file
- the specific phase plan and relevant specification files
- the directly related source files, plus necessary dependencies for understanding interfaces

For cross-layer tasks, include related Backend and Website files. For backend-only tasks, omit unrelated website files and vice versa.

### Always exclude
- `backend/vendor/`
- the website's `node_modules/` and `.next/` (`jebril frontend/makanza`), build outputs and caches
- `.git/` from the transfer archive (Git remains local; provide commit hash/status as text if useful)
- real `.env` files, credentials, API keys, secrets, private uploads, logs, dumps, and personal data
- unrelated modules and documentation

Never ask the AI to reconstruct files that were not supplied. If a dependency is missing, ask for the smallest specific file set.

## 5. Mandatory execution sequence
1. Read Context, Guide, Workflow, Progress, Handoff, Task, and only relevant specification sections.
2. Inspect the supplied files; identify existing patterns and confirm scope. Do not perform a broad repository survey.
3. If a critical prerequisite file is missing or the task conflicts with a documented decision, report a concise blocker before coding.
4. Start coding promptly. Avoid lengthy plans, repeated summaries, and speculative alternatives.
5. Implement the task in coherent increments. After each completed increment, save the changed source files and update the progress/handoff records. Do not leave all file output until the final message.
6. Run only relevant verification commands available in the supplied environment. If dependencies/environment are missing, say exactly what could not be run.
7. Review changed files for scope creep, security, authorization, and consistency.
8. Update `AI_PROGRESS.md`, `AI_HANDOFF.md`, and the implementation-plan checkboxes/status only when evidence supports it. Update other docs if contracts, schema, permissions, architecture, or decisions changed.
9. Deliver **only changed/new files**, preserving paths. Prefer a patch. Otherwise provide a ZIP containing changed files only. Do not return the whole Backend/Website archive.
10. Stop. Do not start a second task.

## 6. Partial-work / low-usage safety protocol
At the first sign that the task is too large for the available session, reduce scope or split it. Before continuing into risky or broad work, checkpoint.

Checkpoint must include:
- task ID and status (`NOT STARTED`, `IN PROGRESS`, `PARTIAL`, `COMPLETE`, `BLOCKED`)
- completed requirements and source files changed
- exact unfinished requirements
- verification performed and results
- unresolved errors/blockers
- precise next step for a new AI

Do not spend the last available usage on verbose prose. Saving files and producing a usable handoff takes priority over optional polish, broad refactoring, or starting another feature.

**Important limitation:** A browser AI session may stop abruptly without warning and cannot guarantee an automatic save to local files. To reduce risk, request intermediate file deliveries/checkpoints at logical milestones. If the AI cannot write to a persistent workspace, it must return those checkpoint files as downloadable/transferable artifacts before proceeding further.

## 7. Verification rules
- Follow the project-specific test/security expectations in `AI_AGENT_GUIDE.md` and the plan.
- Run focused tests first; broader suite only if the task scope warrants it and usage/time allows.
- For DB changes, verify migrations and rollback on MySQL 8 and SQLite when the environment supports both; record unavailable environments honestly.
- Security tests should be meaningful and mutation-checked where required by the project.
- Never mark a task/phase complete solely because code was written. Completion requires relevant implementation, validation, authorization, tests, documentation, and acceptance criteria.
- Do not modify unrelated tests to make the task appear green.

## 8. Delivery format
At completion or interruption, return a compact delivery report:
- **Status:** COMPLETE / PARTIAL / BLOCKED
- **Task:** task ID and title
- **Implemented:** concise bullets
- **Files:** added/modified paths
- **Verification:** exact commands and results; distinguish not-run
- **Remaining:** unfinished work or known risks
- **Next task:** one precise next action

Provide a ZIP/patch containing changed files only and the checkpoint files. Confirm the archive contents before delivery.

## 9. Switching AI providers
A new AI must not need the old chat. Start it with the same project-specific task, the latest progress and handoff files, the relevant docs, and current source files. Ask it to verify the checkpoint against the supplied code before continuing; treat handoff text as a navigation aid, not unquestionable truth.
