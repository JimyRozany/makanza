<?php

use App\Models\Commission;
use App\Models\Coupon;
use App\Models\Currency;
use App\Models\Rental;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'minor_unit' => 2, 'is_active' => true]);
});

function dueCommissionFor(User $student, string $amount = '250.000'): Commission
{
    $rental = Rental::factory()->create(['student_id' => $student->id]);

    return Commission::factory()->create(['rental_id' => $rental->id, 'amount' => $amount]);
}

function makeCoupon(array $attrs = []): Coupon
{
    $c = new Coupon(array_merge(['code' => 'SAVE10', 'discount_type' => 'percent', 'value' => '10'], $attrs));
    $c->forceFill(['status' => $attrs['status'] ?? 'active', 'source' => $attrs['source'] ?? 'manual', 'issued_to_user_id' => $attrs['issued_to_user_id'] ?? null])->save();

    return $c;
}

test('admins create coupons with validated terms; terms lock after use', function () {
    Sanctum::actingAs(staffWithPermissions(['coupons.manage']));
    $this->postJson('/api/v1/admin/coupons', ['code' => 'big', 'discount_type' => 'percent', 'value' => 150])->assertUnprocessable()->assertJsonValidationErrors('value');
    $this->postJson('/api/v1/admin/coupons', ['code' => 'flat', 'discount_type' => 'fixed', 'value' => 50])->assertUnprocessable()->assertJsonValidationErrors('currency_code');
    $id = $this->postJson('/api/v1/admin/coupons', ['code' => 'welcome-50', 'discount_type' => 'fixed', 'value' => 50, 'currency_code' => 'EGP', 'max_redemptions' => 10])
        ->assertCreated()->assertJsonPath('data.code', 'WELCOME-50')->assertJsonPath('data.target', 'commission')->json('data.id');
    $this->postJson('/api/v1/admin/coupons', ['code' => 'WELCOME-50', 'discount_type' => 'percent', 'value' => 5])->assertUnprocessable()->assertJsonValidationErrors('code');

    Coupon::query()->whereKey($id)->update(['redemptions_count' => 1]);
    $this->patchJson("/api/v1/admin/coupons/{$id}", ['value' => 60])->assertUnprocessable()->assertJsonPath('code', 'coupon_locked');
    $this->patchJson("/api/v1/admin/coupons/{$id}", ['max_redemptions' => 20])->assertOk()->assertJsonPath('data.max_redemptions', 20);
    $this->postJson("/api/v1/admin/coupons/{$id}/disable")->assertOk()->assertJsonPath('data.status', 'disabled');
});

test('a student discounts a due commission once; the redemption is recorded', function () {
    $student = userWithRole('tenant');
    $commission = dueCommissionFor($student);
    $coupon = makeCoupon();
    Sanctum::actingAs($student);

    $this->postJson('/api/v1/tenant/coupons/redeem', ['code' => 'save10', 'commission_id' => $commission->id])->assertOk()
        ->assertJsonPath('data.amount.amount', '225.000')->assertJsonPath('data.discount.amount', '25.000')->assertJsonPath('data.coupon_code', 'SAVE10');
    expect($coupon->refresh()->redemptions_count)->toBe(1);

    makeCoupon(['code' => 'OTHER']);
    $this->postJson('/api/v1/tenant/coupons/redeem', ['code' => 'OTHER', 'commission_id' => $commission->id])->assertStatus(409)->assertJsonPath('code', 'coupon_already_applied');
    $this->getJson('/api/v1/tenant/commissions')->assertOk()->assertJsonPath('data.0.coupon_code', 'SAVE10');
});

test('scenario 28: expired, disabled, exhausted, other user\'s and wrong-currency coupons are invalid', function () {
    $student = userWithRole('tenant');
    $other = userWithRole('tenant');
    Sanctum::actingAs($student);
    $commission = dueCommissionFor($student);
    makeCoupon(['code' => 'EXPIRED', 'valid_until' => now()->subDay()]);
    makeCoupon(['code' => 'LATER', 'valid_from' => now()->addDay()]);
    makeCoupon(['code' => 'OFF', 'status' => 'disabled']);
    makeCoupon(['code' => 'GONE', 'max_redemptions' => 1])->forceFill(['redemptions_count' => 1])->save();
    makeCoupon(['code' => 'THEIRS', 'source' => 'referral', 'issued_to_user_id' => $other->id]);
    makeCoupon(['code' => 'USD5', 'discount_type' => 'fixed', 'value' => '5', 'currency_code' => 'USD']);

    foreach (['EXPIRED', 'LATER', 'OFF', 'GONE', 'THEIRS', 'USD5', 'NOPE'] as $code) {
        $this->postJson('/api/v1/tenant/coupons/redeem', ['code' => $code, 'commission_id' => $commission->id])
            ->assertUnprocessable()->assertJsonPath('code', 'coupon_invalid');
    }
    expect($commission->refresh()->coupon_id)->toBeNull();

    $theirs = dueCommissionFor($other);
    $this->postJson('/api/v1/tenant/coupons/redeem', ['code' => 'SAVE10', 'commission_id' => $theirs->id])->assertNotFound();
});

test('limits hold across students: a single-use coupon is used once, per-user limit counts per student', function () {
    $a = userWithRole('tenant');
    $b = userWithRole('tenant');
    makeCoupon(['code' => 'ONCE', 'max_redemptions' => 1]);
    makeCoupon(['code' => 'EACH', 'per_user_limit' => 1, 'discount_type' => 'fixed', 'value' => '400', 'currency_code' => dueCommissionFor($a)->currency_code]);

    Sanctum::actingAs($a);
    $first = dueCommissionFor($a);
    $second = dueCommissionFor($a);
    $this->postJson('/api/v1/tenant/coupons/redeem', ['code' => 'ONCE', 'commission_id' => $first->id])->assertOk();
    $this->postJson('/api/v1/tenant/coupons/redeem', ['code' => 'EACH', 'commission_id' => $second->id])->assertOk()
        ->assertJsonPath('data.amount.amount', '0.000')->assertJsonPath('data.discount.amount', '250.000');

    Sanctum::actingAs($b);
    $mine = dueCommissionFor($b);
    $this->postJson('/api/v1/tenant/coupons/redeem', ['code' => 'ONCE', 'commission_id' => $mine->id])->assertUnprocessable()->assertJsonPath('code', 'coupon_invalid');
    $this->postJson('/api/v1/tenant/coupons/redeem', ['code' => 'EACH', 'commission_id' => $mine->id])->assertOk();
});
