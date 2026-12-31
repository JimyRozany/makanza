# Deployment, Environment, and Operations

## 1. Local development

Prerequisites (verify against the chosen Laravel/Next.js versions at scaffold time): PHP 8.3+ with extensions `pdo_mysql, mbstring, intl, gd or imagick, fileinfo, bcmath`; Composer 2; Node.js LTS + pnpm (or npm); MySQL 8; Git. **Image uploads need `ext-gd` built with JPEG, PNG and WebP support** (`ext-exif` recommended so photo rotation is preserved).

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
PRIVATE_DISK=private        # contracts, documents, exports; never web-accessible. NOT configured yet (verified: no `private` disk in config/filesystems.php, no variable in .env.example); added in Phase 5.0 (D55)
QUEUE_CONNECTION=sync       # use `database` from Phase 5 (exports, notifications, jobs)
MAIL_MAILER=log
LOG_CHANNEL=stack
```
### website/.env.example
The target website (`jebril frontend/makanza/.env.example`) reads:
```
NEXT_PUBLIC_API_URL=http://localhost:8000      # API origin, without /api/v1; read at build time
API_INTERNAL_URL=http://127.0.0.1:8000         # optional, server-side fetches; falls back to the public one
NEXT_PUBLIC_SHOW_TEST_ACCOUNTS=1               # optional, local demo shortcuts on sign-in; never in production
```
No secrets in `NEXT_PUBLIC_*` variables.

### Image uploads: PHP and web server settings
A request may carry up to 20 files of 5 MB. Recommended: `upload_max_filesize=6M`, `post_max_size=110M`, `max_file_uploads=20`, `memory_limit=256M` (decoding a 24-megapixel image needs about 100–200 MB), and the same body limit in the reverse proxy (e.g. nginx `client_max_body_size 110m`). With `MEDIA_DISK=public` run `php artisan storage:link` once per environment. Optional variables: `MEDIA_DISK`, `MEDIA_VISIBILITY`, `MEDIA_MAX_SIZE_KB`, `MEDIA_MAX_PER_REQUEST`, `MEDIA_MAX_PER_PROPERTY`, `MEDIA_MAX_PIXELS`, `MEDIA_RESIZE_LONG_SIDE`. For an S3-compatible bucket set `MEDIA_DISK=s3` and make sure the bucket serves uploaded objects publicly (or set up a CDN); no code change is needed.

### Server-side session reads (dashboards)
> Launch preparation 2026-12-31: this applies to the owner's experimental website only. The target website (`jebril frontend/makanza`) reads the session in the browser and does not use `NEXT_PUBLIC_SITE_URL`.

Dashboard layouts call `GET /me` from the Next.js server, forwarding the browser's cookies. Sanctum only
treats that request as stateful when `Origin`/`Referer` match `SANCTUM_STATEFUL_DOMAINS`, so the website
sends `Origin: NEXT_PUBLIC_SITE_URL`. Keep `NEXT_PUBLIC_SITE_URL` equal to a host listed in
`SANCTUM_STATEFUL_DOMAINS`, and set `FRONTEND_URL` (backend) to the same site so email links open the website.

### Common issues
- **419 CSRF mismatch:** call `/sanctum/csrf-cookie` first, send `X-XSRF-TOKEN`, use `credentials: 'include'`, and ensure `SANCTUM_STATEFUL_DOMAINS` and `SESSION_DOMAIN` match the browser host (`localhost` vs `127.0.0.1` differ).
- **CORS errors:** origin must be in the allow-list; `supports_credentials=true`; no wildcard origin with credentials.
- **Images not loading:** run `php artisan storage:link`; allow the API host in `next.config` image remote patterns.
- **`Call to undefined function imagecreatetruecolor()` / image tests skipped:** the PHP GD extension is not enabled for the PHP binary you run (the CLI can differ from the web server's PHP). On Ubuntu/Debian: `sudo apt install php8.3-gd` (use your version from `php -v`), restart php-fpm/Apache if used, then check `php -m | grep -E "^(gd|exif)$"` and `php -r 'print_r(gd_info());'` (JPEG and WebP support must be `true`). `exif` is bundled with `php8.3-common`. Without GD the image tests are skipped and uploads return `503 image_processing_unavailable`.
- **Generated-column migrations failing:** requires MySQL 8 (MariaDB syntax differs). MySQL also forbids `ON DELETE CASCADE`/`SET NULL` on columns used by a stored generated column (error 1215), so those foreign keys are `RESTRICT`.
- **A migration failed half-way:** MySQL DDL is not transactional, so the table may remain. Fix the cause and run `php artisan migrate` again (the `property_images` migration drops any leftover table itself); for other tables drop the leftover table first.
- **Running the tests on MySQL locally:** create an empty database, then `DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=rental_test DB_USERNAME=... DB_PASSWORD=... php artisan test` (the default `phpunit.xml` uses in-memory SQLite).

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
Start with local disk (persistent volume, backed up); public images via web server or CDN; the **private disk** (contracts, verification documents, maintenance/support attachments, exports) is not web-accessible, has no `storage:link`, and is included in backups and the restore drill (Phase 9). Switch to S3-compatible by changing disk env/config.

## 6. Logging, monitoring, operations
Operating steps (launch checklist, supervisor/cron, backup and restore drill, headers) are in `RUNBOOK.md`.
Laravel `daily` logs (JSON optional) with `request_id`; error tracker (provider TBD); uptime check on `/api/v1/health`. Queue worker (supervisor) and `schedule:run` cron are required **from Phase 5** (booking expiry, rental activation/ending, overdue detection, queued notifications) and Phase 7 (exports, retention jobs): `* * * * * php artisan schedule:run`. Set `QUEUE_CONNECTION=database`. **7.4 exports (D82):** PHP needs `gd`, `mbstring`, `xml` (no `zip` or `bcmath` required); `storage/app/mpdf` must be writable (mPDF temp files); the queue worker must allow jobs up to 600 s (`--timeout=600`) for large exports.

## 7. Future scaling (not now)
Redis for cache/queues/rate limits, CDN for images, read replica, dedicated search engine (when MySQL search is demonstrably too slow), object storage, horizontal app servers.
