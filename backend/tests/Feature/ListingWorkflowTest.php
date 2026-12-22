<?php

use App\Enums\PropertyApprovalStatus;
use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Models\AuditLog;
use App\Models\Bed;
use App\Models\Currency;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\Room;
use App\Models\Setting;
use App\Models\StatusHistory;
use App\Models\User;
use App\Services\ListingWorkflowService;
use App\Services\PropertyApprovalService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->owner = userWithRole('landlord');
    $this->admin = userWithRole('platform_owner');
    $this->property = Property::factory()->ownedBy($this->owner)->create();
    $this->unit = PropertyUnit::factory()->create([
        'property_id' => $this->property->id,
        'rental_mode' => RentalMode::WholeUnit,
    ]);
    Currency::query()->firstOrCreate(['code' => 'EGP'], [
        'name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true,
    ]);
    Sanctum::actingAs($this->owner);
});

function createListingTestImage(Property $property, User $owner, ?PropertyUnit $unit = null): void
{
    DB::table('property_images')->insert([
        'property_id' => $property->id,
        'unit_id' => $unit?->id,
        'uploaded_by' => $owner->id,
        'disk' => 'public',
        'path' => 'properties/'.$property->id.'/'.fake()->uuid().'.jpg',
        'original_name' => 'room.jpg',
        'mime_type' => 'image/jpeg',
        'size_bytes' => 1024,
        'width' => 1200,
        'height' => 800,
        'alt_text' => 'Room',
        'sort_order' => 0,
        'is_cover' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function listingPayload(string $type, int $id, array $overrides = []): array
{
    return array_merge([
        'rentable_type' => $type,
        'rentable_id' => $id,
        'title' => 'Sunny room near campus',
        'description' => 'A furnished student home.',
        'price_amount' => '8500.000',
        'currency_code' => 'EGP',
        'rental_period' => 'monthly',
        'deposit_amount' => '500.000',
    ], $overrides);
}

test('owner creates a draft for their own unit and server controls ownership and status', function () {
    $otherOwner = userWithRole('landlord');

    $response = $this->postJson('/api/v1/landlord/listings', listingPayload('unit', $this->unit->id, [
        'created_by' => $otherOwner->id,
        'status' => 'published',
        'slug' => 'client-controlled-slug',
    ]));

    $response->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.rentable.type', 'unit')
        ->assertJsonPath('data.unit_id', $this->unit->id)
        ->assertJsonPath('data.price.amount', '8500.000');

    $listing = RentalListing::query()->sole();
    expect($listing->created_by)->toBe($this->owner->id)
        ->and($listing->status)->toBe(RentalListingStatus::Draft)
        ->and($listing->slug)->not->toBe('client-controlled-slug');
});

test('listing creation hides another owner rentable and rejects rental mode mismatch', function () {
    $otherProperty = Property::factory()->ownedBy(userWithRole('landlord'))->create();
    $otherUnit = PropertyUnit::factory()->create(['property_id' => $otherProperty->id]);
    $this->postJson('/api/v1/landlord/listings', listingPayload('unit', $otherUnit->id))->assertNotFound();

    $room = Room::factory()->create(['unit_id' => $this->unit->id]);
    $this->postJson('/api/v1/landlord/listings', listingPayload('room', $room->id))
        ->assertUnprocessable()->assertJsonPath('code', 'rental_mode_conflict');

    $bedUnit = PropertyUnit::factory()->create([
        'property_id' => $this->property->id,
        'rental_mode' => RentalMode::PerBed,
    ]);
    $bedRoom = Room::factory()->create(['unit_id' => $bedUnit->id]);
    $bed = Bed::factory()->create(['room_id' => $bedRoom->id]);
    $this->postJson('/api/v1/landlord/listings', listingPayload('bed', $bed->id))->assertCreated()
        ->assertJsonPath('data.rentable.type', 'bed');

    $this->postJson('/api/v1/landlord/listings', array_merge(
        listingPayload('unit', $this->unit->id),
        ['rentable_type' => ['invalid']],
    ))
        ->assertUnprocessable()->assertJsonValidationErrors(['rentable_type']);
});

test('listing rental periods follow a configured allowlist', function () {
    Setting::query()->create(['key' => 'rental.allowed_periods', 'value' => ['daily']]);

    $this->postJson('/api/v1/landlord/listings', listingPayload('unit', $this->unit->id))
        ->assertUnprocessable()->assertJsonValidationErrors(['rental_period']);

    expect(RentalListing::query()->count())->toBe(0);
});

test('submission requires at least one property image and a property that is not rejected', function () {
    $listing = $this->postJson('/api/v1/landlord/listings', listingPayload('unit', $this->unit->id))
        ->assertCreated()->json('data.id');

    $this->postJson("/api/v1/landlord/listings/{$listing}/submit")
        ->assertUnprocessable()->assertJsonValidationErrors(['images']);
    expect(RentalListing::findOrFail($listing)->status)->toBe(RentalListingStatus::Draft);

    createListingTestImage($this->property, $this->owner, $this->unit);
    $this->property->approval_status = PropertyApprovalStatus::Rejected;
    $this->property->save();
    $this->postJson("/api/v1/landlord/listings/{$listing}/submit")
        ->assertUnprocessable()->assertJsonPath('code', 'property_not_approved');
    expect(RentalListing::findOrFail($listing)->status)->toBe(RentalListingStatus::Draft);
});

test('a listing is submitted with its pending property but is published only after the property is approved', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $this->property->approval_status = PropertyApprovalStatus::Pending;
    $this->property->save();
    $listing = $this->postJson('/api/v1/landlord/listings', listingPayload('unit', $this->unit->id))
        ->assertCreated()->json('data.id');

    $this->postJson("/api/v1/landlord/listings/{$listing}/submit")
        ->assertOk()->assertJsonPath('data.status', 'pending_review');

    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/admin/listings/{$listing}/approve")
        ->assertUnprocessable()->assertJsonPath('code', 'property_not_approved');
    expect(RentalListing::findOrFail($listing)->status)->toBe(RentalListingStatus::PendingReview);
    $this->getJson('/api/v1/listings')->assertOk()->assertJsonCount(0, 'data');

    $this->property->approval_status = PropertyApprovalStatus::Approved;
    $this->property->save();
    $this->postJson("/api/v1/admin/listings/{$listing}/approve")
        ->assertOk()->assertJsonPath('data.status', 'published');
});

test('listing follows valid transitions, records histories and rejects illegal transitions', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $id = $this->postJson('/api/v1/landlord/listings', listingPayload('unit', $this->unit->id))
        ->assertCreated()->json('data.id');

    $this->postJson("/api/v1/landlord/listings/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'pending_review');
    $this->postJson("/api/v1/landlord/listings/{$id}/pause")
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');

    app(ListingWorkflowService::class)->approve(RentalListing::findOrFail($id), $this->admin);
    $this->postJson("/api/v1/landlord/listings/{$id}/pause")->assertOk()->assertJsonPath('data.status', 'paused');
    $this->postJson("/api/v1/landlord/listings/{$id}/resume")->assertOk()->assertJsonPath('data.status', 'published');
    $this->postJson("/api/v1/landlord/listings/{$id}/archive")->assertOk()->assertJsonPath('data.status', 'archived');

    expect(StatusHistory::query()->where('subject_type', 'listing')->where('subject_id', $id)->pluck('to_status')->all())
        ->toBe(['pending_review', 'published', 'paused', 'published', 'archived'])
        ->and(AuditLog::query()->where('auditable_type', 'listing')->where('auditable_id', $id)->count())->toBe(6);
});

test('database enforces one non-terminal listing per rentable on raw inserts', function () {
    $listing = RentalListing::factory()->create([
        'unit_id' => $this->unit->id,
        'rentable_id' => $this->unit->id,
        'created_by' => $this->owner->id,
    ]);

    expect(fn () => DB::table('rental_listings')->insert([
        'unit_id' => $listing->unit_id,
        'rentable_type' => 'unit',
        'rentable_id' => $listing->rentable_id,
        'created_by' => $listing->created_by,
        'title' => 'Second listing',
        'slug' => 'second-listing',
        'price_amount' => '9000.000',
        'currency_code' => 'EGP',
        'rental_period' => 'monthly',
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('archiving a property pauses its published listings', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $listing = RentalListing::factory()->create([
        'unit_id' => $this->unit->id,
        'rentable_id' => $this->unit->id,
        'created_by' => $this->owner->id,
        'status' => RentalListingStatus::Published,
    ]);

    $this->deleteJson("/api/v1/landlord/properties/{$this->property->id}")->assertNoContent();

    expect($listing->refresh()->status)->toBe(RentalListingStatus::Paused)
        ->and(StatusHistory::query()->where('subject_type', 'listing')->where('subject_id', $listing->id)->sole()->to_status)->toBe('paused');
});

test('revoking property approval pauses published listings', function () {
    $listing = RentalListing::factory()->create([
        'unit_id' => $this->unit->id,
        'rentable_id' => $this->unit->id,
        'created_by' => $this->owner->id,
        'status' => RentalListingStatus::Published,
    ]);

    app(PropertyApprovalService::class)->revoke($this->property, $this->admin, 'Approval documents expired.');

    expect($listing->refresh()->status)->toBe(RentalListingStatus::Paused)
        ->and(StatusHistory::query()->where('subject_type', 'listing')->where('subject_id', $listing->id)->sole()->note)
        ->toBe('Property approval was revoked.');
});

test('admin moderation requires permission and records reasons, histories and audits', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $listing = RentalListing::factory()->create([
        'unit_id' => $this->unit->id,
        'rentable_id' => $this->unit->id,
        'created_by' => $this->owner->id,
        'status' => RentalListingStatus::PendingReview,
    ]);

    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/admin/listings')->assertForbidden();

    Sanctum::actingAs($this->admin);
    $this->getJson('/api/v1/admin/listings?filter[status]=pending_review')
        ->assertOk()->assertJsonPath('data.0.id', $listing->id);
    $this->postJson("/api/v1/admin/listings/{$listing->id}/reject", [])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson("/api/v1/admin/listings/{$listing->id}/reject", ['reason' => 'Missing room photos.'])
        ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.rejection_reason', 'Missing room photos.');

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/listings/{$listing->id}/submit")->assertOk();
    Sanctum::actingAs($this->admin);
    app(ListingWorkflowService::class)->approve($listing->refresh(), $this->admin);
    $this->postJson("/api/v1/admin/listings/{$listing->id}/suspend", ['reason' => 'Safety review required.'])
        ->assertOk()->assertJsonPath('data.status', 'paused');
    $this->postJson("/api/v1/admin/listings/{$listing->id}/restore")
        ->assertOk()->assertJsonPath('data.status', 'published');
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/listings/{$listing->id}/pause")->assertOk();
    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/admin/listings/{$listing->id}/restore")
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');

    expect(StatusHistory::query()->where('subject_type', 'listing')->where('subject_id', $listing->id)->count())->toBe(6)
        ->and(AuditLog::query()->where('auditable_type', 'listing')->where('auditable_id', $listing->id)->whereIn('action', ['listing.rejected', 'listing.approved', 'listing.suspended', 'listing.restored'])->count())->toBe(4);
});

test('owner cannot resume a listing an admin suspended, even after editing it, but the admin can restore it', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $listing = RentalListing::factory()->create([
        'unit_id' => $this->unit->id,
        'rentable_id' => $this->unit->id,
        'created_by' => $this->owner->id,
        'status' => RentalListingStatus::PendingReview,
    ]);
    app(ListingWorkflowService::class)->approve($listing, $this->admin);

    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/admin/listings/{$listing->id}/suspend", ['reason' => 'Safety review required.'])
        ->assertOk()->assertJsonPath('data.status', 'paused');

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/listings/{$listing->id}/resume")
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
    $this->patchJson("/api/v1/landlord/listings/{$listing->id}", ['title' => 'Edited while suspended'])->assertOk();
    $this->postJson("/api/v1/landlord/listings/{$listing->id}/resume")
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
    expect($listing->refresh()->status)->toBe(RentalListingStatus::Paused);

    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/admin/listings/{$listing->id}/restore")
        ->assertOk()->assertJsonPath('data.status', 'published');

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/listings/{$listing->id}/pause")->assertOk();
    $this->postJson("/api/v1/landlord/listings/{$listing->id}/resume")
        ->assertOk()->assertJsonPath('data.status', 'published');
});

test('unit room and bed archiving is blocked while a matching non-terminal listing exists', function () {
    $roomUnit = PropertyUnit::factory()->create([
        'property_id' => $this->property->id,
        'rental_mode' => RentalMode::PerRoom,
    ]);
    $room = Room::factory()->create(['unit_id' => $roomUnit->id]);
    $roomListing = RentalListing::factory()->create([
        'unit_id' => $roomUnit->id,
        'rentable_type' => 'room',
        'rentable_id' => $room->id,
        'created_by' => $this->owner->id,
    ]);
    $this->deleteJson("/api/v1/landlord/units/{$roomUnit->id}")->assertStatus(409);
    $this->deleteJson("/api/v1/landlord/rooms/{$room->id}")->assertStatus(409);

    $bedUnit = PropertyUnit::factory()->create([
        'property_id' => $this->property->id,
        'rental_mode' => RentalMode::PerBed,
    ]);
    $bedRoom = Room::factory()->create(['unit_id' => $bedUnit->id]);
    $bed = Bed::factory()->create(['room_id' => $bedRoom->id]);
    RentalListing::factory()->create([
        'unit_id' => $bedUnit->id,
        'rentable_type' => 'bed',
        'rentable_id' => $bed->id,
        'created_by' => $this->owner->id,
    ]);
    $this->deleteJson("/api/v1/landlord/beds/{$bed->id}")->assertStatus(409);

    expect($roomListing->refresh()->status)->toBe(RentalListingStatus::Draft)
        ->and($roomUnit->refresh()->status->value)->toBe('active')
        ->and($room->refresh()->status->value)->toBe('active')
        ->and($bed->refresh()->status->value)->toBe('active');
});

test('rejecting or revoking the property returns its listings awaiting review to draft', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $this->property->approval_status = PropertyApprovalStatus::Pending;
    $this->property->save();
    $listing = $this->postJson('/api/v1/landlord/listings', listingPayload('unit', $this->unit->id))->assertCreated()->json('data.id');
    $this->postJson("/api/v1/landlord/listings/{$listing}/submit")->assertOk()->assertJsonPath('data.status', 'pending_review');

    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/admin/properties/{$this->property->id}/reject", ['reason' => 'Blurry photos.'])->assertOk();

    $draft = RentalListing::findOrFail($listing);
    expect($draft->status)->toBe(RentalListingStatus::Draft)
        ->and($draft->submitted_at)->toBeNull()
        ->and(AuditLog::query()->where('auditable_type', 'listing')->where('auditable_id', $listing)->where('action', 'listing.returned_to_draft')->exists())->toBeTrue();

    Sanctum::actingAs($this->owner);
    $this->patchJson("/api/v1/landlord/listings/{$listing}", ['price_amount' => '4500'])->assertOk();
    $this->postJson("/api/v1/landlord/properties/{$this->property->id}/resubmit")->assertOk();
    $this->postJson("/api/v1/landlord/listings/{$listing}/submit")->assertOk()->assertJsonPath('data.status', 'pending_review');

    app(PropertyApprovalService::class)->approve($this->property->refresh(), $this->admin);
    app(PropertyApprovalService::class)->revoke($this->property->refresh(), $this->admin, 'Ownership dispute.');
    expect(RentalListing::findOrFail($listing)->status)->toBe(RentalListingStatus::Draft);
});

test('the owner is notified of property and listing review decisions', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $this->property->approval_status = PropertyApprovalStatus::Pending;
    $this->property->save();
    $listing = $this->postJson('/api/v1/landlord/listings', listingPayload('unit', $this->unit->id))->assertCreated()->json('data.id');
    $this->postJson("/api/v1/landlord/listings/{$listing}/submit")->assertOk();

    Sanctum::actingAs($this->admin);
    $row = collect($this->getJson('/api/v1/admin/properties')->assertOk()->json('data'))->firstWhere('id', $this->property->id);
    expect($row['pending_listings_count'])->toBe(1);
    $this->postJson("/api/v1/admin/properties/{$this->property->id}/approve")->assertOk();
    $this->postJson("/api/v1/admin/listings/{$listing}/approve")->assertOk();

    $types = $this->owner->refresh()->notifications()->pluck('data')->map(fn ($data) => [$data['type'] ?? null, $data['property_id'] ?? null])->all();
    expect($types)->toContain(['property.approved', $this->property->id])
        ->and($types)->toContain(['listing.approved', $this->property->id]);
});
