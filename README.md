# MAKANZA — real-estate platform (backend and docs)

MAKANZA lists property for sale and for rent in Beni Suef: apartments, studios, villas, shops, and student rooms and beds. Advertisers (owners) verify their identity once, then publish listings within a subscription plan; seekers search, save, request viewings and book rentals. A staff team runs the platform from the admin dashboard. Arabic and English, right-to-left supported.

This repository holds the **Laravel REST API** (`backend/`) and the **project documents** (`docs/`). The website is the separate Next.js project in `../jebril frontend/makanza`. The mobile app is built elsewhere and is out of scope.

## Status (2026-12-31)

- Phases 1–9 accepted (D76, D86, D88). Stage R, the business-model restructure (subscriptions instead of commission, sale and shops, property separated from listing, mandatory advertiser verification), accepted on 2026-12-31 (D115).
- Current work: the production launch — `docs/LAUNCH_GUIDE_AR.md` (Arabic, step by step) and `docs/RUNBOOK.md` §1.
- Details: `docs/AI_PROGRESS.md` and `docs/AI_HANDOFF.md`.

## Layout

```
backend/                          Laravel 13 API (PHP 8.3, MySQL 8, Sanctum, Spatie permissions, Pest)
docs/                             Specifications, plans, runbook and handoff notes
DECISIONS_AND_OPEN_QUESTIONS.md   Every product decision (D1–D115) and open question
GAP_ANALYSIS.md                   Historical: admin requirements vs. the first plan (2026-11)
```

## Main documents

| Topic | File |
|---|---|
| Launch steps (Arabic) | [docs/LAUNCH_GUIDE_AR.md](docs/LAUNCH_GUIDE_AR.md) |
| Operations, scheduler, backups, launch checklist | [docs/RUNBOOK.md](docs/RUNBOOK.md) |
| Environment and deployment | [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) |
| API contract | [docs/API_SPECIFICATION.md](docs/API_SPECIFICATION.md) |
| Database | [docs/DATABASE.md](docs/DATABASE.md) |
| Roles and permissions | [docs/ROLES_AND_PERMISSIONS.md](docs/ROLES_AND_PERMISSIONS.md) |
| Architecture | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) |
| Roadmap and plan | [docs/FEATURES_AND_ROADMAP.md](docs/FEATURES_AND_ROADMAP.md), [docs/IMPLEMENTATION_PLAN.md](docs/IMPLEMENTATION_PLAN.md), [docs/STAGE_R_RESTRUCTURE_PLAN.md](docs/STAGE_R_RESTRUCTURE_PLAN.md) |
| Website ↔ API map | [docs/MAKANZA_INTEGRATION_MAP.md](docs/MAKANZA_INTEGRATION_MAP.md) |
| Demo accounts and data (development only) | [docs/DEMO_DATA.md](docs/DEMO_DATA.md) |
| Decisions | [DECISIONS_AND_OPEN_QUESTIONS.md](DECISIONS_AND_OPEN_QUESTIONS.md) |
| Progress and handoff | [docs/AI_PROGRESS.md](docs/AI_PROGRESS.md), [docs/AI_HANDOFF.md](docs/AI_HANDOFF.md) |

## Local development (summary)

```bash
cd backend && composer install && cp .env.example .env && php artisan key:generate
php artisan migrate:fresh --seed && php artisan serve      # http://localhost:8000 (demo data in local only)
php artisan test --compact                                 # Pest
```

Website: see `../jebril frontend/makanza` (`npm ci`, `.env.local` with `NEXT_PUBLIC_API_URL=http://localhost:8000`, `npm run dev`). Full steps and common issues: `docs/DEPLOYMENT.md`.
