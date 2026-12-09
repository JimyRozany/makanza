<?php

use App\Models\User;
use App\Notifications\UserInvitedNotification;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function platformOwner(): User
{
    return userWithRole('platform_owner');
}

test('staff are listed without students or owners and can be invited', function () {
    Notification::fake();
    $owner = platformOwner();
    $agent = userWithRole('support_agent');
    userWithRole('tenant');
    Sanctum::actingAs($owner);

    $ids = collect($this->getJson('/api/v1/admin/staff')->assertOk()->json('data'))->pluck('id');
    expect($ids->sort()->values()->all())->toBe(collect([$owner->id, $agent->id])->sort()->values()->all());

    $id = $this->postJson('/api/v1/admin/staff', ['name' => 'New Mod', 'email' => 'mod@example.test', 'roles' => ['moderator']])
        ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.roles', ['moderator'])->json('data.id');

    Notification::assertSentTo(User::query()->findOrFail($id), UserInvitedNotification::class);
    $this->getJson('/api/v1/admin/staff/'.userWithRole('landlord')->id)->assertNotFound();
});

test('scenario 23: staff privilege escalation is blocked', function () {
    $owner = platformOwner();
    $agent = userWithRole('support_agent');
    $finance = userWithRole('finance');

    Sanctum::actingAs($agent);
    $this->putJson("/api/v1/admin/staff/{$finance->id}/roles", ['roles' => ['moderator']])->assertForbidden();

    $manager = staffWithPermissions(['staff.manage', 'dashboard.view', 'users.view']);
    Sanctum::actingAs($manager);
    $this->putJson("/api/v1/admin/staff/{$agent->id}/roles", ['roles' => ['finance']])->assertUnprocessable()->assertJsonPath('code', 'role_escalation');
    $this->postJson('/api/v1/admin/staff', ['name' => 'X', 'email' => 'x@example.test', 'roles' => ['platform_owner']])->assertUnprocessable()->assertJsonPath('code', 'role_escalation');
    $this->putJson("/api/v1/admin/staff/{$owner->id}/roles", ['roles' => ['support_agent']])->assertUnprocessable()->assertJsonPath('code', 'role_escalation');
    $this->putJson("/api/v1/admin/staff/{$manager->id}/roles", ['roles' => ['support_agent']])->assertForbidden();

    Sanctum::actingAs($owner);
    $this->putJson("/api/v1/admin/staff/{$owner->id}/roles", ['roles' => ['support_agent']])->assertForbidden();
    // A custom role holding every permission is not a platform owner, so the owner is still the last one.
    Sanctum::actingAs(staffWithPermissions(Permission::query()->pluck('name')->all()));
    $this->putJson("/api/v1/admin/staff/{$owner->id}/roles", ['roles' => ['support_agent']])->assertUnprocessable()->assertJsonPath('code', 'last_platform_owner');
    $this->postJson("/api/v1/admin/staff/{$owner->id}/suspend", ['reason' => 'x'])->assertUnprocessable()->assertJsonPath('code', 'last_platform_owner');
    $this->putJson("/api/v1/admin/staff/{$agent->id}/roles", ['roles' => ['tenant']])->assertUnprocessable()->assertJsonPath('code', 'invalid_role');
});

test('a platform owner changes roles, suspends and activates staff, and sees their activity', function () {
    $owner = platformOwner();
    $agent = userWithRole('support_agent');
    Sanctum::actingAs($owner);

    $this->putJson("/api/v1/admin/staff/{$agent->id}/roles", ['roles' => ['moderator', 'finance']])->assertOk()
        ->assertJsonPath('data.roles', ['finance', 'moderator']);
    $this->postJson("/api/v1/admin/staff/{$agent->id}/suspend", ['reason' => 'Holiday'])->assertOk()->assertJsonPath('data.status', 'suspended');
    $this->postJson("/api/v1/admin/staff/{$agent->id}/activate")->assertOk()->assertJsonPath('data.status', 'active');
    $this->patchJson("/api/v1/admin/staff/{$agent->id}", ['name' => 'Agent Smith'])->assertOk()->assertJsonPath('data.name', 'Agent Smith');

    $actions = collect($this->getJson("/api/v1/admin/staff/{$owner->id}/activity")->assertOk()->json('data'))->pluck('action');
    expect($actions)->toContain('staff.roles_changed', 'user.suspended', 'user.activated', 'staff.updated');
});

test('roles: system roles are read-only, permissions are capped by the caller, roles in use cannot be deleted', function () {
    $owner = platformOwner();
    Sanctum::actingAs($owner);

    $this->getJson('/api/v1/admin/roles')->assertOk()->assertJsonFragment(['name' => 'platform_owner', 'is_system' => true, 'users_count' => 1]);
    $this->getJson('/api/v1/admin/permissions')->assertOk()->assertJsonFragment(['name' => 'users.view', 'group' => 'users']);
    $platformId = Role::findByName('platform_owner', 'web')->id;
    $this->putJson("/api/v1/admin/roles/{$platformId}", ['permissions' => []])->assertUnprocessable()->assertJsonPath('code', 'role_read_only');
    $this->deleteJson('/api/v1/admin/roles/'.Role::findByName('tenant', 'web')->id)->assertUnprocessable();

    $id = $this->postJson('/api/v1/admin/roles', ['name' => 'night_shift', 'permissions' => ['users.view', 'tickets.view']])
        ->assertCreated()->assertJsonPath('data.permissions', ['tickets.view', 'users.view'])->json('data.id');
    $this->putJson("/api/v1/admin/roles/{$id}", ['permissions' => ['users.view']])->assertOk()->assertJsonPath('data.permissions', ['users.view']);
    $this->postJson('/api/v1/admin/roles', ['name' => 'night_shift', 'permissions' => []])->assertUnprocessable();
    $this->postJson('/api/v1/admin/roles', ['name' => 'bad', 'permissions' => ['nope.never']])->assertUnprocessable();

    $staff = userWithRole('night_shift');
    $this->deleteJson("/api/v1/admin/roles/{$id}")->assertStatus(409)->assertJsonPath('code', 'role_in_use');
    $staff->syncRoles(['support_agent']);
    $this->deleteJson("/api/v1/admin/roles/{$id}")->assertNoContent();

    Sanctum::actingAs(staffWithPermissions(['roles.manage', 'users.view']));
    $this->postJson('/api/v1/admin/roles', ['name' => 'too_much', 'permissions' => ['users.view', 'users.delete']])
        ->assertUnprocessable()->assertJsonPath('code', 'role_escalation');
    $this->putJson('/api/v1/admin/roles/'.Role::findByName('finance', 'web')->id, ['permissions' => ['users.view']])
        ->assertUnprocessable()->assertJsonPath('code', 'role_escalation');
});

test('staff and role endpoints need their permissions', function () {
    Sanctum::actingAs(userWithRole('moderator'));

    $this->getJson('/api/v1/admin/staff')->assertForbidden();
    $this->getJson('/api/v1/admin/roles')->assertForbidden();
    $this->getJson('/api/v1/admin/permissions')->assertForbidden();
});
