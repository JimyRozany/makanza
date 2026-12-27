<?php

use App\Enums\RentalStatus;
use App\Models\Coupon;
use App\Models\Currency;
use App\Models\Referral;
use App\Models\Rental;
use App\Models\Setting;
use App\Models\User;
use App\Services\RentalService;
use App\Support\SettingsRegistry;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    // Stage R D91: referrals are paused by default; these tests cover the machinery for when they resume.
    Setting::query()->create(['key' => 'referral.enabled', 'value' => true]);
});

function referralCodeOf(User $user): string
{
    Sanctum::actingAs($user);

    return test()->getJson('/api/v1/me/referral')->assertOk()->json('data.code');
}

function registerStudent(array $extra = []): array
{
    auth()->forgetGuards();
    auth()->shouldUse('web');

    return test()->postJson('/api/v1/register', array_merge([
        'name' => 'New Student', 'email' => fake()->unique()->safeEmail(), 'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'role' => 'tenant',
    ], $extra))->assertCreated()->json();
}

function startRentalFor(User $student): Rental
{
    $rental = Rental::factory()->create(['student_id' => $student->id, 'status' => RentalStatus::Upcoming]);

    return app(RentalService::class)->activate($rental, null, true);
}

test('while referrals are paused (the default) a sign-up code is refused and rentals qualify nothing (D91)', function () {
    $referrer = userWithRole('tenant');
    $code = referralCodeOf($referrer);
    $pending = User::find(registerStudent(['referral_code' => $code])['data']['id']);
    Setting::query()->whereKey('referral.enabled')->delete();

    auth()->forgetGuards();
    auth()->shouldUse('web');
    $this->postJson('/api/v1/register', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'role' => 'tenant', 'referral_code' => $code])
        ->assertUnprocessable()->assertJsonPath('code', 'referrals_paused');
    expect(User::query()->where('email', 'x@example.test')->exists())->toBeFalse();
    registerStudent(['referral_code' => '']);

    startRentalFor($pending);
    expect(Referral::query()->where('referred_user_id', $pending->id)->value('status'))->toBe('pending');
});

test('codes are stable; sign-up with a code creates a pending referral; bad codes are refused', function () {
    $referrer = userWithRole('tenant');
    $code = referralCodeOf($referrer);
    expect(referralCodeOf($referrer))->toBe($code)->and($code)->toMatch('/^[A-Z0-9]{8}$/');

    $res = registerStudent(['referral_code' => strtolower($code)]);
    expect(Referral::query()->where('referred_user_id', $res['data']['id'])->value('status'))->toBe('pending');

    auth()->forgetGuards();
    auth()->shouldUse('web');
    $this->postJson('/api/v1/register', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'role' => 'tenant', 'referral_code' => 'NOPE0000'])
        ->assertUnprocessable()->assertJsonValidationErrors('referral_code');
    $this->postJson('/api/v1/register', ['name' => 'Y', 'email' => 'y@example.test', 'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'role' => 'landlord', 'referral_code' => $code])
        ->assertUnprocessable()->assertJsonValidationErrors('referral_code');
});

test('scenario 28: a self-referral (same phone as the code owner) is rejected and never rewarded', function () {
    $referrer = userWithRole('tenant');
    $referrer->forceFill(['phone' => '+20 100 000 0000'])->save();
    $code = referralCodeOf($referrer);
    $res = registerStudent(['referral_code' => $code, 'phone' => '+201000000000']);
    $referral = Referral::query()->where('referred_user_id', $res['data']['id'])->first();
    expect($referral->status)->toBe('rejected')->and($referral->rejection_reason)->toBe('self_referral');

    foreach (['referral.reward_type' => 'percent', 'referral.reward_value' => '50'] as $k => $v) {
        Setting::query()->create(['key' => $k, 'value' => $v]);
    }
    startRentalFor(User::find($res['data']['id']));
    expect($referral->refresh()->status)->toBe('rejected')->and(Coupon::query()->count())->toBe(0);
});

test('the first rental start qualifies the referral and issues one single-use reward coupon to the referrer', function () {
    foreach (['referral.reward_type' => 'percent', 'referral.reward_value' => '50', 'referral.reward_valid_days' => 30] as $k => $v) {
        Setting::query()->create(['key' => $k, 'value' => $v]);
    }
    $referrer = userWithRole('tenant');
    $res = registerStudent(['referral_code' => referralCodeOf($referrer)]);
    $student = User::find($res['data']['id']);

    startRentalFor($student);
    $referral = Referral::query()->where('referred_user_id', $student->id)->first();
    expect($referral->status)->toBe('rewarded');
    $coupon = $referral->rewardCoupon;
    expect($coupon->issued_to_user_id)->toBe($referrer->id)->and($coupon->source)->toBe('referral')->and($coupon->max_redemptions)->toBe(1)
        ->and($coupon->valid_until->isFuture())->toBeTrue();

    startRentalFor($student);
    expect(Coupon::query()->count())->toBe(1);

    Sanctum::actingAs($referrer);
    $this->getJson('/api/v1/me/referral')->assertOk()->assertJsonPath('data.counts.rewarded', 1)->assertJsonPath('data.rewards.0.code', $coupon->code);
});

test('without reward settings it only qualifies; qualify_on rental_created ignores rental starts', function () {
    $referrer = userWithRole('tenant');
    $a = User::find(registerStudent(['referral_code' => referralCodeOf($referrer)])['data']['id']);
    startRentalFor($a);
    expect(Referral::query()->where('referred_user_id', $a->id)->value('status'))->toBe('qualified');

    Setting::query()->create(['key' => 'referral.qualify_on', 'value' => 'rental_created']);
    $b = User::find(registerStudent(['referral_code' => referralCodeOf($referrer)])['data']['id']);
    startRentalFor($b);
    expect(Referral::query()->where('referred_user_id', $b->id)->value('status'))->toBe('pending');
});

test('admin referral list needs referrals.view', function () {
    $referrer = userWithRole('tenant');
    registerStudent(['referral_code' => referralCodeOf($referrer)]);
    Sanctum::actingAs(staffWithPermissions(['coupons.manage']));
    $this->getJson('/api/v1/admin/referrals')->assertForbidden();
    Sanctum::actingAs(staffWithPermissions(['referrals.view']));
    $this->getJson('/api/v1/admin/referrals?filter[status]=pending')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.referrer.id', $referrer->id);
});

test('referral rules are edited through the general settings API', function () {
    Sanctum::actingAs(staffWithPermissions(['settings.manage']));
    $this->getJson('/api/v1/admin/settings?group=referral')->assertOk()->assertJsonCount(6, 'data');
    $this->putJson('/api/v1/admin/settings', ['settings' => ['referral.reward_type' => 'fixed', 'referral.reward_value' => '75', 'referral.reward_currency' => 'EGP']])->assertOk();
    expect(app(SettingsRegistry::class)->value('referral.reward_type'))->toBe('fixed');
    $this->putJson('/api/v1/admin/settings', ['settings' => ['referral.qualify_on' => 'rental_ended']])->assertUnprocessable();
});
