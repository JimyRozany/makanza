<?php

use App\Enums\RentalListingStatus;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\Plan;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\SubscriptionRequest;
use App\Models\User;
use App\Services\SubscriptionService;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    $this->seed(PlanSeeder::class);
    Setting::query()->create(['key' => 'subscription.payment_methods', 'value' => [
        ['key' => 'instapay', 'label_en' => 'InstaPay', 'label_ar' => 'إنستاباي', 'account' => 'makanza@instapay'],
    ]]);
    Storage::fake('private');
    $this->freezeSecond();
    $this->plans = Plan::query()->get()->keyBy('key');
    $this->owner = verifiedLandlord();
    $this->finance = userWithRole('finance');
});

function subReceipt(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n%receipt\n");
}

/** A published (or other status) listing of the owner, on its own property with an image so restores are eligible. */
function subListing(User $owner, RentalListingStatus $status = RentalListingStatus::Published, int $publishedDaysAgo = 1): RentalListing
{
    $property = Property::factory()->ownedBy($owner)->create();
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);
    DB::table('property_images')->insert([
        'property_id' => $property->id, 'uploaded_by' => $owner->id, 'disk' => 'public', 'path' => 'properties/'.$property->id.'/a.jpg',
        'original_name' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 1024, 'width' => 1200, 'height' => 800,
        'sort_order' => 0, 'is_cover' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return RentalListing::factory()->create([
        'unit_id' => $unit->id, 'created_by' => $owner->id, 'status' => $status,
        'published_at' => $status === RentalListingStatus::Published ? now()->subDays($publishedDaysAgo) : null,
    ]);
}

function subActive(User $owner, Plan $plan, int $daysLeft = 20): Subscription
{
    return Subscription::factory()->create(['user_id' => $owner->id, 'plan_id' => $plan->id, 'starts_at' => now()->subDays(30 - $daysLeft), 'ends_at' => now()->addDays($daysLeft)]);
}

function subRequest(User $owner, Plan $plan): int
{
    Sanctum::actingAs($owner);

    return test()->post('/api/v1/landlord/subscription-requests', [
        'plan_id' => $plan->id, 'payment_method' => 'instapay', 'payment_reference' => 'TX-1', 'receipt' => subReceipt(),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
}

test('the public plans page lists active plans in order', function () {
    $this->plans['business']->update(['is_active' => false]);

    $this->getJson('/api/v1/plans')->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('data.0.key', 'free')
        ->assertJsonPath('data.0.is_default', true)
        ->assertJsonPath('data.0.listing_duration_days', 120)
        ->assertJsonPath('data.2.key', 'growth')
        ->assertJsonPath('data.2.price', ['amount' => '350.000', 'currency' => 'EGP'])
        ->assertJsonPath('data.4.key', 'premium');
});

test('an advertiser sends one request with a receipt; the path stays private and a second pending request is refused', function () {
    Sanctum::actingAs($this->owner);

    $response = $this->post('/api/v1/landlord/subscription-requests', [
        'plan_id' => $this->plans['growth']->id, 'payment_method' => 'instapay', 'payment_reference' => 'TX-778', 'receipt' => subReceipt(),
        'kind' => 'upgrade', 'amount' => '1', 'status' => 'approved',
    ], ['Accept' => 'application/json'])->assertCreated()
        ->assertJsonPath('data.kind', 'new')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.amount', ['amount' => '350.000', 'currency' => 'EGP'])
        ->assertJsonPath('data.receipt.mime_type', 'application/pdf')
        ->assertJsonMissingPath('data.receipt.path');
    $request = SubscriptionRequest::query()->findOrFail($response->json('data.id'));
    Storage::disk('private')->assertExists($request->path);
    expect($request->path)->toStartWith("subscription-receipts/{$this->owner->id}/");

    $this->post('/api/v1/landlord/subscription-requests', [
        'plan_id' => $this->plans['starter']->id, 'payment_method' => 'instapay', 'payment_reference' => 'TX-2', 'receipt' => subReceipt(),
    ], ['Accept' => 'application/json'])->assertStatus(409)->assertJsonPath('code', 'subscription_request_pending');

    $this->getJson('/api/v1/landlord/subscription')->assertOk()
        ->assertJsonPath('data.plan.key', 'free')
        ->assertJsonPath('data.subscription', null)
        ->assertJsonPath('data.pending_request.id', $request->id)
        ->assertJsonPath('data.usage', ['active_listings' => 0, 'limit' => 1])
        ->assertJsonPath('data.payment_methods.0.key', 'instapay')
        ->assertJsonPath('data.cycle_days', 30);

    $this->postJson("/api/v1/landlord/subscription-requests/{$request->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(SubscriptionRequest::query()->where('user_id', $this->owner->id)->where('status', 'pending')->exists())->toBeFalse();
});

test('a request needs a paid active plan, a configured payment method and a receipt', function () {
    Sanctum::actingAs($this->owner);

    $this->post('/api/v1/landlord/subscription-requests', [
        'plan_id' => $this->plans['free']->id, 'payment_method' => 'cash', 'payment_reference' => '', 'receipt' => UploadedFile::fake()->create('x.exe', 10),
    ], ['Accept' => 'application/json'])->assertUnprocessable()
        ->assertJsonValidationErrors(['plan_id', 'payment_method', 'payment_reference', 'receipt']);
});

test('an unverified advertiser cannot send a subscription request', function () {
    $owner = userWithRole('landlord');
    Sanctum::actingAs($owner);

    $this->post('/api/v1/landlord/subscription-requests', [
        'plan_id' => $this->plans['growth']->id, 'payment_method' => 'instapay', 'payment_reference' => 'TX', 'receipt' => subReceipt(),
    ], ['Accept' => 'application/json'])->assertForbidden()->assertJsonPath('code', 'identity_unverified');
});

test('approving a new request starts a 30-day cycle and restores listings paused by the plan', function () {
    $paused = subListing($this->owner, RentalListingStatus::Paused);
    $paused->forceFill(['plan_paused_at' => now()->subDay()])->save();
    subListing($this->owner);
    $id = subRequest($this->owner, $this->plans['starter']);

    Sanctum::actingAs($this->finance);
    $this->postJson("/api/v1/admin/subscription-requests/{$id}/approve")->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.reviewer.id', $this->finance->id);
    $this->postJson("/api/v1/admin/subscription-requests/{$id}/approve")->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');

    $subscription = Subscription::query()->where('user_id', $this->owner->id)->firstOrFail();
    expect($subscription->status->value)->toBe('active')
        ->and($subscription->ends_at->equalTo(now()->addDays(30)))->toBeTrue()
        ->and($paused->refresh()->status)->toBe(RentalListingStatus::Published)
        ->and($paused->plan_paused_at)->toBeNull()
        ->and($paused->expires_at)->toBeNull();
    expect(AuditLog::query()->where('action', 'subscription_request.approved')->exists())->toBeTrue();

    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/landlord/subscription')->assertOk()
        ->assertJsonPath('data.plan.key', 'starter')
        ->assertJsonPath('data.subscription.status', 'active')
        ->assertJsonPath('data.usage', ['active_listings' => 2, 'limit' => 4]);
});

test('an upgrade costs the prorated difference and keeps the end date', function () {
    $subscription = subActive($this->owner, $this->plans['starter'], daysLeft: 15);
    Sanctum::actingAs($this->owner);
    $this->getJson("/api/v1/landlord/subscription/quote?plan_id={$this->plans['growth']->id}")->assertOk()
        ->assertJsonPath('data.kind', 'upgrade')
        ->assertJsonPath('data.amount', ['amount' => '75.000', 'currency' => 'EGP'])
        ->assertJsonPath('data.plan.key', 'growth');
    $this->getJson("/api/v1/landlord/subscription/quote?plan_id={$this->plans['free']->id}")->assertUnprocessable()->assertJsonValidationErrors(['plan_id']);
    $id = subRequest($this->owner, $this->plans['growth']);

    $request = SubscriptionRequest::query()->findOrFail($id);
    expect($request->kind->value)->toBe('upgrade')->and((string) $request->amount)->toBe('75.000');

    Sanctum::actingAs($this->finance);
    $this->postJson("/api/v1/admin/subscription-requests/{$id}/approve")->assertOk();
    expect($subscription->refresh()->plan_id)->toBe($this->plans['growth']->id)
        ->and($subscription->ends_at->equalTo(now()->addDays(15)))->toBeTrue();
});

test('a renewal extends the cycle from its end date', function () {
    $subscription = subActive($this->owner, $this->plans['growth'], daysLeft: 5);
    $id = subRequest($this->owner, $this->plans['growth']);
    expect(SubscriptionRequest::query()->findOrFail($id)->kind->value)->toBe('renewal');

    Sanctum::actingAs($this->finance);
    $this->postJson("/api/v1/admin/subscription-requests/{$id}/approve")->assertOk();
    expect($subscription->refresh()->ends_at->equalTo(now()->addDays(35)))->toBeTrue();
});

test('a downgrade applies at the end date and pauses listings above the lower limit, keeping the chosen one', function () {
    subActive($this->owner, $this->plans['growth'], daysLeft: 10);
    $kept = subListing($this->owner, publishedDaysAgo: 30);
    $listings = collect(range(1, 4))->map(fn (int $i) => subListing($this->owner, publishedDaysAgo: $i));
    $id = subRequest($this->owner, $this->plans['starter']);
    expect(SubscriptionRequest::query()->findOrFail($id)->kind->value)->toBe('downgrade');
    $this->postJson('/api/v1/landlord/subscription/keep-listing', ['listing_id' => $kept->id])->assertOk()->assertJsonPath('data.keep_listing_id', $kept->id);

    Sanctum::actingAs($this->finance);
    $this->postJson("/api/v1/admin/subscription-requests/{$id}/approve")->assertOk();
    $subscription = Subscription::query()->where('user_id', $this->owner->id)->firstOrFail();
    expect($subscription->plan_id)->toBe($this->plans['growth']->id)->and($subscription->next_plan_id)->toBe($this->plans['starter']->id);

    $this->travel(11)->days();
    expect(app(SubscriptionService::class)->expire())->toBe(['downgraded' => 1, 'grace' => 0, 'ended' => 0]);

    $subscription->refresh();
    expect($subscription->plan_id)->toBe($this->plans['starter']->id)
        ->and($subscription->next_plan_id)->toBeNull()
        ->and($subscription->status->value)->toBe('active');
    expect($kept->refresh()->status)->toBe(RentalListingStatus::Published);
    $oldest = $listings->last()->refresh();
    expect($oldest->status)->toBe(RentalListingStatus::Paused)->and($oldest->plan_paused_at)->not->toBeNull();
    expect(RentalListing::query()->where('created_by', $this->owner->id)->where('status', 'published')->count())->toBe(4);
});

test('an ended plan goes through grace to Free: extra listings pause and the kept one starts the 120-day period', function () {
    $subscription = subActive($this->owner, $this->plans['starter'], daysLeft: 1);
    $kept = subListing($this->owner, publishedDaysAgo: 9);
    $other = subListing($this->owner, publishedDaysAgo: 2);
    $subscription->forceFill(['keep_listing_id' => $kept->id])->save();

    $this->travel(2)->days();
    expect(app(SubscriptionService::class)->expire())->toBe(['downgraded' => 0, 'grace' => 1, 'ended' => 0]);
    expect($subscription->refresh()->status->value)->toBe('grace')
        ->and($other->refresh()->status)->toBe(RentalListingStatus::Published);

    $this->travel(4)->days();
    expect(app(SubscriptionService::class)->expire())->toBe(['downgraded' => 0, 'grace' => 0, 'ended' => 1]);
    expect($subscription->refresh()->status->value)->toBe('ended')
        ->and($other->refresh()->status)->toBe(RentalListingStatus::Paused)
        ->and($kept->refresh()->status)->toBe(RentalListingStatus::Published)
        ->and($kept->expires_at->equalTo(now()->addDays(120)))->toBeTrue();

    $this->artisan('listings:expire')->assertSuccessful();
    expect($kept->refresh()->status)->toBe(RentalListingStatus::Published);
    $this->travel(121)->days();
    $this->artisan('listings:expire')->assertSuccessful();
    expect($kept->refresh()->status)->toBe(RentalListingStatus::Expired);
});

test('renewing during grace keeps the same cycle going without pausing anything', function () {
    $subscription = subActive($this->owner, $this->plans['starter'], daysLeft: 1);
    $this->travel(2)->days();
    app(SubscriptionService::class)->expire();
    $id = subRequest($this->owner, $this->plans['starter']);
    expect(SubscriptionRequest::query()->findOrFail($id)->kind->value)->toBe('renewal');

    Sanctum::actingAs($this->finance);
    $this->postJson("/api/v1/admin/subscription-requests/{$id}/approve")->assertOk();
    expect($subscription->refresh()->status->value)->toBe('active')
        ->and($subscription->grace_ends_at)->toBeNull()
        ->and($subscription->ends_at->equalTo(now()->addDays(30)))->toBeTrue();
});

test('the plan limit blocks submitting and approving listings beyond it', function () {
    subListing($this->owner);
    $draft = subListing($this->owner, RentalListingStatus::Draft);
    Sanctum::actingAs($this->owner);

    $this->postJson("/api/v1/landlord/listings/{$draft->id}/submit")->assertUnprocessable()
        ->assertJsonPath('code', 'plan_limit_reached')
        ->assertJsonPath('errors.plan', 'free')
        ->assertJsonPath('errors.limit', 1)
        ->assertJsonPath('errors.used', 1);

    subActive($this->owner, $this->plans['starter']);
    $this->postJson("/api/v1/landlord/listings/{$draft->id}/submit")->assertOk()->assertJsonPath('data.status', 'pending_review');
});

test('the reminder is sent once per cycle before the end date', function () {
    subActive($this->owner, $this->plans['growth'], daysLeft: 2);
    subActive(verifiedLandlord(), $this->plans['growth'], daysLeft: 10);

    expect(app(SubscriptionService::class)->remind())->toBe(1)
        ->and(app(SubscriptionService::class)->remind())->toBe(0);
});

test('a rejected request notifies the advertiser and needs a reason', function () {
    $id = subRequest($this->owner, $this->plans['growth']);
    Sanctum::actingAs($this->finance);

    $this->postJson("/api/v1/admin/subscription-requests/{$id}/reject")->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    $this->postJson("/api/v1/admin/subscription-requests/{$id}/reject", ['reason' => 'The transfer did not arrive.'])->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.rejection_reason', 'The transfer did not arrive.');
    expect(Subscription::query()->where('user_id', $this->owner->id)->exists())->toBeFalse()
        ->and(DB::table('notifications')->where('notifiable_id', $this->owner->id)->where('data', 'like', '%subscription.request_rejected%')->exists())->toBeTrue();
});

test('receipts are visible to their advertiser and to subscription staff only; staff downloads are audited', function () {
    $id = subRequest($this->owner, $this->plans['growth']);

    Sanctum::actingAs(verifiedLandlord());
    $this->get("/api/v1/landlord/subscription-requests/{$id}/receipt")->assertNotFound();
    $this->postJson("/api/v1/landlord/subscription-requests/{$id}/cancel")->assertNotFound();

    Sanctum::actingAs($this->owner);
    $this->get("/api/v1/landlord/subscription-requests/{$id}/receipt")->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    Sanctum::actingAs(staffWithPermissions(['dashboard.view']));
    $this->getJson('/api/v1/admin/subscription-requests')->assertForbidden();
    $this->get("/api/v1/admin/subscription-requests/{$id}/receipt", ['Accept' => 'application/json'])->assertForbidden();

    $viewer = staffWithPermissions(['subscriptions.view_all']);
    Sanctum::actingAs($viewer);
    $this->getJson('/api/v1/admin/subscription-requests?filter[status]=pending')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.user.id', $this->owner->id);
    $this->getJson('/api/v1/admin/subscriptions')->assertOk();
    $this->postJson("/api/v1/admin/subscription-requests/{$id}/approve")->assertForbidden();
    $this->get("/api/v1/admin/subscription-requests/{$id}/receipt")->assertOk();
    expect(AuditLog::query()->where('action', 'subscription_request.receipt_downloaded')->where('actor_id', $viewer->id)->exists())->toBeTrue();
});

test('admins manage plans: the key is fixed, one free active default, no delete', function () {
    Sanctum::actingAs(staffWithPermissions(['subscriptions.view_all']));
    $this->getJson('/api/v1/admin/plans')->assertForbidden();

    Sanctum::actingAs(staffWithPermissions(['plans.manage']));
    $this->getJson('/api/v1/admin/plans')->assertOk()->assertJsonCount(6, 'data');
    $growth = $this->plans['growth'];

    $this->patchJson("/api/v1/admin/plans/{$growth->id}", ['price_amount' => '400', 'listings_limit' => 9])->assertOk()
        ->assertJsonPath('data.price.amount', '400.000')
        ->assertJsonPath('data.listings_limit', 9);
    $this->patchJson("/api/v1/admin/plans/{$growth->id}", ['key' => 'other'])->assertUnprocessable()->assertJsonValidationErrors(['key']);
    $this->patchJson("/api/v1/admin/plans/{$growth->id}", ['is_default' => true])->assertUnprocessable()->assertJsonPath('code', 'validation_failed');
    $this->patchJson("/api/v1/admin/plans/{$this->plans['free']->id}", ['is_active' => false])->assertUnprocessable();
    $this->patchJson("/api/v1/admin/plans/{$this->plans['free']->id}", ['is_default' => false])->assertUnprocessable();

    $this->postJson('/api/v1/admin/plans', [
        'key' => 'free_plus', 'name_en' => 'Free Plus', 'name_ar' => 'مجاني بلس', 'price_amount' => '0', 'currency_code' => 'EGP',
        'listings_limit' => 2, 'listing_duration_days' => 90, 'is_default' => true,
    ])->assertCreated()->assertJsonPath('data.is_default', true);
    expect(Plan::query()->where('is_default', true)->pluck('key')->all())->toBe(['free_plus']);
    $this->deleteJson("/api/v1/admin/plans/{$growth->id}")->assertStatus(405);
    expect(AuditLog::query()->where('action', 'plan.updated')->exists())->toBeTrue();
});

test('subscription revenue reaches financial analytics and its export per plan and currency', function () {
    SubscriptionRequest::factory()->create(['plan_id' => $this->plans['growth']->id, 'status' => 'approved', 'amount' => '350.000', 'reviewed_at' => now()->subDay()]);
    SubscriptionRequest::factory()->create(['plan_id' => $this->plans['growth']->id, 'status' => 'pending', 'amount' => '350.000']);
    Sanctum::actingAs(userWithRole('platform_owner'));

    $response = $this->getJson('/api/v1/admin/analytics/financial?from='.now()->subDays(7)->toDateString().'&to='.now()->toDateString())->assertOk();
    expect($response->json('data.by_currency.0.subscriptions'))->toBe(['revenue' => '350.000', 'count' => 1])
        ->and($response->json('data.subscriptions_by_plan.0'))->toMatchArray(['plan' => 'growth', 'amount' => '350.000', 'count' => 1])
        ->and(collect($response->json('data.series'))->firstWhere('subscription_revenue', '350.000'))->not->toBeNull();
});
