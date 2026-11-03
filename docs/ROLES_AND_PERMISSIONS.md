# Roles and Permissions

Enforcement lives in Laravel: **role/permission gate** (Spatie) + **object-level Policy** + **query scoping**. Frontend checks are UX only.

## 1. Roles

| Role | Created by | Notes |
|---|---|---|
| Guest | n/a | unauthenticated |
| `tenant` | public registration | |
| `landlord` | public registration | gets a `landlord_profiles` row |
| `platform_owner` | CLI/seeder only | holds all permissions |

MVP: a user holds one primary role. The schema (Spatie) permits more; a landlord who also wants to rent as a tenant is an open question.

## 2. Permissions (names)
Admin-grantable permissions are explicit so a future `support_agent` or `moderator` role is just a new role with a subset:
`dashboard.view`, `users.view`, `users.manage` (activate/suspend), `listings.view_all`, `listings.moderate`, `properties.view_all`, `requests.view_all`, `reports.view`, `reports.handle`, `locations.manage`, `property_types.manage`, `amenities.manage`, `settings.manage`, `audit_logs.view`, `roles.manage`.
`platform_owner` gets all. Landlord/tenant capabilities are ownership-based and are expressed by role + policy, not by granular permissions.

## 3. Ownership rules
- **Property/unit/listing/image:** manageable iff `property.landlord_id == user.id` (via `PropertyPolicy::manage`, the single place to extend for co-owners/agencies).
- **Rental request:** visible to its tenant and to the manager of the listing's property; mutable per state machine and role.
- **Appointment:** visible to its tenant and the listing's property manager.
- **Conversation/messages:** visible only to current participants.
- **Favorites, notifications:** only the owner.
- Query scoping: landlord list endpoints always filter by ownership in SQL (`whereHas`/`where landlord_id`), never "fetch all then filter".
- Not-yours resources return **404** (avoids confirming existence); role-forbidden routes return **403**.

## 4. Permission matrix

| Capability | Guest | Tenant | Landlord | Admin* |
|---|---|---|---|---|
| Browse published listings, locations, amenities | ✅ | ✅ | ✅ | ✅ |
| View non-published listing | ❌ | ❌ | own | ✅ (`listings.view_all`) |
| Register / login | ✅ | n/a | n/a | login |
| Manage own profile | ❌ | ✅ | ✅ | ✅ |
| Favorite listings | ❌ | ✅ | ❌ | ❌ |
| CRUD own properties/units/images | ❌ | ❌ | ✅ | view only |
| Create/edit own listings, submit for review | ❌ | ❌ | ✅ | ❌ |
| Pause/archive own listing | ❌ | ❌ | ✅ | ✅ (force) |
| Approve/reject listing | ❌ | ❌ | ❌ | ✅ (`listings.moderate`) |
| Create rental request | ❌ | ✅ | ❌ | ❌ |
| View rental requests | ❌ | own | for own listings | ✅ (`requests.view_all`) |
| Accept/reject request | ❌ | ❌ | own listings | ❌ |
| Cancel request | ❌ | own | accepted, own listings | ❌ |
| Propose/confirm/cancel appointment | ❌ | own | own listings | ❌ |
| Start/read conversation | ❌ | participant | participant | ❌ (no private-message access by default) |
| Report listing/user | ❌ | ✅ | ✅ | n/a |
| Handle reports | ❌ | ❌ | ❌ | ✅ (`reports.handle`) |
| Manage users (suspend/activate) | ❌ | ❌ | ❌ | ✅ (`users.manage`) |
| Manage locations/types/amenities/settings | ❌ | ❌ | ❌ | ✅ (matching permission) |
| View audit logs | ❌ | ❌ | ❌ | ✅ (`audit_logs.view`) |

\*Admin column = `platform_owner`; other admin roles get subsets of the named permissions.
Admin reading private messages is **not** granted in the MVP; if dispute handling needs it, add a dedicated, audited permission (`conversations.inspect`).

## 5. Public vs authenticated endpoints
Public: `GET /listings`, `GET /listings/{slug}`, `GET /locations`, `GET /amenities`, `GET /property-types`, auth endpoints. Everything else requires authentication. Public responses never include landlord email/phone (unless opted in), exact address when `hide_exact_address`, or any tenant data.

## 6. Negative scenarios (must be tested)
1. Landlord B `PUT`s landlord A's property → 404 (and no change).
2. Landlord B lists A's rental requests → empty; `GET /landlord/rental-requests/{A's id}` → 404.
3. Tenant B reads tenant A's request, appointment, favorites → 404.
4. Non-participant reads a conversation or posts a message → 404.
5. Tenant calls `/admin/*` or `/landlord/*` → 403.
6. Landlord calls `POST /admin/listings/{id}/approve` on own listing → 403.
7. Client sends `role=platform_owner` or `landlord_id` in a payload → ignored/validation error (mass-assignment guarded).
8. Guest or tenant requests a `draft`/`paused`/`archived` listing → 404.
9. Suspended user's existing session/token → 403 on next request, tokens revoked.
10. Guessing a private-disk file URL without authorization → 403/404.
11. Landlord submits a rental request on a listing → 403.
12. Approving a listing that is not `pending_review` → 422 `invalid_transition`.
13. Rate-limit exceeded on login/messages/requests → 429.

## 7. Future extensibility
- **Admin teams:** add roles with permission subsets; audit logs record the actor; add `roles.manage` UI.
- **Agencies/co-owners:** introduce `agency_accounts`, `agency_members(role)`, `property_memberships`; update `PropertyPolicy::manage` and the ownership query scope (one scope class `ManageableBy`), plus Spatie *teams* or membership-role checks. Existing tests on negative scenarios keep guarding regressions.
- **Employees:** membership roles (`manager`, `viewer`) mapped to ability checks inside the same policy.
