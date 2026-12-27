<?php

use App\Enums\RentalListingStatus;
use App\Models\Currency;
use App\Models\Plan;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\Subscription;
use App\Models\SubscriptionRequest;
use App\Models\User;
use App\Services\SubscriptionService;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    $this->seed(PlanSeeder::class);
    $this->freezeSecond();
    $this->plans = Plan::query()->get()->keyBy('key');
    $this->owner = verifiedLandlord();
});

/** A published listing with an image, so it is public. */
function featureListing(User $owner, array $attributes = []): RentalListing
{
    $property = Property::factory()->ownedBy($owner)->create();
    DB::table('property_images')->insert([
        'property_id' => $property->id, 'uploaded_by' => $owner->id, 'disk' => 'public', 'path' => 'properties/'.$property->id.'/a.jpg',
        'original_name' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 1024, 'width' => 1200, 'height' => 800,
        'sort_order' => 0, 'is_cover' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);

    return RentalListing::factory()->create($attributes + [
        'unit_id' => $unit->id, 'created_by' => $owner->id, 'status' => RentalListingStatus::Published, 'published_at' => now(),
    ]);
}

function featureSubscription(User $owner, Plan $plan, int $daysLeft = 20): Subscription
{
    // More than 30 days left = renewed once: the run started one cycle before the current one.
    $startedDaysAgo = $daysLeft > 30 ? 60 - $daysLeft : 30 - $daysLeft;

    return Subscription::factory()->create(['user_id' => $owner->id, 'plan_id' => $plan->id, 'starts_at' => now()->subDays($startedDaysAgo), 'ends_at' => now()->addDays($daysLeft)]);
}

test('an advertiser spends a plan credit to feature a published listing for 7 days', function () {
    featureSubscription($this->owner, $this->plans['growth']);
    $listing = featureListing($this->owner);
    $second = featureListing($this->owner);
    Sanctum::actingAs($this->owner);

    $this->postJson("/api/v1/landlord/listings/{$listing->id}/feature")->assertOk()
        ->assertJsonPath('data.is_featured', true)
        ->assertJsonPath('data.featured_source', 'credit')
        ->assertJsonPath('data.featured_until', now()->addDays(7)->toIso8601String());
    $this->postJson("/api/v1/landlord/listings/{$listing->id}/feature")->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
    $this->postJson("/api/v1/landlord/listings/{$second->id}/feature")->assertUnprocessable()
        ->assertJsonPath('code', 'feature_credits_exhausted')
        ->assertJsonPath('errors.total', 1)
        ->assertJsonPath('errors.used', 1);
    $this->getJson('/api/v1/landlord/subscription')->assertOk()
        ->assertJsonPath('data.feature_credits.total', 1)
        ->assertJsonPath('data.feature_credits.used', 1)
        ->assertJsonPath('data.feature_credits.remaining', 0);
    $this->assertDatabaseHas('listing_feature_uses', ['listing_id' => $listing->id, 'user_id' => $this->owner->id]);

    // Pausing does not return the credit (D94).
    $this->postJson("/api/v1/landlord/listings/{$listing->id}/pause")->assertOk();
    $this->getJson('/api/v1/landlord/subscription')->assertJsonPath('data.feature_credits.remaining', 0);
});

test('featuring needs a published own listing, an active paid plan and a verified identity', function () {
    $draft = featureListing($this->owner, ['status' => RentalListingStatus::Draft, 'published_at' => null]);
    $published = featureListing($this->owner);
    Sanctum::actingAs($this->owner);

    $this->postJson("/api/v1/landlord/listings/{$published->id}/feature")->assertUnprocessable()->assertJsonPath('code', 'feature_credits_exhausted');
    featureSubscription($this->owner, $this->plans['growth']);
    $this->postJson("/api/v1/landlord/listings/{$draft->id}/feature")->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');

    Sanctum::actingAs(verifiedLandlord());
    $this->postJson("/api/v1/landlord/listings/{$published->id}/feature")->assertNotFound();

    $unverified = userWithRole('landlord');
    Sanctum::actingAs($unverified);
    $this->postJson("/api/v1/landlord/listings/{$published->id}/feature")->assertForbidden()->assertJsonPath('code', 'identity_unverified');
});

test('unused credits lapse at the cycle end and a renewed cycle grants new ones', function () {
    // Renewed early: 45 days left = the current cycle ends in 15 days, then a new 30-day cycle.
    featureSubscription($this->owner, $this->plans['growth'], daysLeft: 45);
    $first = featureListing($this->owner);
    $second = featureListing($this->owner);
    Sanctum::actingAs($this->owner);

    $this->postJson("/api/v1/landlord/listings/{$first->id}/feature")->assertOk();
    $this->postJson("/api/v1/landlord/listings/{$second->id}/feature")->assertUnprocessable();

    $this->travel(16)->days();
    $this->getJson('/api/v1/landlord/subscription')->assertJsonPath('data.feature_credits.remaining', 1);
    $this->postJson("/api/v1/landlord/listings/{$second->id}/feature")->assertOk();
});

test('the featured block returns up to 4 random featured listings matching the filters', function () {
    $other = verifiedLandlord();
    foreach (range(1, 5) as $i) {
        featureListing($other, ['featured_at' => now(), 'featured_until' => now()->addDays(3), 'featured_source' => 'admin']);
    }
    $sale = featureListing($other, ['purpose' => 'sale', 'audience' => null, 'featured_at' => now(), 'featured_until' => now()->addDays(3), 'featured_source' => 'admin']);
    featureListing($other, ['featured_at' => now()->subDays(10), 'featured_until' => now()->subDay(), 'featured_source' => 'credit']);
    featureListing($other);

    $response = $this->getJson('/api/v1/listings/featured?filter[purpose]=rent&sort=price_asc')->assertOk()->assertJsonCount(4, 'data');
    expect(collect($response->json('data'))->pluck('purpose')->unique()->all())->toBe(['rent'])
        ->and(collect($response->json('data'))->pluck('is_featured')->unique()->all())->toBe([true]);
    $this->getJson('/api/v1/listings/featured?filter[purpose]=sale')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $sale->id);
    $this->getJson('/api/v1/listings?filter[featured]=1')->assertOk()->assertJsonCount(6, 'data');
});

test('the plan priority tier follows subscription changes and plan edits (D95)', function () {
    $listing = featureListing($this->owner);
    expect($listing->refresh()->priority_tier)->toBe(0);
    $request = SubscriptionRequest::factory()->create(['user_id' => $this->owner->id, 'plan_id' => $this->plans['business']->id]);

    app(SubscriptionService::class)->approve($request, userWithRole('finance'));
    expect($listing->refresh()->priority_tier)->toBe(3);

    Sanctum::actingAs(staffWithPermissions(['plans.manage']));
    $this->patchJson("/api/v1/admin/plans/{$this->plans['business']->id}", ['priority_tier' => 4])->assertOk();
    expect($listing->refresh()->priority_tier)->toBe(4);

    $this->travel(31)->days();
    app(SubscriptionService::class)->expire();
    expect($listing->refresh()->priority_tier)->toBe(4);
    $this->travel(4)->days();
    app(SubscriptionService::class)->expire();
    expect($listing->refresh()->priority_tier)->toBe(0);
});

test('admin featuring moved from properties to listings and needs listings.feature', function () {
    $listing = featureListing($this->owner);
    $draft = featureListing($this->owner, ['status' => RentalListingStatus::Draft, 'published_at' => null]);

    Sanctum::actingAs(staffWithPermissions(['listings.moderate']));
    $this->postJson("/api/v1/admin/listings/{$listing->id}/feature")->assertForbidden();

    Sanctum::actingAs(staffWithPermissions(['listings.feature', 'listings.view_all']));
    $this->postJson("/api/v1/admin/properties/{$listing->unit->property_id}/feature")->assertNotFound();
    $this->postJson("/api/v1/admin/listings/{$draft->id}/feature")->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
    $this->postJson("/api/v1/admin/listings/{$listing->id}/feature")->assertOk()->assertJsonPath('data.featured_until', null)->assertJsonPath('data.is_featured', true);
    $this->getJson('/api/v1/admin/listings?filter[is_featured]=1')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/admin/listings/{$listing->id}/unfeature")->assertOk()->assertJsonPath('data.is_featured', false);
    $this->getJson('/api/v1/admin/listings?filter[is_featured]=1')->assertOk()->assertJsonCount(0, 'data');
});
