# AI Handoff

**Last updated:** 2026-12-03
**Project state:** Phase 5 closed; Phase 6 restarted. 6.1 through 6.6 are closed; 6.7 backend and website source are implemented and await owner migration/test verification.

## 6.3 handoff (2026-11-30)
Owner runs (backend dir): `composer dump-autoload && php artisan optimize:clear`, `php artisan migrate:fresh --seed`, `php artisan test --filter=DeviceTokenTest`, then `php artisan test` (the push-channel change touches `NotificationManagementTest`, so run the whole suite). Optional manual check: `POST /api/v1/devices` with a Sanctum token and `{"platform":"android","token":"some-long-token-1234"}`; calling it twice returns 201 then 200 with the same id.
Env: `PUSH_DRIVER=log` (default; `null` discards), `PUSH_MAX_DEVICES_PER_USER=20`. Real push provider is open question Q28 (plug it in by binding `App\Contracts\PushSender`).

## 6.4 handoff (2026-12-02)
Backend implementation is complete enough for owner verification: `POST /api/v1/reports`, admin report queue, show/start-review, resolve/dismiss, audit logging and one-open-report enforcement.
Owner runs (backend dir): `composer dump-autoload && php artisan optimize:clear`, `php artisan migrate:fresh --seed`, `php artisan test --filter=AbuseReportTest`, then `php artisan test`.
No website files were changed for this backend task. After owner verification, the next decision is whether 6.4 also needs report-entry buttons and the admin report queue screen in the website; the API contract and backend queue are now in place.

## 6.5 handoff (2026-12-03)
Implemented source:
- rental-linked create for active/ended rentals
- duplicate and subject authorization guards
- own list/edit/delete
- admin view/hide/restore/delete
- public listing review list and rating summary
- website tenant/landlord review form and admin review queue

Owner verification commands (backend): `composer dump-autoload && php artisan optimize:clear`, `php artisan migrate:fresh --seed`, `php artisan test --filter=ReviewTest`, then `php artisan test`.
Website owner commands: `npm run build` and focused browser/Playwright check for listing reviews and the admin review queue.

## 6.6 handoff (2026-12-03)
Implemented source:
- active-rental maintenance creation scoped to the student
- comments and private-disk image/PDF attachments
- pending/in-progress/resolved/rejected state transitions
- owner, assignee and staff manage rules
- owner/staff assignment
- tenant, landlord and admin website queues

Owner verification commands (backend): `composer dump-autoload && php artisan optimize:clear`, `php artisan migrate:fresh --seed`, `php artisan test --filter=MaintenanceRequestTest`, then `php artisan test`.
Website owner commands: `npm run build` and focused browser/Playwright check for tenant/landlord maintenance and `/admin/maintenance`.

## 6.7 handoff (2026-12-03)
Implemented source:
- ticket, complaint and dispute creation
- dispute parties derived from the rental
- public replies and staff-only internal notes
- private support attachments
- reopen from resolved and admin status/assignment
- tenant/landlord/admin support screens

Owner verification commands (backend): `composer dump-autoload && php artisan optimize:clear`, `php artisan migrate:fresh --seed`, `php artisan test --filter=SupportCaseTest`, then `php artisan test`. Owner reports tests passed.
Website owner commands: `npm run build` and focused browser/Playwright check for tenant/landlord support and `/admin/support`.
The first owner test run exposed a mismatched return type in `SupportCaseController::store()`; this was corrected to `JsonResponse`.
Route model-binding failures were removed by rebuilding admin support mutations to resolve `supportCaseId` explicitly.
`SupportCaseTest` passed locally: 3 tests, 25 assertions; owner reports the tests are now green. Owner confirms `npm run build` succeeds; a manual browser pass was not reported.

## Next task
Phase 6 is closed; owner reports the website build succeeds. A brief browser pass for 6.7 support screens is the only unconfirmed verification follow-up. Then record the XLSX and PDF library choices in the decisions document before starting Phase 7.1.

## Local listing visibility follow-up (2026-12-03)
Public search returns published listings only, and requires an active unit, active/approved property, active owner, and at least one property image. Local demo seeding previously created demo listings but no images, so the public endpoint filtered them all out. `DevDemoDataSeeder` now generates/restores a local demo cover for its published listings. Run `php artisan db:seed` from `backend/`, then verify `GET /api/v1/listings` and the website home/search. For manually created properties, publish a listing and upload at least one image.
