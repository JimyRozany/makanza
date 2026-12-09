# Audit B: Owner properties, units, rooms, beds, images, listings, admin catalog and moderation (read-only)

BE = `/home/mohamed/Projects/Makanza/files/backend` (paths below are relative to it). FE = `/home/mohamed/Projects/Makanza/jebril frontend/makanza/src`.
Nothing was run (no artisan, npm or tests). There is no FE test runner, so no group is INTEGRATED AND VERIFIED.

## 0. Cross-cutting facts
- Landlord group: `routes/api/v1.php:426`, middleware `auth:sanctum, active` (:142), `role:landlord`, `throttle:writes`. All landlord routes, GETs included, use the writes throttle.
- Ownership-scoped bindings are in `app/Providers/AppServiceProvider.php:118-131`: `landlordProperty`, `landlordUnit`, `landlordRoom`, `landlordBed` and `landlordListing` (`created_by`). Any record you don't own returns 404. On `api/v1/admin/*` the same bindings resolve without scope.
- Policies:
  - `PropertyPolicy::manage` (`app/Policies/PropertyPolicy.php:15-18`) allows the owner landlord, or a non-tenant with `properties.manage|units.manage`.
  - Unit, room and bed policies delegate to the property (`PropertyUnitPolicy.php:13`, `RoomPolicy.php:12`, `BedPolicy.php:12`).
  - `RentalListingPolicy` requires the landlord role plus `created_by` (`RentalListingPolicy.php:13-55`).
- Error codes:
  - `property_archived`, `unit_archived`, `room_archived`, `bed_archived`: 422.
  - `rental_mode_conflict`: 422.
  - `invalid_transition`: 422 (`ListingWorkflowService.php:418`).
  - `conflict`: 409 (`ListingWorkflowService.php:56,424`).
  - `property_not_approved`, `rentable_unavailable`: 422.
  - `image_limit_exceeded`: 422 (`Services/Media/PropertyImageService.php:55`).
  - `image_processing_unavailable`: 503 (`Services/Media/ImageProcessor.php:28`).
- FE owner data layer:
  - `lib/owner/sync.ts:66-217` builds the whole OwnerDB from the API.
  - `lib/owner/store.ts:80-97`: `mutate` is an optimistic local change and `remote()` reloads from the API afterwards, success or failure. A `mutate` that has no `remote` call is reverted by the next reload, which makes it local-only.
- Swallowed errors in `lib/owner/sync.ts`:
  - :67 `safe()` turns any failure of `/landlord/properties`, `/landlord/listings`, bookings and similar calls into `[]`. The only exception is `me()`.
  - :85 property detail falls back to the list item.
  - :86, :92, :94 units, rooms and beds fall back to `[]`.
  - Result: an API failure (500 or 403) looks like "no properties" and `error` is never set. This conflicts with the CLAUDE.md rule against silently turning failures into empty results.

## 1. Landlord properties
1. Routes (`routes/api/v1.php`):
   - :474-475: `apiResource properties` with param `landlordProperty`.
   - :476: `POST properties/{p}/restore`.
   - :477: `POST properties/{p}/resubmit`.
2. Controller: `app/Http/Controllers/Api/V1/Landlord/PropertyController.php`.
   - index :32-55. Filters: `filter.status` (active|archived), `filter.location_id`, `filter.q`. Sort: `created_at|title` with optional `-`. Loads coverImage and units_count, not images.
   - store :57-76. Forces `status=active` and `approval_status=pending`.
   - show :78; update :85 (422 `property_archived` :149-153).
   - destroy :104-120: **DELETE archives** the property (`status=archived`) and is idempotent. It calls `pausePublishedForProperty` (`Services/ListingWorkflowService.php:222-231`), so published listings become paused. There is no rental/listing guard on property archive.
   - restore :122-132.
   - resubmit :134-142: 422 `property_archived`. `PropertyApprovalService::resubmit` only goes rejected→pending (`Services/PropertyApprovalService.php:34-37`); anything else is 422 `invalid_transition` (:73).
   - Request `Http/Requests/Landlord/SavePropertyRequest.php:24-42`. Fields are required on POST and `sometimes` otherwise:
     - `property_type_id`, `location_id`: active, or the current value.
     - `title`: min 3, max 190.
     - `description`: nullable, max 5000.
     - `address_line`: required, max 255.
     - `postal_code`: max 20.
     - `latitude` / `longitude`: required together.
     - `hide_exact_address`: boolean.
     - `amenity_ids[]`: max 50.
     - `landlord_id` and `status` are never accepted.
3. Resource `Http/Resources/PropertyResource.php:17-45`. Keys: id, title, description, property_type, location, address_line, postal_code, latitude, longitude, hide_exact_address, status, approval_status, approval_reviewed_by, approval_reviewed_at, approval_rejection_reason, is_featured, featured_at, display_status, amenities, nearby_places, cover_image (only when coverImage loaded, i.e. index), images (show/store/update via `loaded()` :146), units_count, units, landlord, created_at, updated_at.
   - `display_status` (`Models/Property.php:86-99`): archived→`inactive`, pending→`pending`, rejected→`rejected`, otherwise always `rented`. It is never `available`; the admin filter `available` matches nothing (`Admin/PropertyController.php:81-82`).
4. Auth: scoped binding + `authorize('manage')`. Wrong owner → 404. Tests: `tests/Feature/Api/V1/PropertyAuthorizationTest.php`.
5. Tests:
   - `tests/Feature/Api/V1/PropertyManagementTest.php`: "landlord creates a property…", "property creation validates…", "updating keeps an existing deactivated reference…", "landlord lists only own properties…", "deleting archives the property, is idempotent, and blocks edits until restored", "property show returns relations…", "writes are rate limited…".
   - `tests/Feature/ListingWorkflowTest.php`: "archiving a property pauses its published listings".
   - **No test calls `/landlord/properties/{p}/resubmit`.**
6. Frontend:
   - Wrappers in `lib/api/owner.ts`: `createProperty` :5, `updateProperty` :7, `archiveProperty` :9, `restoreProperty` :10, `resubmitProperty` :11.
   - Callers:
     - create: `lib/owner/create.ts:19` ← `components/owner/NewProperty.tsx:99`.
     - update: `components/owner/props/usePropActions.tsx:163` (EditPropModal).
     - archive: `usePropActions.tsx:72` (archive) and `:80` ("Request deletion", which is also just an archive).
     - resubmit: `usePropActions.tsx:59`.
     - **`restoreProperty` is UNUSED.** No restore UI exists for archived properties.
   - Mismatches and local-only behaviour:
     - EditPropModal (`usePropActions.tsx:138-167`) changes `type`, `contactPhone` and `nameAr` locally (:151, :154). None of them is sent: `property_type_id` is not mapped from the FE type key, and phone/nameAr have no BE field. All are lost on reload.
     - The description is sent as a single string from whichever language is active (:152, :163). BE has no translation fields.
     - FE-only validation: name ≥4 chars (BE min 3), description ≥20 chars (BE nullable), phone regex (:140-142).
     - Wizard reference-data mapping is heuristic (`lib/owner/create.ts:14-17`): regex on type/location names, falling back to `types[0]` / `leafs[0]`. A property can silently be saved with the wrong `property_type_id` / `location_id`.
     - `latitude`, `longitude` and `postal_code` are never sent. `hide_exact_address = !d.pin` (create.ts:20).
     - FE status (`sync.ts:40-48`) is derived from approval plus listing statuses. `display_status` is typed but unused (`sync.ts:20`).
     - "Delete" archives with the toast "permanent deletion is handled by the MAKANZA team" (`usePropActions.tsx:80`). No such BE flow exists, and the `p.deletionRequested` flag (`PropertyDetail.tsx:317`) is never set from the API.
   - Status: **PARTIALLY INTEGRATED.** Create, update (title, description, address), archive and resubmit are wired. Restore is unused, and the type/location editing and error masking listed above remain.

## 2. Units (one unit per property in the FE)
1. Routes: `v1.php:478-479` (index/store under a property); `:501-504` (show, update, delete, restore). There is also `UnitController::occupancy` (:77) but no route was found for it in the landlord group.
2. Controller `Landlord/UnitController.php`.
   - store :45-68: 422 `property_archived`.
   - update :84-112: 422 `property_archived` and `unit_archived`. `rental_mode` changes only when nothing non-terminal exists, otherwise **422 `rental_mode_conflict`** (:101-103). "Non-terminal" means any listing that is not archived, a pending or accepted booking, or an upcoming or active rental (:147-168).
   - destroy :115-130: archives; `assertCanArchiveUnit` returns 409 `conflict` while a non-terminal listing or rental exists (`ListingWorkflowService.php:234-239`).
   - restore :132-145: 422 when the property is archived.
   - Request `SaveUnitRequest.php:32-51`:
     - `name`: required on POST, max 100, unique per property including archived units.
     - `bedrooms`: 0–20. `bathrooms`: 0–20, multiple of 0.5.
     - `area_sqm`: 1–100000. `floor`: −5 to 200.
     - `furnishing`: unfurnished|partially_furnished|furnished.
     - `max_occupants`: 1–50. `description`: max 5000.
     - `rental_mode`: whole_unit|per_room|per_bed (`Enums/RentalMode.php:7-9`).
     - `amenity_ids[]`.
   - **No limit on the number of units per property in the BE**: no count rule in the request or controller.
3. Resource `PropertyUnitResource.php:16-31`: id, property_id, name, bedrooms, bathrooms, area_sqm, floor, furnishing, max_occupants, description, status, rental_mode (defaults to `whole_unit`), amenities, created_at, updated_at.
4. Auth: `landlordUnit` binding + `PropertyUnitPolicy`.
5. Tests:
   - `PropertyManagementTest.php`: "landlord creates units with amenities and unit names are unique per property", "unit validation rejects bad values", "unit amenities…", "units can be updated, archived and restored; an archived property blocks unit restore".
   - `ListingWorkflowTest.php`: "unit room and bed archiving is blocked…".
   - **No test for the unit-update `rental_mode_conflict`.**
6. Frontend:
   - Wrappers: `createUnit` (`lib/api/owner.ts:13`); `updateUnit` (:15), whose type only allows furnishing, bedrooms and bathrooms.
   - Callers: `lib/owner/create.ts:25-29` (one unit per wizard run); `usePropActions.tsx:164` (furnishing only).
   - No unit archive, restore, list or rental-mode-change UI.
   - **One-unit mapping** (`lib/owner/sync.ts:60-61, 84-89`): `unit = units.find(status==='active') ?? units[0]`. What is hidden:
     - Every other unit of the property.
     - Their rooms and beds: rooms are fetched only for the chosen unit (:92).
     - Their area, floor, bedrooms and bathrooms (:111 uses the chosen unit only).
     - Whole-unit pseudo-beds for other units (:125-127).
     - Listing-to-property mapping for bookings, rentals and reviews via `listingProp` (:131-134, :197). It matches `unitOf[pid].id === l.unit_id`, so bookings and rentals on any other unit get `propertyId: ''`. Note that `myListings` (:90) does include all units.
     - Archived rooms and beds are dropped (:93, :101), so nothing can be restored.
   - **`lib/owner/create.ts` never creates more than one unit**: a single `createUnit` call at :25 that is not in a loop. The unit name is the property name truncated to 100 (:26).
   - Wizard mode mapping `per_property → whole_unit` (:24). `bedrooms` is clamped to ≤20 and `bathrooms` rounded to 0.5, both matching BE. `max_occupants` is the sum of room capacities clamped to 50; `furnishing` maps `semi_furnished → partially_furnished` (:8). These are consistent with BE.
   - Status: **PARTIALLY INTEGRATED.** Single-unit create and furnishing update work. Multi-unit, archive/restore, rental-mode change and the `rental_mode_conflict` UX are not surfaced; unit management is BACKEND READY / FRONTEND SCREEN MISSING.

## 3. Rooms and beds
1. Routes `v1.php`: rooms :480-485 (index/store under a unit, show, update, delete, restore); beds :486-491 (index/store under a room, show, update, delete, restore).
2. Controllers:
   - `Landlord/RoomController.php`: store :37-44 calls `ensureWritableUnit` (:93-101: `property_archived` / `unit_archived`). **The unit's `rental_mode` is not checked**, so rooms can be added to whole_unit units. update :53-63 (`room_archived`); destroy :65-79 uses `assertCanArchiveRoom` (409); restore :81-91.
   - `Landlord/BedController.php`: update :53-58 (`bed_archived`); destroy :65 (`assertCanArchiveBed`, 409); restore :81; `ensureWritableRoom` :93-103.
   - Requests:
     - `SaveRoomRequest.php:29-33`: `name` (required on POST, max 100, unique per unit), `capacity` 1–50, `area_sqm`, `furnishing`, `description`.
     - `SaveBedRequest.php:31`: `label` (required on POST, max 50, unique per room).
3. Resources:
   - `RoomResource.php:22-33`: id, unit_id, name, capacity, area_sqm, furnishing, description, status, beds_count, beds, created_at, updated_at.
   - `BedResource.php:22-27`: id, room_id, label, status (active|archived only), created_at, updated_at.
4. Auth: bindings `landlordRoom` / `landlordBed` + `RoomPolicy` / `BedPolicy`.
5. Tests: only archive-blocked, in `ListingWorkflowTest.php:265,279` ("unit room and bed archiving is blocked while a matching non-terminal listing exists"). **No feature tests for room/bed create, update, restore or uniqueness.**
6. Frontend:
   - Wrappers (`lib/api/owner.ts`): `createRoom` :17, `archiveRoom` :19, `createBed` :20, `archiveBed` :21.
   - UNUSED or missing: there are no wrappers for room update, bed update, or room/bed restore.
   - Callers in `components/owner/props/RoomsTab.tsx`:
     - delete room :31-40 → `archiveRoom` (API).
     - add bed :42-52 → `createBed` (API).
     - delete bed :54-58 → `archiveBed` (API; only for ids that match `b<n>`).
     - **bed status :60-63 is local-only** (`mutate` with no API call). BE beds have no occupancy status, so the change disappears on reload.
     - **bed price :65-75** calls the API (`updateListing` with `price_amount`) when a listing exists. Otherwise it is local-only and the toast says "Saved locally".
     - **room edit :186 (`rid` branch) is local-only**: the name, capacity, price, furnishing and bathroom edits are lost on reload. PATCH `/landlord/rooms/{r}` exists but is unused.
     - **room create :187-191** calls `createRoom` and then creates `capacity` beds in a loop. Errors are swallowed by `.catch(() => undefined)` (:191) and the success toast at :201 always fires.
       - Beds are created even for per_room units.
       - No listing is created, so the room price is not persisted.
       - On a whole_unit unit the room is created in BE but `sync.ts:92` never fetches rooms for whole_unit units, so it disappears.
     - The local branch at :193-197 (no `unitId`) is mock-only.
     - FE capacity rule is 1–8 (:175); BE is 1–50.
   - Wizard `lib/owner/create.ts:36-48` creates rooms (and beds for per_bed) sequentially. Rooms are not created for whole_unit.
   - Listing price rule invented in the FE: a per_room shared room is priced at the sum of its bed prices (create.ts:39).
   - Status: **PARTIALLY INTEGRATED.** Create and archive are wired. Update and restore are unused, bed status and room edit are local-only, and room-create errors are swallowed.

## 4. Property images
1. Routes `v1.php`: :493 index; :494-495 store (+`throttle:uploads`); :496 `PUT images/order`; :497 `PATCH images/{image}`; :498 `POST images/{image}/cover`; :499 `DELETE images/{image}`.
2. Controller `Landlord/PropertyImageController.php`: index :29, store :36, update :51, reorder :63, cover :73, destroy :82. All writes return 422 `property_archived` (:93-98).
   - Requests:
     - `UploadImagesRequest.php:27-29`: **field `images`** (array, min 1, max `media.max_per_request`=20); `images.*` mimes jpg/jpeg/png/webp, max `media.max_size_kb`=5120 KB; `unit_id` nullable and must belong to the same property.
     - `config/media.php:15-21`: `max_per_property`=30 (`image_limit_exceeded`), minimum dimensions 800×600.
     - `ReorderImagesRequest.php:17-18`: **body key `ids`** (array of ints, distinct). It must contain exactly every image of the property, otherwise a 422 validation error on `ids` (`PropertyImageService.php:109-122`).
     - `UpdateImageRequest.php:26-27`: `alt_text` (nullable, max 190), `unit_id` (nullable, same property).
3. Resource `PropertyImageResource.php:17-28`: id, property_id, unit_id, url, width, height, mime_type, size_bytes, alt_text, sort_order, is_cover, created_at. store returns 201 with a collection.
4. Auth: `landlordProperty` binding + `manage`. Tests: `tests/Feature/Api/V1/PropertyImageAuthorizationTest.php` (7 tests: 404 cross-owner, reorder smuggling, 403 for tenants and platform owners, 401).
5. Tests: `tests/Feature/Api/V1/PropertyImageTest.php`, 22 tests. Among them: "first upload becomes the cover…", "per-request and per-property image limits…", "images are listed in display order and can be reordered", "a reorder list must contain exactly the property images", "exactly one cover…", "deleting the cover promotes the next image…", "alt text and unit can be updated", "an archived property blocks image changes…", "property responses include the cover image and images". Also `ImageProcessingUnavailableTest.php`.
6. Frontend:
   - Wrappers (`lib/api/owner.ts`): `uploadImages` :30-34 (sends `images[]`, which Laravel parses as the `images` array, OK; no `unit_id`), `deleteImage` :35, `setCoverImage` :36, `reorderImages` :37 (body `{ ids }`, OK).
   - **No wrapper for `PATCH images/{image}`**, so alt_text and unit assignment are unused. `GET images` is also unused; images come from property show.
   - **`components/owner/props/PhotoManager.tsx`** (property detail, mounted at `PropertyDetail.tsx:113`):
     - `upload` :56-65 is the active path, wired to the file input :103 and drop :101. It calls the **real API** `uploadImages` with up to 20 files and shows one temporary preview with fixed `progress: 50` (:60).
     - `cover` :40, `del` :41-49 and `saveOrder` :39 also call the real API. `saveOrder` only runs when every id is numeric.
     - **`uploadLocalDemo` :67-91** (FileReader, fake progress, toast "stored locally for this demo" :85) is **dead code**: defined but never referenced (`grep` finds only the definition).
     - The header comment at :3-5 ("Uploads are local previews only") is stale.
     - UI hint says "JPG or PNG · up to 10 MB" (:105) but BE accepts jpg/png/webp up to 5 MB, minimum 800×600. The file input uses `accept="image/*"` (:103).
   - **Wizard** (`components/owner/wizard/Steps.tsx:327-331` + `wizard/store.ts:112-125`):
     - During the wizard, `onFiles` calls `simulateUpload`: a FileReader data-URL with fake progress, plus the toast "Photo uploaded (stored locally for this demo)" (Steps.tsx:328). No API call happens at that point.
     - "Use sample photos (demo)" (Steps.tsx:318-323) pushes static `imgSrc()` asset URLs.
     - At final save, `lib/owner/create.ts:51-56` converts the finished photos (`progress === undefined`), with the cover first, using `urlToFile` (`lib/api/owner.ts:40-43`). It then makes **one real `uploadImages` call** with at most 20 files; the first file becomes the cover, matching BE behaviour.
     - So the "stored locally" toast is misleading: the photos are uploaded on save.
     - Whether the sample assets pass the 800×600 minimum is NOT DETERMINED.
     - An upload failure here rejects the whole wizard after the property, unit and rooms already exist. There is no rollback, so partial data remains.
   - Status: **PARTIALLY INTEGRATED.** Upload, delete, cover and reorder are wired to the real API. PATCH (alt text, unit) is unused, the limits and hints are wrong, and the wizard "local demo" labelling is misleading.

## 5. Landlord listings
1. Routes `v1.php:464-472`: index, store, show, `PUT|PATCH`, and `POST` submit/pause/resume/archive under `listings/{landlordListing}`.
2. Controller `Landlord/ListingController.php:22-87`. index filters: `filter.status` (enum) and `filter.rentable_type`.
   - `CreateListingRequest.php:24-33`:
     - `rentable_type`: unit|room|bed.
     - `rentable_id`: exists in the matching table.
     - `title`: 3–190. `description`: max 5000.
     - `price_amount`: **string** matching `^(?=.*[1-9])\d{1,11}(\.\d{1,3})?$`.
     - `currency_code`: size 3, must be an active row in `currencies`.
     - `rental_period`: **daily|weekly|monthly|yearly**, further limited by setting `rental.allowed_periods` (`ListingWorkflowService.php:377-382`; registry `Support/SettingsRegistry.php:27`).
     - `deposit_amount`: string regex. `available_from` / `available_until`: Y-m-d.
   - `SaveListingRequest.php:15-24`: the same fields, all `sometimes` / nullable. `rentable_*` is not updatable.
   - Workflow `Services/ListingWorkflowService.php`. Statuses: draft, pending_review, published, rejected, paused, archived (`Enums/RentalListingStatus.php:7-12`).
     - create → draft (:33-58). Checks: ownership lock, rentable active (`rentable_unavailable`), type must match unit `rental_mode` (`rental_mode_conflict` :357-367), active currency, allowed period. A duplicate non-terminal listing → 409 `conflict`.
     - update allowed from draft, rejected, published or paused (:68); rejected→draft on edit (:85-92); **pending_review → 422 `invalid_transition`**.
     - submit: draft|rejected → pending_review (:100-108). Requires `property_not_approved` to pass (:278-279), plus mode match, at least one image (`images` validation :385-391), and currency/period checks.
     - pause: published → paused (:173). resume: paused → published, with an availability check (:178-190).
     - archive: draft|rejected|paused|published → archived (:192-198).
     - Observation (no rule invented): owner `resume` does not check whether the pause came from an admin `suspend`. The admin restore path does check this via the audit log (:149-171).
3. Resource `RentalListingResource.php:18-39`: id, created_by, unit_id, rentable {type,id}, title, slug, description, price {amount,currency}, rental_period, deposit {amount,currency}|null, available_from, available_until, status, submitted_at, published_at, reviewed_at, reviewed_by, rejection_reason, created_at, updated_at.
4. Auth: `landlordListing` binding (`created_by`) + `RentalListingPolicy`.
5. Tests `tests/Feature/ListingWorkflowTest.php`: "owner creates a draft…", "listing creation hides another owner rentable and rejects rental mode mismatch", "listing rental periods follow a configured allowlist", "submission requires an approved property and at least one property image", "listing follows valid transitions…", "database enforces one non-terminal listing…", "archiving a property pauses…", "revoking property approval pauses…", "admin moderation requires permission…", "unit room and bed archiving is blocked…".
6. Frontend:
   - Wrappers (`lib/api/owner.ts`):
     - `createListing` :23-24 has no `available_until`.
     - `updateListing` :25-26: title, description, price_amount, deposit_amount, available_from (no currency or period).
     - `listingAction` :27-28. **The `archive` action is never called** (UNUSED).
   - **Hard-coded payload**: `currency_code: 'EGP'` and `rental_period: 'monthly'` (`lib/owner/create.ts:31`).
     - BE requires an active currency; `GET /currencies` and the public setting `general.default_currency` (`SettingsRegistry.php:60`) are not consulted.
     - `monthly` fails if the admin removes it from `rental.allowed_periods`.
     - Prices are sent as `String(+x)`, which satisfies the regex. `available_from` is ISO Y-m-d, OK.
   - Callers:
     - Wizard `create.ts:34-47` creates drafts. `create.ts:59` submits when `submit` is set, but `.catch(() => undefined)` swallows every error. A new property is always `pending`, so submit always fails with `property_not_approved` and the listings stay draft. The UI still says "Submitted for approval" (`NewProperty.tsx:106`).
     - `usePropActions.tsx:39` uses the helper `each(from, act)`:
       - unpublish → pause published (:44).
       - publish → resume paused (:46).
       - submit → resubmit property if rejected, then submit draft|rejected listings, swallowing `property_not_approved` (:57-61).
       - **Dead end:** once the property is approved while its listings are draft, `propStatus` (`sync.ts:40-48`) yields `unpublished`. `PropertyDetail.tsx:59-60` then shows "Publish again", which only resumes *paused* listings. `Promise.all([])` resolves and a success toast appears, but **draft listings are never submitted** and there is no other submit button for approved properties. The same happens for listings an admin rejected on an approved property.
       - EditPropModal (:165) PATCHes `available_from` on every non-archived listing, including `pending_review`, which BE rejects with 422 `invalid_transition`.
     - RoomsTab price (:72-74).
     - **AvailabilityTab save (`PropertyDetail.tsx:222-231`) is local-only**: availableFrom, minRentalMonths, deposit, monthlyPrice and utilities are lost on reload, even though `updateListing` supports price, deposit and available_from.
   - Status: **PARTIALLY INTEGRATED.** Create, pause, resume and price edits are wired. Submit is broken after approval, archive is unused, AvailabilityTab is local-only, and currency/period are hard-coded.

## 6. Admin endpoints (domain B)
Common: the group is `routes/api/v1.php:191`, inside `auth:sanctum, active`, gated by permission rather than role.
**No FE code calls any `/admin/` API.** `grep` for `'/admin/` in `.ts`/`.tsx` outside hrefs returns nothing, and `components/admin`, `lib/admin` and `app/[lang]/admin` import nothing from `lib/api`. The whole console reads `lib/admin/store.ts`: `createAdminDB()` mock (:11, :35) persisted in localStorage (:30), built from seeded generator data in `lib/admin/data.ts:91`. Wired up at `components/admin/AdminPortal.tsx:17,72`.

| Endpoint group | Route + permission | Controller / request / resource | Tests | FE screen → data source | Status |
|---|---|---|---|---|---|
| `GET admin/properties`, `GET admin/properties/{p}` | v1.php:353-356 `properties.view_all` | `Admin/PropertyController.php:54-96`. Filters: status, landlord_id, location_id, q, approval_status, is_featured, display_status (:56-63). Returns PropertyResource including `landlord` | PropertyAuthorizationTest "admin property access is permission gated…" | `app/[lang]/admin/properties/page.tsx` → `components/admin/screens/Properties.tsx:28` (`useAdmin()` mock :35). Detail `[id]/page.tsx` → `Properties.tsx:87` | MOCK ONLY / DISCONNECTED |
| `POST/PUT/PATCH/DELETE admin/properties`, `POST …/restore` | :357-362 `properties.manage` | store :98-121 (`landlord_id` required, must be an owner, else 422 `invalid_owner` :103; SavePropertyRequest); update :122; destroy (archive) :138; restore :154 | PropertyAuthorizationTest :149-167 | no create/edit/restore UI in the admin console | BACKEND READY / FRONTEND SCREEN MISSING |
| `POST admin/properties/{p}/approve\|reject\|revoke` | :363-367 `properties.approve` | :29-42. `RejectPropertyRequest` `reason` required, max 500 (`Http/Requests/Admin/RejectPropertyRequest.php:24`). PropertyApprovalService: pending→approved, pending→rejected, approved→rejected (`:19-32`) | AuditLogTest:40 (approve only); revoke via service in ListingWorkflowTest:208. **Reject and revoke have no HTTP test** | `components/admin/props/actions.tsx:26-108`: approve/reject/suspend/reinstate do `actions.mutate` on mock data only. They mix property and listing concepts ("Approve & publish" `Properties.tsx:100`; property "suspended" status) | MOCK ONLY / DISCONNECTED |
| `POST admin/properties/{p}/feature\|unfeature` | :368-371 `properties.feature` | :44-52 → `setFeatured` (`PropertyApprovalService.php:39-58`) | **none** | no feature toggle found in the admin screens (NOT DETERMINED whether the mock has one) | BACKEND READY / FRONTEND SCREEN MISSING |
| Admin units, rooms and beds (`admin/properties/{p}/units`, `admin/units/{u}[...]`, `admin/rooms/{r}[...]`, `admin/beds/{b}[...]`) | :372-397 `units.manage` | reuse the Landlord controllers (v1.php:43,55,57 aliases) with unscoped bindings | none specific | the admin property detail shows rooms and beds from the mock (`Properties.tsx:87+`) | MOCK ONLY / DISCONNECTED |
| Admin images `admin/properties/{p}/images[...]` | :398-405 `properties.manage` | reuse `Landlord/PropertyImageController` (v1.php:51) | PropertyImageAuthorizationTest "platform owners can see images through the read-only admin view" (:114, via property show) | `actions.tsx` `photo` (:112) acts on mock data | MOCK ONLY / DISCONNECTED |
| `GET admin/listings[/{l}]`, `POST …/approve\|reject\|suspend\|restore` | :274-283 `listings.view_all` / `listings.moderate` | `Admin/ListingController.php:18-60`. reject and suspend use `RejectPropertyRequest` `reason`. Restore only works when the last audit action is `listing.suspended` (`ListingWorkflowService.php:149-171`) | ListingWorkflowTest "admin moderation requires permission and records reasons, histories and audits" (:225-245) | there is no separate listing moderation screen; the Properties screen moderates mock "properties" | MOCK ONLY / DISCONNECTED (the screen exists but models properties, not listings) |
| `GET admin/audit-logs` | :192 `audit_logs.view` | `Admin/AuditLogController.php:14-36`. Filters: actor_id, action, auditable_type, auditable_id, from, to. Returns `Resources/Admin/AuditLogResource` | AuditLogTest (4 tests) | `app/[lang]/admin/logs/page.tsx` → `components/admin/screens/System.tsx:15` → `components/admin/system/Logs.tsx:14-16` (mock `db`) | MOCK ONLY / DISCONNECTED |
| `GET/PUT admin/settings`, `…/settings/commission`, `…/settings/security` | :406-418 `settings.manage`, `settings.commission.manage`, `settings.security.manage` | `SettingsController.php:32-123`. PUT body `{settings: {...}}` (:67), keys and rules from `Support/SettingsRegistry.php`. Response items {key, group, type, value, is_set} (:113-117) | SettingsTest (4 tests) | `admin/settings/page.tsx` → `System.tsx:16` → `system/Settings.tsx`: PlatformTab :47, CommissionTab :101, SecurityTab :196, all `actions.mutate` mock (:64, :124, :208, :220) | MOCK ONLY / DISCONNECTED |
| `admin/currencies` (apiResource, no destroy) | :409 `settings.manage` | `Admin/CurrencyController`; `SaveCurrencyRequest.php:31-37` (code, name, symbol, minor_unit, is_active) | CatalogAdminTest "currency codes are uppercased…" | only a static "Currency" field with hint "EGP only" in `system/Settings.tsx:92` (mock) | BACKEND READY / FRONTEND SCREEN MISSING |
| `admin/locations` (apiResource, no destroy) | :343-345 `locations.manage` | `Admin/LocationController`; `SaveLocationRequest.php:34-42` (parent_id, type, name, name_translations, slug, latitude, longitude, is_active) | CatalogAdminTest (location hierarchy, slug and coordinate tests) | `admin/locations/page.tsx` → `System.tsx:13` → `system/Locations.tsx:17-48,123-131` (mock) | MOCK ONLY / DISCONNECTED |
| `admin/property-types` | :346-349 `property_types.manage` | `SavePropertyTypeRequest.php:30-35` (key, name, name_translations, sort_order, is_active) | CatalogAdminTest "property type keys are unique…" | none found | BACKEND READY / FRONTEND SCREEN MISSING |
| `admin/amenities` | :350-352 `amenities.manage` | `SaveAmenityRequest.php:30-37` (key, name, name_translations, icon, category, sort_order, is_active) | CatalogAdminTest | none found | BACKEND READY / FRONTEND SCREEN MISSING |
| `admin/universities`, `…/{u}/faculties`, `admin/faculties/{f}` | :237-246 `universities.manage` | `SaveUniversityRequest.php:30-37`; `SaveFacultyRequest.php:33-37` | UniversitiesTest (3 tests) | universities tab in `system/Locations.tsx:36-48,91-106` (mock toggle). No faculty UI | universities: MOCK ONLY / DISCONNECTED; faculties: BACKEND READY / FRONTEND SCREEN MISSING |
| `admin/nearby-places`, `admin/properties/{p}/nearby-places` (GET, PUT) | :247-254 `nearby_places.manage` | `SaveNearbyPlaceRequest.php:21-29`; `PropertyNearbyPlaceController.php:26-31`, PUT body `nearby_places[] {id, distance_m, walking_minutes}` | NearbyPlacesTest (2 tests) | none found | BACKEND READY / FRONTEND SCREEN MISSING |

Admin auth on the FE: the frontend role `admin` (`lib/auth.ts:7,38`) gates the console. It does not check permissions, and the "Preview console as role" switch is a demo (`lib/admin/store.ts:18-19`).

## 7. Top mismatches (priority)
1. Approved properties with draft or rejected listings cannot be submitted from the UI. "Publish again" only resumes paused listings and reports success while doing nothing (`sync.ts:40-48`, `PropertyDetail.tsx:59-60`, `usePropActions.tsx:46`). The wizard swallows submit errors (`create.ts:59`).
2. `sync.ts:67` (and :85-94) masks API failures as empty data.
3. One unit per property: other units and their rooms, beds and bookings are hidden or mis-mapped (`sync.ts:88-89, 131-134`). Rooms created on whole_unit units vanish after reload.
4. Local-only edits that are lost on reload:
   - room edit (`RoomsTab.tsx:186`)
   - bed status (`RoomsTab.tsx:60-63`)
   - bed price with no listing (`RoomsTab.tsx:73`)
   - the whole AvailabilityTab (`PropertyDetail.tsx:222-231`)
   - property type and phone in EditPropModal (`usePropActions.tsx:154`)
5. Room create swallows errors and always shows success (`RoomsTab.tsx:191, 201`).
6. `currency_code: 'EGP'` and `rental_period: 'monthly'` are hard-coded (`create.ts:31`). Reference-type and location matching is heuristic with silent fallback (`create.ts:14-17`).
7. EditPropModal PATCHes `pending_review` listings, which returns 422 `invalid_transition` (`usePropActions.tsx:165`).
8. Unused BE capabilities:
   - property restore
   - unit, room and bed update/restore
   - image PATCH (alt text, unit)
   - listing archive
   - `available_until`
9. Image hint says "JPG/PNG 10 MB"; BE accepts jpg/png/webp up to 5 MB, minimum 800×600. The wizard says "stored locally for this demo" but uploads on save. `uploadLocalDemo` is dead code.
10. The entire admin console for this domain is mock or local-only. None of the admin endpoints is called.

Backend test gaps:
- landlord resubmit
- room/bed CRUD
- unit-update `rental_mode_conflict`
- admin reject, revoke, feature and unfeature over HTTP

Backend observations (owner decision, nothing invented here):
- `display_status` is never `available`.
- Owner `resume` can re-publish an admin-suspended listing.
