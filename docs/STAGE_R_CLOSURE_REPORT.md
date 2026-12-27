# Stage R — Closure Report (R9)

**Date:** 2026-12-27 · **Scope:** decisions D89–D110 (`files/DECISIONS_AND_OPEN_QUESTIONS.md`), plan `STAGE_R_RESTRUCTURE_PLAN.md` · **Status:** implemented, **waiting for owner acceptance**. The production launch steps (`RUNBOOK.md` §1) start only after acceptance (D109).

## 1. Modules and commits

| Module | Backend (`files`, branch `stage-r`) | Website (`jebril frontend/makanza`, branch `mohamed-gamal`) | Contract |
|---|---|---|---|
| R1 accounts gate, home redirect | `6c9c58c` | `bccb577` | API §11.1 |
| R2 browser autosave | — | `75e4b15` | D108 |
| R3 property / listing separation, sale, shops | `0be5f24` | `152b20e` | API §11.3 |
| R4 remove commission, refunds, platform collection | `b1f8280` | `152b20e` | API §11.2 rows R4 |
| R5 subscriptions | `6f37f29`, `ebadc65` | `792f586` | API §11.4 |
| R6 featured listings and priority sort | `9d1cb4c` | `2fafd11` | API §11.5 |
| R7 statistics and support priority | `f8d44a2` | `2fafd11` | API §11.6 |
| R8 coupons on subscriptions | `8e1637d` | `2fafd11` | API §11.7 |
| R9 copy, docs, OpenAPI, checks | this commit | `e473fc0` | — |

The integration matrix is in `MAKANZA_INTEGRATION_MAP.md` (section "Stage R integration matrix"). Breaking API changes are listed in `API_SPECIFICATION.md` §11.2.

## 2. Verification evidence
- **Backend suite:** `php artisan test --parallel` → see AI_PROGRESS for the final count (R8: 389 passed, 3281 assertions; R9 re-run after the seeder copy changes).
- **Migrations:** every Stage R migration was checked forward → rollback → forward on **SQLite** and **MySQL 8**; the MySQL dev database was rebuilt with `migrate:fresh --seed` (exit 0).
- **Scheduler:** `subscriptions:expire`, `listings:expire`, `subscriptions:remind`, `campaigns:tick`, `listing-views:prune` run on MySQL (exit 0); `schedule:list` shows them.
- **Website:** `npx tsc --noEmit` 0 errors; `npm run build` (Next.js production build) exit 0, 155 pages generated.
- **Browser pass (in-app browser, MySQL demo data, 2026-12-27):** public `/ar/plans` (live plans), `/en/search` (featured block, recommended sort), advertiser `landlord@` My subscription (Premium, 14/15 feature credits, request history, coupon field) and `/en/owner/stats` (713 views over 30 days, daily chart), admin Subscriptions (payment requests queue with the pending renewal) and Marketing → Subscription coupons. No console errors on the admin screens. In the dev server only, `/search` logged a stale server-render chunk error (`useFeaturedListings is not a function`) from hot reload; the production build compiles the same code without error.
- **OpenAPI:** regenerated with `php artisan scribe:generate` (386 endpoints; `.scribe/`, `resources/views/scribe`; the OpenAPI/Postman files are written to `storage/app/private/scribe/`).

## 3. Implementation defaults for owner review
These rules were not fully settled by D89–D110. Each is the most conservative reading and is easy to change.

**Subscriptions (R5)**
1. Approving a request re-checks the listing quota; only one pending request per advertiser (409).
2. A renewal extends from the later of the end date and the approval time.
3. During grace, choosing a different plan starts a new 30-day cycle.
4. A downgrade is paid at the lower price and starts at the current end date.
5. With no plans configured there is no limit (development safety); production seeds `PlanSeeder`.
6. The listing kept on Free starts its 120-day Free period when the subscription ends.
7. Added `GET /landlord/subscription/quote` so the advertiser sees the exact amount before paying.

**Featured and priority (R6)**
8. Credits are granted only while the subscription is **active** (not in grace); the cycle is the 30-day window ending at the next cycle boundary before `ends_at`.
9. A credit can be spent on any **published** listing; a published listing that is fully rented (not shown publicly) can still be featured.
10. Admin featuring without an end date and without a campaign runs until removed.
11. Featured listings also appear in the normal results; they are not boosted there.

**Statistics and support (R7)**
12. Views are recorded by a browser call `POST /listings/{slug}/views` (the detail page is server-rendered), with a first-party cookie `makanza_vid` (1 year) for guests.
13. **Retention `retention.listing_views_days` = 365** (proposed in the plan; changeable in Settings). `views_total` counts views within that window.
14. Support priority is fixed when the case is opened.

**Coupons (R8)**
15. Upgrades (prorated difference) take no coupon.
16. A coupon for N months is applied to the next N − 1 monthly payments automatically; limits and dates are checked at the first month; a disabled coupon stops the remaining months.
17. A coupon may never make the amount zero (percent must be under 100; a free month waits for the referral-reward decision).
18. A rejected or cancelled request gives its coupon month back; campaign analytics count approved requests only.

**Website**
19. The wizard keeps server ids inside the local draft; at least one photo is needed to move past the photos step (saving a draft needs none).
20. Home section "Featured places" tops up with the newest listings when fewer than 4 are featured; the hero/FAQ copy now speaks to seekers and advertisers (D109) while the student-housing page and audience stay.

## 4. Test rewrites (removed concepts)
Tests that asserted commission, refunds, platform-collected payments, property approval or property featuring were rewritten to assert the Stage R behaviour or that the old endpoint is gone (404): `CouponTest` (scenario 28 now on subscription requests), `CampaignTest`, `CampaignAnalyticsTest`, `AuditLogTest`, `PublicListingSearchTest`, `AdminDashboardTest` (revenue), plus the R3/R4 rewrites listed in AI_PROGRESS. No test file was deleted without a Stage R replacement.

## 5. Open items (not blockers)
- **BACKEND READY / FRONTEND SCREEN MISSING:** admin property-type management (`/admin/property-types`, type-specific fields) has no approved screen (D109); types are seeded.
- The main demo advertiser `landlord@` is intentionally unverified (shows the banner); use `landlord2@` to submit requests.
- Later decisions (CLAUDE.md "After Stage R"): payment gateway, annual billing, referral reward, office/land property types, company multi-staff accounts, statistics export (D96).

## 6. Acceptance requested
Please review §3 (defaults) and run the browser checks in `DEMO_DATA.md`. After explicit acceptance, follow `RUNBOOK.md` §1 (now including `PlanSeeder`, subscription payment methods and plan review).
