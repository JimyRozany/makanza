<?php

use App\Models\Campaign;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Currency;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\SubscriptionRequest;
use App\Services\SubscriptionService;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'minor_unit' => 2, 'is_active' => true]);
});

function makeCoupon(array $attrs = []): Coupon
{
    $c = new Coupon(array_merge(['code' => 'SAVE10', 'discount_type' => 'percent', 'value' => '10'], array_diff_key($attrs, array_flip(['status', 'source', 'issued_to_user_id', 'redemptions_count']))));
    $c->forceFill(['status' => $attrs['status'] ?? 'active', 'source' => $attrs['source'] ?? 'manual', 'issued_to_user_id' => $attrs['issued_to_user_id'] ?? null, 'redemptions_count' => $attrs['redemptions_count'] ?? 0])->save();

    return $c;
}

/** Plans, a payment method and a verified advertiser for the subscription coupon tests (Stage R D91). */
function couponSetup(): array
{
    test()->seed(PlanSeeder::class);
    Setting::query()->create(['key' => 'subscription.payment_methods', 'value' => [['key' => 'instapay', 'label_en' => 'InstaPay', 'label_ar' => 'إنستاباي', 'account' => 'x']]]);
    Storage::fake('private');

    return [Plan::query()->get()->keyBy('key'), verifiedLandlord()];
}

function couponRequest(Plan $plan, ?string $code = null)
{
    return test()->post('/api/v1/landlord/subscription-requests', array_filter([
        'plan_id' => $plan->id, 'payment_method' => 'instapay', 'payment_reference' => 'TX-1', 'coupon_code' => $code,
        'receipt' => UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n%receipt\n"),
    ]), ['Accept' => 'application/json']);
}

function couponQuote(Plan $plan, ?string $code = null)
{
    return test()->getJson('/api/v1/landlord/subscription/quote?plan_id='.$plan->id.($code !== null ? '&coupon_code='.$code : ''));
}

test('admins create coupons with validated terms; terms lock after use', function () {
    Sanctum::actingAs(staffWithPermissions(['coupons.manage']));
    $this->postJson('/api/v1/admin/coupons', ['code' => 'big', 'discount_type' => 'percent', 'value' => 150])->assertUnprocessable()->assertJsonValidationErrors('value');
    $this->postJson('/api/v1/admin/coupons', ['code' => 'free', 'discount_type' => 'percent', 'value' => 100])->assertUnprocessable()->assertJsonValidationErrors('value');
    $this->postJson('/api/v1/admin/coupons', ['code' => 'long', 'discount_type' => 'percent', 'value' => 10, 'applies_months' => 13])->assertUnprocessable()->assertJsonValidationErrors('applies_months');
    $this->postJson('/api/v1/admin/coupons', ['code' => 'flat', 'discount_type' => 'fixed', 'value' => 50])->assertUnprocessable()->assertJsonValidationErrors('currency_code');
    $id = $this->postJson('/api/v1/admin/coupons', ['code' => 'welcome-50', 'discount_type' => 'fixed', 'value' => 50, 'currency_code' => 'EGP', 'max_redemptions' => 10, 'applies_months' => 3])
        ->assertCreated()->assertJsonPath('data.code', 'WELCOME-50')->assertJsonPath('data.target', 'subscription')->assertJsonPath('data.applies_months', 3)->json('data.id');
    $this->postJson('/api/v1/admin/coupons', ['code' => 'WELCOME-50', 'discount_type' => 'percent', 'value' => 5])->assertUnprocessable()->assertJsonValidationErrors('code');

    Coupon::query()->whereKey($id)->update(['redemptions_count' => 1]);
    $this->patchJson("/api/v1/admin/coupons/{$id}", ['value' => 60])->assertUnprocessable()->assertJsonPath('code', 'coupon_locked');
    $this->patchJson("/api/v1/admin/coupons/{$id}", ['applies_months' => 1])->assertUnprocessable()->assertJsonPath('code', 'coupon_locked');
    $this->patchJson("/api/v1/admin/coupons/{$id}", ['max_redemptions' => 20])->assertOk()->assertJsonPath('data.max_redemptions', 20);
    $this->postJson("/api/v1/admin/coupons/{$id}/disable")->assertOk()->assertJsonPath('data.status', 'disabled');
});

test('coupon redemption against commissions is gone (D89); coupons come back as subscription discounts in R8 (D91)', function () {
    $student = userWithRole('tenant');
    makeCoupon();
    Sanctum::actingAs($student);

    $this->postJson('/api/v1/tenant/coupons/redeem', ['code' => 'SAVE10', 'commission_id' => 1])->assertNotFound();
    $this->getJson('/api/v1/tenant/commissions')->assertNotFound();
    expect(Coupon::query()->where('code', 'SAVE10')->value('redemptions_count'))->toBe(0);
});

test('a coupon discounts the subscription price and the admin sees the discounted amount (D91)', function () {
    [$plans, $owner] = couponSetup();
    $coupon = makeCoupon();
    Sanctum::actingAs($owner);

    couponQuote($plans['growth'], 'save10')->assertOk()
        ->assertJsonPath('data.amount.amount', '315.000')
        ->assertJsonPath('data.gross_amount.amount', '350.000')
        ->assertJsonPath('data.discount_amount.amount', '35.000')
        ->assertJsonPath('data.coupon', ['code' => 'SAVE10', 'month_number' => 1, 'applies_months' => 1, 'carried' => false]);
    couponQuote($plans['growth'])->assertOk()->assertJsonPath('data.amount.amount', '350.000')->assertJsonPath('data.coupon', null);

    $id = couponRequest($plans['growth'], ' save10 ')->assertCreated()
        ->assertJsonPath('data.amount.amount', '315.000')
        ->assertJsonPath('data.discount_amount.amount', '35.000')
        ->assertJsonPath('data.gross_amount.amount', '350.000')
        ->assertJsonPath('data.coupon_code', 'SAVE10')->json('data.id');
    expect($coupon->refresh()->redemptions_count)->toBe(1)
        ->and(CouponRedemption::query()->where('subscription_request_id', $id)->value('month_number'))->toBe(1);

    Sanctum::actingAs(staffWithPermissions(['subscriptions.view_all']));
    $this->getJson("/api/v1/admin/subscription-requests/{$id}")->assertOk()
        ->assertJsonPath('data.amount.amount', '315.000')->assertJsonPath('data.coupon_code', 'SAVE10');

    // Cancelling releases the redemption.
    Sanctum::actingAs($owner);
    $this->postJson("/api/v1/landlord/subscription-requests/{$id}/cancel")->assertOk();
    expect($coupon->refresh()->redemptions_count)->toBe(0)
        ->and(CouponRedemption::query()->count())->toBe(0);
});

test('scenario 28 (D91): every unusable coupon gets the same error and nothing is created', function () {
    [$plans, $owner] = couponSetup();
    $other = userWithRole('landlord');
    $ended = Campaign::query()->forceCreate(['name' => 'Old', 'type' => 'discount', 'status' => 'ended', 'created_by' => $other->id]);
    makeCoupon(['code' => 'OFF', 'status' => 'disabled']);
    makeCoupon(['code' => 'LATE', 'valid_until' => now()->subDay()]);
    makeCoupon(['code' => 'SOON', 'valid_from' => now()->addDay()]);
    makeCoupon(['code' => 'MINE', 'issued_to_user_id' => $other->id]);
    makeCoupon(['code' => 'FULL', 'max_redemptions' => 1, 'redemptions_count' => 1]);
    makeCoupon(['code' => 'DOLLAR', 'discount_type' => 'fixed', 'value' => '10', 'currency_code' => 'USD']);
    makeCoupon(['code' => 'WHOLE', 'discount_type' => 'fixed', 'value' => '200', 'currency_code' => 'EGP']);
    makeCoupon(['code' => 'ENDED', 'campaign_id' => $ended->id]);
    makeCoupon(['code' => 'ONCE', 'per_user_limit' => 1]);
    Sanctum::actingAs($owner);

    foreach (['NOPE', 'OFF', 'LATE', 'SOON', 'MINE', 'FULL', 'DOLLAR', 'WHOLE', 'ENDED'] as $code) {
        couponQuote($plans['starter'], $code)->assertUnprocessable()
            ->assertJsonPath('code', 'coupon_invalid')->assertJsonPath('message', 'This coupon is not valid.');
    }
    couponRequest($plans['starter'], 'OFF')->assertUnprocessable()->assertJsonPath('code', 'coupon_invalid');
    expect(SubscriptionRequest::query()->count())->toBe(0)
        ->and(Storage::disk('private')->allFiles())->toBe([]);

    // Per-advertiser limit, then no coupon on an upgrade (prorated difference).
    $id = couponRequest($plans['starter'], 'ONCE')->assertCreated()->json('data.id');
    app(SubscriptionService::class)->approve(SubscriptionRequest::query()->findOrFail($id), userWithRole('finance'));
    couponQuote($plans['starter'], 'ONCE')->assertUnprocessable()->assertJsonPath('code', 'coupon_invalid');
    makeCoupon(['code' => 'UPGRADE']);
    couponQuote($plans['growth'], 'UPGRADE')->assertUnprocessable()->assertJsonPath('code', 'coupon_invalid');
    couponQuote($plans['growth'])->assertOk()->assertJsonPath('data.kind', 'upgrade')->assertJsonPath('data.coupon', null);
});

test('a coupon for N months carries to the next monthly payments without the code', function () {
    [$plans, $owner] = couponSetup();
    $coupon = makeCoupon(['code' => 'HALF', 'value' => '50', 'applies_months' => 2]);
    $finance = userWithRole('finance');
    Sanctum::actingAs($owner);

    $first = couponRequest($plans['starter'], 'HALF')->assertCreated()->assertJsonPath('data.amount.amount', '100.000')->json('data.id');
    app(SubscriptionService::class)->approve(SubscriptionRequest::query()->findOrFail($first), $finance);

    couponQuote($plans['starter'])->assertOk()->assertJsonPath('data.kind', 'renewal')
        ->assertJsonPath('data.amount.amount', '100.000')
        ->assertJsonPath('data.coupon', ['code' => 'HALF', 'month_number' => 2, 'applies_months' => 2, 'carried' => true]);

    // A rejected renewal gives its month back.
    $rejected = couponRequest($plans['starter'])->assertCreated()->assertJsonPath('data.amount.amount', '100.000')->json('data.id');
    app(SubscriptionService::class)->reject(SubscriptionRequest::query()->findOrFail($rejected), $finance, 'Wrong reference');
    couponQuote($plans['starter'])->assertJsonPath('data.coupon.month_number', 2);

    $second = couponRequest($plans['starter'])->assertCreated()->assertJsonPath('data.amount.amount', '100.000')->json('data.id');
    app(SubscriptionService::class)->approve(SubscriptionRequest::query()->findOrFail($second), $finance);
    couponQuote($plans['starter'])->assertOk()->assertJsonPath('data.amount.amount', '200.000')->assertJsonPath('data.coupon', null);

    expect($coupon->refresh()->redemptions_count)->toBe(1)
        ->and(CouponRedemption::query()->orderBy('id')->pluck('month_number')->all())->toBe([1, 2])
        ->and(Subscription::query()->where('user_id', $owner->id)->value('ends_at')->toDateString())->toBe(now()->addDays(60)->toDateString());
});
