# AI Task Template

Copy this file for each session and fill in the task. Keep the task narrow; do not assign an entire phase.


## Task metadata
- **Task ID:** [phase.task-subtask]
- **Title:** [short title]
- **Status:** NOT STARTED
- **Scope:** [Backend / Website / Cross-layer / Docs]
- **Depends on:** [completed tasks, if any]

## Objective
[One or two sentences describing the outcome, not the implementation plan.]

## Included requirements
- [ ] [Requirement 1]
- [ ] [Requirement 2]
- [ ] [Requirement 3]

## Acceptance criteria
- [ ] [Observable success condition]
- [ ] [Validation and authorization behavior]
- [ ] [Relevant test expectation]
- [ ] [Docs/API/schema update if applicable]

## In scope
- [Explicit allowed behavior/files/modules]

## Out of scope
- [Related features that must not be implemented in this task]

## Relevant files/docs to read
- [Exact file paths; only include files that are known and relevant]

## Constraints / decisions
- Preserve existing architecture and project rules.
- No unapproved dependencies, refactoring, or business-rule assumptions.
- If the task reveals an undecided business value or contradicts a decision, stop and document the blocker rather than inventing a value.

## Verification requested
- [Specific commands or tests; agent must report any not run]

## Delivery
- Return only added/modified files in their original relative paths (patch preferred, small ZIP otherwise).
- Update `docs/AI_PROGRESS.md` and `docs/AI_HANDOFF.md`.
- Update `docs/IMPLEMENTATION_PLAN.md` only when status is evidence-backed; do not mark complete prematurely.
- Do not start another task.

## If interrupted or incomplete
Write a checkpoint before any further work:
- completed work
- files changed
- remaining work
- tests run and results
- blockers/known issues
- exact next step
Then return the checkpoint files and modified sources.
