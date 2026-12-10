<?php

/*
 * Phase 9 — negative security scenarios (docs/ROLES_AND_PERMISSIONS.md §7).
 * Covers the clauses that had no (or only partial) HTTP-level coverage. Each test name starts with its clause id.
 */

use App\Enums\BookingStatus;
use App\Enums\PropertyApprovalStatus;
use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Enums\RentalStatus;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Commission;
use App\Models\Currency;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Refund;
use App\Models\Rental;
use App\Models\RentalContract;
use App\Models\RentalListing;
use App\Models\RentPayment;
use App\Models\ReportExport;
use App\Models\Review;
use App\Models\SupportCase;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    Storage::fake('private');

    $this->owner = userWithRole('landlord');
    $this->student = userWithRole('tenant');
    $this->student->studentProfile()->create([]);
    $this->property = Property::factory()->ownedBy($this->owner)->create();
    p9PropertyImage($this->property, $this->owner);

    // An ended-or-active rental between student and owner (factory state, like SupportCaseTest / ReviewTest).
    $this->rentalListing = p9Listing($this->property, $this->owner);
    $this->booking = Booking::factory()->create([
        'rental_listing_id' => $this->rentalListing->id,
        'tenant_id' => $this->student->id,
        'status' => BookingStatus::Completed,
    ]);
    $this->rental = Rental::factory()->create([
        'booking_id' => $this->booking->id,
        'rental_listing_id' => $this->rentalListing->id,
        'unit_id' => $this->rentalListing->unit_id,
        'property_id' => $this->property->id,
        'student_id' => $this->student->id,
        'owner_id' => $this->owner->id,
        'status' => RentalStatus::Active,
    ]);
});

function p9Listing(Property $property, User $owner, array $attrs = []): RentalListing
{
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id, 'rental_mode' => RentalMode::WholeUnit]);

    return RentalListing::factory()->create($attrs + [
        'unit_id' => $unit->id, 'rentable_type' => 'unit', 'rentable_id' => $unit->id,
        'created_by' => $owner->id, 'status' => RentalListingStatus::Published, 'published_at' => now(),
    ]);
}

function p9PropertyImage(Property $property, User $owner): void
{
    DB::table('property_images')->insert([
        'property_id' => $property->id, 'unit_id' => null, 'uploaded_by' => $owner->id,
        'disk' => 'public', 'path' => 'properties/'.$property->id.'/'.fake()->uuid().'.jpg',
        'original_name' => 'room.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 1024,
        'width' => 1200, 'height' => 800, 'alt_text' => 'Room', 'sort_order' => 0, 'is_cover' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function p9Student(): User
{
    $student = userWithRole('tenant');
    $student->studentProfile()->create([]);

    return $student;
}

function p9Book(User $student, RentalListing $listing): Booking
{
    Sanctum::actingAs($student);
    $id = test()->postJson('/api/v1/tenant/bookings', ['listing_id' => $listing->id])->assertCreated()->json('data.id');

    return Booking::findOrFail($id);
}

function p9Dates(): array
{
    return ['start_date' => now()->addDays(10)->toDateString(), 'end_date' => now()->addDays(100)->toDateString()];
}

function p9Pdf(string $name = 'file.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%test\n");
}

function p9Maintenance(User $student, Rental $rental): int
{
    Sanctum::actingAs($student);

    return test()->postJson('/api/v1/tenant/maintenance-requests', [
        'rental_id' => $rental->id, 'category' => 'plumbing', 'title' => 'Leak', 'description' => 'Leak under the sink.',
    ])->assertCreated()->json('data.id');
}

/** Extracts every entry of a stored ZIP (XLSX) without ext-zip: SimpleXLSXGen writes sizes in the local headers. */
function p9UnzipAll(string $bytes): string
{
    $out = '';
    $offset = 0;
    while (substr($bytes, $offset, 4) === "PK\x03\x04") {
        $h = unpack('vversion/vflag/vmethod/Vtime/Vcrc/Vcsize/Vusize/vnamelen/vextralen', substr($bytes, $offset + 4, 26));
        $dataStart = $offset + 30 + $h['namelen'] + $h['extralen'];
        $data = substr($bytes, $dataStart, $h['csize']);
        $out .= $h['method'] === 8 ? (string) gzinflate($data) : $data;
        $offset = $dataStart + $h['csize'];
    }

    return $out;
}

// ---------------------------------------------------------------- Scenario 2

it('S2.a landlord B listing bookings never sees landlord A bookings', function () {
    $listing = p9Listing($this->property, $this->owner);
    $booking = p9Book($this->student, $listing);

    Sanctum::actingAs(userWithRole('landlord'));
    $ids = collect($this->getJson('/api/v1/landlord/bookings')->assertOk()->json('data'))->pluck('id');
    expect($ids)->not->toContain($booking->id)->and($ids)->toHaveCount(0);

    Sanctum::actingAs($this->owner);
    expect(collect($this->getJson('/api/v1/landlord/bookings')->assertOk()->json('data'))->pluck('id'))->toContain($booking->id);
});

// ---------------------------------------------------------------- Scenarios 6, 12

it('S6 landlord cannot approve their own listing through the admin route', function () {
    $listing = p9Listing($this->property, $this->owner, ['status' => RentalListingStatus::PendingReview, 'published_at' => null]);

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/admin/listings/{$listing->id}/approve")->assertForbidden();

    expect($listing->refresh()->status)->toBe(RentalListingStatus::PendingReview);
});

it('S12 approving a listing that is not pending_review returns 422 invalid_transition', function (string $status) {
    $listing = p9Listing($this->property, $this->owner, ['status' => RentalListingStatus::from($status)]);

    Sanctum::actingAs(userWithRole('platform_owner'));
    $this->postJson("/api/v1/admin/listings/{$listing->id}/approve")
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');

    expect($listing->refresh()->status->value)->toBe($status);
})->with(['draft', 'published', 'paused', 'rejected', 'archived']);

// ---------------------------------------------------------------- Scenario 8

it('S8 guests and students get 404 for draft, paused and archived listing slugs', function () {
    $published = p9Listing($this->property, $this->owner);
    $this->getJson("/api/v1/listings/{$published->slug}")->assertOk();

    $hidden = collect(['draft', 'paused', 'archived', 'pending_review'])
        ->map(fn (string $status) => p9Listing($this->property, $this->owner, ['status' => RentalListingStatus::from($status)]));

    foreach ($hidden as $listing) {
        $this->getJson("/api/v1/listings/{$listing->slug}")->assertNotFound();
    }

    Sanctum::actingAs($this->student);
    foreach ($hidden as $listing) {
        $this->getJson("/api/v1/listings/{$listing->slug}")->assertNotFound();
    }
});

// ---------------------------------------------------------------- Scenarios 10, 17.c

it('S10 S17.c guessed URLs for private-disk files (contracts, documents) are never web-served', function () {
    $listing = p9Listing($this->property, $this->owner);
    $booking = p9Book($this->student, $listing);
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/bookings/{$booking->id}/accept")->assertOk();
    $this->postJson("/api/v1/landlord/bookings/{$booking->id}/complete", p9Dates())->assertSuccessful();
    $rental = Rental::query()->where('booking_id', $booking->id)->firstOrFail();
    $this->post("/api/v1/landlord/rentals/{$rental->id}/contracts", ['file' => p9Pdf('c.pdf')], ['Accept' => 'application/json'])->assertCreated();

    $path = RentalContract::query()->where('rental_id', $rental->id)->value('path');
    expect($path)->not->toBeNull();
    Storage::disk('private')->assertExists($path);

    // Real HTTP probes of guessed locations: none of them may stream the file.
    $this->app['auth']->forgetGuards();
    foreach ([
        "/storage/{$path}",
        "/storage/app/private/{$path}",
        "/private/{$path}",
        "/private-documents/{$path}",
        "/{$path}",
        "/api/v1/storage/{$path}",
        '/storage/contracts/'.basename($path),
        '/storage/verification/'.basename($path),
    ] as $url) {
        $status = $this->get($url)->getStatusCode();
        expect($status)->toBeIn([403, 404], "{$url} answered {$status}");
    }
});

// ---------------------------------------------------------------- Scenarios 11, 13.c

it('S11 a landlord cannot submit a booking (403)', function () {
    $listing = p9Listing($this->property, userWithRole('landlord'));
    Sanctum::actingAs($this->owner);

    $this->postJson('/api/v1/tenant/bookings', ['listing_id' => $listing->id])->assertForbidden();
    expect(Booking::query()->where('rental_listing_id', $listing->id)->exists())->toBeFalse();
});

it('S13.c booking submissions are rate limited (429)', function () {
    $listing = p9Listing($this->property, $this->owner);
    Sanctum::actingAs($this->student);

    for ($i = 0; $i < 30; $i++) {
        expect($this->postJson('/api/v1/tenant/bookings', ['listing_id' => $listing->id])->getStatusCode())->not->toBe(429);
    }
    $this->postJson('/api/v1/tenant/bookings', ['listing_id' => $listing->id])->assertStatus(429);
});

// ---------------------------------------------------------------- Scenario 14

it('S14.d owner B cannot reject owner A booking (404)', function () {
    $booking = p9Book($this->student, p9Listing($this->property, $this->owner));

    Sanctum::actingAs(userWithRole('landlord'));
    $this->postJson("/api/v1/landlord/bookings/{$booking->id}/reject", ['reason' => 'nope'])->assertNotFound();

    expect($booking->refresh()->status)->toBe(BookingStatus::Pending);
});

it('S14.e owner B cannot complete owner A booking (404)', function () {
    $booking = p9Book($this->student, p9Listing($this->property, $this->owner));
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/bookings/{$booking->id}/accept")->assertOk();

    Sanctum::actingAs(userWithRole('landlord'));
    $this->postJson("/api/v1/landlord/bookings/{$booking->id}/complete", p9Dates())->assertNotFound();

    expect($booking->refresh()->status)->toBe(BookingStatus::Accepted)
        ->and(Rental::query()->where('booking_id', $booking->id)->exists())->toBeFalse();
});

// ---------------------------------------------------------------- Scenario 15

it('S15.b non-parties cannot read a rent payment (404)', function () {
    $payment = RentPayment::factory()->create(['rental_id' => $this->rental->id]);

    Sanctum::actingAs($this->student);
    $this->getJson("/api/v1/tenant/rent-payments/{$payment->id}")->assertOk();
    Sanctum::actingAs($this->owner);
    $this->getJson("/api/v1/landlord/rent-payments/{$payment->id}")->assertOk();

    Sanctum::actingAs(userWithRole('tenant'));
    $this->getJson("/api/v1/tenant/rent-payments/{$payment->id}")->assertNotFound();
    Sanctum::actingAs(userWithRole('landlord'));
    $this->getJson("/api/v1/landlord/rent-payments/{$payment->id}")->assertNotFound();
});

it('S15.c S15.h commissions are listed only to their own payer and party side', function () {
    $studentCommission = Commission::factory()->create(['rental_id' => $this->rental->id, 'payer_type' => 'student', 'payer_id' => $this->student->id]);
    $ownerCommission = Commission::factory()->create(['rental_id' => $this->rental->id, 'payer_type' => 'owner', 'payer_id' => $this->owner->id]);

    Sanctum::actingAs($this->student);
    expect(collect($this->getJson('/api/v1/tenant/commissions')->assertOk()->json('data'))->pluck('id')->all())
        ->toBe([$studentCommission->id]); // S15.h: never the owner's commission
    Sanctum::actingAs($this->owner);
    expect(collect($this->getJson('/api/v1/landlord/commissions')->assertOk()->json('data'))->pluck('id')->all())
        ->toBe([$ownerCommission->id]);

    // S15.c: non-parties see none of them (there is no commission show route; lists are payer-scoped).
    Sanctum::actingAs(userWithRole('tenant'));
    $this->getJson('/api/v1/tenant/commissions')->assertOk()->assertJsonCount(0, 'data');
    Sanctum::actingAs(userWithRole('landlord'));
    $this->getJson('/api/v1/landlord/commissions')->assertOk()->assertJsonCount(0, 'data');
});

it('S15.e a student cannot confirm their own payment (403)', function () {
    $payment = RentPayment::factory()->create(['rental_id' => $this->rental->id]);
    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/report-paid", ['method' => 'cash'])->assertOk();

    $this->postJson("/api/v1/landlord/rent-payments/{$payment->id}/confirm")->assertForbidden();
    expect($payment->refresh()->status->value)->toBe('pending_confirmation');
});

it('S15.f a student cannot set collected_via_platform (ignored on report-paid, 403 on the admin route)', function () {
    $payment = RentPayment::factory()->create(['rental_id' => $this->rental->id]);
    Sanctum::actingAs($this->student);

    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/report-paid", ['method' => 'cash', 'collected_via_platform' => true])->assertOk();
    expect($payment->refresh()->collected_via_platform)->toBeFalse();

    $this->postJson("/api/v1/admin/rent-payments/{$payment->id}/mark-platform-collected")->assertForbidden();
    expect($payment->refresh()->collected_via_platform)->toBeFalse();
});

// ---------------------------------------------------------------- Scenario 16

it('S16.c refunds are capped cumulatively (422 refund_exceeds_payment)', function () {
    // True concurrency cannot be reproduced on SQLite in a single test process. RefundService::request locks the
    // payment row (lockForUpdate) and re-sums non-rejected refunds inside the transaction, so a second request is
    // serialized behind the first; this asserts that cumulative-cap branch with two sequential partial requests.
    $payment = RentPayment::factory()->create([
        'rental_id' => $this->rental->id, 'amount' => '1000.000', 'status' => 'paid', 'paid_at' => now(), 'collected_via_platform' => true,
    ]);
    Sanctum::actingAs($this->student);

    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/refunds", ['amount' => '600.00', 'reason' => 'first'])->assertCreated();
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/refunds", ['amount' => '500.00', 'reason' => 'second'])
        ->assertUnprocessable()->assertJsonPath('code', 'refund_exceeds_payment');
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/refunds", ['amount' => '400.00', 'reason' => 'rest'])->assertCreated();

    expect(Refund::query()->where('rent_payment_id', $payment->id)->count())->toBe(2);
});

it('S16.d a student cannot approve their own refund (403)', function () {
    $payment = RentPayment::factory()->create(['rental_id' => $this->rental->id, 'status' => 'paid', 'collected_via_platform' => true]);
    $refund = Refund::factory()->create(['rent_payment_id' => $payment->id, 'requested_by' => $this->student->id]);

    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/admin/refunds/{$refund->id}/approve")->assertForbidden();
    $this->postJson("/api/v1/admin/refunds/{$refund->id}/process")->assertForbidden();

    expect($refund->refresh()->status->value)->toBe('requested');
});

// ---------------------------------------------------------------- Scenario 17

it('S17.b staff without contracts.view cannot download a contract (403)', function () {
    $contract = RentalContract::factory()->create(['rental_id' => $this->rental->id]);
    Storage::disk('private')->put($contract->path, "%PDF-1.4\n%test\n");

    Sanctum::actingAs(staffWithPermissions(['payments.view', 'refunds.view']));
    $this->get("/api/v1/admin/contracts/{$contract->id}/download", ['Accept' => 'application/json'])->assertForbidden();

    expect(AuditLog::query()->where('action', 'contract.downloaded')->exists())->toBeFalse();
});

it('S17.e every admin contract download is written to audit_logs', function () {
    $contract = RentalContract::factory()->create(['rental_id' => $this->rental->id]);
    Storage::disk('private')->put($contract->path, "%PDF-1.4\n%test\n");
    $staff = staffWithPermissions(['contracts.view']);

    Sanctum::actingAs($staff);
    $this->get("/api/v1/admin/contracts/{$contract->id}/download")->assertOk();
    $this->get("/api/v1/admin/contracts/{$contract->id}/download")->assertOk();

    expect(AuditLog::query()->where('action', 'contract.downloaded')->where('auditable_id', $contract->id)->where('actor_id', $staff->id)->count())->toBe(2);
});

// ---------------------------------------------------------------- Scenario 18

it('S18.b the owner of another property cannot read or act on a maintenance request (404)', function () {
    $id = p9Maintenance($this->student, $this->rental);

    Sanctum::actingAs(userWithRole('landlord'));
    $this->getJson("/api/v1/landlord/maintenance-requests/{$id}")->assertNotFound();
    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/comments", ['body' => 'x'])->assertNotFound();
    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/start")->assertNotFound();
    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/resolve", ['note' => 'x'])->assertNotFound();
    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/reject", ['reason' => 'x'])->assertNotFound();
    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/assign", ['assignee_id' => $this->owner->id])->assertNotFound();
    $this->getJson('/api/v1/landlord/maintenance-requests')->assertOk()->assertJsonCount(0, 'data');

    $request = MaintenanceRequest::findOrFail($id);
    expect($request->status->value)->toBe('pending')->and($request->assigned_to)->toBeNull();
});

it('S18.c a student cannot set maintenance status or assignee (403)', function () {
    $id = p9Maintenance($this->student, $this->rental);
    Sanctum::actingAs($this->student);

    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/start")->assertForbidden();
    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/resolve", ['note' => 'x'])->assertForbidden();
    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/assign", ['assignee_id' => $this->student->id])->assertForbidden();
    $this->postJson("/api/v1/admin/maintenance-requests/{$id}/start")->assertForbidden();
    $this->postJson("/api/v1/admin/maintenance-requests/{$id}/assign", ['assignee_id' => $this->student->id])->assertForbidden();

    $request = MaintenanceRequest::findOrFail($id);
    expect($request->status->value)->toBe('pending')->and($request->assigned_to)->toBeNull();
});

it('S18.d assigning maintenance outside the allowed set returns 422 maintenance_assignee_invalid', function () {
    $id = p9Maintenance($this->student, $this->rental);

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/assign", ['assignee_id' => userWithRole('tenant')->id])
        ->assertUnprocessable()->assertJsonPath('code', 'maintenance_assignee_invalid');
    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/assign", ['assignee_id' => userWithRole('landlord')->id])
        ->assertUnprocessable()->assertJsonPath('code', 'maintenance_assignee_invalid');

    Sanctum::actingAs(staffWithPermissions(['maintenance.view_all', 'maintenance.manage', 'maintenance.assign']));
    $this->postJson("/api/v1/admin/maintenance-requests/{$id}/assign", ['assignee_id' => staffWithPermissions(['maintenance.view_all'])->id])
        ->assertUnprocessable()->assertJsonPath('code', 'maintenance_assignee_invalid');

    expect(MaintenanceRequest::findOrFail($id)->assigned_to)->toBeNull();
});

// ---------------------------------------------------------------- Scenario 19

it('S19.d assigning a case to a user without the case type permission returns 422 support_assignee_invalid', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/support-cases', ['type' => 'ticket', 'subject' => 'Help', 'description' => 'Need help.'])
        ->assertCreated()->json('data.id');

    Sanctum::actingAs(staffWithPermissions(['tickets.view', 'tickets.manage', 'support.assign']));
    $this->postJson("/api/v1/admin/support-cases/{$id}/assign", ['assignee_id' => staffWithPermissions(['complaints.view', 'complaints.manage'])->id])
        ->assertUnprocessable()->assertJsonPath('code', 'support_assignee_invalid');
    $this->postJson("/api/v1/admin/support-cases/{$id}/assign", ['assignee_id' => $this->owner->id])
        ->assertUnprocessable()->assertJsonPath('code', 'support_assignee_invalid');

    expect(SupportCase::findOrFail($id)->assigned_to)->toBeNull();
});

it('S19.f S19.g the dispute counterparty cannot read internal notes or close the dispute', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/support-cases', [
        'type' => 'dispute', 'rental_id' => $this->rental->id, 'subject' => 'Deposit', 'description' => 'Deposit not returned.',
    ])->assertCreated()->json('data.id');

    Sanctum::actingAs(staffWithPermissions(['disputes.view', 'disputes.manage']));
    $this->postJson("/api/v1/admin/support-cases/{$id}/messages", ['body' => 'Secret staff note', 'is_internal' => true])->assertCreated();
    $this->postJson("/api/v1/admin/support-cases/{$id}/messages", ['body' => 'Public staff reply'])->assertCreated();

    // S19.f: the counterparty (owner) reads the dispute without internal notes.
    Sanctum::actingAs($this->owner);
    $body = json_encode($this->getJson("/api/v1/support-cases/{$id}")->assertOk()->json());
    expect($body)->not->toContain('Secret staff note')->and($body)->toContain('Public staff reply');

    // S19.g: the counterparty has no way to close it (a public staff reply already moved it to in_progress).
    $statusBefore = SupportCase::findOrFail($id)->status->value;
    $this->postJson("/api/v1/admin/support-cases/{$id}/status", ['status' => 'closed'])->assertForbidden();
    $this->postJson("/api/v1/admin/support-cases/{$id}/status", ['status' => 'resolved'])->assertForbidden();
    expect(SupportCase::findOrFail($id)->status->value)->toBe($statusBefore)->not->toBeIn(['closed', 'resolved']);
});

// ---------------------------------------------------------------- Scenario 20

it('S20.a verification documents are downloadable only by staff with the subject permission', function () {
    Sanctum::actingAs($this->student);
    $requestId = $this->postJson('/api/v1/tenant/verification-requests', ['type' => 'student', 'documents' => [p9Pdf('card.pdf')]])
        ->assertCreated()->json('data.id');

    Sanctum::actingAs(staffWithPermissions(['users.verify']));
    $documentId = $this->getJson("/api/v1/admin/verification-requests/{$requestId}")->assertOk()->json('data.documents.0.id');
    $url = "/api/v1/admin/verification-requests/{$requestId}/documents/{$documentId}";
    $this->get($url)->assertOk();

    Sanctum::actingAs(staffWithPermissions(['properties.verify']));
    $this->getJson($url)->assertNotFound();
    Sanctum::actingAs(staffWithPermissions(['users.view']));
    $this->getJson($url)->assertForbidden();
    Sanctum::actingAs($this->student);
    $this->getJson($url)->assertForbidden();
    Sanctum::actingAs($this->owner);
    $this->getJson($url)->assertForbidden();
});

it('S20.b maintenance attachments are downloadable only by parties and authorized staff', function () {
    $id = p9Maintenance($this->student, $this->rental);
    $attachmentId = $this->post("/api/v1/tenant/maintenance-requests/{$id}/attachments", ['file' => p9Pdf('photo.pdf')], ['Accept' => 'application/json'])
        ->assertCreated()->json('data.id');

    $this->get("/api/v1/tenant/maintenance-attachments/{$attachmentId}/download")->assertOk();
    Sanctum::actingAs($this->owner);
    $this->get("/api/v1/landlord/maintenance-attachments/{$attachmentId}/download")->assertOk();
    Sanctum::actingAs(staffWithPermissions(['maintenance.view_all']));
    $this->get("/api/v1/admin/maintenance-attachments/{$attachmentId}/download")->assertOk();

    Sanctum::actingAs(userWithRole('tenant'));
    $this->getJson("/api/v1/tenant/maintenance-attachments/{$attachmentId}/download")->assertNotFound();
    Sanctum::actingAs(userWithRole('landlord'));
    $this->getJson("/api/v1/landlord/maintenance-attachments/{$attachmentId}/download")->assertNotFound();
    Sanctum::actingAs(staffWithPermissions(['tickets.view']));
    $this->getJson("/api/v1/admin/maintenance-attachments/{$attachmentId}/download")->assertForbidden();
    Sanctum::actingAs($this->student);
    $this->getJson("/api/v1/admin/maintenance-attachments/{$attachmentId}/download")->assertForbidden();
});

it('S20.c a non-party user cannot download a support attachment (404)', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/support-cases', ['type' => 'ticket', 'subject' => 'Receipt', 'description' => 'See attached.'])
        ->assertCreated()->json('data.id');
    $attachmentId = $this->post("/api/v1/support-cases/{$id}/attachments", ['file' => p9Pdf('receipt.pdf')], ['Accept' => 'application/json'])
        ->assertCreated()->json('data.id');
    $this->get("/api/v1/support-attachments/{$attachmentId}/download")->assertOk();

    Sanctum::actingAs(userWithRole('tenant'));
    $this->getJson("/api/v1/support-attachments/{$attachmentId}/download")->assertNotFound();
    Sanctum::actingAs($this->owner); // not a party of a ticket the student opened
    $this->getJson("/api/v1/support-attachments/{$attachmentId}/download")->assertNotFound();
});

// ---------------------------------------------------------------- Scenarios 21, 22

it('S21.a an owner sending approval_status or is_featured has them ignored', function () {
    Sanctum::actingAs($this->owner);
    $id = $this->postJson('/api/v1/landlord/properties', [
        'property_type_id' => $this->property->property_type_id,
        'location_id' => $this->property->location_id,
        'title' => 'Owner controlled flags',
        'address_line' => '1 Road 2',
        'approval_status' => 'approved',
        'is_featured' => true,
    ])->assertCreated()->json('data.id');

    $created = Property::findOrFail($id);
    expect($created->approval_status)->toBe(PropertyApprovalStatus::Pending)->and((bool) $created->is_featured)->toBeFalse();

    $pending = Property::factory()->ownedBy($this->owner)->pending()->create();
    $this->patchJson("/api/v1/landlord/properties/{$pending->id}", ['title' => 'Renamed', 'approval_status' => 'approved', 'is_featured' => true])->assertOk();
    $pending->refresh();
    expect($pending->title)->toBe('Renamed')
        ->and($pending->approval_status)->toBe(PropertyApprovalStatus::Pending)
        ->and((bool) $pending->is_featured)->toBeFalse();
});

it('S21.b submitting a listing for a rejected property returns 422 property_not_approved', function () {
    $property = Property::factory()->ownedBy($this->owner)->rejected()->create();
    p9PropertyImage($property, $this->owner);
    $listing = p9Listing($property, $this->owner, ['status' => RentalListingStatus::Draft, 'published_at' => null]);

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/listings/{$listing->id}/submit")
        ->assertUnprocessable()->assertJsonPath('code', 'property_not_approved');
    expect($listing->refresh()->status)->toBe(RentalListingStatus::Draft);
});

it('S22.b changing rental_mode while a non-terminal listing exists returns 422 rental_mode_conflict', function () {
    $listing = p9Listing($this->property, $this->owner);

    Sanctum::actingAs($this->owner);
    $this->patchJson("/api/v1/landlord/units/{$listing->unit_id}", ['rental_mode' => 'per_room'])
        ->assertUnprocessable()->assertJsonPath('code', 'rental_mode_conflict');
    expect(PropertyUnit::findOrFail($listing->unit_id)->rental_mode)->toBe(RentalMode::WholeUnit);
});

it('S22.c a second non-terminal listing for the same rentable returns 409 via the API', function () {
    $existing = p9Listing($this->property, $this->owner, ['status' => RentalListingStatus::Draft, 'published_at' => null]);

    Sanctum::actingAs($this->owner);
    $this->postJson('/api/v1/landlord/listings', [
        'rentable_type' => 'unit', 'rentable_id' => $existing->unit_id, 'title' => 'Duplicate listing',
        'price_amount' => '8500.000', 'currency_code' => 'EGP', 'rental_period' => 'monthly',
    ])->assertStatus(409)->assertJsonPath('code', 'conflict');

    expect(RentalListing::query()->where('rentable_type', 'unit')->where('rentable_id', $existing->unit_id)->count())->toBe(1);
});

it('S22.d a losing completion for an occupied rentable returns 409 rentable_occupied and creates no rental', function () {
    $listing = p9Listing($this->property, $this->owner);
    $b1 = p9Book($this->student, $listing);
    $b2 = p9Book(p9Student(), $listing);
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/bookings/{$b1->id}/accept")->assertOk();
    $this->postJson("/api/v1/landlord/bookings/{$b2->id}/accept")->assertOk();
    $this->postJson("/api/v1/landlord/bookings/{$b1->id}/complete", p9Dates())->assertSuccessful();

    // True concurrent completions cannot run on SQLite. Sequentially the winner cancels the competing booking (D8),
    // so to reach the race-loser branch we restore the second booking to `accepted`, as it would still be for a
    // request that passed its own checks before the winner committed. BookingService::complete must then answer 409.
    $b2->forceFill(['status' => BookingStatus::Accepted, 'cancelled_at' => null])->save();

    $this->postJson("/api/v1/landlord/bookings/{$b2->id}/complete", p9Dates())
        ->assertStatus(409)->assertJsonPath('code', 'rentable_occupied');

    expect(Rental::query()->where('rentable_type', 'unit')->where('rentable_id', $listing->rentable_id)->count())->toBe(1)
        ->and($b2->refresh()->status)->toBe(BookingStatus::Accepted);
});

// ---------------------------------------------------------------- Scenario 24

it('S24.a a blocked user gets 403 account_blocked on token, session login and existing tokens', function () {
    $user = userWithRole('tenant');
    $plain = $user->createToken('phone')->plainTextToken;
    $this->withHeader('Authorization', 'Bearer '.$plain)->getJson('/api/v1/me')->assertOk();

    $user->forceFill(['status' => UserStatus::Blocked])->save();
    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$plain)->getJson('/api/v1/me')
        ->assertForbidden()->assertJsonPath('code', 'account_blocked');
    expect($user->tokens()->count())->toBe(0);

    $this->app['auth']->forgetGuards();
    $this->withHeaders(['Authorization' => ''])->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
        ->assertForbidden()->assertJsonPath('code', 'account_blocked');
    $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'phone'])
        ->assertForbidden()->assertJsonPath('code', 'account_blocked');
});

it('S24.b a pending user reaches only /me, profile and verification; everything else is 403 account_pending', function () {
    $pending = userWithRole('tenant');
    $pending->forceFill(['status' => UserStatus::Pending])->save();
    Sanctum::actingAs($pending);

    $this->getJson('/api/v1/me')->assertOk();
    $this->patchJson('/api/v1/me', ['name' => 'Pending Person'])->assertOk();
    $this->getJson('/api/v1/tenant/verification-requests')->assertOk();

    $this->getJson('/api/v1/tenant/bookings')->assertForbidden()->assertJsonPath('code', 'account_pending');
    $this->postJson('/api/v1/tenant/bookings', ['listing_id' => $this->rentalListing->id])->assertForbidden()->assertJsonPath('code', 'account_pending');
    $this->getJson('/api/v1/support-cases')->assertForbidden()->assertJsonPath('code', 'account_pending');
    $this->getJson('/api/v1/notifications')->assertForbidden()->assertJsonPath('code', 'account_pending');
});

// ---------------------------------------------------------------- Scenario 25

function p9Review(User $author, Rental $rental, Property $property, array $extra = []): int
{
    Sanctum::actingAs($author);

    return test()->postJson('/api/v1/reviews', $extra + [
        'rental_id' => $rental->id, 'reviewable_type' => 'property', 'reviewable_id' => $property->id, 'rating' => 4, 'comment' => 'Nice',
    ])->assertCreated()->json('data.id');
}

it('S25.c another user cannot delete someone else review (404)', function () {
    $this->rental->forceFill(['status' => RentalStatus::Ended])->save();
    $id = p9Review($this->student, $this->rental, $this->property);

    Sanctum::actingAs(userWithRole('tenant'));
    $this->deleteJson("/api/v1/reviews/{$id}")->assertNotFound();
    Sanctum::actingAs($this->owner);
    $this->deleteJson("/api/v1/reviews/{$id}")->assertNotFound();

    expect(Review::query()->find($id))->not->toBeNull();
});

it('S25.d hidden and deleted reviews are absent from the public listing reviews endpoint', function () {
    $this->rental->forceFill(['status' => RentalStatus::Ended])->save();
    $public = p9Listing($this->property, $this->owner);
    $visible = p9Review($this->student, $this->rental, $this->property, ['comment' => 'Visible review']);

    $secondStudent = p9Student();
    $secondRental = Rental::factory()->create([
        'booking_id' => Booking::factory()->create(['rental_listing_id' => $this->rentalListing->id, 'tenant_id' => $secondStudent->id, 'status' => BookingStatus::Completed])->id,
        'rental_listing_id' => $this->rentalListing->id, 'unit_id' => $this->rentalListing->unit_id, 'property_id' => $this->property->id,
        'student_id' => $secondStudent->id, 'owner_id' => $this->owner->id, 'status' => RentalStatus::Ended,
    ]);
    $hidden = p9Review($secondStudent, $secondRental, $this->property, ['comment' => 'Hidden review']);

    $thirdStudent = p9Student();
    $thirdRental = Rental::factory()->create([
        'booking_id' => Booking::factory()->create(['rental_listing_id' => $this->rentalListing->id, 'tenant_id' => $thirdStudent->id, 'status' => BookingStatus::Completed])->id,
        'rental_listing_id' => $this->rentalListing->id, 'unit_id' => $this->rentalListing->unit_id, 'property_id' => $this->property->id,
        'student_id' => $thirdStudent->id, 'owner_id' => $this->owner->id, 'status' => RentalStatus::Ended,
    ]);
    $deleted = p9Review($thirdStudent, $thirdRental, $this->property, ['comment' => 'Deleted review']);
    $this->deleteJson("/api/v1/reviews/{$deleted}")->assertOk();

    Sanctum::actingAs(staffWithPermissions(['reviews.view', 'reviews.moderate']));
    $this->postJson("/api/v1/admin/reviews/{$hidden}/hide", ['reason' => 'Abusive'])->assertOk();

    $this->app['auth']->forgetGuards();
    $response = $this->getJson("/api/v1/listings/{$public->slug}/reviews")->assertOk();
    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$visible])
        ->and($response->json('meta.count'))->toBe(1)
        ->and(json_encode($response->json()))->not->toContain('Hidden review')->not->toContain('Deleted review');
});

it('S25.e a non-moderator cannot hide a review (403)', function () {
    $this->rental->forceFill(['status' => RentalStatus::Ended])->save();
    $id = p9Review($this->student, $this->rental, $this->property);

    Sanctum::actingAs(staffWithPermissions(['reviews.view']));
    $this->postJson("/api/v1/admin/reviews/{$id}/hide", ['reason' => 'x'])->assertForbidden();
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/admin/reviews/{$id}/hide", ['reason' => 'x'])->assertForbidden();

    expect(Review::findOrFail($id)->status)->toBe('published');
});

// ---------------------------------------------------------------- Scenario 27

it('S27.a CSV and XLSX exports neutralise cells starting with = + - @', function () {
    $payloads = ['=HYPERLINK("http://evil.test")', '+SUM(1,2)', '-2+3+cmd', '@SUM(A1)'];
    foreach ($payloads as $name) {
        userWithRole('tenant')->forceFill(['name' => $name])->save();
    }
    Sanctum::actingAs(staffWithPermissions(['analytics.users', 'exports.create']));

    $csvId = $this->postJson('/api/v1/admin/exports', ['report' => 'users', 'format' => 'csv', 'filters' => ['role' => 'tenant']])->assertStatus(202)->json('data.id');
    $csv = $this->get("/api/v1/admin/exports/{$csvId}/download")->assertOk()->streamedContent();
    foreach (['"\'=HYPERLINK(', "'+SUM(1,2)", "'-2+3+cmd", "'@SUM(A1)"] as $expected) {
        expect($csv)->toContain($expected);
    }

    $xlsxId = $this->postJson('/api/v1/admin/exports', ['report' => 'users', 'format' => 'xlsx', 'filters' => ['role' => 'tenant']])->assertStatus(202)->json('data.id');
    $xml = p9UnzipAll(Storage::disk('private')->get(ReportExport::findOrFail($xlsxId)->path));
    expect($xml)->toContain('SUM(1,2)')->not->toContain('<f>');
    foreach (['=HYPERLINK(', '+SUM(1,2)', '-2+3+cmd', '@SUM(A1)'] as $raw) {
        expect(preg_match('/>'.preg_quote(htmlspecialchars($raw, ENT_XML1), '/').'/', $xml))->toBe(0, "unneutralised {$raw}");
    }
});

// ---------------------------------------------------------------- Scenario 29

it('S29.a delete is refused (409) for rentals, disputes and due commissions', function (string $obligation) {
    $user = p9Student();
    $listing = p9Listing($this->property, $this->owner);
    $rental = Rental::factory()->create([
        'booking_id' => Booking::factory()->create(['rental_listing_id' => $listing->id, 'tenant_id' => $user->id, 'status' => BookingStatus::Completed])->id,
        'rental_listing_id' => $listing->id, 'unit_id' => $listing->unit_id, 'property_id' => $this->property->id,
        'student_id' => $user->id, 'owner_id' => $this->owner->id,
        'status' => $obligation === 'rentals' ? RentalStatus::Active : RentalStatus::Ended,
    ]);
    if ($obligation === 'disputes') {
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/support-cases', [
            'type' => 'dispute', 'rental_id' => $rental->id, 'subject' => 'Deposit', 'description' => 'Deposit not returned.',
        ])->assertCreated();
    }
    if ($obligation === 'commissions') {
        Commission::factory()->create(['rental_id' => $rental->id, 'payer_type' => 'student', 'payer_id' => $user->id, 'status' => 'due']);
    }

    Sanctum::actingAs(staffWithPermissions(['users.view', 'users.delete']));
    $this->deleteJson("/api/v1/admin/users/{$user->id}")
        ->assertStatus(409)->assertJsonPath('code', 'user_has_active_obligations')
        ->assertJsonPath('errors.obligations', [$obligation]);

    expect(User::query()->find($user->id))->not->toBeNull();
})->with(['rentals', 'disputes', 'commissions']);
