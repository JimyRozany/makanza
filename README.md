# Property Rental Marketplace

A rental marketplace where landlords publish properties and tenants search, save, and request them. This repository holds the **Laravel REST API** and the **Next.js website** (public site + three dashboards).

> **Scope note:** The mobile application is built separately by another developer and is **out of scope** here. The API is designed to be consumed by it (see `docs/API_SPECIFICATION.md`), but no mobile code or planning lives in this repo.

## Current status

| Item | Status |
|---|---|
| Architecture, database, API, permissions, roadmap docs | Written (in `docs/`) |
| Laravel application (`backend/`) | Scaffolded & configured (Phase 1 complete) |
| Next.js application (`website/`) | Scaffolded & configured (Phase 1 complete) |
| Phase 2 – users, roles, permissions | Backend done; website auth pages and dashboard guards done; email-link fix awaiting a Pest run |
| Automated tests | Vitest: 19 passing; `tsc` and ESLint clean. Pest: run `php artisan test` locally (new `EmailLinksTest` not yet run) |

Next step: finish verifying Phase 2, then **Phase 3 – Locations, properties, units, listings** in `docs/IMPLEMENTATION_PLAN.md`.

## Objectives

1. Let landlords manage properties, units, and rental listings.
2. Let anyone browse published listings; let tenants favorite, request, and message.
3. Give the platform owner moderation, user management, and auditing.
4. Keep the backend a secure, versioned, documented API usable by any client.
5. Stay extensible (leases, verification, agencies, monetization) without a rewrite.

## Confirmed stack

- **Backend:** Laravel (PHP), MySQL, Laravel Sanctum, Spatie Laravel Permission, Pest (or PHPUnit), OpenAPI documentation.
- **Frontend:** Next.js (App Router) + React + TypeScript, Tailwind CSS, React Hook Form + Zod, TanStack Query for client-side server state.
- Exact package versions are chosen when implementation starts. Nothing is assumed installed.

## Roles

Guest · Tenant · Landlord · Platform Owner (admin). Details: `docs/ROLES_AND_PERMISSIONS.md`.

## Core features (MVP)

Auth & profiles · locations & amenities · properties → units → rental listings · image management · listing moderation workflow · public search/filter/sort · favorites · rental requests · viewing appointments · notifications · messaging · admin moderation, reports, audit logs.

## High-level architecture

```
Browser ──> Next.js (SSR/RSC, dashboards) ──> Laravel API /api/v1 ──> MySQL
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
- [AI agent guide](docs/AI_AGENT_GUIDE.md)
- [Decisions & open questions](docs/DECISIONS_AND_OPEN_QUESTIONS.md)
- [Deployment & environment setup](docs/DEPLOYMENT.md)

## Development setup (summary)

Prerequisites: PHP 8.3+ (confirm against the chosen Laravel version), Composer 2, Node.js LTS, a package manager (pnpm or npm), MySQL 8. Full steps, env examples, and common issues are in `docs/DEPLOYMENT.md`.
