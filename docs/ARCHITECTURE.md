# Architecture

## 1. System boundaries

```mermaid
flowchart LR
  V[Visitor / Tenant / Landlord / Admin browser] --> N[Next.js website]
  N -->|HTTPS JSON, /api/v1| L[Laravel API]
  M[Other API clients - built separately] -->|HTTPS JSON, bearer token| L
  L --> DB[(MySQL)]
  L --> FS[(File storage: local disk -> S3-compatible later)]
  L -.optional later.-> Q[Queue / Mail / Push providers]
```

- **In scope:** Laravel API, MySQL, Next.js website (public + 3 dashboards).
- **Out of scope:** the mobile app. The API must not depend on Next.js or browser-only behavior.
- Next.js never touches the database. Laravel enforces all business rules and authorization; frontend checks are UX only.

## 2. Backend (Laravel modular monolith)

One Laravel app. **Decision:** keep the standard `app/` tree with a light per-module grouping (no custom framework, no `app/Domain`):

```
backend/app/
├── Enums/                 # ListingStatus, RentalRequestStatus, AppointmentStatus, RentalPeriod ...
├── Http/
│   ├── Controllers/Api/V1/
│   │   ├── Auth/ Public/ Landlord/ Tenant/ Admin/
│   ├── Requests/          # Form Requests, grouped per module
│   ├── Resources/         # API Resources, grouped per module
│   └── Middleware/        # request-id, locale, active-user check
├── Models/                # Eloquent models (flat, namespaced by module only if it grows)
├── Policies/              # object-level authorization
├── Services/              # only for multi-step/transactional workflows
│   ├── Listings/ (ListingWorkflowService)
│   ├── RentalRequests/ (RentalRequestService)
│   ├── Appointments/ Messaging/ Media/
├── Events/ Listeners/ Notifications/ Jobs/
└── Support/               # ApiError, pagination helpers, AuditLogger
backend/routes/api/v1.php  # versioned routes, grouped by audience
backend/database/{migrations,seeders,factories}
backend/tests/{Unit,Feature}
```

Module boundaries (logical, not packages): Auth/Users · Access control · Locations · Properties & Units · Listings · Media · Search · Favorites · Rental requests · Appointments · Messaging · Notifications · Moderation (reports) · Admin & audit · (future) Leases, Billing, Verification, Agencies.

Rules:
- Thin controllers: authorize → validate (Form Request) → call model/service → return Resource.
- A **Service** exists only for workflows that span several models or need transactions/locks (listing status transitions, rental request creation/response, appointment scheduling, image reordering). Simple CRUD stays in controllers/models. **No Repository pattern.**
- Controlled states are PHP backed Enums, cast on models, with transition methods (`canTransitionTo`).
- Domain events (e.g. `RentalRequestSubmitted`) trigger Laravel Notifications and audit entries via listeners. Queue driver defaults to `sync`/`database`; no Redis required.

## 3. Frontend (Next.js App Router)

```
website/src/
├── app/
│   ├── (public)/            # home, search, listings/[slug], locations/[slug], about, contact, faq, privacy, terms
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
- i18n: structure routes/strings so Arabic (RTL) + English can be added; whether both ship at launch is an **open question**.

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

## 6. File storage

- Laravel Filesystem abstraction; `public` disk (images, served via CDN/web server) and `private` disk (future verification documents, served only through authorized, signed/streamed endpoints).
- Disk names come from env (`FILESYSTEM_DISK`, `MEDIA_DISK`), so moving to S3-compatible storage needs no business-code changes.
- Details (limits, paths, validation) in `API_SPECIFICATION.md §Images`.

## 7. Integration boundaries

| Concern | Boundary | Default now |
|---|---|---|
| Mail | Laravel Mail | `log` driver locally; provider TBD |
| Maps | Frontend component behind an interface; backend only stores lat/lng | none selected |
| Search | MySQL queries behind a `ListingSearch` query class | MySQL |
| Queue | Laravel queue | `sync` → `database` when needed |
| Real-time | none | polling for messages |
| Payments | none | out of MVP |

## 8. Extensibility decisions

- Unit/listing split allows multiple units per building and relisting over time.
- `currency_code` + `rental_period` on listings; no hardcoded currency/period.
- `properties.landlord_id` is the MVP primary owner; a future `property_memberships` table adds co-owners/agency staff. All ownership checks go through **one** policy helper (`PropertyPolicy::manage`) so the future change is localized.
- Spatie permissions make finer admin roles a seeding change, not a code rewrite.
- Polymorphic `status_histories`, `reports`, `audit_logs` absorb new entity types.
- Commercial modules attach to `users`/`rental_listings` via their own tables; the core workflow never depends on them.
