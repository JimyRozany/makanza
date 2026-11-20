<?php

use App\Models\AuditLog;
use App\Models\Setting;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('admin settings expose registry defaults and audit validated changes', function () {
    $admin = staffWithPermissions(['settings.manage']);
    Sanctum::actingAs($admin);
    $requestId = '66e42f7a-04a3-4bb6-b173-8513486393b2';

    $this->getJson('/api/v1/admin/settings?group=booking')
        ->assertOk()
        ->assertJsonPath('data.0.key', 'booking.expiry_days')
        ->assertJsonPath('data.0.value', 14)
        ->assertJsonPath('data.0.is_set', false);

    $this->putJson('/api/v1/admin/settings', ['settings' => [
        'general.platform_name' => 'Makanza',
        'booking.expiry_days' => 21,
        'notification.push_enabled' => true,
    ]], ['X-Request-Id' => $requestId])
        ->assertOk()
        ->assertJsonFragment(['key' => 'general.platform_name', 'value' => 'Makanza']);

    expect(Setting::query()->where('key', 'booking.expiry_days')->sole()->value)->toBe(21);
    $audit = AuditLog::query()->where('action', 'settings.updated')->sole();
    expect($audit->actor_id)->toBe($admin->id)
        ->and($audit->request_id)->toBe($requestId)
        ->and($audit->old_values)->toEqual([
            'general.platform_name' => null,
            'booking.expiry_days' => null,
            'notification.push_enabled' => null,
        ])
        ->and($audit->new_values)->toEqual([
            'general.platform_name' => 'Makanza',
            'booking.expiry_days' => 21,
            'notification.push_enabled' => true,
        ]);

    $this->putJson('/api/v1/admin/settings', ['settings' => ['booking.expiry_days' => null]])->assertOk();
    $this->getJson('/api/v1/admin/settings?group=booking')->assertJsonPath('data.0.value', 14)->assertJsonPath('data.0.is_set', false);
});

test('unknown keys and values that do not match registry types are rejected', function () {
    Sanctum::actingAs(staffWithPermissions(['settings.manage']));

    $this->putJson('/api/v1/admin/settings', ['settings' => ['unknown.key' => 'value']])
        ->assertUnprocessable()->assertJsonValidationErrors(['settings.unknown.key']);
    $this->putJson('/api/v1/admin/settings', ['settings' => ['booking.expiry_days' => 'many']])
        ->assertUnprocessable()->assertJsonValidationErrors(['settings.booking.expiry_days']);
    $this->putJson('/api/v1/admin/settings', ['settings' => ['rental.allowed_periods' => ['daily', 'fortnightly']]])
        ->assertUnprocessable()->assertJsonValidationErrors(['settings.rental.allowed_periods']);

    expect(Setting::query()->count())->toBe(0)->and(AuditLog::query()->count())->toBe(0);
});

test('commission and security groups require their own permissions', function () {
    Sanctum::actingAs(staffWithPermissions(['settings.manage']));
    $this->getJson('/api/v1/admin/settings/commission')->assertForbidden();
    $this->putJson('/api/v1/admin/settings/commission', ['settings' => ['commission.type' => 'fixed']])->assertForbidden();
    $this->putJson('/api/v1/admin/settings', ['settings' => ['commission.type' => 'fixed']])
        ->assertUnprocessable()->assertJsonValidationErrors(['settings.commission.type']);

    Sanctum::actingAs(staffWithPermissions(['settings.commission.manage']));
    $this->putJson('/api/v1/admin/settings/commission', ['settings' => ['commission.type' => 'fixed']])->assertOk();
    $this->getJson('/api/v1/admin/settings/security')->assertForbidden();

    Sanctum::actingAs(staffWithPermissions(['settings.security.manage']));
    $this->putJson('/api/v1/admin/settings/security', ['settings' => ['security.password_min_length' => 16]])->assertOk();
    expect(AuditLog::query()->where('action', 'settings.updated')->latest()->first()->new_values)
        ->toBe(['security.password_min_length' => 16]);
});

test('public settings include only the explicitly whitelisted keys and use registry fallbacks', function () {
    $this->getJson('/api/v1/settings/public')
        ->assertOk()
        ->assertJsonPath('data.locales', ['en', 'ar'])
        ->assertJsonPath('data.platform_name', null)
        ->assertJsonMissingPath('data.timezone')
        ->assertJsonMissingPath('data.security.password_min_length')
        ->assertJsonMissingPath('data.booking.expiry_days');
});
