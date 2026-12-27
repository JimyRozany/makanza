<?php

use App\Enums\RentalListingStatus;
use App\Http\Controllers\Api\V1\Catalog\ListingController;
use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Favorite;
use App\Models\Plan;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\Subscription;
use App\Models\User;
use App\Models\ViewingAppointment;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->seed(PlanSeeder::class);
    $this->freezeSecond();
    $this->plans = Plan::query()->get()->keyBy('key');
    $this->owner = verifiedLandlord();
    $this->listing = statsListing($this->owner);
});

/** A published listing with an image, so it is public. */
function statsListing(User $owner, array $attributes = []): RentalListing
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

function statsPlan(User $owner, Plan $plan): void
{
    Subscription::factory()->create(['user_id' => $owner->id, 'plan_id' => $plan->id, 'starts_at' => now()->subDays(5), 'ends_at' => now()->addDays(25)]);
}

function statsViews(RentalListing $listing): int
{
    return (int) DB::table('listing_daily_stats')->where('listing_id', $listing->id)->sum('views');
}

test('a view counts once per visitor per listing per day and never the owner (D96)', function () {
    $url = "/api/v1/listings/{$this->listing->slug}/views";
    $cookie = ListingController::VISITOR_COOKIE;
    $this->withCredentials();

    $first = $this->postJson($url)->assertNoContent()->assertCookie($cookie, null, false);
    $visitor = $first->getCookie($cookie, false)->getValue();
    $this->withUnencryptedCookie($cookie, $visitor)->postJson($url)->assertNoContent()->assertCookieMissing($cookie);
    expect(statsViews($this->listing))->toBe(1);

    $this->withUnencryptedCookie($cookie, str_repeat('b', 40))->postJson($url)->assertNoContent();
    expect(statsViews($this->listing))->toBe(2);

    $student = userWithRole('tenant');
    Sanctum::actingAs($student);
    $this->postJson($url)->assertNoContent();
    $this->withUnencryptedCookie($cookie, str_repeat('c', 40))->postJson($url)->assertNoContent();
    Sanctum::actingAs($this->owner);
    $this->postJson($url)->assertNoContent();
    expect(statsViews($this->listing))->toBe(3);

    $this->travel(1)->days();
    Sanctum::actingAs($student);
    $this->postJson($url)->assertNoContent();
    expect(statsViews($this->listing))->toBe(4);

    // Visitor keys are HMACs, never a user id, cookie or IP.
    expect(DB::table('listing_view_visits')->pluck('visitor_key')->every(fn ($key) => preg_match('/^[0-9a-f]{64}$/', $key) === 1))->toBeTrue()
        ->and(DB::table('listing_view_visits')->where('visitor_key', $visitor)->exists())->toBeFalse();

    $draft = statsListing($this->owner, ['status' => RentalListingStatus::Draft, 'published_at' => null]);
    $this->postJson("/api/v1/listings/{$draft->slug}/views")->assertNotFound();
});

test('listing statistics follow the plan stats level', function () {
    DB::table('listing_daily_stats')->insert([
        ['listing_id' => $this->listing->id, 'date' => now()->subDays(40)->toDateString(), 'views' => 7],
        ['listing_id' => $this->listing->id, 'date' => now()->subDays(2)->toDateString(), 'views' => 3],
        ['listing_id' => $this->listing->id, 'date' => now()->toDateString(), 'views' => 2],
    ]);
    Favorite::factory()->create(['rental_listing_id' => $this->listing->id, 'created_at' => now()->subDays(45)]);
    Favorite::factory()->create(['rental_listing_id' => $this->listing->id, 'created_at' => now()->subDay()]);
    Booking::factory()->create(['rental_listing_id' => $this->listing->id]);
    ViewingAppointment::factory()->create(['rental_listing_id' => $this->listing->id]);
    Conversation::factory()->create(['rental_listing_id' => $this->listing->id]);
    $url = "/api/v1/landlord/listings/{$this->listing->id}/stats";
    Sanctum::actingAs($this->owner);

    // Free: no statistics.
    $this->getJson($url)->assertForbidden()->assertJsonPath('code', 'plan_feature_unavailable');

    statsPlan($this->owner, $this->plans['starter']);
    $this->getJson($url)->assertOk()
        ->assertJsonPath('data.level', 'basic')
        ->assertJsonPath('data.views_total', 12)
        ->assertJsonMissingPath('data.daily');
    $this->getJson('/api/v1/landlord/stats')->assertForbidden()->assertJsonPath('code', 'plan_feature_unavailable');

    Subscription::query()->update(['plan_id' => $this->plans['growth']->id]);
    $detailed = $this->getJson($url)->assertOk()
        ->assertJsonPath('data.level', 'detailed')
        ->assertJsonPath('data.views_period', 5)
        ->assertJsonCount(30, 'data.daily')
        ->assertJsonPath('data.daily.29', ['date' => now()->toDateString(), 'views' => 2])
        ->assertJsonPath('data.favorites', ['total' => 2, 'added_period' => 1])
        ->assertJsonPath('data.requests_period', ['bookings' => 1, 'viewings' => 1, 'conversations' => 1]);
    expect($detailed->json('data.period.from'))->toBe(now()->subDays(29)->toDateString());
    $this->getJson('/api/v1/landlord/stats')->assertForbidden();

    Sanctum::actingAs(verifiedLandlord());
    $this->getJson($url)->assertNotFound();
});

test('advanced statistics compare all own listings over a chosen period', function () {
    statsPlan($this->owner, $this->plans['premium']);
    $second = statsListing($this->owner);
    statsListing(verifiedLandlord());
    DB::table('listing_daily_stats')->insert([
        ['listing_id' => $this->listing->id, 'date' => now()->subDays(3)->toDateString(), 'views' => 4],
        ['listing_id' => $second->id, 'date' => now()->subDays(3)->toDateString(), 'views' => 1],
        ['listing_id' => $second->id, 'date' => now()->subDays(60)->toDateString(), 'views' => 9],
    ]);
    Favorite::factory()->create(['rental_listing_id' => $second->id, 'created_at' => now()->subDays(3)]);
    Sanctum::actingAs($this->owner);

    $this->getJson('/api/v1/landlord/stats')->assertOk()
        ->assertJsonPath('data.level', 'advanced')
        ->assertJsonPath('data.totals.views', 5)
        ->assertJsonPath('data.totals.favorites_added', 1)
        ->assertJsonCount(30, 'data.daily')
        ->assertJsonCount(2, 'data.listings')
        ->assertJsonPath('data.listings.0.listing_id', $second->id)
        ->assertJsonPath('data.listings.0.views', 1);
    $from = now()->subDays(90)->toDateString();
    $this->getJson("/api/v1/landlord/stats?from={$from}")->assertOk()
        ->assertJsonPath('data.totals.views', 14)
        ->assertJsonCount(91, 'data.daily');
    $this->getJson('/api/v1/landlord/stats?from='.now()->subDays(400)->toDateString())->assertUnprocessable()->assertJsonValidationErrors('from');
    $this->getJson('/api/v1/landlord/stats?from='.now()->toDateString().'&to='.now()->subDay()->toDateString())->assertUnprocessable()->assertJsonValidationErrors('from');
    $this->getJson('/api/v1/landlord/stats?to='.now()->addDay()->toDateString())->assertUnprocessable()->assertJsonValidationErrors('to');
});

test('listing-views:prune keeps today\'s dedupe rows and the daily counts inside the retention', function () {
    DB::table('listing_view_visits')->insert([
        ['listing_id' => $this->listing->id, 'visitor_key' => str_repeat('a', 64), 'view_date' => now()->subDays(2)->toDateString(), 'created_at' => now()],
        ['listing_id' => $this->listing->id, 'visitor_key' => str_repeat('b', 64), 'view_date' => now()->toDateString(), 'created_at' => now()],
    ]);
    DB::table('listing_daily_stats')->insert([
        ['listing_id' => $this->listing->id, 'date' => now()->subDays(400)->toDateString(), 'views' => 5],
        ['listing_id' => $this->listing->id, 'date' => now()->subDays(10)->toDateString(), 'views' => 2],
    ]);

    $this->artisan('listing-views:prune')->assertSuccessful();

    expect(DB::table('listing_view_visits')->count())->toBe(1)
        ->and(DB::table('listing_daily_stats')->pluck('views')->all())->toBe([2]);
});
