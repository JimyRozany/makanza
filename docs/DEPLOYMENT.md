# Deployment, Environment, and Operations

## 1. Local development

Prerequisites (verify against the chosen Laravel/Next.js versions at scaffold time): PHP 8.3+ with extensions `pdo_mysql, mbstring, intl, gd or imagick, fileinfo, bcmath`; Composer 2; Node.js LTS + pnpm (or npm); MySQL 8; Git.

```bash
# MySQL
mysql -u root -p -e "CREATE DATABASE rental CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'rental'@'localhost' IDENTIFIED BY '<choose-a-password>'; GRANT ALL ON rental.* TO 'rental'@'localhost';"

# Backend (after Phase 1 scaffolding)
cd backend && composer install && cp .env.example .env && php artisan key:generate
php artisan migrate --seed && php artisan serve          # http://localhost:8000

# Website
cd website && pnpm install && cp .env.example .env.local && pnpm dev   # http://localhost:3000

# Tests / quality
cd backend && php artisan test && ./vendor/bin/pint --test
cd website && pnpm test && pnpm lint && pnpm typecheck
```

### backend/.env.example (values are placeholders)
```
APP_NAME="Rental Platform"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:3000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=rental
DB_USERNAME=
DB_PASSWORD=

SESSION_DRIVER=database
SESSION_DOMAIN=localhost
SANCTUM_STATEFUL_DOMAINS=localhost:3000
CORS_ALLOWED_ORIGINS=http://localhost:3000

FILESYSTEM_DISK=local
MEDIA_DISK=public
QUEUE_CONNECTION=sync
MAIL_MAILER=log
LOG_CHANNEL=stack
```
### website/.env.example
```
NEXT_PUBLIC_SITE_URL=http://localhost:3000
NEXT_PUBLIC_API_URL=http://localhost:8000/api/v1
API_INTERNAL_URL=http://localhost:8000/api/v1   # server-side fetches
```
No secrets in `NEXT_PUBLIC_*` variables.

### Server-side session reads (dashboards)
Dashboard layouts call `GET /me` from the Next.js server, forwarding the browser's cookies. Sanctum only
treats that request as stateful when `Origin`/`Referer` match `SANCTUM_STATEFUL_DOMAINS`, so the website
sends `Origin: NEXT_PUBLIC_SITE_URL`. Keep `NEXT_PUBLIC_SITE_URL` equal to a host listed in
`SANCTUM_STATEFUL_DOMAINS`, and set `FRONTEND_URL` (backend) to the same site so email links open the website.

### Common issues
- **419 CSRF mismatch:** call `/sanctum/csrf-cookie` first, send `X-XSRF-TOKEN`, use `credentials: 'include'`, and ensure `SANCTUM_STATEFUL_DOMAINS` and `SESSION_DOMAIN` match the browser host (`localhost` vs `127.0.0.1` differ).
- **CORS errors:** origin must be in the allow-list; `supports_credentials=true`; no wildcard origin with credentials.
- **Images not loading:** run `php artisan storage:link`; allow the API host in `next.config` image remote patterns.
- **Generated-column migrations failing:** requires MySQL 8 (MariaDB syntax differs).

## 2. Production architecture (initial, simple)

```mermaid
flowchart LR
  U[Users] --> CDN[HTTPS / reverse proxy]
  CDN --> W[Next.js server - Node]
  CDN --> A[PHP-FPM + Nginx: Laravel API]
  W --> A
  A --> DB[(Managed MySQL + backups)]
  A --> S[(Local disk or S3-compatible bucket)]
```
- Two deployables: `website` (Node process, or a platform host with Next.js support) and `backend` (Nginx + PHP-FPM, `public/` as docroot). A single VPS or two small hosts is sufficient initially. No Kubernetes, Redis, or microservices.
- **Recommended topology:** `example.com` (website) and `api.example.com` (API) under one registrable domain; if not possible see BFF fallback in `ARCHITECTURE.md §4`.
- HTTPS everywhere; HSTS; `SESSION_SECURE_COOKIE=true`; `APP_DEBUG=false`; `APP_ENV=production`.
- Secrets only in the host's secret store / environment, never in git.

## 3. Release procedure
1. Backup DB (or confirm last automated backup).
2. Deploy backend: `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `config:cache route:cache view:cache`, reload PHP-FPM.
3. Deploy website: `pnpm build`, restart server.
4. Smoke test: health endpoint, login, public search, a listing page.
**Rollback:** redeploy the previous release artifact; migrations should be backward-compatible (expand → migrate → contract) so the previous code runs on the new schema; restore from backup only for data corruption.

## 4. MySQL
Managed MySQL 8 preferred. Daily automated backups + point-in-time recovery where offered; retain ≥14 days; **perform a restore drill before launch** (Phase 7). Dedicated least-privilege app user; no remote root access.

## 5. File storage
Start with local disk (persistent volume, backed up); public images via web server or CDN; private disk not web-accessible. Switch to S3-compatible by changing disk env/config.

## 6. Logging, monitoring, operations
Laravel `daily` logs (JSON optional) with `request_id`; error tracker (provider TBD); uptime check on `/api/v1/health`. Queue worker (supervisor) and `schedule:run` cron are required once expiry jobs/queued notifications are enabled (Phase 5): `* * * * * php artisan schedule:run`.

## 7. Future scaling (not now)
Redis for cache/queues/rate limits, CDN for images, read replica, dedicated search engine (when MySQL search is demonstrably too slow), object storage, horizontal app servers.
