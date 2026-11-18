<?php

use App\Enums\RecordStatus;
use App\Enums\UserStatus;
use App\Models\Property;
use App\Models\PropertyUnit;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->landlordA = userWithRole('landlord');
    $this->landlordB = userWithRole('landlord');
    $this->propertyA = Property::factory()->ownedBy($this->landlordA)->create(['title' => 'A property']);
    $this->unitA = PropertyUnit::factory()->create(['property_id' => $this->propertyA->id, 'name' => 'A1']);
});

/** Scenario 1 (docs/ROLES_AND_PERMISSIONS.md §6): landlord B cannot touch landlord A's property. */
test('scenario 1: landlord B gets 404 on every operation against landlord A property and nothing changes', function () {
    Sanctum::actingAs($this->landlordB);
    $base = "/api/v1/landlord/properties/{$this->propertyA->id}";

    $this->getJson($base)->assertNotFound()->assertJsonPath('code', 'not_found');
    $this->putJson($base, ['title' => 'Hijacked'])->assertNotFound();
    $this->patchJson($base, ['title' => 'Hijacked'])->assertNotFound();
    $this->deleteJson($base)->assertNotFound();
    $this->postJson("{$base}/restore")->assertNotFound();
    $this->getJson("{$base}/units")->assertNotFound();
    $this->postJson("{$base}/units", ['name' => 'Injected'])->assertNotFound();

    $property = $this->propertyA->fresh();
    expect($property->title)->toBe('A property')
        ->and($property->status)->toBe(RecordStatus::Active)
        ->and($property->units()->count())->toBe(1);
});

test('scenario 1: landlord B gets 404 on every operation against landlord A unit and nothing changes', function () {
    Sanctum::actingAs($this->landlordB);
    $base = "/api/v1/landlord/units/{$this->unitA->id}";

    $this->getJson($base)->assertNotFound();
    $this->putJson($base, ['name' => 'Hijacked'])->assertNotFound();
    $this->patchJson($base, ['bedrooms' => 9])->assertNotFound();
    $this->deleteJson($base)->assertNotFound();
    $this->postJson("{$base}/restore")->assertNotFound();

    $unit = $this->unitA->fresh();
    expect($unit->name)->toBe('A1')->and($unit->status)->toBe(RecordStatus::Active);
});

test('landlord B list never contains landlord A records', function () {
    $own = Property::factory()->ownedBy($this->landlordB)->create(['title' => 'B property']);
    Sanctum::actingAs($this->landlordB);

    $ids = collect($this->getJson('/api/v1/landlord/properties')->assertOk()->json('data'))->pluck('id')->all();
    expect($ids)->toBe([$own->id]);

    // filters cannot be used to reach another landlord's records either
    $this->getJson('/api/v1/landlord/properties?filter[q]=A property')->assertOk()->assertJsonCount(0, 'data');
});

test('a landlord cannot create a property for someone else by sending landlord_id', function () {
    Sanctum::actingAs($this->landlordB);

    $this->postJson('/api/v1/landlord/properties', [
        'property_type_id' => $this->propertyA->property_type_id,
        'location_id' => $this->propertyA->location_id,
        'title' => 'Mine really', 'address_line' => '1 Street',
        'landlord_id' => $this->landlordA->id,
    ])->assertCreated();

    expect(Property::where('title', 'Mine really')->first()->landlord_id)->toBe($this->landlordB->id);
});

test('a suspended landlord gets 403 account_suspended, not 404, on id routes', function () {
    $this->landlordA->forceFill(['status' => UserStatus::Suspended])->save();
    Sanctum::actingAs($this->landlordA);

    $this->getJson("/api/v1/landlord/properties/{$this->propertyA->id}")
        ->assertStatus(403)->assertJsonPath('code', 'account_suspended');
});

test('the owner can access their own property and unit', function () {
    Sanctum::actingAs($this->landlordA);

    $this->getJson("/api/v1/landlord/properties/{$this->propertyA->id}")->assertOk();
    $this->getJson("/api/v1/landlord/units/{$this->unitA->id}")->assertOk();
});

test('guests get 401 and tenants and platform owners get 403 on landlord endpoints', function () {
    $urls = ['/api/v1/landlord/properties', "/api/v1/landlord/properties/{$this->propertyA->id}", "/api/v1/landlord/units/{$this->unitA->id}"];

    foreach ($urls as $url) {
        $this->getJson($url)->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
    }

    foreach (['tenant', 'platform_owner'] as $role) {
        Sanctum::actingAs(userWithRole($role));
        foreach ($urls as $url) {
            $this->getJson($url)->assertStatus(403)->assertJsonPath('code', 'forbidden');
        }
        $this->postJson('/api/v1/landlord/properties', [])->assertStatus(403);
        $this->deleteJson($urls[1])->assertStatus(403);
    }
    expect($this->propertyA->fresh()->status)->toBe(RecordStatus::Active);
});

test('the property policy allows owner landlords and permissioned staff but denies other owners', function () {
    expect(Gate::forUser($this->landlordA)->allows('manage', $this->propertyA))->toBeTrue()
        ->and(Gate::forUser($this->landlordA)->allows('manage', $this->unitA))->toBeTrue()
        ->and(Gate::forUser($this->landlordB)->denies('manage', $this->propertyA))->toBeTrue()
        ->and(Gate::forUser($this->landlordB)->denies('manage', $this->unitA))->toBeTrue()
        // owning a row is not enough without the landlord role
        ->and(Gate::forUser(userWithRole('tenant'))->denies('manage', $this->propertyA))->toBeTrue();

    $propertyManager = staffWithPermissions(['properties.manage']);
    expect(Gate::forUser($propertyManager)->allows('manage', $this->propertyA))->toBeTrue()
        ->and(Gate::forUser($propertyManager)->allows('manage', $this->unitA))->toBeTrue();

    $tenantOwner = userWithRole('tenant');
    $odd = Property::factory()->ownedBy($tenantOwner)->create();
    expect(Gate::forUser($tenantOwner)->denies('manage', $odd))->toBeTrue();
});

test('admin property access is permission gated for reads and writes', function () {
    $otherProperty = Property::factory()->ownedBy($this->landlordB)->create(['title' => 'B property']);

    $this->getJson('/api/v1/admin/properties')->assertStatus(401);

    foreach (['tenant', 'landlord'] as $role) {
        Sanctum::actingAs(userWithRole($role));
        $this->getJson('/api/v1/admin/properties')->assertStatus(403);
    }

    Sanctum::actingAs(staffWithPermissions(['dashboard.view']));
    $this->getJson('/api/v1/admin/properties')->assertStatus(403);

    foreach ([userWithRole('platform_owner'), staffWithPermissions(['properties.view_all'])] as $viewer) {
        Sanctum::actingAs($viewer);
        $this->getJson('/api/v1/admin/properties')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.landlord.id', $this->landlordB->id);
        $this->getJson("/api/v1/admin/properties/{$this->propertyA->id}")
            ->assertOk()->assertJsonPath('data.units.0.name', 'A1')->assertJsonPath('data.landlord.id', $this->landlordA->id);
        $this->getJson("/api/v1/admin/properties?filter[landlord_id]={$this->landlordA->id}")->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/properties?filter[status]=archived')->assertJsonCount(0, 'data');
    }

    // Read-only staff do not gain write access from properties.view_all.
    $this->postJson('/api/v1/admin/properties', ['title' => 'x'])->assertForbidden();
    $this->deleteJson("/api/v1/admin/properties/{$this->propertyA->id}")->assertForbidden();
    expect($this->propertyA->fresh()->title)->toBe('A property');

    // A staff account with only properties.manage can write properties, but has no read-all permission.
    $manager = staffWithPermissions(['properties.manage']);
    Sanctum::actingAs($manager);
    $this->patchJson("/api/v1/admin/properties/{$this->propertyA->id}", ['title' => 'Admin updated'])
        ->assertOk()->assertJsonPath('data.title', 'Admin updated');

    $this->postJson('/api/v1/admin/properties', [
        'landlord_id' => $this->landlordA->id,
        'property_type_id' => $this->propertyA->property_type_id,
        'location_id' => $this->propertyA->location_id,
        'title' => 'Admin created',
        'address_line' => '2 Admin Street',
    ])->assertCreated()->assertJsonPath('data.approval_status', 'approved');

    $this->deleteJson("/api/v1/admin/properties/{$this->propertyA->id}")->assertNoContent();
    expect($this->propertyA->fresh()->status)->toBe(RecordStatus::Archived);
});
