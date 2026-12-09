<?php

use App\Enums\RentalMode;
use App\Enums\RentalStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Commission;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Rental;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Cache::flush();
});

test('admin dashboard counts properties by derived display status', function () {
    $landlord = userWithRole('landlord');
    $free = Property::factory()->ownedBy($landlord)->create();
    PropertyUnit::factory()->create(['property_id' => $free->id, 'rental_mode' => RentalMode::WholeUnit]);
    $rented = Property::factory()->ownedBy($landlord)->create();
    $rentedUnit = PropertyUnit::factory()->create(['property_id' => $rented->id, 'rental_mode' => RentalMode::WholeUnit]);
    Rental::factory()->create([
        'property_id' => $rented->id, 'unit_id' => $rentedUnit->id, 'rentable_type' => 'unit',
        'rentable_id' => $rentedUnit->id, 'status' => RentalStatus::Active,
    ]);
    Property::factory()->ownedBy($landlord)->pending()->create();
    Property::factory()->ownedBy($landlord)->rejected()->create();
    Property::factory()->ownedBy($landlord)->pending()->archived()->create();

    Sanctum::actingAs(staffWithPermissions(['dashboard.view']));

    $response = $this->getJson('/api/v1/admin/dashboard')->assertOk();

    $expected = ['available' => 0, 'rented' => 0, 'pending' => 0, 'rejected' => 0, 'inactive' => 0];
    foreach (Property::all() as $property) {
        $expected[$property->display_status]++;
    }

    // Every derived status is represented, and the aggregate matches the per-property accessor.
    expect($expected['rented'])->toBe(1)->and($expected['pending'])->toBe(1)->and($expected['rejected'])->toBe(1)
        ->and($expected['inactive'])->toBe(1)->and($expected['available'])->toBeGreaterThanOrEqual(1)
        ->and($response->json('data.properties.by_display_status'))->toBe($expected)
        ->and($response->json('data.properties.total'))->toBe(Property::count())
        ->and($response->json('data.users.owners'))->toBe(1);
});

test('admin dashboard shows revenue only with dashboard.financial and recent activity only with audit_logs.view', function () {
    Commission::factory()->create(['status' => 'collected', 'amount' => '150.000', 'currency_code' => 'EGP']);
    $actor = userWithRole('platform_owner');
    AuditLog::query()->create([
        'actor_id' => $actor->id, 'action' => 'property.approved', 'auditable_type' => 'property',
        'auditable_id' => '7', 'ip_address' => '10.0.0.1', 'new_values' => ['approval_status' => 'approved'],
    ]);

    Sanctum::actingAs(staffWithPermissions(['dashboard.view']));
    $this->getJson('/api/v1/admin/dashboard')->assertOk()
        ->assertJsonMissingPath('data.revenue')
        ->assertJsonMissingPath('data.warnings')
        ->assertJsonMissingPath('data.recent_activity');

    Sanctum::actingAs(staffWithPermissions(['dashboard.view', 'dashboard.financial', 'audit_logs.view']));
    $response = $this->getJson('/api/v1/admin/dashboard')->assertOk()
        ->assertJsonPath('data.revenue.by_currency.0.currency', 'EGP')
        ->assertJsonPath('data.revenue.by_currency.0.count', 1)
        ->assertJsonPath('data.warnings', ['commission_settings_unset'])
        ->assertJsonPath('data.recent_activity.0.action', 'property.approved')
        ->assertJsonPath('data.recent_activity.0.actor.id', $actor->id)
        ->assertJsonMissingPath('data.recent_activity.0.ip_address')
        ->assertJsonMissingPath('data.recent_activity.0.new_values');

    expect((float) $response->json('data.revenue.by_currency.0.collected'))->toBe(150.0);
});

test('admin dashboard and growth need dashboard.view', function () {
    Sanctum::actingAs(staffWithPermissions(['users.view']));

    $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
    $this->getJson('/api/v1/admin/dashboard/growth')->assertForbidden();
});

test('growth counts new students, owners, properties and bookings per day, week and month', function () {
    $this->travelTo(now()->setDate(2026, 11, 2)->setTime(10, 0));
    userWithRole('tenant');
    userWithRole('landlord');
    $this->travelTo(now()->setDate(2026, 11, 4)->setTime(23, 30));
    userWithRole('tenant');
    $this->travelTo(now()->setDate(2026, 11, 10)->setTime(8, 0));
    Booking::factory()->create();
    $this->travelTo(now()->setDate(2026, 12, 1)->setTime(9, 0));
    userWithRole('tenant');
    $this->travelBack();

    Sanctum::actingAs(staffWithPermissions(['dashboard.view']));
    $query = '/api/v1/admin/dashboard/growth?filter[from]=2026-11-01&filter[to]=2026-12-05';

    $days = $this->getJson($query)->assertOk()
        ->assertJsonPath('data.interval', 'day')
        ->assertJsonPath('data.from', '2026-11-01')
        ->assertJsonPath('data.to', '2026-12-05')
        ->json('data.series');
    expect($days)->toHaveCount(35)
        ->and($days[1])->toBe(['period' => '2026-11-02', 'students' => 1, 'owners' => 1, 'properties' => 0, 'bookings' => 0])
        ->and($days[3]['students'])->toBe(1)
        ->and($days[9])->toBe(['period' => '2026-11-10', 'students' => 0, 'owners' => 0, 'properties' => 1, 'bookings' => 1]);

    $weeks = $this->getJson($query.'&interval=week')->assertOk()->json('data.series');
    expect($weeks[0]['period'])->toBe('2026-10-26')
        ->and($weeks[1])->toBe(['period' => '2026-11-02', 'students' => 2, 'owners' => 1, 'properties' => 0, 'bookings' => 0]);

    $months = $this->getJson($query.'&interval=month')->assertOk()->json('data.series');
    expect($months)->toBe([
        ['period' => '2026-11-01', 'students' => 2, 'owners' => 1, 'properties' => 1, 'bookings' => 1],
        ['period' => '2026-12-01', 'students' => 1, 'owners' => 0, 'properties' => 0, 'bookings' => 0],
    ]);
});

test('growth defaults to the last 30 days and rejects bad input', function () {
    Sanctum::actingAs(staffWithPermissions(['dashboard.view']));

    $response = $this->getJson('/api/v1/admin/dashboard/growth')->assertOk();
    expect($response->json('data.series'))->toHaveCount(30)
        ->and($response->json('data.to'))->toBe(now('UTC')->toDateString());

    $this->getJson('/api/v1/admin/dashboard/growth?filter[status]=x')->assertUnprocessable()->assertJsonValidationErrors('filter');
    $this->getJson('/api/v1/admin/dashboard/growth?interval=year')->assertUnprocessable()->assertJsonValidationErrors('interval');
    $this->getJson('/api/v1/admin/dashboard/growth?filter[from]=2026-12-05&filter[to]=2026-12-01')->assertUnprocessable();
    $this->getJson('/api/v1/admin/dashboard/growth?filter[from]=2024-01-01&filter[to]=2026-01-01')->assertUnprocessable()->assertJsonValidationErrors('filter.from');
    $this->getJson('/api/v1/admin/dashboard/growth?filter[from]=2024-01-01&filter[to]=2026-01-01&interval=month')->assertOk();
});
