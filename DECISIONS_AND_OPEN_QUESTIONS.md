# Decisions and Open Questions

Product identity: **student housing platform** (re-planned from a generic rental marketplace; see `GAP_ANALYSIS.md`). Existing decision IDs are kept. IDs D1–D21 and D15 keep their meaning; the duplicate `D13` is fixed (see D22). New decisions start at D23. "Default, reversible" means: built this way until the client answers the linked question; the affected area stays isolated (settings, seed data, one policy helper).

## A. Decisions

### A1. Existing decisions (IDs unchanged)
| # | Decision | Type |
|---|---|---|
| D1 | Laravel + MySQL + Next.js; modular monolith; no Repository pattern | Confirmed |
| D2 | Mobile app out of scope; API is client-agnostic (only the API contract lives here) | Confirmed |
| D3 | Sanctum SPA cookies for the website, bearer tokens for other clients | Default (depends on Q10) |
| D4 | Spatie Laravel Permission for roles/permissions | Default |
| D5 | One primary landlord per property in MVP (`properties.landlord_id`) | Default (see Q12) |
| D6 | ~~One active listing per unit (DB-enforced)~~ | **Superseded by D26** (one per *rentable*) |
| D7 | Money = DECIMAL(14,3) + currency code | Default (extended by D35) |
| D8 | Accepted request = intent only; no auto-reject/unpublish | Default, reversible. **Partly superseded by D28**: still true at *accept*; not true at *completion* |
| D9 | Request expiry 14 days (setting) | Default, reversible. **Amended by D27**: setting renamed `booking.expiry_days`; expiry produces `cancelled` with reason `expired` |
| D10 | Messaging in Phase 6 (after the core booking flow); polling is enough initially | Default |
| D11 | Editing a published listing does not require re-review (`listing.reedit_requires_review=off`) | Default, reversible |
| D12 | Admins cannot read private messages in MVP (see Q35 for disputes) | Default |
| D13 | Reference data (locations, types, amenities, currencies) is deactivated, never deleted | Default |
| D14 | Seeded currencies: EGP active; USD/EUR/SAR/AED present but inactive until Q2 is answered | Default, reversible |
| D15 | Locations: strictly deeper type than parent, levels may be skipped; slug unique per parent | Default |
| D16 | Archiving a property does not cascade to its units; effective availability = property active AND unit active. **Extended by D30/D25**: also property approved, rentable active and not reserved/occupied | Default |
| D17 | Not-yours landlord resources return 404 via ownership-scoped route binding; role/permission/suspension checks run before binding (403 first) | Default |
| D18 | Reference data deactivated after use stays on existing records; only new assignments require active | Default |
| D19 | Uploaded images are fully re-encoded with GD (no extra dependency); max 24 MP, long side downscaled to 2560 px | Default, configurable |
| D20 | Image URLs use unguessable UUID paths but are public when known; private documents use a separate private disk (**now required, see D29**) | Default |
| D21 | Image lists are not paginated (hard cap of 30 per property) | Default |
| D22 | OpenAPI 3.0 specification and interactive docs generated with Knuckles Scribe (`knuckleswtf/scribe`), served at `/docs`. **This row was previously a second `D13`; it received the next free ID, D22, in this change.** Verified 2026-11-14: no code comment cites `D13` or any D-number. | Confirmed |

### A2. New decisions for the student-housing re-plan (all Default, reversible unless noted)
| # | Decision | Notes / reverses when |
|---|---|---|
| D23 | Role keys stay `tenant` / `landlord` / `platform_owner`; labels in UI and docs are **Student** / **Owner** / Platform owner | Renaming keys would touch seeders, policies, tests, route folders for no gain |
| D24 | Booking requires a completed student profile by default (`booking.require_student_profile`, default on) | Q17 |
| D25 | Hierarchy **property → unit → room → bed**. `property_units.rental_mode` ∈ `whole_unit \| per_room \| per_bed` (default `whole_unit`). A unit is rented in exactly one mode. Changing the mode is blocked (`422 rental_mode_conflict`) while any listing, booking or rental on the unit or its rooms/beds is non-terminal. Occupancy is derived (D28) | Q20 |
| D26 | Listings target a **rentable** (`rentable_type` ∈ `unit\|room\|bed` + `rentable_id`); the parent `unit_id` is kept for joins. One non-terminal listing per rentable is enforced by **three STORED generated columns** (`active_unit_id`, `active_room_id`, `active_bed_id`, each `CASE WHEN status IN (...) AND rentable_type = '…' THEN rentable_id ELSE NULL END`) each with a UNIQUE index. No `IF()`, no string concatenation (portable to SQLite). The rentable's mode must match `unit.rental_mode` (service check under a unit row lock; cross-table rules cannot be a DB constraint in MySQL without triggers) | Supersedes D6 |
| D27 | **(Approved by the project owner.)** `bookings` replace the planned `rental_requests`. Statuses are exactly `pending, accepted, rejected, cancelled, completed`. The old `expired` is a system cancel with `cancel_reason = 'expired'`. One active (`pending`/`accepted`) booking per student per listing (generated-column UNIQUE, kept) | Nothing was built, so this is a rename of a plan |
| D28 | Completing a booking (landlord, or admin with `bookings.manage`, from `accepted`) creates a **rental** in one transaction: lock the rentable, create the rental (dates, price snapshot), system-cancel other `pending/accepted` bookings for that rentable with reason `rentable_taken`, system-pause its `published` listing, write histories. Accepting stays intent only. Availability is derived: **Occupied** = non-terminal rental `active`; **Reserved** = `upcoming`; **Available** = none. One non-terminal rental per rentable (DB-enforced) | Supersedes D8 at completion; Q15 stays "no" for accept. Q22, Q23 |
| D29 | Contract documents live on the **private disk** and are served only through authorized, streamed endpoints (never a public URL or symlink). Real-type check on upload; stored name never user-controlled; every admin access is audited | Builds on D20 |
| D30 | `properties.approval_status` ∈ `pending\|approved\|rejected` is separate from `properties.status` (`active\|archived`). `is_featured` is a flag. Derived display status (the client's Property Status): archived → **Inactive**; else approval `pending`/`rejected` → **Pending**/**Rejected**; approved with no available rentable → **Rented**; approved with at least one available rentable → **Available**. A listing can be submitted only when its property is `approved` (`422 property_not_approved`); losing approval or archiving system-pauses its non-terminal listings. Existing rows are backfilled `approved` (D56); new owner-created rows start `pending`; admin-created rows start `approved` | Q30 (re-review on edit) |
| D31 | Admins with `properties.manage` may create, edit, archive and delete properties (and units/rooms/beds with `units.manage`). **`PropertyPolicy::manage` is extended in this one place.** Landlord routes keep ownership-scoped binding (404) and run behind `role:landlord`. Supersedes the 3b "admin read-only" rule | |
| D32 | Payments are **record-keeping only**; no gateway. `rent_payments.collected_via_platform` is false by default and can only be set true by staff with `payments.record_platform`; money paid to the owner is never "collected through the platform" unless staff record it so | Q19 |
| D33 | `commissions` is a **separate ledger** from rent payments: payer `student\|owner`, status `due\|collected\|waived`. Amount, payer, fixed/percent and due trigger come from `commission.*` settings; **if unset, no commission is generated** and the admin dashboard shows a configuration warning | Q18; no invented rates |
| D34 | Refunds exist only for payments with `collected_via_platform = true` (service check under a payment row lock); the sum of non-rejected refunds cannot exceed the payment. With no gateway a refund is a manual record ("processed" = staff recorded it) | Q19 |
| D35 | Money is DECIMAL + `currency_code` everywhere. Aggregates, dashboards and reports group **per currency** and never sum across currencies | Extends D7 |
| D36 | `users.status` ∈ `active\|pending\|suspended\|blocked`; `deactivated` is kept. **Mapping:** admin "Deactivate" = `suspended` with a reason; `deactivated` stays a legacy/self-service value that behaves like `suspended` (`403 account_suspended`); `blocked` = permanent ban (needs `users.block`, email cannot re-register); `pending` = admin-created account awaiting activation, or registration awaiting approval when `registration.requires_approval` is on (default off, so registration still creates `active`). `pending` users may reach only `/me`, profile and verification routes. **Implementation note (verified):** the status check exists in four places today (see C.1) and the migration `down()` must remap new values | Additive ENUM change |
| D37 | `student_profiles` (university, faculty, student number, year) with its own `verification_status`; verification of users and properties goes through generic `verification_requests` + `verification_documents` (private disk). `landlord_profiles.verification_status` is finally used | Q7 |
| D38 | "Delete user" = soft delete, then scheduled anonymization after the retention period (setting, unset until Q26). Blocked with `409 user_has_active_obligations` while the user has non-terminal bookings, rentals, disputes or unpaid platform commissions. Financial and audit rows are kept (RESTRICT FKs) | Q26 |
| D39 | `login_history` (every auth event) and `user_activities` (non-sensitive domain events) feed the user activity view; `audit_logs` stays for sensitive and admin actions only | Pruning by retention settings |
| D40 | Tickets, complaints and disputes share one table `support_cases` (`type`), with `support_case_messages` (public replies + internal notes) and attachments. Permissions are per type | Alternative: three tables if types diverge |
| D41 | Reviews require a rental between the author and the subject (property or user) and exist as `published \| hidden` plus soft delete. Moderators hide; rows are kept for audit. One review per (author, subject, rental) | Q29 |
| D42 | Maintenance requests belong to a rental (student) and a property/unit/room/bed; `assigned_to` may be the owner or staff; attachments are private-disk images/PDFs | |
| D43 | Notifications: Phase 5 delivers only the database channel for booking/rental/payment events. Phase 6 adds templates, targeted/bulk sends, delivery history and `device_tokens`. Push/email providers sit behind an interface with `log`/`null` drivers. The mobile app is built elsewhere: only the API contract lives here | Q28, Q11 |
| D44 | `settings`, `audit_logs` and `status_histories` move to **Phase 3d** (commission and booking rules and the listing workflow depend on them). `settings` is a typed registry in code (key, type, default, rules, group); unknown keys are `422`; no secrets in `settings`; unset commission/retention/limit values mean "feature off or config default" | |
| D45 | The planned abuse-reporting table is named `abuse_reports` (not yet created) to avoid confusion with the client's "Reports & Data Export". Permissions `reports.view/handle` keep their meaning; analytics uses `analytics.*` and `exports.*` | Reversible before the migration exists |
| D46 | Reports/exports: queued jobs; files on the private disk under `exports/{uuid}.{ext}`; authorized streaming download; expiry by setting; per-report permissions; CSV cells starting with `= + - @` are neutralized; date filters in the platform timezone (Q16). XLSX and PDF need libraries: see section C | Q31 |
| D47 | File management has **no unified `files` table**: an admin file catalog service lists and acts on the existing stores (property images, contracts, verification documents, maintenance attachments, exports). Orphan-cleanup command included. Revisit if storage quotas or cross-store search are needed | |
| D48 | CMS bodies are stored as Markdown with raw HTML disabled; the website renders them safely (dependency recorded in section C) | |
| D49 | Featured placement is stored **on the property** (`is_featured`, later `featured_until`, `featured_campaign_id`); search orders featured first on the default sort. Coupons discount the **commission** (default target, Q21). Referral rewards are auto-issued single-use coupons | Q21, Q32 |
| D50 | Staff are users holding a staff role. Roles are permission subsets (`support_agent`, `moderator`, `finance`, `content_manager`; custom roles allowed). Anti-escalation: nobody can grant a permission they do not hold; `platform_owner` is immutable; the last `platform_owner` cannot be removed or demoted | |
| D51 | **Global lock order** for transactions: property → unit → room → bed → listing → booking → rental → payment/commission. Always lock in this order to avoid deadlocks | |
| D52 | "Near a university" search uses coordinates (bounding box + distance on `properties.latitude/longitude`), not a stored pivot | Revisit if profiling is slow |
| D53 | Dashboards and analytics are computed live from indexed aggregate queries with a short cache; a snapshot table is added only when profiling shows the need | |
| D54 | **Decided:** the product launches in **Arabic and English with RTL support** (website routes, translatable content, CMS and notification-template locales). The backend accepts `Accept-Language: en\|ar` and stores `ar` translations for catalogs. Website routing/message implementation is selected in D57 | Answers Q4 |
| D55 | **Decided:** private files (contracts, verification documents, maintenance and support attachments, exports) use a **named `private` disk**, created in Phase 5.0 (`PRIVATE_DISK`), not the existing `local` disk. Never served by URL (D29) | Builds on D20, D29 |
| D56 | **Decided:** all data currently in any development database is test data, so the batch C migration backfills existing properties to `approval_status = approved`. If real data ever exists before the migration runs, backfill to `pending` instead and tell the project owner | Verified: no seeder creates properties |
| D57 | **Phase 4 default:** use Next.js App Router locale segments (`/en`, `/ar`) and small server-loaded TypeScript message objects; no i18n package. Public search shows one card per listing until Q33 is answered | Framework-native routing and messages meet the current routes and avoid an added runtime dependency |
| D58 | **Decided:** initial student-housing property types are apartment, studio, shared room, private room, and bed in a shared room. Legacy baseline types remain inactive to preserve existing property references | Answers Q5 |

## B. Open questions

Q1 is **answered**. Every other question has a default that the build follows until it is answered.

| # | Question | Why it matters | Options | Default now | Blocks start? |
|---|---|---|---|---|---|
| Q1 | Revenue model | tables, permissions | — | **ANSWERED: commission-based** (D33). Other models (subscriptions, ads) stay out | No |
| Q2 | Supported currencies | seed data, display rounding | single (e.g. EGP) vs multiple | EGP active, others inactive (D14) | No |
| Q3 | Launch locations | seed `locations` | country/cities list | demo locations in dev only | Needed by P3e seed |
| Q4 | Arabic + English with RTL at launch? | RTL, translatable columns, SEO routes (`/ar`), CMS/notification template locales | EN only; AR+EN | **ANSWERED: AR+EN with RTL** (D54); framework-native routes/messages (D57) | No |
| Q5 | Initial property categories (reuse `property_types`) | seed | apartment, studio, shared room, … | **ANSWERED: apartment, studio, shared room, private room, bed in a shared room** (D58) | No |
| Q6 | Rental periods | enum values | daily/weekly/monthly/yearly | current four, restricted by `rental.allowed_periods` | No |
| Q7 | Verification requirements at launch | private storage, admin queue | none; student ID; owner ID; ownership docs | verification available, not required (`booking.require_verified_student` off) | No |
| Q8 | File storage provider | media + private disks | local; S3-compatible | local first | No |
| Q9 | Map provider | frontend, keys, ToS | none; Google/Mapbox/OSM | none | No |
| Q10 | Deployment topology | cookie auth vs BFF | same parent domain; different domains → BFF | same parent domain | Yes before P2 (**answered by Phase 2 work, confirm**) |
| Q11 | Email/notification providers | verification, reset, bulk email | SMTP, transactional provider | `log` driver | Before P6 bulk email |
| Q12 | Landlords managing properties for other owners? | ownership schema | no; co-owner/agency later | no | No |
| Q13 | One account both owner and student? | role model | single role; multi-role | single role | No |
| Q14 | Does editing a live listing need re-review? | moderation load | default no | no (D11) | No |
| Q15 | Should accepting a booking auto-pause the listing? | double-booking | no; optional flag | no at accept; **yes at completion** (D28) | No |
| Q16 | Time-zone handling | appointment display, **overdue job, report date filters** | single zone vs per location | single platform zone `general.timezone` | No |
| Q17 | **Student-only or any tenant?** | booking rules, profiles | students only; any tenant | **students** (`booking.require_student_profile` on) | No |
| Q18 | **Commission: who pays, fixed vs percent, when due, amounts** | `commission.*` settings, ledger | student; owner; both · fixed; percent · due at completion/start/end | **stays open**; configurable settings, nothing generated until set (placeholders only) | Decide before Phase 5 acceptance of commission amounts |
| Q19 | **Payment gateway** | refunds, "collected via platform" | none; provider later | **later; record-keeping only (confirmed deferred)** | No |
| Q20 | **Whole-unit and per-bed rental of the same unit?** | rental_mode model | no; yes | **no** (D25) | No |
| Q21 | **Coupon/referral reward target** | coupons, referrals, commissions | commission discount; rent discount; credit | **commission discount only** | No |
| Q22 | Do co-occupants need accounts? | occupancy model | count only; `rental_occupants` rows | count only (`occupants_count`) | No |
| Q23 | Consecutive/pre-booked rentals of the same rentable? | uniqueness rule | one non-terminal rental per rentable; date-range overlap rule | one non-terminal rental; the next is created after the previous ends | No |
| Q24 | Who may cancel an active rental? | cancellation rules | owner/admin only; student with approval | owner/admin; student only while `upcoming` | No |
| Q25 | Payment schedule rules (proration, deposit rows, due day) | `rent_payments` generation | one row per period; prorated | one row per period, no proration, deposit as a separate `deposit` row | No |
| Q26 | Retention periods (anonymize users, login history, activities, exports, documents) | privacy, storage | days per data class | **stays open**; unset, jobs do nothing until set (placeholders in settings) | Decide before Phase 7 |
| Q27 | Staff 2FA and runtime security settings | admin security | none; TOTP (new dependency) | none; small runtime subset (password policy, throttles); sessions/tokens stay env | No |
| Q28 | Push provider | `device_tokens` delivery | none; provider later | none; `log` driver | No |
| Q29 | Review eligibility window and who can review whom | review rules | after rental ends; during rental · owners review students | after rental `active` or `ended`; both directions allowed | No |
| Q30 | Does editing an approved property need re-approval? | moderation load | never; sensitive fields only; always | never (`property.reedit_requires_review` off) | No |
| Q31 | Export scope and formats (PDF for summaries only?) | queue load, libraries | CSV/XLSX raw + PDF summary | CSV and XLSX for raw data; PDF for summary reports only | No |
| Q32 | Campaign impressions/clicks tracking | privacy, load | none; clicks only; both | none (redemptions and attribution only) | No |
| Q33 | Public search: one card per listing or grouped by property/unit? | search UX and API | per listing; grouped | **stays open**; per listing with `filter[rentable_type]` meanwhile | Decide at the start of Phase 4 |
| Q34 | Contract rules: who uploads, formats, size, e-signature | upload endpoint, limits | owner; student; either · PDF only · e-sign later | either party uploads PDF; no e-signature; size limit unset (config default) | No |
| Q35 | May admins inspect private messages in disputes? | D12, dispute handling | no; audited `conversations.inspect` | no | No |

Until answered, build with the defaults above and keep the affected areas isolated (settings, seed data, one policy helper).

## C. Pending dependency decisions (no new dependency without a recorded reason)

Nothing is added in this documentation task. These are *anticipated* needs; the exact package is chosen and recorded at the start of the named phase, and only if no framework feature suffices.

| # | Need | Reason | Candidate approach | Decide at |
|---|---|---|---|---|
| PD1 | XLSX export | Requirement 14 (Excel export) | a streaming XLSX writer (low memory) | start of Phase 7 |
| PD2 | PDF export | Requirement 14 (PDF export) | an HTML-to-PDF library, summary reports only | start of Phase 7 |
| PD3 | Safe Markdown rendering on the website | D48, CMS pages | a Markdown renderer with raw HTML disabled | start of Phase 8 (Phase 4 uses placeholder text) |
| PD4 | Push provider SDK | D43 | none now (interface + `log` driver) | after Q28 |
| PD5 | i18n for the website (Arabic + English, RTL) | D54 | **Decided D57:** framework-native locale segments and server-side message objects; no added package | Phase 4 |
| — | CSV export, queues, scheduler, private disk, scheduled jobs | covered by Laravel | no dependency | — |
