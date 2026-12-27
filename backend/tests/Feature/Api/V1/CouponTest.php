<?php

use App\Models\Coupon;
use App\Models\Currency;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'minor_unit' => 2, 'is_active' => true]);
});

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

test('coupon redemption against commissions is gone (D89); coupons come back as subscription discounts in R8 (D91)', function () {
    $student = userWithRole('tenant');
    makeCoupon();
    Sanctum::actingAs($student);

    $this->postJson('/api/v1/tenant/coupons/redeem', ['code' => 'SAVE10', 'commission_id' => 1])->assertNotFound();
    $this->getJson('/api/v1/tenant/commissions')->assertNotFound();
    expect(Coupon::query()->where('code', 'SAVE10')->value('redemptions_count'))->toBe(0);
});
