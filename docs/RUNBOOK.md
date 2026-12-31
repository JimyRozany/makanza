# Operations Runbook and Launch Checklist (Phase 9)

This runbook adds operating steps for production. It does not replace anything: the hosting model, environment variables and release procedure are in `DEPLOYMENT.md`. The decisions it relies on are D78 (retention), D82 (exports), D86 and D87 (launch decisions).

## 1. Launch checklist (owner)

A step-by-step Arabic version of this checklist for a single Ubuntu VPS (Nginx, PHP-FPM, MySQL, Supervisor, Certbot) is in `LAUNCH_GUIDE_AR.md`.

### Infrastructure
- [ ] Set the production `.env` values (`DEPLOYMENT.md` §2):
  - `APP_ENV=production` and `APP_DEBUG=false`.
  - `APP_URL` and `FRONTEND_URL` on HTTPS.
  - `SESSION_SECURE_COOKIE=true`.
  - `SESSION_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS` and `CORS_ALLOWED_ORIGINS` set to the real website domain only.
  - `QUEUE_CONNECTION=database`.
  - `PRIVATE_DISK=private`.
  - Real mail settings.
- [ ] Install dependencies and set up the app (§3):
  - Run `composer install --no-dev --optimize-autoloader`.
  - Run `php artisan migrate --force`.
  - Seed with `php artisan db:seed --force` (needs `APP_ENV=production`). It runs only the production seeders: roles and permissions, reference data (currencies, the four property types, amenities), the six D92 plans (Free as the default; prices can be changed later under Finance → Plans), notification templates and the CMS pages. Demo users and listings are seeded only when `APP_ENV` is `local` or `testing`. Safe to run again. (Rehearsed on an empty database 2026-12-31: no users or listings, 14 scheduled jobs.)
  - Run `php artisan storage:link`. The link exposes the public disk only; the private disk has no link.
  - Create the first platform owner with `php artisan app:create-admin`.
- [ ] Build and start the website (`jebril frontend/makanza`): set `NEXT_PUBLIC_API_URL` to the HTTPS API origin without `/api/v1` (see `.env.example`) **before** `npm ci && npm run build`, then `npm run start` under a process manager. Never set `NEXT_PUBLIC_SHOW_TEST_ACCOUNTS` in production.
- [ ] Make storage writable: `storage/` and `bootstrap/cache` must be writable by PHP-FPM, including `storage/app/mpdf` and `storage/app/private-documents`.
- [ ] Start the scheduler and queue worker (§2). Check that `php artisan schedule:list` shows every job.
- [ ] Set up backups and run one restore drill (§3) before opening to users.
- [ ] Add web server security headers on the API host (§5). The website already sends its own headers from `next.config.ts`.
- [ ] Set up an uptime check on `GET /api/v1/health` and an error tracker (§4).

### Platform settings (admin dashboard)
- [ ] **Areas and universities:** the production database starts with none, and an advertiser cannot add a property without an area. Add the real areas (and universities for student housing) before opening.
- [ ] **Subscription payment instructions (Stage R D90):** under Settings → Subscriptions, add the payment methods advertisers pay with (`subscription.payment_methods`: key, account, English and Arabic name). Until at least one is set, advertisers cannot send a subscription request. Confirm `subscription.grace_days` and `subscription.reminder_days`.
- [ ] **Plans (D92):** check the plan prices, limits and the default Free plan under Finance → Plans. Assign `subscriptions.review` only to the staff who check receipts.
- [ ] Commission was removed in Stage R (D89); there is nothing to set.
- [ ] **Support contact:** set `general.support_email` and `general.support_phone` under Settings → Platform. The website footer and the Contact page show them; a row stays hidden while its value is empty (the Contact page refreshes within 60 s).
- [ ] **Referrals:** paused in Stage R (D91, `referral.enabled` = false) until the owner decides the reward; leave them off.
- [ ] **Retention:** confirm the D78 values under Settings → Files & data: anonymize users after 365 days, login history 180, activity 365, exports 7, listing view statistics 365 (Stage R R7). These are already the defaults.
- [ ] **Maintenance categories (D74):** set `maintenance.categories` to the website list under Settings → Files & data.
- [ ] **CMS pages:** write and publish Privacy, Terms, About and Contact. Privacy and Terms need a lawyer's review. Draft pages show the design placeholder text.
- [ ] Payments: there is no payment gateway at launch (D87, Q19, D90). Subscriptions are paid outside MAKANZA and activated by an admin after checking the receipt; rent payments are recorded only.

## 2. Scheduler and queue supervision

Cron entry, as the web user:
```
* * * * * cd /var/www/makanza/backend && php artisan schedule:run >> /dev/null 2>&1
```

Supervisor program for the queue worker. Exports need up to 600 s (D82).
```
[program:makanza-queue]
command=php /var/www/makanza/backend/artisan queue:work database --sleep=3 --tries=3 --timeout=600 --max-time=3600
user=www-data
numprocs=1
autostart=true
autorestart=true
stopwaitsecs=660
redirect_stderr=true
stdout_logfile=/var/www/makanza/backend/storage/logs/queue.log
```

After each deploy, run `php artisan queue:restart` so the workers load the new code.

### Scheduled jobs

All schedules are defined in `routes/console.php`:

| Command | When | Purpose |
|---|---|---|
| `notifications:dispatch-scheduled` | every minute | Send scheduled broadcasts |
| `campaigns:tick` | every 5 min | Start and end campaigns; expire featured listing placements |
| `bookings:expire` | every 5 min | Expire pending bookings past their deadline |
| `rentals:activate`, `rentals:end` | hourly | Rental lifecycle |
| `subscriptions:expire` | hourly | Stage R: active → grace → ended (Free); pause listings above the new plan limit |
| `listings:expire` | hourly | Stage R: close listings past their plan duration (Free 120 days) |
| `subscriptions:remind` | daily 09:00 | Stage R: remind advertisers before their subscription ends (`subscription.reminder_days`) |
| `payments:mark-overdue` | daily 01:00 | Mark unpaid rent overdue |
| `activity:prune` | daily 02:30 | Retention: login history 180 days, activity 365 days |
| `listing-views:prune` | daily 02:50 | Stage R: delete listing view dedupe rows of past days and daily counts older than `retention.listing_views_days` (365) |
| `users:anonymize` | daily 02:45 | Retention: anonymize users 365 days after deletion |
| `exports:expire` | daily 03:00 | Retention: delete export files after 7 days |
| `files:cleanup-orphans` | Sundays 04:00 | Delete stored files that no database row references. Run with `--dry-run` first to see what it would delete. |

Every job is idempotent. You can run any of them by hand with `php artisan <command>`.

## 3. Backup and restore

What to back up, daily, keeping at least 14 days (`DEPLOYMENT.md` §5):
1. The **database**, as a managed backup or a dump:
   `mysqldump --single-transaction --routines --triggers rental | gzip > db-$(date +%F).sql.gz`
2. The **private disk** `storage/app/private-documents`, which holds contracts, verification documents, attachments and exports:
   `tar -czf private-$(date +%F).tgz -C storage/app private-documents`
3. The **public disk** `storage/app/public`, which holds property images and banners:
   `tar -czf public-$(date +%F).tgz -C storage/app public`

Store the backups off the server and encrypt them. They contain personal data and private documents.

### Restore drill
Run it before launch, then once a quarter. Record the date and the result here.
1. Create an empty database `rental_restore` and restore into it:
   `gunzip -c db-YYYY-MM-DD.sql.gz | mysql rental_restore`.
2. Extract both archives into a scratch copy of `storage/app`.
3. Point a staging copy of the backend at `rental_restore` and the scratch storage, then check:
   - `php artisan migrate:status`: everything should be "Ran".
   - Log in as the admin.
   - Open a listing with photos.
   - Download a contract as an admin. This proves the private-disk file and its database row match.
   - Run `php artisan files:cleanup-orphans --dry-run`. It should list no or few files.
4. Record the result in the table below.

| Date | Backup used | Result | By |
|---|---|---|---|
| _not yet run_ | | | |

## 4. Monitoring and logs
- **Uptime:** check `GET /api/v1/health` every minute and alert on anything other than 200.
- **Logs:** Laravel `daily` logs in `storage/logs`. Every API response carries `X-Request-Id`; search the logs by it.
- **Error tracker:** the provider is not chosen yet (`DEPLOYMENT.md` §6). Until one is, watch `storage/logs/laravel-*.log` for `ERROR`.
- **Queue health:** `php artisan queue:failed` should stay empty. Retry failed jobs with `php artisan queue:retry all` after fixing the cause.
- **Security updates:** run `composer audit` and `npm audit --omit=dev` monthly and before every release. Phase 9 patched every advisory present on 2026-12-10; launch preparation patched them again on 2026-12-31 (Symfony 7.4.28, mPDF 8.4.0, Guzzle 8.9.1, email-validator 4.0.7, CommonMark 2.13.2, Carbon 3.17.0, nette/utils 4.1.7, Pint 1.33.0 — patch/minor updates inside the existing constraints, no new packages; `composer audit` clean, `npm audit --omit=dev` 0).

## 5. Web server security headers (API host)
The website (`next.config.ts`) already sends:
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy`

Add on the API host's Nginx:
```
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "DENY" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
location ~ /\.(?!well-known) { deny all; }
```

A Content-Security-Policy for the website is not set. It needs a review of the scripts, styles and image hosts in use, so it is a follow-up and does not block launch.

## 6. Incidents
- **Site down:** check the health endpoint, then PHP-FPM, Nginx, MySQL, and free disk space.
- **Jobs not running:** run `php artisan schedule:list`, then check the cron entry and `supervisorctl status`.
- **Bad deploy:** redeploy the previous release (`DEPLOYMENT.md` §3). Restore from backup only if data is corrupted.
- **Leaked secret:** rotate `APP_KEY` only with a plan, because it invalidates sessions and signed links. Rotate database and mail credentials, then revoke Sanctum tokens with `php artisan tinker` → `DB::table('personal_access_tokens')->delete()`.
