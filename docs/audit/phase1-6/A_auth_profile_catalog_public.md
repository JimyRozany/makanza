# Audit A — Auth, roles, student profile, public catalogs, public listings, favorites

Read-only contract audit. BE = `files/backend`, FE = `jebril frontend/makanza/src`. No commands run except grep/read.
FE has no test runner (`package.json` scripts: dev/build/start/typecheck only) → nothing can be INTEGRATED AND VERIFIED.
"PARTIALLY INTEGRATED (wiring OK)" below means the FE call matches the contract and only FE/live verification is missing.

## Shared contract facts
- Paginated shape: `{data, meta{current_page,per_page,total,last_page}, links{next,prev}}` — `app/Support/ApiResponse.php:14-29`. `per_page` clamped 1..max via `ApiResponse::perPage` (`:32-35`; default 20/max 50; catalogs pass 100/200).
- FE `apiPage` always sends `per_page=50` (`lib/api/client.ts:122`); `apiAll` loops pages up to `maxPages` (default 10) (`client.ts:125-133`). `qs()` encodes arrays as `key[]=v` and booleans as `1/0` (`client.ts:59-69`).
- FE error envelope reads `{message, code, errors}` (`client.ts:99-103`); network failure → `ApiError(0,'network_error')` (`client.ts:110-112`).
- Rate limiters (`app/Providers/AppServiceProvider.php`): `auth` 10/min by email|ip (`:194-198`), `api` 60/min (`:201-203`), `writes` 30/min for unsafe methods (`:183-185`).
- Sanctum SPA cookie mode: `$middleware->statefulApi()` (`bootstrap/app.php:26`); FE uses `/sanctum/csrf-cookie` + `X-XSRF-TOKEN`, `credentials:'include'` (`client.ts:47-54,84-91`). Stateful-domain/CORS config: NOT DETERMINED (lives in `.env`, not read).
- `active` alias = `EnsureUserIsActive` (`bootstrap/app.php:36`).

---

## 1. Auth

### 1.1 Middleware `active` — `app/Http/Middleware/EnsureUserIsActive.php`
- `pending`: allowed only on `api/v1/me`, `api/v1/me/*`, `api/v1/email/*`, `api/v1/logout` (`:22-30`); otherwise `403 account_pending` (`:32`).
- Any other non-active status: revokes current PAT + invalidates session (`:36-45`), then `403 account_blocked` (Blocked) or `403 account_suspended` (Suspended/Deactivated) (`:47-52`).
- Tests: `RolesAndPermissionsNegativeScenariosTest.php:85` (suspended → 403 account_suspended + tokens revoked). **No test for `account_pending` or `account_blocked`** (grep of `tests/` empty).
- FE: no handling of `account_pending` anywhere (grep). `SessionUser.status` stored (`lib/api/auth.ts:27`) but never read for gating. A pending user gets `/me` OK → dashboards load; all other calls 403 and are swallowed into empty lists by `safe()` (`lib/student/sync.ts:111`, `lib/owner/sync.ts:69`) → looks like an empty account. Mid-session suspension → `/me` fails → `AppProvider` sets user null silently (`components/providers/AppProvider.tsx:58-61`).
- Note: registration creates users as `Active` (`RegisterController.php:34`), so `pending` only arises from admin action.

### 1.2 POST /register
1. `routes/api/v1.php:129`, `throttle:auth` (`:128`).
2. `Auth/RegisterController.php:23-60`; `RegisterRequest.php:16-23`: `name` required|string|max:150; `email` required|email|max:190|unique:users; `password` required|min:8|confirmed; `role` required|in:tenant,landlord; `phone` nullable|max:32; `locale` nullable|in:en,ar. Landlord gets `LandlordProfile` (unverified) (`:39-46`); `Registered` event (verification email) (`:52`); session login (`:55`).
3. `UserResource` (no `data` wrapper suppression → `{data:{...}}`), 201 (`:57-59`). Keys (`UserResource.php:20-47`): id, name, email, role, roles, permissions, email_verified, phone, locale, avatar_path, status, landlord_profile{display_name,bio,contact_phone,contact_email,verification_status} (when loaded), student_profile (tenant + loaded only), created_at.
4. Guest; status/role escalation blocked.
5. `tests/Feature/Api/V1/AuthTest.php:13,38`; `RolesAndPermissionsNegativeScenariosTest.php:46,65`.
6. FE `register` `lib/api/auth.ts:38-39` (sends `password_confirmation = password`) → `AppProvider.register` (`AppProvider.tsx:114-118`) → `components/account/SignUp.tsx:51-54`. Payload: name=`first last`, email lower-cased, role `tenant|landlord`, phone `+20…`, locale. **Matches.** Terms checkbox is FE-only (no BE field). After success: "check your email to verify" toast (`SignUp.tsx:57`) but the verification link target page does not exist (see 1.7). FE does not enforce max:150/max:190 (BE 422 shown via `e2.field()`, `SignUp.tsx:66`).
7. **PARTIALLY INTEGRATED (wiring OK)** — contract matches; downstream email-verify flow broken.

### 1.3 POST /login
1. `routes/api/v1.php:130`, `throttle:auth`.
2. `Auth/LoginController.php:23-51`; `LoginRequest.php:17-18`: `email` required|email, `password` required. `remember` read via `$request->boolean('remember')` (`:46`), not validated.
3. `UserResource` 200 (`:48-50`).
4. Invalid creds → 422 `errors.email` (`:29-33`); Suspended/Deactivated → 403 `account_suspended`, Blocked → 403 `account_blocked` (`:35-42`). **Pending users can log in** (not in the blocked list).
5. `AuthTest.php:63,83`; `RolesAndPermissionsNegativeScenariosTest.php:118`.
6. FE `login` `lib/api/auth.ts:34-35` → `AppProvider.tsx:109-113` → `components/account/SignIn.tsx:37`. Sends `{email,password,remember}` — matches. Handles account_suspended/account_blocked/429/0 (`SignIn.tsx:43-47`); everything else shown as "Email or password is incorrect" (incl. 5xx). Phone tab is a toast stub (`SignIn.tsx:33`). Test-account autofill shown in non-production (`SignIn.tsx:13-16`).
7. **PARTIALLY INTEGRATED (wiring OK)** — no `account_pending` handling.

### 1.4 POST /logout
1. `routes/api/v1.php:143`, `auth:sanctum, active` (`:142`).
2. `LoginController.php:56-74`: deletes current PAT, logs out web guard, invalidates session; 204.
5. `AuthTest.php:207`.
6. FE `logout` `lib/api/auth.ts:41` → `AppProvider.signOut` (`AppProvider.tsx:122-125`, error swallowed by design — "session already gone") → portals `AdminPortal.tsx:245`, `OwnerPortal.tsx:177`, `StudentPortal.tsx:213`, `RoleGate.tsx:59` via `useSignOut`.
7. **PARTIALLY INTEGRATED (wiring OK).**

### 1.5 POST /auth/token
1. `routes/api/v1.php:131`, `throttle:auth`.
2. `Auth/TokenController.php:20-51`; `IssueTokenRequest.php:17-19`: email, password, `device_name` required|max:100.
3. `{data:{token, user: UserResource}}` (`:45-50`). Same 422/403 codes as login (`:26-39`).
5. `AuthTest.php:101`.
6. FE: no caller (FE intentionally uses cookie session, `client.ts:3-4`).
7. **BACKEND READY / FRONTEND SCREEN MISSING** — mobile/token client endpoint; not applicable to the web SPA (no action needed).

### 1.6 POST /forgot-password and POST /reset-password
1. `routes/api/v1.php:132-133`, `throttle:auth`.
2. `PasswordResetController.php:20-32` (`ForgotPasswordRequest.php:17`: email required|email) — always 200 `{data:{message}}`. `:37-62` (`ResetPasswordRequest.php:17-19`: `token` required, `email` required|email, `password` required|min:8|confirmed); failure → 422 `errors.email` (`:51-55`).
3. Email link format (`AppServiceProvider.php:76-81`): `{FRONTEND_URL}/reset-password?token=…&email=…` (**no language prefix**).
5. `tests/Feature/Api/V1/EmailLinksTest.php:8,25`. **No test of POST /reset-password itself.**
6. FE forgot: `forgotPassword` `lib/api/auth.ts:48` → `components/account/ForgotPassword.tsx:26` — matches, error toast on failure. FE reset: `resetPassword` `lib/api/auth.ts:50-51` is **UNUSED** (grep). **No `/reset-password` page**: FE routes are all under `app/[lang]/` with `dynamicParams=false` + `generateStaticParams` en/ar (`app/[lang]/layout.tsx:10-11`), no `src/middleware.ts`, only `/`→`/en` redirect (`next.config.ts:5-9`) → the emailed link `/reset-password?...` 404s.
7. forgot-password: **PARTIALLY INTEGRATED** (request works; flow dead-ends). reset-password: **BACKEND READY / FRONTEND SCREEN MISSING** (wrapper exists, no page; also needs locale-less route or BE link change → owner decision).

### 1.7 GET /email/verify/{id}/{hash} and POST /email/verification-notification
1. GET `routes/api/v1.php:137-139` (`signed`, `throttle:6,1`, guest; name `verification.verify`). POST `:187-188` (`auth:sanctum, active, throttle:6,1`; allowed for pending users per middleware `:27`).
2. `EmailVerificationController.php:38-63` (hash check → 403 abort `:42-44`; already verified / verified → `{data:{message}}`). `:16-33` send notification / already verified.
3. Email link format (`AppServiceProvider.php:83-101`): `{FRONTEND_URL}/verify-email?id=&hash=&expires=&signature=`; FE is expected to forward to `GET /api/v1/email/verify/{id}/{hash}?expires=&signature=`.
5. `EmailLinksTest.php:34` (link + forwarded parts validate). No test of the notification endpoint.
6. FE: `resendVerification` `lib/api/auth.ts:53` **UNUSED**; no `/verify-email` page (404, same reason as 1.6). `emailVerified` stored in session (`lib/api/auth.ts:28`) but never displayed. The existing `/[lang]/verify` screen (`components/account/Verify.tsx`) is a **fake 6-digit phone OTP**: `useFakeSubmit` (`:22`), resend is a toast only (`:51`), "Number verified" toast with no API (`:61`), placeholder phone `'1012344821'` (`:53`). It is not linked from sign-up (only listed in `Chrome.tsx:19`).
7. GET verify: **BACKEND READY / FRONTEND SCREEN MISSING** (email link target missing; whether to repurpose `/verify` is an owner decision). POST notification: **READY TO INTEGRATE** (wrapper exists, no caller/button). `/verify` OTP screen: **MOCK ONLY / DISCONNECTED** (no phone-OTP backend exists).

### 1.8 GET /me
1. `routes/api/v1.php:182`, `auth:sanctum, active`.
2. `Auth/ProfileController.php:18-23`, loads landlordProfile + studentProfile.university/faculty.
3. `UserResource` (see 1.2) incl. `student_profile` for tenants.
5. `AuthTest.php:127,145`; `StudentProfileTest.php:17` (profile visible in /me).
6. FE `me` `lib/api/auth.ts:32` → `AppProvider.tsx:58-61` (session restore; any error → guest, incl. network/5xx), `AppProvider.tsx:120` (refreshUser), `lib/student/sync.ts:113`, `lib/owner/sync.ts:69`. `toSession` (`lib/api/auth.ts:23-30`) reads name, roles, email, phone, permissions, status, email_verified, locale — all exist. `phone` is display-normalized by stripping `20`/leading `0` (`lib/auth.ts:30`) — lossy for non-Egyptian numbers.
7. **PARTIALLY INTEGRATED (wiring OK).**

### 1.9 PATCH /me
1. `routes/api/v1.php:183`.
2. `ProfileController.php:28-38`; `UpdateProfileRequest.php:17-19`: `name` sometimes|required|max:150, `phone` nullable|max:32, `locale` nullable|in:en,ar. **No email/avatar/bio/display_name fields.**
3. `UserResource` 200.
5. `AuthTest.php:152`.
6. FE `updateMe` `lib/api/auth.ts:43`.
   - Owner: `components/owner/Profile.tsx:51` sends `{name, phone}` with success/error toasts — OK. But the same form edits `email`, `address`, `ownerType`, Arabic name locally only (`Profile.tsx:45-47`, comment at `:50`).
   - Student: `lib/student/store.ts:113-117` sends `{name: name.en, phone}` **fire-and-forget**; failure → silent `reload()`; `components/student/Profile.tsx:112-121` shows "Profile saved" immediately via `useFakeLoad` (`:85`) regardless of result. Email, university, faculty, year, student ID, address, emergency contact edited locally only (`Profile.tsx:113-117`).
   - Arabic name (`nameAr`) has no BE field; only `name.en` is sent.
7. **PARTIALLY INTEGRATED** — fields match; student save swallows errors and fakes success; email edit looks persisted but is not.

### 1.10 PUT /me/password
1. `routes/api/v1.php:184`.
2. `ProfileController.php:43-57`; `UpdatePasswordRequest.php:17-18`: `current_password` required|current_password; `password` required|min:8|confirmed|different:current_password.
5. `AuthTest.php:175`.
6. FE `updatePassword` `lib/api/auth.ts:45-46` (sends confirmation = password) → `components/student/Settings.tsx:129-136`, `components/owner/Settings.tsx:131`. Maps `errors.current_password` to the field; other errors toast `ae.field()`. FE pre-check (letters+digits, `Settings.tsx:123`) is stricter than BE (min:8) — not a conflict.
7. **PARTIALLY INTEGRATED (wiring OK).**

### 1.11 `/landlord/profile`
- No route (grep `routes/` for `landlord/profile` → none), no controller. `LandlordProfile` model exists (`app/Models/LandlordProfile.php:10`), created only at registration (`RegisterController.php:40`), exposed read-only in `UserResource.php:32-42`. FE has no caller (grep). Owner profile fields display_name/bio/contact_* cannot be edited via API.
- Status: **WAITING FOR BACKEND PHASE / NOT DETERMINED** — no Phase 1–6 endpoint exists; check roadmap before classifying (not invented here).

---

## 2. Role mapping (FE)
- `roleFromApi` (`lib/auth.ts:34-38`): `tenant`→student, else `landlord`→owner, **else admin** (includes users with zero roles or any unknown role). Uses `roles[]`, ignores `role` (primary = `roles[0]`, `UserResource.php:17-18`).
- `RoleGate` (`components/dashboard/RoleGate.tsx:35-63`): only checks hydrated/user/role equality; no status (pending/suspended) or `email_verified` gating; no permission check (staff permissions are only used by admin screens, out of scope). Laravel remains authoritative (`role:tenant` on `/tenant/*`, `routes/api/v1.php:507`).
- Status: **PARTIALLY INTEGRATED** — role mapping correct for tenant/landlord; pending users unhandled; role-less users treated as admin (UI only).

---

## 3. Student profile — GET/PUT /tenant/student-profile
1. `routes/api/v1.php:541-542` inside `tenant` prefix with `role:tenant` (`:507`) + `auth:sanctum, active`; PUT `throttle:writes`.
2. `Tenant/StudentProfileController.php:169-184` (show returns `{data:null}` if none, `:173`; update = upsert `firstOrNew`, `:178-179`). `SaveStudentProfileRequest.php` rules (`:109-119`): `university_id` sometimes|nullable|integer|exists; `faculty_id` sometimes|nullable|integer|exists; `student_number` sometimes|nullable|max:50|unique per university; `year_of_study` sometimes|nullable|integer|between:1,20. After-hook (`:122-155`): faculty must belong to university; newly assigned university/faculty must be active.
3. `StudentProfileResource.php:67-83`: university{id,name,slug}, faculty{id,name,slug}, student_number, year_of_study, verification_status, verified_at, is_complete. `is_complete` = all fields in setting `student_profile.required_fields` filled (`app/Models/StudentProfile.php:34-37`; setting def `app/Support/SettingsRegistry.php:66`, default null → complete). Booking requires existing+complete profile → 422 `student_profile_required` (`app/Services/BookingService.php:240-242`).
4. Owners cannot read (`StudentProfileTest.php:58`).
5. `tests/Feature/StudentProfileTest.php:17,40,58,73`; `Phase5BookingFlowTest.php:87`.
6. FE:
   - `getStudentProfile` `lib/api/auth.ts:56` → `lib/student/sync.ts:113` with `.catch(() => null)` (errors indistinguishable from "no profile"). Maps `university.slug`, `faculty.name`, `year_of_study`, `student_number` (`sync.ts:119-120`).
   - `saveStudentProfile` `lib/api/auth.ts:57-58` → only caller `components/account/ProfileSetup.tsx:30`: sends `{university_id, faculty_id:null, year_of_study}` (field names valid). **MISMATCHES:** university id chosen by regex over hard-coded FE choices `bsu|nahda` (`ProfileSetup.tsx:28-29`) — dev seed universities are Cairo/Ain Shams/Fayoum (`database/seeders/DevDemoDataSeeder.php:193-201`) so **no match → nothing saved**; errors swallowed (`:31`); called `void` before navigation and success toast shown unconditionally (`:49-51`). "Other" choice skips save (`:25`). Budget/types/move-in/gender have no BE field (comment `:23`).
   - `components/student/Profile.tsx`: university is a `<select>` over hard-coded `UNIVERSITY` keys `bsu|nahda` (`lib/portal/labels.ts:84`, `Profile.tsx:135-136`); faculty is **free text** (`:138`) while BE needs `faculty_id` (FE `fetchFaculties`, `lib/api/listings.ts:117`, is UNUSED); year select 1–6 (`lib/student/seed.ts:105`); student ID FE regex 4–20 chars. Save goes to `store.updateProfile` which only PATCHes `/me` name/phone (`lib/student/store.ts:113-117`) → **university/faculty/year/student_number never PUT**. Label lookup `UNIVERSITY[s.university]` with a real BE slug (e.g. `cairo-university`) → undefined label (`Profile.tsx:58`, `Overview.tsx:37`).
   - `is_complete`, `verification_status`, `verified_at` never read by FE (grep). Booking flow does handle `student_profile_required` (`components/booking/BookingFlow.tsx:133`).
7. **PARTIALLY INTEGRATED** — GET mapped; PUT effectively non-functional (hard-coded university matching, profile edit screen local-only, faculty not id-based).

---

## 4. Public catalogs (all `throttle:api`, guest, `routes/api/v1.php:111-125`; localized by `Accept-Language`, FE sends it `client.ts:84`)

| Endpoint | Route | Controller | Filters (exact) | per_page default/max | Resource keys | Tests | FE caller | Status |
|---|---|---|---|---|---|---|---|---|
| GET /settings/public | `v1.php:112` | `SettingsController.php:16-30` | none | n/a; `{data:{platform_name,support_email,support_phone,default_currency,locales}}` (keys = `general.*` minus prefix, `:25`; public keys `SettingsRegistry.php:57-62`) | — | `SettingsTest.php:80` | none (grep) | BACKEND READY / FRONTEND SCREEN MISSING (footer/contact use static text — not verified screen-by-screen) |
| GET /locations | `:113` | `Catalog/LocationController.php:18-40` | `filter[type]` enum LocationType; `filter[parent_id]` int or `root`; `filter[q]` max:100 (`:20-24`) | 100/200 | `LocationResource.php:14`: id,parent_id,type,name,slug,latitude,longitude | `CatalogPublicTest.php:58,72,101` | `fetchLocations` `lib/api/listings.ts:118` (per_page 200, 3 pages) → `lib/owner/create.ts:13` | PARTIALLY INTEGRATED (wiring OK; owner create only) |
| GET /locations/{id} | `:114` | `:43-46` | — | — | LocationResource + `path[{id,type,name,slug}]` (`LocationDetailResource.php:12-19`) | `CatalogPublicTest.php:81` | none | BACKEND READY / FRONTEND SCREEN MISSING |
| GET /property-types | `:115` | `PropertyTypeController.php:15-20` | none | 100/200 | id,key,name (`PropertyTypeResource.php:14`) | `CatalogPublicTest.php:9,23` | `fetchPropertyTypes` `listings.ts:119` → `lib/owner/create.ts:13` | PARTIALLY INTEGRATED (owner create only; search uses FE-fixed TypeId) |
| GET /amenities | `:116` | `AmenityController.php:15-20` | none | 100/200 | id,key,name,icon,category (`AmenityResource.php:14`) | `CatalogPublicTest.php:36` | `fetchAmenities` `listings.ts:120` → `lib/owner/create.ts:13` | PARTIALLY INTEGRATED (search filter uses FE-fixed `AmenityId` keys, `lib/data.ts:7`) |
| GET /currencies | `:117` | `CurrencyController.php:15-20` | none | 100/200 | code,name,symbol,minor_unit (`CurrencyResource.php:14`) | `CatalogPublicTest.php:36` | none | BACKEND READY / FRONTEND SCREEN MISSING (or not needed: FE uses `price.currency` from listing) |
| GET /universities | `:118` | `Catalog/UniversityController.php:14-28` | `filter[location_id]` int; `filter[q]` max:100 | 100/200 | id,name,slug,location(LocationResource),latitude,longitude,faculties (only when loaded → absent on index) (`UniversityResource.php:15`) | `UniversitiesTest.php:14` | `fetchUniversities` `listings.ts:116` → `ProfileSetup.tsx:27` | PARTIALLY INTEGRATED (used only for regex matching, see §3) |
| GET /universities/{id} | `:119` | `:30-38` (active faculties loaded) | — | — | as above + faculties[] | `UniversitiesTest.php:14` | none | BACKEND READY / FRONTEND SCREEN MISSING |
| GET /faculties | `:120` | `Catalog/FacultyController.php:14-29` | **`filter[university_id]` required**|exists; `filter[q]` | 100/200 | id,university_id,name,slug (`FacultyResource.php:15`) | `UniversitiesTest.php:14` | `fetchFaculties` `listings.ts:117` sends `filter[university_id]` (correct) — **UNUSED** | READY TO INTEGRATE (student Profile faculty field is free text) |
| GET /nearby-places | `:121` | `Catalog/NearbyPlaceController.php:14-30` | `filter[location_id]` int; `filter[category]` max:50; `filter[q]` | 100/200 | id,name,category,location,address_line,latitude,longitude (+distance_m/walking_minutes only via pivot) (`NearbyPlaceResource.php:15`) | `NearbyPlacesTest.php:39` | none (nearby shown via listing `property.nearby_places`) | BACKEND READY / FRONTEND SCREEN MISSING |

---

## 5. Public listings

### 5.1 GET /listings
1. `routes/api/v1.php:122`, `throttle:api`, guest.
2. `Catalog/ListingController.php:19-62`, inline validate (`:21-39`):
   - `filter[rentable_type]` in:unit,room,bed
   - `filter[location_id]` int≥1
   - `filter[property_type_id]` int, exists active
   - `filter[university_id]` int exists **+ `filter[max_distance_km]` numeric 0.1–500 — must be sent together** (`:41-46`), university must be active with coordinates (`:47-53`)
   - `filter[bedrooms]`, `filter[bathrooms]` int≥0
   - `filter[currency_code]` size:3 exists
   - `filter[rental_period]` in:daily,weekly,monthly,yearly
   - `filter[min_price]`, `filter[max_price]` (gte min)
   - `filter[featured]` boolean
   - `filter[amenity_ids][]` array max:20 of active amenity ids
   - `filter[available_on]` Y-m-d
   - `filter[q]` max:100
   - `sort` in:featured(default),newest,price_asc,price_desc (`:38,58`; ordering `app/Queries/ListingSearch.php:161-164`)
   - per_page default 20, **max 50** (`:59`).
3. Paginated `PublicRentalListingResource` (`PublicRentalListingResource.php:24-71`): id, slug, title, description, rentable{type,id,name,capacity}, price{amount,currency}, rental_period, deposit, available_from, available_until, published_at, property{title,description,property_type,location,address_line (null if hidden),hide_exact_address,is_featured,cover_image{url,alt_text,width,height},nearby_places[]}, unit{bedrooms,bathrooms,area_sqm,furnishing}, rentables_summary{type,total,available,reserved,occupied}, amenities[], owner{display_name,verified}, review_summary{average,count,distribution}, created_at. **No gallery images, no coordinates, no university/distance field, no `is_favorite`.**
5. `tests/Feature/PublicListingSearchTest.php:55,78,99,136,171,209`.
6. FE `fetchListings` `lib/api/listings.ts:79-84`: `apiAll('/listings', {sort:'newest'}, 5)` → **max 5×50 = 250 listings**, no server filters ever sent. Cached by `loadListings` (`lib/api/useListings.ts:10-17`) → `usePublicListings` → `components/search/SearchView.tsx:29`, `components/home/HomeInteractive.tsx:15`, `components/property/PropertyView.tsx:27`; server-side `app/[lang]/page.tsx:24` (error swallowed → page renders without listings).
   **MISMATCHES / gaps:**
   - All filtering/sorting is client-side (`lib/filters.ts:95-121`); FE sort keys `rec|low|high|near|recent|pop` (`filters.ts:21`) are never sent; BE filters (`location_id`, `property_type_id`, `university_id+max_distance_km`, `amenity_ids`, `available_on`, `min/max_price`, `q`) unused.
   - Default price window `PRICE_MIN=1000`..`PRICE_MAX=15000` always applied (`filters.ts:24-28,108`) → listings priced outside that range (any currency) are **always hidden** from search.
   - `toListing` hard-codes `uni:'bsu'`, `walk:0`, `bills:false`, `gender:'any'`, `req:0` (`listings.ts:63-68`); university/walk/bills filters skip API listings (`filters.ts:103-110`); `near` sort is a no-op.
   - Area derived by regex `guessArea` onto 4 fixed Beni-Suef areas (`listings.ts:32-38`); seed locations (giza, nasr-city, faiyum) all become `downtown` → area filter wrong.
   - Amenities filtered by FE-fixed keys; BE amenity keys not in `AMENITIES` are dropped (`listings.ts:60`).
   - Type mapping: room capacity>1 → `shared`, else `private` (`listings.ts:40-44`) — FE heuristic, not a BE field.
   - `imgs` = cover image only, fallback `'hero'` (`listings.ts:66`).
   - FE type `is_favorite?` (`listings.ts:24`) does not exist in BE (unused).
   - SearchView shows `apiError` state (`SearchView.tsx:29`), but home SSR swallows errors.
7. **PARTIALLY INTEGRATED** — fetch+mapping work; BE search/sort/university-distance contract unused; client-side price bounds hide data.

### 5.2 GET /listings/{slug}
1. `routes/api/v1.php:123` (`slug` `[A-Za-z0-9-]+`).
2. `ListingController.php:64-70` — only eligible public listings (same `ListingSearch` query) else 404.
3. `{data: PublicRentalListingResource}`.
5. `PublicListingSearchTest.php:136`; `NearbyPlacesTest.php:69`.
6. FE `fetchListing` `lib/api/listings.ts:86-94` **catches every error → null** → `app/[lang]/property/[id]/page.tsx:29-30` `notFound()` (network/5xx/429 rendered as 404); also `generateMetadata` (`:16`), `useListing` (`lib/api/useListings.ts:34-44`) → `components/booking/BookingFlow.tsx:29`, and `lib/student/sync.ts:136`. Route param `id` = slug (`listings.ts:63` `id: x.slug`) — consistent.
7. **PARTIALLY INTEGRATED** — works for 200/404; other failures misreported as not-found.

### 5.3 GET /listings/{slug}/reviews
1. `routes/api/v1.php:124`.
2. `ListingController.php:72-112`: published property reviews, newest first, per_page default 20/max 50. Meta adds `average` (2 dp or null), `count`, `distribution{1..5}` (`:105-109`); no-property case returns `{data:[], meta:{average,count,distribution}}` without pagination keys (`:78-83`).
3. `ReviewResource.php:15`: id, rental_id, author{id,name}, reviewable_type, reviewable_id, rating, comment, status, created_at, updated_at.
5. **No test for this endpoint** (grep `listings/.*/reviews` in tests empty; `ReviewTest.php` covers review CRUD).
6. FE `fetchListingReviews` `lib/api/listings.ts:97-100` (`per_page=10`, page 1 only) reads `meta.average`, `meta.count` — exist. Callers: `PropertyView.tsx:29` (error → null), `lib/owner/sync.ts:200` (`.catch(() => null)`, first 10 reviews only per property). `distribution` unused.
7. **PARTIALLY INTEGRATED** — fields match; only first 10 reviews; errors swallowed; no BE test.

---

## 6. Favorites — /tenant/favorites
1. `routes/api/v1.php:511-513` within `tenant` + `role:tenant` (`:507`) + `auth:sanctum, active`; POST `throttle:writes`; DELETE `{listing}` whereNumber.
2. `Tenant/FavoriteController.php`: index `:18-26` (own only, paginated, default 20/max 50); store `:28-48` inline `listing_id` required|integer (`:30`), only `published` listings else **404 `not_found`** (`:33-36`), idempotent 201/200 (`:46-47`); destroy `:50-55` scoped to own, always 204 (even if not favorited).
3. `FavoriteResource.php:18`: id, listing_id, available, listing (PublicRentalListingResource|null), created_at.
5. `Phase5BookingFlowTest.php:168`.
6. FE `fetchFavorites`/`addFavorite`/`removeFavorite` `lib/api/listings.ts:105-112` (body `{listing_id}` — matches; DELETE uses numeric `apiId` — matches). `AppProvider.tsx:65-68` loads favorites for students — **errors swallowed** (`.catch(() => undefined)`) → Saved page shows empty instead of error (`components/student/Saved.tsx:15-17`). `toggleFav` (`AppProvider.tsx:78-95`) optimistic with rollback + error toast — good; but silently does nothing if the listing isn't registered locally (`:82-83`). Favorites whose `listing` is null are dropped (`listings.ts:107`); `available` flag unused. Only first 10×50 favorites (apiAll default).
7. **PARTIALLY INTEGRATED** — contract matches; load errors swallowed.

---

## Top mismatches (priority)
1. Email links target `{FRONTEND_URL}/reset-password` and `/verify-email` (`AppServiceProvider.php:77,96`) but FE has no such routes (only `/[lang]/…`, `dynamicParams=false`) → both 404; `resetPassword`/`resendVerification` wrappers unused.
2. `/verify` screen is a fake phone-OTP (`Verify.tsx:22,51,61`).
3. Student profile PUT effectively broken: ProfileSetup regex-matches hard-coded `bsu|nahda` against seed universities that don't match; errors swallowed; Profile page edits university/faculty/year/student ID locally only; faculty free text vs `faculty_id`; `fetchFaculties` unused.
4. Student `PATCH /me` is fire-and-forget with unconditional "Profile saved" toast; email edit (student and owner) is local-only (BE has no email field).
5. `account_pending` never handled in FE; pending users see empty dashboards (errors swallowed by `safe()`). No BE test for `account_pending`/`account_blocked`.
6. Public search ignores all BE filters/sorts (client-side over ≤250 rows); default price window 1000–15000 hides other listings; university/walk/bills/area derived from hard-coded values.
7. `fetchListing` converts every error to 404.
8. No `/landlord/profile` endpoint exists; landlord display_name/bio/contact not editable.
9. Unused BE catalogs: `/currencies`, `/nearby-places`, `/settings/public`, `/locations/{id}`, `/universities/{id}`, `/faculties`.
10. `GET /listings/{slug}/reviews` has no backend test; FE reads page 1 (10) only.
