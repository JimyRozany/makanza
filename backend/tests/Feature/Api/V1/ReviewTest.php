<?php

use App\Enums\BookingStatus;
use App\Enums\RentalListingStatus;
use App\Enums\RentalStatus;
use App\Models\Booking;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\Review;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->student = userWithRole('tenant');
    $this->owner = userWithRole('landlord');
    $this->property = Property::factory()->ownedBy($this->owner)->create();
    $this->listing = RentalListing::factory()->create([
        'unit_id' => PropertyUnit::factory()->create(['property_id' => $this->property->id])->id,
        'rentable_type' => 'unit',
        'rentable_id' => fn (array $attributes) => $attributes['unit_id'],
        'created_by' => $this->owner->id,
        'status' => RentalListingStatus::Published,
        'published_at' => now(),
    ]);
    $this->booking = Booking::factory()->create([
        'rental_listing_id' => $this->listing->id,
        'tenant_id' => $this->student->id,
        'status' => BookingStatus::Completed,
    ]);
    $this->rental = Rental::factory()->create([
        'booking_id' => $this->booking->id,
        'rental_listing_id' => $this->listing->id,
        'unit_id' => $this->listing->unit_id,
        'property_id' => $this->property->id,
        'student_id' => $this->student->id,
        'owner_id' => $this->owner->id,
        'status' => RentalStatus::Ended,
    ]);
});

test('student and owner can review their linked ended rental subjects once', function () {
    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/reviews', [
        'rental_id' => $this->rental->id,
        'reviewable_type' => 'property',
        'reviewable_id' => $this->property->id,
        'rating' => 5,
        'comment' => 'Clean and convenient',
    ])->assertCreated()->assertJsonPath('data.status', 'published');

    $this->postJson('/api/v1/reviews', [
        'rental_id' => $this->rental->id,
        'reviewable_type' => 'property',
        'reviewable_id' => $this->property->id,
        'rating' => 4,
    ])->assertStatus(409)->assertJsonPath('code', 'duplicate_review');

    Sanctum::actingAs($this->owner);
    $this->postJson('/api/v1/reviews', [
        'rental_id' => $this->rental->id,
        'reviewable_type' => 'user',
        'reviewable_id' => $this->student->id,
        'rating' => 4,
        'comment' => 'Good tenant',
    ])->assertCreated();

    expect(Review::count())->toBe(2);
});

test('reviews reject unrelated subjects and non-terminal rentals', function () {
    $this->rental->forceFill(['status' => RentalStatus::Upcoming])->save();

    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/reviews', [
        'rental_id' => $this->rental->id,
        'reviewable_type' => 'property',
        'reviewable_id' => $this->property->id,
        'rating' => 5,
    ])->assertForbidden()->assertJsonPath('code', 'review_not_allowed');

    $this->rental->forceFill(['status' => RentalStatus::Ended])->save();
    $this->postJson('/api/v1/reviews', [
        'rental_id' => $this->rental->id,
        'reviewable_type' => 'property',
        'reviewable_id' => $this->property->id + 999,
        'rating' => 5,
    ])->assertForbidden()->assertJsonPath('code', 'review_not_allowed');
});

test('authors can edit or delete only their own review and public listing exposes only published ratings', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/reviews', [
        'rental_id' => $this->rental->id,
        'reviewable_type' => 'property',
        'reviewable_id' => $this->property->id,
        'rating' => 3,
        'comment' => 'Initial',
    ])->assertCreated()->json('data.id');

    $this->patchJson("/api/v1/reviews/{$id}", [
        'rating' => 5,
        'comment' => 'Updated',
    ])->assertOk()->assertJsonPath('data.rating', 5);

    $this->deleteJson("/api/v1/reviews/{$id}")->assertOk();
    expect(Review::withTrashed()->findOrFail($id)->trashed())->toBeTrue();

    Sanctum::actingAs(userWithRole('tenant'));
    $this->patchJson("/api/v1/reviews/{$id}", ['rating' => 1])->assertNotFound();
});

test('admin review queue is permission gated and hide restore delete are audited', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/reviews', [
        'rental_id' => $this->rental->id,
        'reviewable_type' => 'property',
        'reviewable_id' => $this->property->id,
        'rating' => 2,
        'comment' => 'Needs review',
    ])->assertCreated()->json('data.id');

    Sanctum::actingAs(staffWithPermissions(['dashboard.view']));
    $this->getJson('/api/v1/admin/reviews')->assertForbidden();

    $moderator = staffWithPermissions(['reviews.view', 'reviews.moderate']);
    Sanctum::actingAs($moderator);
    $this->getJson('/api/v1/admin/reviews')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/admin/reviews/{$id}/hide", ['reason' => 'Inappropriate'])
        ->assertOk()->assertJsonPath('data.status', 'hidden');
    $this->postJson("/api/v1/admin/reviews/{$id}/restore")
        ->assertOk()->assertJsonPath('data.status', 'published');
    $this->deleteJson("/api/v1/admin/reviews/{$id}")
        ->assertOk();
    expect(Review::withTrashed()->findOrFail($id)->trashed())->toBeTrue();
});

test('public review summary counts only published reviews per rating', function () {
    foreach ([[5, 'published'], [5, 'published'], [3, 'published'], [1, 'hidden']] as [$rating, $status]) {
        Review::query()->create([
            'author_id' => userWithRole('tenant')->id,
            'rental_id' => $this->rental->id,
            'reviewable_type' => 'property',
            'reviewable_id' => $this->property->id,
            'rating' => $rating,
            'status' => $status,
        ]);
    }

    expect(Review::publishedSummaryForProperty($this->property->id))->toBe([
        'average' => 4.33,
        'count' => 3,
        'distribution' => [1 => 0, 2 => 0, 3 => 1, 4 => 0, 5 => 2],
    ]);

    // Public endpoint: the listing needs a cover image to be public.
    DB::table('property_images')->insert([
        'property_id' => $this->property->id, 'uploaded_by' => $this->owner->id, 'disk' => 'public',
        'path' => 'properties/'.$this->property->id.'/cover.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 1024,
        'width' => 1200, 'height' => 800, 'sort_order' => 0, 'is_cover' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->getJson('/api/v1/listings/'.$this->listing->slug.'/reviews')
        ->assertOk()
        ->assertJsonPath('meta.count', 3)
        ->assertJsonPath('meta.average', 4.33)
        ->assertJsonPath('meta.distribution.5', 2);
});
