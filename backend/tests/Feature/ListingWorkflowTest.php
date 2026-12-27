<?php

use App\Enums\BookingStatus;
use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Models\AuditLog;
use App\Models\Bed;
use App\Models\Booking;
use App\Models\Currency;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\Room;
use App\Models\StatusHistory;
use App\Models\User;
use App\Services\ListingWorkflowService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->owner = verifiedLandlord();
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

/** A rent offer (family, whole property) unless overridden. */
function listingPayload(int $propertyId, array $overrides = []): array
{
    return array_merge([
        'property_id' => $propertyId,
        'purpose' => 'rent',
        'audience' => 'family',
        'title' => 'Sunny flat near campus',
        'description' => 'A furnished home.',
        'price_amount' => '8500.000',
        'currency_code' => 'EGP',
        'deposit_amount' => '500.000',
    ], $overrides);
}

function salePayload(int $propertyId, array $overrides = []): array
{
    return array_merge([
        'property_id' => $propertyId,
        'purpose' => 'sale',
        'title' => 'Flat for sale',
        'price_amount' => '2500000',
        'currency_code' => 'EGP',
    ], $overrides);
}

/** A property of the given type with its hidden unit. */
function listingTestProperty(User $owner, PropertyType $type, RentalMode $mode = RentalMode::WholeUnit): Property
{
    $property = Property::factory()->ownedBy($owner)->create(['property_type_id' => $type->id]);
    PropertyUnit::factory()->create(['property_id' => $property->id, 'rental_mode' => $mode]);

    return $property;
}

function ownedListing(PropertyUnit $unit, User $owner, array $attributes = []): RentalListing
{
    return RentalListing::factory()->create($attributes + [
        'unit_id' => $unit->id,
        'created_by' => $owner->id,
    ]);
}

test('owner creates a rent draft for their own property and the server controls ownership, status and slug', function () {
    $otherOwner = verifiedLandlord();

    $this->postJson('/api/v1/landlord/listings', listingPayload($this->property->id, [
        'min_duration_months' => 6,
        'included_utilities' => ['water', 'internet'],
        'created_by' => $otherOwner->id,
        'status' => 'published',
        'slug' => 'client-controlled-slug',
    ]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.purpose', 'rent')
        ->assertJsonPath('data.audience', 'family')
        ->assertJsonPath('data.rental_mode', 'whole_unit')
        ->assertJsonPath('data.property_id', $this->property->id)
        ->assertJsonPath('data.unit_id', $this->unit->id)
        ->assertJsonPath('data.price.amount', '8500.000')
        ->assertJsonPath('data.deposit.amount', '500.000')
        ->assertJsonPath('data.min_duration_months', 6)
        ->assertJsonPath('data.included_utilities', ['water', 'internet'])
        ->assertJsonPath('data.edited_needs_review', false);

    $listing = RentalListing::query()->sole();
    expect($listing->created_by)->toBe($this->owner->id)
        ->and($listing->status)->toBe(RentalListingStatus::Draft)
        ->and($listing->slug)->not->toBe('client-controlled-slug');
});

test('a sale refuses rent-only fields and a rent offer refuses sale-only fields', function () {
    $this->postJson('/api/v1/landlord/listings', salePayload($this->property->id, ['deposit_amount' => '100', 'audience' => 'family', 'rental_mode' => 'whole_unit']))
        ->assertUnprocessable()->assertJsonValidationErrors(['deposit_amount', 'audience', 'rental_mode']);
    $this->postJson('/api/v1/landlord/listings', listingPayload($this->property->id, ['payment_method' => 'cash', 'price_negotiable' => true]))
        ->assertUnprocessable()->assertJsonValidationErrors(['payment_method', 'price_negotiable']);
    $this->postJson('/api/v1/landlord/listings', listingPayload($this->property->id, ['audience' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors(['audience']);

    $this->postJson('/api/v1/landlord/listings', salePayload($this->property->id, [
        'price_negotiable' => true, 'payment_method' => 'installments', 'installment_details' => '25% down, 3 years.',
    ]))
        ->assertCreated()
        ->assertJsonPath('data.purpose', 'sale')
        ->assertJsonPath('data.audience', null)
        ->assertJsonPath('data.price_negotiable', true)
        ->assertJsonPath('data.payment_method', 'installments')
        ->assertJsonPath('data.deposit', null);
});

test('the property type decides the allowed audiences and rental modes', function () {
    $otherProperty = Property::factory()->ownedBy(verifiedLandlord())->create();
    PropertyUnit::factory()->create(['property_id' => $otherProperty->id]);
    $this->postJson('/api/v1/landlord/listings', listingPayload($otherProperty->id))->assertNotFound();

    $shop = listingTestProperty($this->owner, PropertyType::factory()->commercial()->create());
    $this->postJson('/api/v1/landlord/listings', listingPayload($shop->id))
        ->assertUnprocessable()->assertJsonValidationErrors(['audience']);
    $this->postJson('/api/v1/landlord/listings', listingPayload($shop->id, ['audience' => 'commercial']))->assertCreated();
    $this->postJson('/api/v1/landlord/listings', salePayload($shop->id))->assertCreated();

    $studio = listingTestProperty($this->owner, PropertyType::factory()->create(['allows_room_rental' => false]));
    $this->postJson('/api/v1/landlord/listings', listingPayload($studio->id, ['audience' => 'commercial']))
        ->assertUnprocessable()->assertJsonValidationErrors(['audience']);
    $this->postJson('/api/v1/landlord/listings', listingPayload($studio->id, ['audience' => 'student', 'rental_mode' => 'per_room', 'price_amount' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors(['rental_mode']);

    $this->postJson('/api/v1/landlord/listings', listingPayload($this->property->id, ['rental_mode' => 'per_room', 'price_amount' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors(['rental_mode']);
    $this->postJson('/api/v1/landlord/listings', listingPayload($this->property->id, ['audience' => 'student', 'rental_mode' => 'per_bed', 'price_amount' => null]))
        ->assertCreated()->assertJsonPath('data.rental_mode', 'per_bed');
    expect($this->unit->refresh()->rental_mode)->toBe(RentalMode::PerBed);
});

test('a property has at most one open sale listing and one open rent listing', function () {
    $rent = $this->postJson('/api/v1/landlord/listings', listingPayload($this->property->id))->assertCreated()->json('data.id');
    $this->postJson('/api/v1/landlord/listings', listingPayload($this->property->id, ['title' => 'Second rent']))
        ->assertStatus(409)->assertJsonPath('code', 'conflict');
    $this->postJson('/api/v1/landlord/listings', salePayload($this->property->id))->assertCreated();
    $this->postJson('/api/v1/landlord/listings', salePayload($this->property->id, ['title' => 'Second sale']))
        ->assertStatus(409)->assertJsonPath('code', 'conflict');

    $this->getJson('/api/v1/landlord/listings?filter[purpose]=sale')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.purpose', 'sale');
    $this->getJson("/api/v1/landlord/listings?filter[property_id]={$this->property->id}")->assertOk()->assertJsonCount(2, 'data');

    expect(fn () => DB::table('rental_listings')->insert([
        'unit_id' => $this->unit->id,
        'created_by' => $this->owner->id,
        'purpose' => 'rent',
        'title' => 'Raw second rent',
        'slug' => 'raw-second-rent',
        'price_amount' => '9000.000',
        'currency_code' => 'EGP',
        'status' => 'paused',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    $this->postJson("/api/v1/landlord/listings/{$rent}/archive")->assertOk();
    $this->postJson('/api/v1/landlord/listings', listingPayload($this->property->id, ['title' => 'Fresh rent']))->assertCreated();
});

test('submission requires a property image and, for rooms or beds, at least one priced place', function () {
    $id = $this->postJson('/api/v1/landlord/listings', listingPayload($this->property->id))->assertCreated()->json('data.id');
    $this->postJson("/api/v1/landlord/listings/{$id}/submit")->assertUnprocessable()->assertJsonValidationErrors(['images']);
    createListingTestImage($this->property, $this->owner, $this->unit);
    $this->postJson("/api/v1/landlord/listings/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'pending_review');

    $shared = listingTestProperty($this->owner, $this->property->propertyType);
    createListingTestImage($shared, $this->owner);
    $sharedUnit = $shared->units()->sole();
    $perRoom = $this->postJson('/api/v1/landlord/listings', listingPayload($shared->id, ['audience' => 'student', 'rental_mode' => 'per_room', 'price_amount' => null]))
        ->assertCreated()->json('data.id');
    $this->postJson("/api/v1/landlord/listings/{$perRoom}/submit")->assertUnprocessable()->assertJsonValidationErrors(['places']);

    $this->postJson("/api/v1/landlord/units/{$sharedUnit->id}/rooms", ['name' => 'Room A', 'price_amount' => '3000'])->assertCreated()
        ->assertJsonPath('data.price_amount', '3000.000');
    $this->postJson("/api/v1/landlord/units/{$sharedUnit->id}/rooms", ['name' => 'Room B', 'price_amount' => '2500'])->assertCreated();
    expect((string) RentalListing::findOrFail($perRoom)->price_amount)->toBe('2500.000');

    $this->postJson("/api/v1/landlord/listings/{$perRoom}/submit")->assertOk()
        ->assertJsonPath('data.status', 'pending_review')->assertJsonPath('data.price.amount', '2500.000');
});

test('rooms and beds are refused on a property type that does not rent them separately', function () {
    $studio = listingTestProperty($this->owner, PropertyType::factory()->create(['allows_room_rental' => false]));

    $this->postJson("/api/v1/landlord/units/{$studio->units()->sole()->id}/rooms", ['name' => 'Room A'])
        ->assertUnprocessable()->assertJsonPath('code', 'rental_mode_conflict');
});

test('listing follows valid transitions, records histories and rejects illegal transitions', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $id = $this->postJson('/api/v1/landlord/listings', listingPayload($this->property->id))->assertCreated()->json('data.id');

    $this->postJson("/api/v1/landlord/listings/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'pending_review');
    $this->postJson("/api/v1/landlord/listings/{$id}/pause")
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');

    app(ListingWorkflowService::class)->approve(RentalListing::findOrFail($id), $this->admin);
    $this->postJson("/api/v1/landlord/listings/{$id}/pause")->assertOk()->assertJsonPath('data.status', 'paused');
    $this->postJson("/api/v1/landlord/listings/{$id}/resume")->assertOk()->assertJsonPath('data.status', 'published');
    $this->postJson("/api/v1/landlord/listings/{$id}/close")->assertOk()->assertJsonPath('data.status', 'closed');
    $this->postJson("/api/v1/landlord/listings/{$id}/archive")
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');

    expect(StatusHistory::query()->where('subject_type', 'listing')->where('subject_id', $id)->pluck('to_status')->all())
        ->toBe(['pending_review', 'published', 'paused', 'published', 'closed'])
        ->and(AuditLog::query()->where('auditable_type', 'listing')->where('auditable_id', $id)->count())->toBe(6);
});

test('a published edit stays live and only fields outside price and availability are flagged for the admin', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $listing = ownedListing($this->unit, $this->owner, ['status' => RentalListingStatus::Published, 'published_at' => now()]);

    $this->patchJson("/api/v1/landlord/listings/{$listing->id}", ['price_amount' => '9100'])->assertOk()
        ->assertJsonPath('data.status', 'published')->assertJsonPath('data.edited_needs_review', false);
    $this->patchJson("/api/v1/landlord/listings/{$listing->id}", ['title' => 'Freshly painted flat'])->assertOk()
        ->assertJsonPath('data.status', 'published')->assertJsonPath('data.edited_needs_review', true);
    $this->patchJson("/api/v1/landlord/listings/{$listing->id}", ['audience' => 'student'])->assertOk();
    $this->patchJson("/api/v1/landlord/listings/{$listing->id}", ['audience' => 'family'])
        ->assertUnprocessable()->assertJsonValidationErrors(['audience']);
    $this->patchJson("/api/v1/landlord/listings/{$listing->id}", ['purpose' => 'sale'])
        ->assertUnprocessable()->assertJsonValidationErrors(['purpose']);
    $this->postJson("/api/v1/admin/listings/{$listing->id}/edit-reviewed")->assertForbidden();

    Sanctum::actingAs($this->admin);
    $this->getJson('/api/v1/admin/listings?filter[edited_needs_review]=1')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $listing->id);
    $this->postJson("/api/v1/admin/listings/{$listing->id}/edit-reviewed")->assertOk()
        ->assertJsonPath('data.edited_needs_review', false)->assertJsonPath('data.status', 'published');
    $this->postJson("/api/v1/admin/listings/{$listing->id}/edit-reviewed")
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
});

test('an expired listing renews to published, or to review when it was edited after it expired', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $rent = ownedListing($this->unit, $this->owner, ['status' => RentalListingStatus::Expired, 'expires_at' => now()->subDay(), 'published_at' => now()->subMonths(4)]);
    $sale = ownedListing($this->unit, $this->owner, ['purpose' => 'sale', 'audience' => null, 'status' => RentalListingStatus::Expired, 'expires_at' => now()->subDay()]);

    $this->postJson("/api/v1/landlord/listings/{$rent->id}/renew")->assertOk()->assertJsonPath('data.status', 'published');
    expect($rent->refresh()->published_at->isToday())->toBeTrue();

    $this->patchJson("/api/v1/landlord/listings/{$sale->id}", ['title' => 'Renovated flat for sale'])->assertOk();
    $this->postJson("/api/v1/landlord/listings/{$sale->id}/renew")->assertOk()->assertJsonPath('data.status', 'pending_review');
    $this->postJson("/api/v1/landlord/listings/{$rent->id}/renew")
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
});

test('archiving a property pauses its published listings', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $listing = ownedListing($this->unit, $this->owner, ['status' => RentalListingStatus::Published]);

    $this->deleteJson("/api/v1/landlord/properties/{$this->property->id}")->assertNoContent();

    expect($listing->refresh()->status)->toBe(RentalListingStatus::Paused)
        ->and(StatusHistory::query()->where('subject_type', 'listing')->where('subject_id', $listing->id)->sole()->to_status)->toBe('paused');
});

test('admin moderation requires permission and records reasons, histories and audits', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $listing = ownedListing($this->unit, $this->owner, ['status' => RentalListingStatus::PendingReview]);

    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/admin/listings')->assertForbidden();

    Sanctum::actingAs($this->admin);
    $this->getJson('/api/v1/admin/listings?filter[status]=pending_review&filter[purpose]=rent')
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
    $listing = ownedListing($this->unit, $this->owner, ['status' => RentalListingStatus::PendingReview]);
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

test('room and bed archiving is blocked while the place has an open booking', function () {
    $this->unit->update(['rental_mode' => RentalMode::PerRoom]);
    $room = Room::factory()->create(['unit_id' => $this->unit->id, 'price_amount' => '3000']);
    $listing = ownedListing($this->unit, $this->owner, ['status' => RentalListingStatus::Published]);
    Booking::factory()->create(['rental_listing_id' => $listing->id, 'rentable_type' => 'room', 'rentable_id' => $room->id]);
    $this->deleteJson("/api/v1/landlord/rooms/{$room->id}")->assertStatus(409);

    $bed = Bed::factory()->create(['room_id' => $room->id, 'price_amount' => '1500']);
    Booking::factory()->create(['rental_listing_id' => $listing->id, 'rentable_type' => 'bed', 'rentable_id' => $bed->id]);
    $this->deleteJson("/api/v1/landlord/beds/{$bed->id}")->assertStatus(409);

    expect($room->refresh()->status->value)->toBe('active')->and($bed->refresh()->status->value)->toBe('active');
    Booking::query()->update(['status' => BookingStatus::Cancelled]);
    $this->deleteJson("/api/v1/landlord/beds/{$bed->id}")->assertNoContent();
    $this->deleteJson("/api/v1/landlord/rooms/{$room->id}")->assertNoContent();
});

test('the owner is notified of listing review decisions', function () {
    createListingTestImage($this->property, $this->owner, $this->unit);
    $approved = $this->postJson('/api/v1/landlord/listings', listingPayload($this->property->id))->assertCreated()->json('data.id');
    $rejected = $this->postJson('/api/v1/landlord/listings', salePayload($this->property->id))->assertCreated()->json('data.id');
    $this->postJson("/api/v1/landlord/listings/{$approved}/submit")->assertOk();
    $this->postJson("/api/v1/landlord/listings/{$rejected}/submit")->assertOk();

    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/admin/listings/{$approved}/approve")->assertOk();
    $this->postJson("/api/v1/admin/listings/{$rejected}/reject", ['reason' => 'Price looks wrong.'])->assertOk();

    $types = $this->owner->refresh()->notifications()->pluck('data')->map(fn ($data) => [$data['type'] ?? null, $data['property_id'] ?? null])->all();
    expect($types)->toContain(['listing.approved', $this->property->id])
        ->and($types)->toContain(['listing.rejected', $this->property->id]);
});
