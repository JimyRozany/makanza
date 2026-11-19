<?php

use App\Enums\LocationType;
use App\Models\Amenity;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\Location;
use App\Models\PropertyType;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

dataset('admin catalog endpoints', [
    'locations' => ['/api/v1/admin/locations', ['type' => 'country', 'name' => 'Egypt']],
    'property types' => ['/api/v1/admin/property-types', ['key' => 'loft', 'name' => 'Loft']],
    'amenities' => ['/api/v1/admin/amenities', ['key' => 'sauna', 'name' => 'Sauna']],
    'currencies' => ['/api/v1/admin/currencies', ['code' => 'KWD', 'name' => 'Kuwaiti Dinar', 'symbol' => 'KD', 'minor_unit' => 3]],
]);

test('guests get 401 and non-admin roles get 403 on admin catalog endpoints', function (string $url, array $payload) {
    $this->postJson($url, $payload)->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
    $this->getJson($url)->assertStatus(401);

    foreach (['tenant', 'landlord'] as $role) {
        Sanctum::actingAs(userWithRole($role));
        $this->getJson($url)->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->postJson($url, $payload)->assertStatus(403);
    }
})->with('admin catalog endpoints');

test('platform owner can create every catalog resource', function (string $url, array $payload) {
    Sanctum::actingAs(userWithRole('platform_owner'));

    $this->postJson($url, $payload)->assertCreated()->assertJsonStructure(['data' => ['is_active', 'created_at']]);
})->with('admin catalog endpoints');

test('creation of every catalog resource writes an audit entry', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));

    $this->postJson('/api/v1/admin/locations', ['type' => 'country', 'name' => 'Egypt'])->assertCreated();
    $this->postJson('/api/v1/admin/property-types', ['key' => 'loft', 'name' => 'Loft'])->assertCreated();
    $this->postJson('/api/v1/admin/amenities', ['key' => 'sauna', 'name' => 'Sauna'])->assertCreated();
    $this->postJson('/api/v1/admin/currencies', [
        'code' => 'KWD', 'name' => 'Kuwaiti Dinar', 'symbol' => 'KD', 'minor_unit' => 3,
    ])->assertCreated();

    expect(AuditLog::query()->orderBy('action')->pluck('action')->all())->toBe([
        'amenity.created', 'currency.created', 'location.created', 'property_type.created',
    ]);
});

test('a role with only one catalog permission cannot manage the others', function () {
    Sanctum::actingAs(staffWithPermissions(['locations.manage']));

    $this->postJson('/api/v1/admin/locations', ['type' => 'country', 'name' => 'Egypt'])->assertCreated();
    $this->postJson('/api/v1/admin/amenities', ['key' => 'sauna', 'name' => 'Sauna'])->assertStatus(403);
    $this->postJson('/api/v1/admin/property-types', ['key' => 'loft', 'name' => 'Loft'])->assertStatus(403);
    $this->postJson('/api/v1/admin/currencies', ['code' => 'KWD', 'name' => 'Dinar', 'symbol' => 'KD', 'minor_unit' => 3])->assertStatus(403);
});

test('catalog resources cannot be deleted through the API', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));
    $location = Location::factory()->create();

    $this->deleteJson("/api/v1/admin/locations/{$location->id}")->assertStatus(405);
    expect(Location::count())->toBe(1);
});

test('location slug is generated from the name when omitted', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));

    $this->postJson('/api/v1/admin/locations', ['type' => 'country', 'name' => 'New Cairo'])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'new-cairo');
});

test('arabic names get a transliterated slug and unsluggable names require an explicit one', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));

    $this->postJson('/api/v1/admin/locations', ['type' => 'country', 'name' => 'مصر'])
        ->assertCreated()->assertJsonPath('data.slug', 'msr');

    $this->postJson('/api/v1/admin/locations', ['type' => 'country', 'name' => '***'])
        ->assertStatus(422)->assertJsonValidationErrors(['slug']);

    $this->postJson('/api/v1/admin/locations', ['type' => 'country', 'name' => '***', 'slug' => 'egypt'])
        ->assertCreated();
});

test('location hierarchy rules are enforced', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));
    $country = Location::factory()->create(['slug' => 'egypt']);
    $district = Location::factory()->ofType(LocationType::District, $country)->create(['slug' => 'maadi']);

    // child must be deeper than parent
    $this->postJson('/api/v1/admin/locations', ['parent_id' => $district->id, 'type' => 'city', 'name' => 'Bad'])
        ->assertStatus(422)->assertJsonValidationErrors(['type']);
    $this->postJson('/api/v1/admin/locations', ['parent_id' => $country->id, 'type' => 'country', 'name' => 'Bad'])
        ->assertStatus(422)->assertJsonValidationErrors(['type']);

    // skipping levels is allowed
    $this->postJson('/api/v1/admin/locations', ['parent_id' => $country->id, 'type' => 'neighborhood', 'name' => 'Skip'])
        ->assertCreated();

    // an existing child blocks a type change that would break the hierarchy
    $this->putJson("/api/v1/admin/locations/{$country->id}", ['type' => 'neighborhood'])
        ->assertStatus(422)->assertJsonValidationErrors(['type']);

    // a location cannot become its own parent
    $this->patchJson("/api/v1/admin/locations/{$district->id}", ['parent_id' => $district->id])
        ->assertStatus(422);
});

test('location slugs must be unique among siblings only', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));
    $country = Location::factory()->create(['slug' => 'egypt']);
    $other = Location::factory()->create(['slug' => 'other']);
    Location::factory()->ofType(LocationType::City, $country)->create(['slug' => 'cairo']);

    // duplicate at root level (MySQL's unique index would not catch NULL parents)
    $this->postJson('/api/v1/admin/locations', ['type' => 'country', 'name' => 'Dup', 'slug' => 'egypt'])
        ->assertStatus(422)->assertJsonValidationErrors(['slug']);

    // duplicate under the same parent
    $this->postJson('/api/v1/admin/locations', ['parent_id' => $country->id, 'type' => 'city', 'name' => 'Dup', 'slug' => 'cairo'])
        ->assertStatus(422)->assertJsonValidationErrors(['slug']);

    // same slug under a different parent is fine
    $this->postJson('/api/v1/admin/locations', ['parent_id' => $other->id, 'type' => 'city', 'name' => 'Cairo', 'slug' => 'cairo'])
        ->assertCreated();
});

test('coordinates must be valid and provided together', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));
    $base = ['type' => 'country', 'name' => 'X', 'slug' => 'x'];

    $this->postJson('/api/v1/admin/locations', $base + ['latitude' => 10])->assertStatus(422)->assertJsonValidationErrors(['longitude']);
    $this->postJson('/api/v1/admin/locations', $base + ['latitude' => 91, 'longitude' => 10])->assertStatus(422)->assertJsonValidationErrors(['latitude']);
    $this->postJson('/api/v1/admin/locations', $base + ['latitude' => 30.04, 'longitude' => 31.23])->assertCreated();
});

test('deactivating a location hides it from the public but not from admins', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));
    $location = Location::factory()->create(['slug' => 'egypt']);

    $this->patchJson("/api/v1/admin/locations/{$location->id}", ['is_active' => false])
        ->assertOk()->assertJsonPath('data.is_active', false);

    $this->getJson("/api/v1/locations/{$location->id}")->assertNotFound();
    $this->getJson('/api/v1/admin/locations?filter[is_active]=0')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/admin/locations/{$location->id}")->assertOk()->assertJsonPath('data.is_active', false);
});

test('property type keys are unique, well-formed and immutable', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));
    PropertyType::factory()->create(['key' => 'villa']);

    $this->postJson('/api/v1/admin/property-types', ['key' => 'villa', 'name' => 'Dup'])->assertStatus(422)->assertJsonValidationErrors(['key']);
    $this->postJson('/api/v1/admin/property-types', ['key' => 'Bad Key!', 'name' => 'X'])->assertStatus(422)->assertJsonValidationErrors(['key']);

    $type = PropertyType::where('key', 'villa')->first();
    $this->putJson("/api/v1/admin/property-types/{$type->id}", ['key' => 'mansion'])->assertStatus(422)->assertJsonValidationErrors(['key']);
    $this->putJson("/api/v1/admin/property-types/{$type->id}", ['key' => 'villa', 'name' => 'Grand Villa', 'sort_order' => 5])
        ->assertOk()->assertJsonPath('data.name', 'Grand Villa')->assertJsonPath('data.sort_order', 5);
});

test('translations only accept supported locales', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));

    $this->postJson('/api/v1/admin/amenities', ['key' => 'sauna', 'name' => 'Sauna', 'name_translations' => ['fr' => 'Sauna']])
        ->assertStatus(422)->assertJsonValidationErrors(['name_translations']);

    $this->postJson('/api/v1/admin/amenities', ['key' => 'sauna', 'name' => 'Sauna', 'name_translations' => ['ar' => 'ساونا'], 'icon' => 'flame', 'category' => 'wellness'])
        ->assertCreated()->assertJsonPath('data.name_translations.ar', 'ساونا');
});

test('mass assignment cannot set unexpected columns', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));

    $this->postJson('/api/v1/admin/amenities', ['key' => 'sauna', 'name' => 'Sauna', 'id' => 999, 'created_at' => '2000-01-01'])
        ->assertCreated();
    expect(Amenity::where('key', 'sauna')->first()->id)->not->toBe(999);
});

test('currency codes are uppercased, validated and immutable', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));

    $this->postJson('/api/v1/admin/currencies', ['code' => 'kwd', 'name' => 'Kuwaiti Dinar', 'symbol' => 'KD', 'minor_unit' => 3])
        ->assertCreated()->assertJsonPath('data.code', 'KWD')->assertJsonPath('data.minor_unit', 3);

    $this->postJson('/api/v1/admin/currencies', ['code' => 'KWD', 'name' => 'Dup', 'symbol' => 'KD', 'minor_unit' => 3])->assertStatus(422);
    $this->postJson('/api/v1/admin/currencies', ['code' => 'KUWAIT', 'name' => 'X', 'symbol' => 'X', 'minor_unit' => 2])->assertStatus(422);
    $this->postJson('/api/v1/admin/currencies', ['code' => 'ABC', 'name' => 'X', 'symbol' => 'X', 'minor_unit' => 5])->assertStatus(422);

    $this->putJson('/api/v1/admin/currencies/KWD', ['code' => 'XXX'])->assertStatus(422);
    $this->patchJson('/api/v1/admin/currencies/KWD', ['is_active' => false])->assertOk();
    expect(Currency::find('KWD')->is_active)->toBeFalse();
});

test('reference seeder is idempotent and never overwrites admin edits', function () {
    $this->seed(ReferenceDataSeeder::class);
    $counts = [Currency::count(), PropertyType::count(), Amenity::count()];

    PropertyType::where('key', 'studio')->update(['name' => 'Renamed by admin', 'is_active' => false]);
    Currency::where('code', 'USD')->update(['is_active' => true]);

    $this->seed(ReferenceDataSeeder::class);

    expect([Currency::count(), PropertyType::count(), Amenity::count()])->toBe($counts);
    expect(PropertyType::where('key', 'studio')->first())->name->toBe('Renamed by admin')->is_active->toBeFalse();
    expect(Currency::find('USD')->is_active)->toBeTrue();
});
