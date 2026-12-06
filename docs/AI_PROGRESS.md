# AI Progress Snapshot

**Last updated:** 2026-12-03
**Project:** Student Housing Platform
**Current phase:** Phase 6 complete; Phase 7 is next after recording the XLSX/PDF library decisions.

## Completed phases / batches
- Phase 1–5: complete as recorded in `IMPLEMENTATION_PLAN.md` (Phase 5 verified by the owner on MySQL: `migrate:fresh --seed`, Pest, `npm run build`).

## Phase 6 reset (2026-11-29)
`php artisan migrate:fresh` failed after the earlier Phase 6 attempt. Root cause found by static review: the `abuse_reports` migration declared `reporter_id` as NOT NULL with `ON DELETE SET NULL` (MySQL rejects it); the participants migration also typed `last_read_message_id` as a timestamp and the conversation tables deviated from `DATABASE.md §3`. A stray `routes/api.php` (never loaded by `bootstrap/app.php`) held the Phase 6 routes. **All earlier backend Phase 6 files were deleted** (conversations, abuse reports, the extra `Tenant/NotificationController` + `NotificationResource`, their migrations, factory, test, routes) and Phase 6 restarts in order.

## Demo data (2026-11-29)
`DevDemoDataSeeder` added (local/testing only, called from `DatabaseSeeder`); accounts and contents in `docs/DEMO_DATA.md`; `DevDemoDataSeederTest` added. Written without a PHP vendor/DB in the AI session (`php -l` only): run it on the owner's machine.

## Phase 6 status
- **6.1-A Backend messaging — CLOSED 2026-11-29** (owner verified backend).
- **6.1-B Website messaging UI — IMPLEMENTED (2026-11-29).** Earlier website files were repaired/removed (tenant/landlord dashboard home pages had been replaced, duplicate SubNav items, wrong endpoints, stray unused `TenantNotifications`/`LandlordNotifications`). `tsc --noEmit`, ESLint on changed files and Vitest (8 files, 37 tests) pass in the AI session; `npm run build` and a manual browser pass are pending on the owner's machine.
- **6.1 CLOSED 2026-11-29** (owner verified backend and website).
- **6.2 Notification management — CLOSED 2026-11-30** (owner: tests green). Admin screens are 7.3.
- **6.3 Device tokens — CLOSED (2026-12-02)** (implementation completed 2026-11-30; task sequencing marked complete per owner direction; API contract only, no mobile or website work).
- **6.4 Abuse reports — CLOSED (2026-12-03).** **6.5 Reviews — CLOSED (2026-12-03).** **6.6 Maintenance — CLOSED (2026-12-03).** **6.7 Support — CLOSED (2026-12-03; owner reports tests passed).**

Owner runs 2026-11-30 found and fixed NotificationManagementTest issues (template create defaults, `StudentProfile` assignment, and nullable broadcast audience fields). The owner now reports tests green.

## 6.3 files
Added: `database/migrations/2026_11_30_100000_create_device_tokens_table.php`, `config/push.php`, `app/Models/DeviceToken.php`, `app/Contracts/PushSender.php`, `app/Services/Push/{LogPushSender,NullPushSender}.php`, `app/Services/DeviceTokenService.php`, `app/Http/Requests/StoreDeviceTokenRequest.php`, `app/Http/Resources/DeviceTokenResource.php`, `app/Http/Controllers/Api/V1/DeviceTokenController.php`, `tests/Feature/Api/V1/DeviceTokenTest.php`.
Modified: `routes/api/v1.php`, `AppServiceProvider` (`PushSender` binding, `myDevice` owner-scoped binding), `NotificationBroadcastService` (push channel delivery).

## 6.4 files
Added: `database/migrations/2026_12_02_100000_create_abuse_reports_table.php`, `app/Models/AbuseReport.php`, `app/Http/Requests/StoreAbuseReportRequest.php`, `app/Http/Resources/AbuseReportResource.php`, `app/Http/Controllers/Api/V1/AbuseReportController.php`, `app/Http/Controllers/Api/V1/Admin/AbuseReportController.php`, `tests/Feature/Api/V1/AbuseReportTest.php`.
Modified: `routes/api/v1.php`, `docs/IMPLEMENTATION_PLAN.md`, `docs/DATABASE.md`, `docs/AI_PROGRESS.md`, `docs/AI_HANDOFF.md`.

## 6.5 files
Added: `database/migrations/2026_12_03_100000_create_reviews_table.php`, `app/Models/Review.php`, review requests/resources/controllers/service, `tests/Feature/Api/V1/ReviewTest.php`, website review API/dashboard/admin/listing integrations.
Owner-reported migration and Pest/build verification passed; no migration or test was run in this AI session.

## 6.6 files
Added: `database/migrations/2026_12_03_100100_create_maintenance_requests_table.php`, maintenance enum/models/comments/attachments, requests/resources/service/controllers, `tests/Feature/Api/V1/MaintenanceRequestTest.php`, tenant/landlord/admin website maintenance integrations.
Owner-reported migration and Pest/build verification passed.

## 6.7 files
Added: `database/migrations/2026_12_03_100200_create_support_cases_table.php`, support enums/models/messages/attachments, requests/resources/service/controllers, `tests/Feature/Api/V1/SupportCaseTest.php`, tenant/landlord/admin website support integrations.
Owner migration and test verification passed (owner-reported).
Owner's first `SupportCaseTest` run found `SupportCaseController::store()` declared `SupportCaseResource` while returning the resource response (`JsonResponse`). Corrected the return type; rerun the focused test locally.
The support routes also used mismatched route parameter names (`supportAdminCase`/`supportAdminAttachment`) against the model-bound controller parameters. Admin support routes now use `supportCase` and `supportAttachment`, and both download actions use matching attachment parameter names.
The assignment flow now normalizes the support type before permission matching and loads `assignedTo` before serializing the response, so assignment cannot return a null assignee payload.
Admin support mutations were rebuilt to resolve `supportCaseId` explicitly instead of relying on implicit route binding. Owner reports the tests now pass; the focused run in this session was 3 tests, 25 assertions. Owner also confirms `npm run build` succeeds; a manual browser pass was not reported.

## Local listings visibility
The public listing query filters out properties without images, even when property, unit and property-type records exist. `DevDemoDataSeeder` now creates/restores a local generated cover image for demo published listings, including when its demo marker already exists. Owner should run `php artisan db:seed` in the local backend environment, then check `GET /api/v1/listings` and the website home/search.

## 6.2 files
Added: migrations `2026_11_29_1000{00,01,02,03}_*` (templates, broadcasts, deliveries, alert_subscriptions); `config/notifications.php`; models `NotificationTemplate/NotificationBroadcast/NotificationDelivery/AlertSubscription`; `app/Support/{NotificationPlaceholders,SystemAlerts}.php`; services `BroadcastAudienceResolver`, `NotificationBroadcastService`, `SystemAlertService`; `app/Jobs/SendNotificationBroadcast.php`; requests `SaveNotificationTemplateRequest`, `StoreBroadcastRequest`; resources `NotificationTemplate/NotificationBroadcast/NotificationDelivery`; controllers `Admin/{NotificationTemplate,NotificationBroadcast,AlertSubscription}Controller`; `NotificationTemplateSeeder`; `tests/Feature/Api/V1/NotificationManagementTest.php`.
Modified: `routes/api/v1.php`, `routes/console.php` (scheduled dispatch), `AppServiceProvider` (`broadcasts` limiter), `RoleAndPermissionSeeder` (4 permissions), `DatabaseSeeder`.

## 6.1-B files
Added: `src/lib/api/messaging.ts`, `src/features/dashboard/Conversations.tsx`, `src/features/dashboard/ContactOwner.tsx`, `src/app/(dashboard)/{tenant,landlord}/conversations/page.tsx`, `src/__tests__/messagingApi.test.ts`.
Modified: `src/app/(dashboard)/{tenant,landlord}/page.tsx` (restored to Overview), `src/features/dashboard/{ui,i18n,BookingActions}.tsx`.
Removed: `TenantConversations.tsx`, `landlord/LandlordConversations.tsx`, both `ConversationsPage.tsx`, `TenantNotifications.tsx`, `LandlordNotifications.tsx`.

## 6.1-A files
Added: `database/migrations/2026_11_24_100000_create_conversations_table.php`, `…100100_create_conversation_participants_table.php`, `…100200_create_messages_table.php`; `app/Models/{Conversation,ConversationParticipant,Message}.php`; `database/factories/ConversationFactory.php`; `app/Policies/ConversationPolicy.php`; `app/Services/ConversationService.php`; `app/Http/Requests/Tenant/{StoreConversationRequest,StoreMessageRequest}.php`; `app/Http/Resources/{ConversationResource,MessageResource}.php`; `app/Http/Controllers/Api/V1/ConversationController.php`; `tests/Feature/Api/V1/ConversationMessageTest.php`.
Modified: `routes/api/v1.php`, `app/Providers/AppServiceProvider.php` (policy + `myConversation` participant-scoped binding), docs.

## Known blockers / notes
- Q11/Q28 providers undecided: keep `log` drivers.
- Mobile implementation is out of scope.

## Update instructions
After every AI task, update this file with evidence-backed status; details go in `AI_HANDOFF.md`.
