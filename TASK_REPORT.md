# Task Report — Phase 6.3 Device tokens (2026-11-30)

**Status:** backend written; not executed in the AI session (no PHP vendor/MySQL; `php -l` passes). 6.2 marked closed in the plan.

## What was added (API contract only; no mobile or website code)
- `device_tokens` table (encrypted `token`, unique sha256 `token_hash`, soft revoke via `revoked_at`).
- `POST /api/v1/devices` (201 new / 200 idempotent re-register; another user's token → 404; cap 20 devices → 422), `GET /api/v1/devices` (own active devices, token never returned), `DELETE /api/v1/devices/{id}` (204 soft revoke; not yours → 404). Available to every authenticated role.
- `PushSender` interface with `log` and `null` drivers (`config/push.php`, `PUSH_DRIVER`); the broadcast `push` channel now delivers through it when the setting `notification.push_enabled` is true (otherwise `skipped`: `push_disabled` / `no_device`).
- `DeviceTokenTest` (ownership 404, idempotency, encryption at rest, validation, cap, push delivery); planning docs updated.

## Commands (project root = folder containing `backend/`; extract the ZIP over it first)
1. `cd backend && composer dump-autoload && php artisan optimize:clear`
2. `php artisan migrate:fresh --seed`
3. `php artisan test --filter=DeviceTokenTest`, then the full `php artisan test`

If anything fails, send the exact error text.

## Next step
When green: **6.4 Abuse reports (#18c)**.
