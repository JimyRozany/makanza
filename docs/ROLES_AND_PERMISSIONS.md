# Roles and Permissions

Enforcement lives in Laravel: **role/permission gate** (Spatie) + **object-level Policy** + **query scoping**. Frontend checks are UX only. Role keys are `tenant`, `landlord`, `platform_owner` plus staff roles; UI labels are **Student**, **Owner**, **Platform owner**, and the staff role names (D23).

## 1. Roles

| Role key | UI label | Created by | Notes |
|---|---|---|---|
| Guest | Visitor | n/a | unauthenticated |
| `tenant` | Student | public registration | has a `student_profiles` row (3e); bookings require a complete profile by default (D24) |
| `landlord` | Owner | public registration | gets a `landlord_profiles` row |
| `platform_owner` | Platform owner | CLI/seeder only | holds all permissions; immutable; the last one cannot be removed (D50) |
| `support_agent` | Support agent | staff accounts | permission subset (§3) |
| `moderator` | Moderator | staff accounts | permission subset |
| `finance` | Finance | staff accounts | permission subset |
| `content_manager` | Content manager | staff accounts | permission subset |
| custom staff roles | any | `roles.manage` | any subset the creator already holds |

MVP: a user holds one primary role (Spatie permits more; Q13). Staff are users holding at least one staff role; they never hold `tenant`/`landlord`. Status values (`active`, `pending`, `suspended`, `blocked`, legacy `deactivated`) gate authentication independently of role (see `DATABASE.md §4.8`).

## 2. Permissions (names)

Existing names (implemented; roles include `platform_owner`, `landlord`, `tenant` and seeded staff roles; `platform_owner` is synced to all permissions): `dashboard.view`, `users.view`, `users.manage` (activate/suspend), `listings.view_all`, `listings.moderate`, `properties.view_all`, `requests.view_all`, `reports.view`, `reports.handle` (abuse reports), `locations.manage`, `property_types.manage`, `amenities.manage`, `settings.manage`, `settings.commission.manage`, `settings.security.manage`, `audit_logs.view`, `roles.manage`.
New names are additive. `requests.view_all` stays seeded as a deprecated alias that is granted together with `bookings.view_all` (removed in a later cleanup migration).

| Module | New permissions |
|---|---|
| Dashboard | `dashboard.financial` (revenue/commission widgets) |
| Users | `users.create`, `users.update`, `users.delete`, `users.block`, `users.verify`, `users.view_activity`, `users.view_sensitive` (phone, student number) |
| Properties | `properties.manage` (create/edit/archive/delete), ~~`properties.approve`~~ (removed Stage R R3), `properties.verify`; Stage R R6: `listings.feature` replaces `properties.feature` (featuring moved to listings, D94) |
| Units/rooms/beds | `units.manage`, `occupancy.view` |
| Bookings/rentals | `bookings.view_all`, `bookings.manage` (accept/reject/cancel/complete on behalf), `rentals.view_all`, `rentals.manage`, `contracts.view`, `contracts.review` |
| Payments | `payments.view`, `payments.record` (record on behalf), `payments.record_platform` (set `collected_via_platform`), `commissions.view`, `commissions.manage` (collect/waive/correct), `refunds.view`, `refunds.manage` |
| Maintenance | `maintenance.view_all`, `maintenance.manage`, `maintenance.assign` |
| Reviews | `reviews.view`, `reviews.moderate` |
| Support | `tickets.view`, `tickets.manage`, `complaints.view`, `complaints.manage`, `disputes.view`, `disputes.manage`, `support.assign` |
| Notifications | `notifications.view`, `notifications.send`, `notification_templates.manage`, `alerts.receive` |
| Locations/universities | `universities.manage` (universities + faculties), `nearby_places.manage` (categories keep `property_types.manage`) |
| CMS | `cms_pages.manage`, `faqs.manage`, `banners.manage`, `contact_messages.manage` |
| Marketing | `campaigns.manage`, `coupons.manage`, `referrals.view`, `marketing_analytics.view` |
| Analytics/export | `analytics.users`, `analytics.properties`, `analytics.occupancy`, `analytics.bookings`, `analytics.financial`, `analytics.maintenance`, `exports.create`, `exports.download_all` (download exports requested by others) |
| Staff & security | `staff.manage` (accounts and role assignment), `login_history.view`, `settings.commission.manage`, `settings.security.manage`, `files.view`, `files.delete` |
| Conversations | `conversations.inspect` (**not granted**; future, audited, Q35) |

Rules:
- Admin routes are guarded by **permissions only**, never by role, so a staff role holding just `locations.manage` can manage locations and nothing else (tested). Currencies keep `settings.manage`.
- `settings.manage` covers the general registry groups; commission and security settings use `settings.commission.manage` and `settings.security.manage` respectively.
- **Anti-escalation (D50):** a staff member may grant or assign only permissions/roles they hold; `platform_owner` cannot be edited, assigned by anyone but the CLI, or removed if it is the last one; changing one's own roles is refused.
- Owner/student capabilities are ownership-based (role + policy), not granular permissions.

## 3. Staff roles as permission subsets (defaults, editable)

| Role | Permissions |
|---|---|
| `support_agent` | `dashboard.view`, `users.view`, `bookings.view_all`, `rentals.view_all`, `occupancy.view`, `contracts.view`, `payments.view`, `maintenance.view_all`, `reviews.view`, `tickets.view`, `tickets.manage`, `complaints.view`, `complaints.manage`, `disputes.view`, `alerts.receive` |
| `moderator` | `dashboard.view`, `users.view`, `properties.view_all`, `properties.approve`, `properties.verify`, `users.verify`, `listings.view_all`, `listings.moderate`, `reports.view`, `reports.handle`, `reviews.view`, `reviews.moderate`, `contact_messages.manage`, `alerts.receive` |
| `finance` | `dashboard.view`, `dashboard.financial`, `bookings.view_all`, `rentals.view_all`, `payments.view`, `payments.record`, `payments.record_platform`, `commissions.view`, `commissions.manage`, `refunds.view`, `refunds.manage`, `analytics.financial`, `exports.create`, `settings.commission.manage` |
| `content_manager` | `cms_pages.manage`, `faqs.manage`, `banners.manage`, `universities.manage`, `nearby_places.manage`, `notification_templates.manage`, `campaigns.manage`, `marketing_analytics.view` |
| `platform_owner` | all |

These subsets are seed data, not business facts; the client can change them with `roles.manage`.

## 4. Ownership rules
- **Property/unit/room/bed/listing/image:** manageable iff (the user has role `landlord` **and** `property.landlord_id == user.id`) or a non-tenant staff account holds `properties.manage` (units/rooms/beds may also use `units.manage`). Batch C implements these policy branches for property, unit, room, and bed models. Landlord routes retain role `landlord` and ownership-scoped binding (not-yours = 404); implemented admin property routes use unscoped binding plus permissions.
- **Booking:** visible to its student and to the owner of the listing's property; staff with `bookings.view_all`. Mutable per state machine and role.
- **Rental, rent payment, commission, refund:** visible to the rental's student and owner (`student_id`/`owner_id`), plus staff with the matching `*.view` permission. A commission is visible only to its payer (and staff).
- **Contracts:** visible/downloadable by the rental's student and owner and by staff with `contracts.view`; admin downloads are audited.
- **Maintenance:** visible to the requesting student, the property's owner, the assignee, and staff with `maintenance.view_all`.
- **Support cases:** visible to the opener and, for complaints and disputes, to the counterparty (who never sees `is_internal` messages and cannot close the case); staff see the types they hold permissions for.
- **Reviews:** published reviews are public; hidden reviews are visible to the author and moderators.
- **Appointments:** its student and the listing's property manager. **Conversations/messages:** current participants only. **Favorites, notifications, device tokens, exports:** only the owner (exports also `exports.download_all`).
- **Student data shown to owners:** name, university/faculty, verification status; phone/email only after the booking is `accepted`; student number never.
- Query scoping: list endpoints filter by ownership in SQL (`owner_id`, `student_id`, `whereHas`), never "fetch all then filter".
- Not-yours resources return **404**; role/permission-forbidden routes return **403**.

## 5. Permission matrix

| Capability | Guest | Student (`tenant`) | Owner (`landlord`) | Staff / Admin* |
|---|---|---|---|---|
| Browse published listings, locations, universities, FAQs, pages | ✅ | ✅ | ✅ | ✅ |
| View non-published listing | ❌ | ❌ | own | ✅ (`listings.view_all`) |
| Register / login | ✅ | n/a | n/a | login |
| Manage own profile (+ student profile) | ❌ | ✅ | ✅ | ✅ |
| Favorite listings | ❌ | ✅ | ❌ | ❌ |
| CRUD own properties/units/rooms/beds/images | ❌ | ❌ | ✅ | ✅ (`properties.manage` / `units.manage`) |
| Feature a listing (Stage R R6; property approval removed in R3) | ❌ | ❌ | ❌ | ✅ (`listings.feature`) |
| Create/edit own listings, submit (approved property only) | ❌ | ❌ | ✅ | ❌ |
| Pause/archive listing | ❌ | ❌ | own | ✅ force (`listings.moderate`) |
| Approve/reject listing | ❌ | ❌ | ❌ | ✅ (`listings.moderate`) |
| Create booking | ❌ | ✅ | ❌ | ❌ |
| View bookings | ❌ | own | own listings | ✅ (`bookings.view_all`) |
| Accept/reject booking | ❌ | ❌ | own listings | ✅ on behalf (`bookings.manage`) |
| Cancel booking | ❌ | own | accepted, own | ✅ (`bookings.manage`) |
| Complete booking → rental | ❌ | ❌ | own | ✅ (`bookings.manage`) |
| View rentals / occupancy | ❌ | own | own | ✅ (`rentals.view_all`, `occupancy.view`) |
| Cancel/end rental | ❌ | upcoming, own (Q24) | own | ✅ (`rentals.manage`) |
| Upload contract / download | ❌ | party | party | ✅ view (`contracts.view`), review (`contracts.review`) |
| Report rent paid | ❌ | own | ❌ | ❌ |
| Confirm/record rent payment | ❌ | ❌ | own | ✅ (`payments.record`) |
| Mark collected via platform | ❌ | ❌ | ❌ | ✅ (`payments.record_platform`) |
| View commissions | ❌ | own (as payer) | own (as payer) | ✅ (`commissions.view`) |
| Collect/waive commission | ❌ | ❌ | ❌ | ✅ (`commissions.manage`) |
| Request refund | ❌ | platform-collected, own | ❌ | ❌ |
| Approve/process refund | ❌ | ❌ | ❌ | ✅ (`refunds.manage`) |
| Create maintenance request | ❌ | own active rental | ❌ | ❌ |
| Manage/assign maintenance | ❌ | ❌ | own property | ✅ (`maintenance.manage`, `maintenance.assign`) |
| Write review | ❌ | with rental | with rental | ❌ |
| Hide/delete review | ❌ | own (delete) | own (delete) | ✅ (`reviews.moderate`) |
| Open ticket/complaint/dispute | ❌ | ✅ | ✅ | ❌ |
| Handle/assign support cases | ❌ | ❌ | ❌ | ✅ (type permissions, `support.assign`) |
| Propose/confirm/cancel appointment | ❌ | own | own listings | ❌ |
| Start/read conversation | ❌ | participant | participant | ❌ (no private-message access) |
| Report listing/property/review/user | ❌ | ✅ | ✅ | n/a |
| Handle abuse reports | ❌ | ❌ | ❌ | ✅ (`reports.handle`) |
| Manage users (create/edit/suspend/block/delete/verify) | ❌ | ❌ | ❌ | ✅ (`users.*`) |
| Send notifications / manage templates | ❌ | ❌ | ❌ | ✅ (`notifications.send`, `notification_templates.manage`) |
| Register device token | ❌ | own | own | own |
| Manage catalogs (locations, types, amenities, universities, nearby places) | ❌ | ❌ | ❌ | ✅ (matching permission) |
| Manage CMS / marketing | ❌ | ❌ | ❌ | ✅ (matching permission) |
| Analytics and exports | ❌ | ❌ | ❌ | ✅ (`analytics.*`, `exports.create`) |
| Staff accounts, roles | ❌ | ❌ | ❌ | ✅ (`staff.manage`, `roles.manage`) |
| Settings / audit / login history / files | ❌ | ❌ | ❌ | ✅ (`settings.*`, `audit_logs.view`, `login_history.view`, `files.*`) |

\*Admin column = `platform_owner`; other staff roles get the subsets in §3.
Admin reading private messages is **not** granted; if dispute handling needs it, add the audited permission `conversations.inspect` (Q35).

## 6. Public vs authenticated endpoints
Public: `GET /listings`, `GET /listings/{slug}`, `GET /listings/{slug}/reviews`, `GET /locations`, `/amenities`, `/property-types`, `/currencies`, `/universities`, `/faculties`, `/nearby-places`, `GET /cms/pages/{key}`, `/faqs`, `/banners`, `/settings/public`, `POST /contact-messages` (throttled), auth endpoints. Everything else requires authentication. Public responses never include owner email/phone (unless opted in), exact address when `hide_exact_address`, student data, or non-published reviews.

## 7. Negative scenarios (must be tested)
1. Landlord B `PUT`s landlord A's property → 404 (and no change).
2. Landlord B lists A's bookings → empty; `GET /landlord/bookings/{A's id}` → 404.
3. Student B reads student A's booking, appointment, favorites → 404.
4. Non-participant reads a conversation or posts a message → 404.
5. Student calls `/admin/*` or `/landlord/*` → 403.
6. Landlord calls `POST /admin/listings/{id}/approve` on own listing → 403.
7. Client sends `role=platform_owner` or `landlord_id` in a payload → ignored/validation error (mass-assignment guarded).
8. Guest or student requests a `draft`/`paused`/`archived` listing → 404.
9. Suspended user's existing session/token → 403 on next request, tokens revoked.
10. Guessing a private-disk file URL without authorization → 403/404.
11. Landlord submits a booking on a listing → 403.
12. Approving a listing that is not `pending_review` → 422 `invalid_transition`.
13. Rate-limit exceeded on login/messages/bookings → 429.
14. **IDOR on bookings:** student B `GET/POST cancel` on student A's booking → 404; owner B `accept/reject/complete` on owner A's booking → 404; completing a booking that is not `accepted` → 422.
15. **IDOR on rentals and payments:** a non-party reads a rental, rent payment, commission or refund → 404; a student confirms their own payment or sets `collected_via_platform` → 403/ignored; an owner sets `collected_via_platform` → 403/ignored; a student reads the other party's commission → 404.
16. **Refund rules:** refund on a payment with `collected_via_platform = 0` → 422 `refund_not_allowed`; refund above the paid amount (cumulative, concurrent requests) → 422; a student approving their own refund → 403.
17. **Contracts and private documents:** a non-party downloads a contract → 404; a staff user without `contracts.view` → 403; guessing a `contracts/…` path on any URL → 404 (no public symlink, no direct URL); disguised file (wrong real type) on upload → 422; every admin download is in `audit_logs`.
18. **IDOR on maintenance:** student B reads/comments on A's request → 404; an owner of another property → 404; a student sets status or assignee → 403; assignee outside the allowed set (a student, or staff without `maintenance.manage`) → 422.
19. **IDOR on tickets/complaints/disputes:** user B reads user A's case → 404; internal notes (`is_internal`) never returned to the parties; a staff user without the type's permission → 403; assigning to a user without that permission → 422; the counterparty of a dispute can read it but cannot read internal notes or close it.
20. **Private documents and exports:** verification documents, maintenance/support attachments and export files are downloadable only by authorized parties; an export requested by A is 404 for staff B without `exports.download_all`; an expired export → 410 `export_expired`.
21. **Approval bypass:** an owner sending `approval_status`/`is_featured` in a payload → ignored; submitting a listing for a `rejected` property → 422 `property_not_approved` (a `pending` property's listing may be submitted with it since 2026-12-22, owner decision), and approving/publishing a listing whose property is not `approved` → 422 `property_not_approved`; revoking approval pauses its non-terminal listings; the public query never returns listings of non-approved properties.
22. **Rental mode and double listing:** a room or bed listing on a `whole_unit` unit → 422 `rental_mode_conflict`; changing `rental_mode` while anything is non-terminal → 422; a second non-terminal listing on the same rentable → 409; two concurrent completions for one rentable → exactly one rental, the other 409 `rentable_occupied`.
23. **Staff privilege escalation:** `support_agent` calls `PUT /admin/staff/{id}/roles` → 403; a staff member granting a permission they lack → 422 `role_escalation`; editing or removing the last `platform_owner` → 422 `last_platform_owner`; changing one's own roles → 403.
24. **Blocked and pending accounts:** a `blocked` user's session/tokens → 403 `account_blocked`; a `pending` user reaching anything beyond `/me`, profile and verification → 403 `account_pending`; blocking requires `users.block` (`users.manage` is not enough).
25. **Review manipulation:** reviewing without a rental → 403 `review_not_allowed`; a second review for the same (author, rental, subject) → 409 `duplicate_review`; editing/deleting another user's review → 404; hidden or deleted reviews absent from public endpoints; a non-moderator hiding → 403.
26. **Notification abuse:** a student or owner calling any `/admin/notifications*` → 403; a staff user without `notifications.send` → 403; bulk sends are throttled and capped by a recipients guard; user B registering/deleting user A's device token → 404.
27. **Export safety:** CSV/XLSX cells beginning with `=`, `+`, `-` or `@` are neutralized; export filters accept only whitelisted keys; a requester without the report's `analytics.*` permission → 403; per-currency totals are never merged.
28. **Marketing abuse:** redeeming an expired, disabled, exhausted or other user's coupon → 422 `coupon_invalid`; the same commission discounted twice → 409; a self-referral → rejected.
29. **User deletion:** deleting a user with non-terminal bookings/rentals/disputes/unpaid commissions → 409 `user_has_active_obligations`; delete/anonymize without `users.delete` → 403.

## 8. Future extensibility
- **Admin teams:** add roles with permission subsets; audit logs record the actor.
- **Agencies/co-owners:** introduce `agency_accounts`, `agency_members(role)`, `property_memberships`; update `PropertyPolicy::manage` and the ownership scopes (rentals/payments use `owner_id`; add a membership-aware scope class `ManageableBy`). Existing negative scenarios guard regressions.
- **Employees:** membership roles (`manager`, `viewer`) mapped to ability checks inside the same policy.

> **Seeded 2026-11-29 (6.2):** `notifications.view`, `notifications.send`, `notification_templates.manage`, `alerts.receive` exist; `platform_owner` has all, `content_manager` has `notification_templates.manage`, `support_agent` and `moderator` have `alerts.receive`.
