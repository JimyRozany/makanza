# Student Housing Platform

A student housing marketplace where **Owners** publish properties (whole units, rooms or beds) and **Students** search, save, book and rent them; the platform earns a commission and is run by an admin team with staff roles. This repository holds the **Laravel REST API** and the **Next.js website** (public site + Student, Owner and Admin dashboards).

> **Re-plan note:** the project was first planned as a generic property rental marketplace. The real product is student housing, driven by `docs/ADMIN_REQUIREMENTS.md` (16 admin modules). Differences and impact on completed work: `docs/GAP_ANALYSIS.md`. Role keys stay `tenant`/`landlord`; the UI says Student/Owner.

> **Scope note:** The mobile application is built separately by another developer and is **out of scope** here. The API is designed to be consumed by it (see `docs/API_SPECIFICATION.md`), but no mobile code or planning lives in this repo.

## Current status

| Item | Status |
|---|---|
| Architecture, database, API, permissions, roadmap docs | Written (in `docs/`) |
| Laravel application (`backend/`) | Scaffolded & configured (Phase 1 complete) |
| Next.js application (`website/`) | Scaffolded & configured (Phase 1 complete) |
| Phase 2 – users, roles, permissions | Done |
| Phase 3a – reference data (locations, types, amenities, currencies) | Done (API + tests) |
| Phase 3b – properties and units (landlord CRUD, ownership, admin read view) | Done (API + tests) |
| Phase 3c – property images (secure upload, ordering, cover) | Done (API + tests) |
| Re-plan to student housing (gap analysis, new modules, decisions) | Corrected docs approved; compatibility batch C completed |
| Batch C – compatibility batch (rooms/beds, rental mode, approval status, user statuses, admin property permissions) | Done (API + tests) |
| Phase 3d – listings workflow, audit, settings and public listing query | Done (API + tests; MySQL verified) |
| Phase 3e – universities, student profiles, nearby places, categories | Done (API + tests; MySQL verified) |
| Phase 4 – public website and search (EN/AR, RTL, SEO, catalog pages, states) | Done (server-rendered website + tests; Lighthouse baseline recorded) |
| Phase 5 – bookings, rentals, payments, commissions, refunds, dashboards and website UI | Completed and verified 2026-11-21 (see plan for remaining follow-ups) |
| Phases 6–9 | Planned (`docs/IMPLEMENTATION_PLAN.md`) |
| Automated tests | Pest **140 passing** on SQLite and MySQL 8.0 (1121 assertions); Vitest **33 passing**; Playwright **3 passing** (search → detail, Arabic RTL, runner sanity) against a temporary seeded MySQL database; ESLint, `tsc --noEmit`, `next build` and Pint passed. Lighthouse mobile baseline (`/en`): performance 80, accessibility 100, best practices 100, SEO 100. Verified 2026-11-19. |

Current step: **Phase 6 – communication, reviews, support and maintenance** is in progress (restarted part by part on 2026-11-29; 6.1 messaging and 6.2 notification management closed; 6.3 device tokens backend implemented, pending the owner's Pest run — see `docs/AI_PROGRESS.md`). Phase 5 was closed and owner-reported verification completed on 2026-11-21; follow-ups include booking-flow Playwright E2E and a manual browser pass. Arabic + English with RTL at launch (D54); private files use a named `private` disk (D55).

## Objectives

1. Let Owners manage properties, units, rooms, beds, rental listings, bookings, rentals, contracts and rent records.
2. Let anyone browse published listings; let Students favorite, book, rent, pay-track, review, report maintenance, get support and message.
3. Give the platform team approval, moderation, finance tracking (commissions, refunds), user management, reports/export, CMS, marketing and auditing, with granular staff roles.
4. Keep the backend a secure, versioned, documented API usable by any client (the mobile app is built elsewhere).
5. Stay extensible (payment gateway, e-signature, agencies) without a rewrite.

## Confirmed stack

- **Backend:** Laravel (PHP), MySQL, Laravel Sanctum, Spatie Laravel Permission, Pest (or PHPUnit), OpenAPI documentation (Scribe).
- **Frontend:** Next.js (App Router) + React + TypeScript, Tailwind CSS, React Hook Form + Zod, TanStack Query for client-side server state.
- Exact package versions are chosen when implementation starts. No new dependency without a recorded reason (`docs/DECISIONS_AND_OPEN_QUESTIONS.md` §C).

## Roles

Guest · **Student** (`tenant`) · **Owner** (`landlord`) · Platform owner (`platform_owner`) · staff roles (`support_agent`, `moderator`, `finance`, `content_manager`, custom). Details: `docs/ROLES_AND_PERMISSIONS.md`.

## Scope

Launch scope: auth & profiles (student profile, verification) · locations, universities, faculties, nearby places, categories, amenities · property → unit → room → bed hierarchy with rental modes · property approval · listings per rentable · public search · favorites · bookings → rentals → contracts · rent payment records, commissions, refunds (**record-keeping only, no payment gateway**) · maintenance · reviews · support (tickets, complaints, disputes) · notifications (templates, bulk, history, device-token API) · messaging · full admin dashboard, reports and CSV/XLSX/PDF export, staff accounts · CMS and marketing · settings, file management, audit logs. See `docs/FEATURES_AND_ROADMAP.md`.

## High-level architecture

```
Browser ──> Next.js (SSR/RSC, dashboards) ──> Laravel API /api/v1 ──> MySQL (+ private file disk)
Other clients (e.g. mobile, built elsewhere) ─────────┘
```

Laravel is a modular monolith and the single source of truth for business rules and authorization. See `docs/ARCHITECTURE.md`.

## Repository layout

```
backend/   Laravel API
website/   Next.js site
docs/      Blueprint documents
```

## Documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Database](docs/DATABASE.md)
- [API specification](docs/API_SPECIFICATION.md)
- [Roles & permissions](docs/ROLES_AND_PERMISSIONS.md)
- [Features & roadmap](docs/FEATURES_AND_ROADMAP.md)
- [Implementation plan](docs/IMPLEMENTATION_PLAN.md)
- [Gap analysis (admin requirements vs. plan)](docs/GAP_ANALYSIS.md)
- [Admin requirements (client, verbatim)](docs/ADMIN_REQUIREMENTS.md)
- [AI agent guide](docs/AI_AGENT_GUIDE.md)
- [Decisions & open questions](docs/DECISIONS_AND_OPEN_QUESTIONS.md)
- [Deployment & environment setup](docs/DEPLOYMENT.md)

## Development setup (summary)

Prerequisites: PHP 8.3+ (confirm against the chosen Laravel version), Composer 2, Node.js LTS, a package manager (pnpm or npm), MySQL 8. From Phase 5 a queue worker and the scheduler are also required. Full steps, env examples, and common issues are in `docs/DEPLOYMENT.md`.

## AI-assisted development workflow

For limited AI sessions, use the task-based, checkpointed workflow rather than uploading the entire repository. Start with: [AI Context](docs/AI_CONTEXT.md), [AI Agent Guide](docs/AI_AGENT_GUIDE.md), [AI Workflow](docs/AI_WORKFLOW.md), [AI Task Template](docs/AI_TASK_TEMPLATE.md), [AI Progress](docs/AI_PROGRESS.md), and [AI Handoff](docs/AI_HANDOFF.md). Deliver task-sized bundles and only changed files; Git remains the local source of truth.
