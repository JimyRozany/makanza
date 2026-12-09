<?php

use App\Enums\RentPaymentStatus;
use App\Models\Currency;
use App\Models\Rental;
use App\Models\RentPayment;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('each report needs its own analytics permission', function () {
    Sanctum::actingAs(staffWithPermissions(['analytics.financial']));

    $this->getJson('/api/v1/admin/analytics/financial')->assertOk()->assertJsonPath('data.report', 'financial');
    $this->getJson('/api/v1/admin/analytics/users')->assertForbidden();

    Sanctum::actingAs(staffWithPermissions(['dashboard.view']));
    $this->getJson('/api/v1/admin/analytics/financial')->assertForbidden();

    Sanctum::actingAs(userWithRole('landlord'));
    $this->getJson('/api/v1/admin/analytics/properties')->assertForbidden();
});

test('the users report counts signups per role and period', function () {
    $this->travelTo(now()->setDate(2026, 6, 10));
    userWithRole('tenant');
    userWithRole('tenant');
    userWithRole('landlord');
    $this->travelTo(now()->setDate(2026, 6, 20));
    Sanctum::actingAs(staffWithPermissions(['analytics.users']));

    $response = $this->getJson('/api/v1/admin/analytics/users?filter[from]=2026-06-01&filter[to]=2026-06-30&interval=week')->assertOk();

    expect($response->json('data.new_in_range'))->toBe(['tenant' => 2, 'landlord' => 1])
        ->and($response->json('data.totals.tenant'))->toBe(2)
        ->and(collect($response->json('data.series'))->firstWhere('period', '2026-06-08'))->toBe(['period' => '2026-06-08', 'tenant' => 2, 'landlord' => 1]);

    $this->getJson('/api/v1/admin/analytics/users?filter[role]=landlord&filter[from]=2026-06-01&filter[to]=2026-06-30')
        ->assertOk()->assertJsonPath('data.new_in_range', ['landlord' => 1]);
});

test('financial totals stay per currency', function () {
    Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'minor_unit' => 2, 'is_active' => true]);
    $egp = Rental::factory()->create(['currency_code' => 'EGP']);
    $usd = Rental::factory()->create(['currency_code' => 'USD']);
    RentPayment::factory()->for($egp)->create(['amount' => '5000.000', 'status' => RentPaymentStatus::Paid, 'paid_at' => now(), 'due_date' => now()->toDateString()]);
    RentPayment::factory()->for($usd)->create(['amount' => '100.500', 'status' => RentPaymentStatus::Overdue, 'due_date' => now()->toDateString()]);
    Sanctum::actingAs(staffWithPermissions(['analytics.financial']));

    $rows = collect($this->getJson('/api/v1/admin/analytics/financial')->assertOk()->json('data.by_currency'))->keyBy('currency');

    expect($rows['EGP']['rent']['paid'])->toBe('5000.000')
        ->and($rows['EGP']['rent']['overdue'])->toBe('0.000')
        ->and($rows['USD']['rent']['overdue'])->toBe('100.500')
        ->and($rows['USD']['rent']['paid'])->toBe('0.000');

    $this->getJson('/api/v1/admin/analytics/financial?filter[currency]=USD')
        ->assertOk()->assertJsonCount(1, 'data.by_currency')->assertJsonPath('data.by_currency.0.currency', 'USD');
});

test('unknown filters, bad intervals and too-long ranges are rejected', function () {
    Sanctum::actingAs(staffWithPermissions(['analytics.users', 'analytics.properties']));

    $this->getJson('/api/v1/admin/analytics/users?filter[location_id]=1')->assertUnprocessable();
    $this->getJson('/api/v1/admin/analytics/properties?interval=year')->assertUnprocessable();
    $this->getJson('/api/v1/admin/analytics/properties?filter[from]=2024-01-01&filter[to]=2026-01-01')->assertUnprocessable();
    $this->getJson('/api/v1/admin/analytics/properties?filter[location_id]=abc')->assertUnprocessable();
    $this->getJson('/api/v1/admin/analytics/nothing')->assertNotFound();
});
