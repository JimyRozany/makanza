<?php

use App\Enums\RentalListingStatus;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\RentalListing;
use App\Models\User;
use App\Services\AuditLogger;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('catalog mutations are audited with changed values and request id', function () {
    $admin = userWithRole('platform_owner');
    Sanctum::actingAs($admin);
    $requestId = 'c1a6d063-cc99-490a-9a6b-5f48f0ec7439';

    $this->postJson('/api/v1/admin/locations', ['type' => 'country', 'name' => 'Egypt'], ['X-Request-Id' => $requestId])
        ->assertCreated();
    $location = Location::query()->sole();
    $createdLog = AuditLog::query()->where('action', 'location.created')->sole();
    expect($createdLog->actor_id)->toBe($admin->id)
        ->and($createdLog->auditable_type)->toBe(Location::class)
        ->and($createdLog->auditable_id)->toBe((string) $location->id)
        ->and($createdLog->request_id)->toBe($requestId)
        ->and($createdLog->new_values['name'])->toBe('Egypt');

    $this->patchJson("/api/v1/admin/locations/{$location->id}", ['name' => 'Arab Republic of Egypt'])->assertOk();
    $updatedLog = AuditLog::query()->where('action', 'location.updated')->sole();
    expect($updatedLog->old_values)->toBe(['name' => 'Egypt'])
        ->and($updatedLog->new_values)->toBe(['name' => 'Arab Republic of Egypt']);
});

test('listing featuring actions create audit entries inside the workflow (Stage R D94)', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));
    $listing = RentalListing::factory()->create(['status' => RentalListingStatus::Published, 'published_at' => now()]);

    $this->postJson("/api/v1/admin/listings/{$listing->id}/feature")->assertOk()->assertJsonPath('data.is_featured', true);

    $log = AuditLog::query()->where('action', 'listing.featured')->sole();
    expect($log->auditable_type)->toBe('listing')
        ->and($log->auditable_id)->toBe((string) $listing->id)
        ->and($log->old_values)->toBe(['featured_until' => null, 'featured_source' => null, 'featured_campaign_id' => null])
        ->and($log->new_values)->toBe(['featured_until' => null, 'featured_source' => 'admin', 'featured_campaign_id' => null]);
});

test('audit log listing requires permission and supports filters', function () {
    $actor = staffWithPermissions(['audit_logs.view']);
    Sanctum::actingAs($actor);
    AuditLog::query()->create(['actor_id' => $actor->id, 'action' => 'location.created']);
    AuditLog::query()->create(['actor_id' => $actor->id, 'action' => 'amenity.created']);

    $this->getJson('/api/v1/admin/audit-logs?filter[action]=location.created')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.action', 'location.created');

    Sanctum::actingAs(staffWithPermissions(['locations.manage']));
    $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();
});

test('audit values omit passwords tokens and other credential fields recursively', function () {
    $requestId = '14b18c5c-f0c2-45f7-9c91-7f8eb610de76';
    request()->attributes->set('request_id', $requestId);

    $log = app(AuditLogger::class)->record(
        'test.sanitization',
        null,
        ['password' => 'secret', 'nested' => ['access_token' => 'secret', 'safe' => 'kept']],
        ['api_key' => 'secret', 'name' => 'kept'],
        User::factory()->create(),
    );

    expect($log->request_id)->toBe($requestId)
        ->and($log->old_values)->toBe(['nested' => ['safe' => 'kept']])
        ->and($log->new_values)->toBe(['name' => 'kept']);
});
