<?php

use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Models\Currency;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * D111: each listing has its own phone and WhatsApp numbers; seekers see them only after the owner accepts
 * their viewing (D104) or booking request.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    $this->owner = verifiedLandlord();
    $this->owner->landlordProfile()->update(['display_name' => 'Owner Homes', 'contact_phone' => '+201111111111']);
    $this->student = userWithRole('tenant');
    $this->student->studentProfile()->create([]);
    $this->property = Property::factory()->ownedBy($this->owner)->create();
    $this->unit = PropertyUnit::factory()->create(['property_id' => $this->property->id, 'rental_mode' => RentalMode::WholeUnit]);
});

function contactListingPayload(int $propertyId, array $overrides = []): array
{
    return array_merge([
        'property_id' => $propertyId, 'purpose' => 'rent', 'audience' => 'family', 'title' => 'Sunny flat near campus',
        'price_amount' => '8500.000', 'currency_code' => 'EGP', 'deposit_amount' => '500.000',
    ], $overrides);
}

function contactPublishedListing(PropertyUnit $unit, int $ownerId, array $attributes = []): RentalListing
{
    return RentalListing::factory()->create([
        'unit_id' => $unit->id, 'created_by' => $ownerId, 'status' => RentalListingStatus::Published, 'published_at' => now(),
    ] + $attributes);
}

test('the owner saves the listing numbers on create and edits them on a published listing without a new review', function () {
    Sanctum::actingAs($this->owner);
    $id = $this->postJson('/api/v1/landlord/listings', contactListingPayload($this->property->id, [
        'contact_phone' => '+20 100 123 4567', 'contact_whatsapp' => '01001234567',
    ]))->assertCreated()
        ->assertJsonPath('data.contact_phone', '+20 100 123 4567')
        ->assertJsonPath('data.contact_whatsapp', '01001234567')
        ->json('data.id');

    RentalListing::query()->whereKey($id)->update(['status' => RentalListingStatus::Published, 'published_at' => now()]);
    $this->patchJson("/api/v1/landlord/listings/{$id}", ['contact_phone' => '01112223334', 'contact_whatsapp' => null])
        ->assertOk()
        ->assertJsonPath('data.contact_phone', '01112223334')
        ->assertJsonPath('data.contact_whatsapp', null)
        ->assertJsonPath('data.edited_needs_review', false)
        ->assertJsonPath('data.status', 'published');
});

test('listing numbers must look like phone numbers', function () {
    Sanctum::actingAs($this->owner);
    $this->postJson('/api/v1/landlord/listings', contactListingPayload($this->property->id, [
        'contact_phone' => 'call me', 'contact_whatsapp' => '12',
    ]))->assertUnprocessable()->assertJsonValidationErrors(['contact_phone', 'contact_whatsapp']);
});

test('the public listing never shows the numbers', function () {
    $listing = contactPublishedListing($this->unit, $this->owner->id, ['contact_phone' => '01001234567', 'contact_whatsapp' => '01001234567']);
    DB::table('property_images')->insert([
        'property_id' => $this->property->id, 'unit_id' => null, 'uploaded_by' => $this->owner->id,
        'disk' => 'public', 'path' => 'properties/'.$this->property->id.'/cover.jpg', 'original_name' => 'cover.jpg',
        'mime_type' => 'image/jpeg', 'size_bytes' => 1024, 'width' => 1200, 'height' => 800, 'alt_text' => 'Cover',
        'sort_order' => 0, 'is_cover' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $body = $this->getJson("/api/v1/listings/{$listing->slug}")->assertOk()->getContent();
    expect($body)->not->toContain('01001234567')->not->toContain('contact_phone');
});

test('the student sees the listing numbers once the owner confirms the viewing', function () {
    $listing = contactPublishedListing($this->unit, $this->owner->id, ['contact_phone' => '01001234567', 'contact_whatsapp' => '01009998887']);
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/tenant/appointments', [
        'listing_id' => $listing->id,
        'starts_at' => now()->addDays(3)->setTime(10, 0)->toIso8601String(), 'ends_at' => now()->addDays(3)->setTime(11, 0)->toIso8601String(),
    ])->assertCreated()->assertJsonPath('data.owner_contact', null)->json('data.id');

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/appointments/{$id}/confirm")->assertOk();

    Sanctum::actingAs($this->student);
    $this->getJson("/api/v1/tenant/appointments/{$id}")->assertOk()
        ->assertJsonPath('data.owner_contact', ['name' => 'Owner Homes', 'phone' => '01001234567', 'whatsapp' => '01009998887']);
});

test('the student sees the numbers once the owner accepts the booking, with the profile phone as fallback', function () {
    $listing = contactPublishedListing($this->unit, $this->owner->id);
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/tenant/bookings', ['listing_id' => $listing->id])
        ->assertCreated()->assertJsonPath('data.owner_contact', null)->json('data.id');

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/bookings/{$id}/accept")->assertOk()->assertJsonPath('data.owner_contact', null);

    Sanctum::actingAs($this->student);
    $this->getJson("/api/v1/tenant/bookings/{$id}")->assertOk()
        ->assertJsonPath('data.owner_contact', ['name' => 'Owner Homes', 'phone' => '+201111111111', 'whatsapp' => null]);
    $row = collect($this->getJson('/api/v1/tenant/bookings')->assertOk()->json('data'))->firstWhere('id', $id);
    expect($row['owner_contact']['phone'])->toBe('+201111111111');
});
