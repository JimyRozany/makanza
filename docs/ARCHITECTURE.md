# Architecture

## 1. System boundaries

```mermaid
flowchart LR
  V[Visitor / Tenant / Landlord / Admin browser] --> N[Next.js website]
  N -->|HTTPS JSON, /api/v1| L[Laravel API]
  M[Other API clients - built separately] -->|HTTPS JSON, bearer token| L
  L --> DB[(MySQL)]
  L --> FS[(File storage: local disk -> S3-compatible later)]
  L --> Q[Queue worker + scheduler: exports, notifications, overdue and expiry jobs]
  L -.adapters, provider TBD.-> P[Mail / Push providers]
  L --> PF[(Private disk: contracts, documents, exports)]
```

- **Product:** a student housing platform. **In scope:** Laravel API, MySQL, Next.js website (public site + Student, Owner and Admin/staff dashboards).
- **Out of scope:** the mobile app. The API must not depend on Next.js or browser-only behavior.
- Next.js never touches the database. Laravel enforces all business rules and authorization; frontend checks are UX only.

## 2. Backend (Laravel modular monolith)

One Laravel app. **Decision:** keep the standard `app/` tree with a light per-module grouping (no custom framework, no `app/Domain`):

```
backend/app/
├── Enums/                 # ListingStatus, BookingStatus, RentalStatus, PaymentStatus, CommissionStatus, RentalMode, ApprovalStatus ...
├── Http/
│   ├── Controllers/Api/V1/
│   │   ├── Auth/ Catalog/ (public reference data) Landlord/ Tenant/ Admin/
│   ├── Requests/          # Form Requests, grouped per module
│   ├── Resources/         # API Resources, grouped per module
│   └── Middleware/        # request-id, locale, active-user check
├── Models/                # Eloquent models (flat, namespaced by module only if it grows)
├── Policies/              # object-level authorization
├── Services/              # only for multi-step/transactional workflows
│   ├── Listings/ (ListingWorkflowService)  Properties/ (PropertyApprovalService)
│   ├── Bookings/ (BookingService)  Rentals/ (RentalService: completion, occupancy)
│   ├── Payments/ (PaymentScheduleService, CommissionService, RefundService)
│   ├── Appointments/ Messaging/ Media/ (images, PrivateDocumentService)
│   ├── Support/ Maintenance/ Reviews/ Notifications/ (BroadcastService)
│   ├── Reports/ (AnalyticsQueries, ExportService)  Files/ (FileCatalog)  Settings/ (SettingsRegistry)
├── Events/ Listeners/ Notifications/ Jobs/
└── Support/               # ApiError, pagination helpers, AuditLogger
backend/routes/api/v1.php  # versioned routes, grouped by audience
backend/database/{migrations,seeders,factories}
backend/tests/{Unit,Feature}
```

Module boundaries (logical, not packages): Auth/Users (+ student profiles, verification) · Access control (Spatie, staff roles) · Locations & universities · Properties, units, rooms, beds (+ approval) · Listings (rentables) · Media · Search · Favorites · **Bookings** · **Rentals & occupancy** (+ contracts) · **Payments** (rent records, refunds) · **Commissions** · Appointments · Messaging · **Notifications management** (templates, broadcasts, device tokens) · **Reviews** · **Support** (tickets, complaints, disputes) · **Maintenance** · Moderation (abuse reports) · **CMS** · **Marketing** (campaigns, coupons, referral) · **Reports & export** · Admin & audit · Settings · File management · (future) Agencies, payment gateway, e-signature.

**Stage R (2026-12-27, D89–D110) changes these modules:**
- **Commissions and refunds are removed** (D89): no `commissions`/`refunds` tables, no platform-collected payments; `Payments` keeps rent records only.
- **Properties vs listings** (D101–D103, D110): the property carries type, category (residential/commercial) and type-specific fields with one hidden 1:1 unit; the **listing** carries purpose (rent/sale), audience, price terms and its own review status. Property approval is gone; only listings are reviewed.
- **Subscriptions** (D90–D93, D98): `plans`, `subscription_requests` (manual payment receipt, admin approval), `subscriptions` (30-day cycle, grace, Free default); `PlanResolver`, `ListingQuota`, `SubscriptionService`. Listing quotas are checked at submit/resume/renew.
- **Featured and priority** (D94, D95): featuring lives on the listing (`ListingFeatureService`: plan credits, admin and campaign placements); `ListingPriority` copies the plan tier onto listings for the default sort.
- **Statistics** (D96): `ListingStatistics` (view dedupe with an HMAC visitor key, daily counts, plan-gated stats). **Support priority** (D97) comes from the opener's plan.
- **Coupons** discount subscription requests (`CouponService`, D91); referrals are paused.
- **Advertiser identity gate** (D104–D106): `advertiser.verified` middleware on advertiser actions.

New-module rules (same style as before):
- **Services** exist for transactional workflows: booking completion (creates the rental, cancels competitors, pauses the listing, generates the payment schedule and commissions), refund approval, commission generation, rental-mode change, property approval/de-approval, broadcast fan-out, export generation. Everything else stays controller + model.
- **Policies** per model (`BookingPolicy`, `RentalPolicy`, `RentPaymentPolicy`, `CommissionPolicy`, `ContractPolicy`, `MaintenanceRequestPolicy`, `SupportCasePolicy`, `ReviewPolicy`, `ExportPolicy`…). Rooms/beds delegate to `PropertyPolicy::manage` through the parent property (the single place for owner-or-`properties.manage`).
- **Scheduled jobs** (Laravel scheduler, `database` queue; no Redis): booking expiry, rental activation/ending, overdue detection, featured expiry, export expiry, retention pruning and anonymization, scheduled broadcasts. All idempotent, chunked, history with a null actor.
- **Derived state, not stored:** availability/occupancy and the client's property status are computed in query classes (`RentableAvailability`), with indexes on `rentals`. No counters until profiling shows the need.

Rules:
- Thin controllers: authorize → validate (Form Request) → call model/service → return Resource.
- A **Service** exists only for workflows that span several models or need transactions/locks (listing status transitions, rental request creation/response, appointment scheduling, image reordering). Simple CRUD stays in controllers/models. **No Repository pattern.**
- Controlled states are PHP backed Enums, cast on models, with transition methods (`canTransitionTo`).
- Domain events (e.g. `RentalRequestSubmitted`) trigger Laravel Notifications and audit entries via listeners. Queue driver defaults to `sync`/`database`; no Redis required.

## 3. Frontend (Next.js App Router)

```
website/src/
├── app/
│   ├── (public)/            # home, search, listings/[slug], locations/[slug], universities/[slug], about, contact, faq, privacy, terms
│   ├── (auth)/              # login, register, forgot/reset password, verify email
│   ├── (dashboard)/
│   │   ├── admin/ landlord/ tenant/    # role-specific layouts + pages
│   ├── not-found.tsx, error.tsx, loading.tsx
│   ├── sitemap.ts, robots.ts
├── features/                # public, auth, admin, landlord, tenant (components, hooks, api, schemas per feature)
├── components/ui/           # accessible shared primitives
├── lib/api/                 # fetch wrapper, endpoint modules, error mapping
├── lib/auth/                # session helpers, route guards
├── schemas/                 # shared Zod schemas
├── hooks/  types/           # types aligned with/generated from OpenAPI
```

- Public pages: React Server Components with `fetch` caching + `revalidate`; listing pages get `generateMetadata`, canonical URLs, JSON-LD only for fields actually present.
- Dashboards: layouts check the session server-side and redirect by role; data via TanStack Query in client components. Hidden menus are UX only.
- Types: generate from the OpenAPI file when it exists; until then hand-written types in `types/` must match `API_SPECIFICATION.md`.
- i18n: Arabic (RTL) + English structure from the start; the default is **both at launch** (Q4, decide before Phase 4). UI labels: Student / Owner / Admin.

## 4. Authentication architecture

**Default (recommended): Sanctum SPA cookie authentication** when the website and API share a registrable domain (e.g. `app.example.com` + `api.example.com`).

```mermaid
sequenceDiagram
  participant B as Browser
  participant N as Next.js
  participant L as Laravel
  B->>L: GET /sanctum/csrf-cookie
  L-->>B: XSRF-TOKEN cookie
  B->>L: POST /api/v1/login (X-XSRF-TOKEN, credentials)
  L-->>B: Set-Cookie session (HttpOnly, Secure, SameSite=Lax)
  B->>L: GET /api/v1/me (cookie)
  Note over N,L: Server-side rendering of dashboards forwards the incoming Cookie header to Laravel
```

- Cookies are HttpOnly; no tokens in localStorage.
- Requires: `SESSION_DOMAIN=.example.com`, `SANCTUM_STATEFUL_DOMAINS`, CORS with `supports_credentials=true` and an explicit origin allow-list, HTTPS.
- **If the website and API end up on different registrable domains**, cookie auth breaks (third-party cookies). Fallback: a minimal Next.js route-handler proxy (BFF) that stores the Sanctum token in an HttpOnly cookie on the website's own domain and attaches it server-side. Do **not** build this unless the deployment topology requires it (open question).
- **Other API clients** (e.g. the mobile app) use Sanctum personal access tokens: `POST /api/v1/auth/token` returns a token for the given device name. Same endpoints, same policies. Tokens get abilities, expiry, and revocation on logout.

## 5. Request/response flow

```mermaid
flowchart LR
  R[Request] --> MW[Middleware: auth, throttle, active-user, request-id]
  MW --> FR[Form Request: validate + authorize rule]
  FR --> C[Controller]
  C --> P[Policy / Gate]
  C --> S[Service - only if multi-step]
  S --> DB[(MySQL, transaction)]
  C --> RES[API Resource]
  S --> EV[Events -> Notifications, Audit]
```

## 6. File storage, exports and file management

- Laravel Filesystem abstraction; `public` disk (property images and banners, served via CDN/web server) and `private` disk (contracts, verification documents, maintenance/support attachments, report exports), served **only** through authenticated, policy-checked, streamed endpoints (no public symlink, no direct URLs, `nosniff`, audited admin access).
- Disk names come from env (`FILESYSTEM_DISK`, `MEDIA_DISK`), so moving to S3-compatible storage needs no business-code changes.
- Details (limits, paths, validation) in `API_SPECIFICATION.md §Images`. Private documents are type-checked by real content, stored under generated paths, hashed (sha256), size-limited by config/settings (values unset until confirmed).
- **Exports (D46):** `POST /admin/exports` creates a `report_exports` row and queues a job that reads in chunks, writes CSV (no dependency), XLSX and PDF (libraries recorded in `DECISIONS…` section C before use) to a temp file on the private disk, then marks it `ready`. Download is an authorized stream; files expire by setting. CSV/XLSX cells starting with `= + - @` are neutralized. Reports aggregate per currency.
- **File management (D47):** a `FileCatalog` service lists and acts on the existing stores (images, contracts, verification, maintenance, support, exports) without a unified table; deletions follow per-kind rules; an orphan-cleanup command compares disk and database.

## 7. Integration boundaries

| Concern | Boundary | Default now |
|---|---|---|
| Mail | Laravel Mail | `log` driver locally; provider TBD (Q11) |
| Push | `PushSender` interface; only `device_tokens` + API contract here (the mobile app is built elsewhere) | `log`/`null` driver; provider TBD (Q28) |
| Maps | Frontend component behind an interface; backend only stores lat/lng | none selected |
| Search | MySQL queries behind a `ListingSearch` query class | MySQL |
| Queue / scheduler | Laravel queue + scheduler | `database` queue and `schedule:run` required from Phase 5 (exports, notifications, overdue/expiry jobs) |
| Real-time | none | polling for messages |
| Payments | none: rent record-keeping only (`rent_payments`); subscriptions are paid outside MAKANZA and activated by an admin from the receipt (D90); commissions and refunds removed in Stage R (D89) | gateway later (Q19) |

## 8. Extensibility decisions

- Unit/listing split allows multiple units per building and relisting over time.
- `currency_code` + `rental_period` on listings; no hardcoded currency/period.
- `properties.landlord_id` is the MVP primary owner (rentals/payments snapshot `owner_id`); a future `property_memberships` table adds co-owners/agency staff. All ownership checks go through **one** policy helper (`PropertyPolicy::manage`) so the future change is localized.
- Spatie permissions make finer admin roles a seeding change, not a code rewrite.
- Polymorphic `status_histories`, `reports`, `audit_logs` absorb new entity types.
- Money modules attach via their own tables (`rent_payments` for rentals; `subscription_requests`/`subscriptions` for advertisers, Stage R); a future gateway plugs in beside them without changing the booking/rental or subscription workflow. (Commissions and refunds were removed in Stage R, D89.)
- Staff roles are permission subsets (Spatie); admin routes depend on permissions only.
