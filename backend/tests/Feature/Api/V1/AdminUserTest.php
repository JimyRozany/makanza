<?php

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\StatusHistory;
use App\Models\University;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('staff list students and owners with filters, never staff accounts', function () {
    $university = University::query()->create(['name' => 'Cairo University', 'slug' => 'cairo-university', 'is_active' => true]);
    $student = userWithRole('tenant');
    $student->forceFill(['name' => 'Sara Student'])->save();
    $student->studentProfile()->create(['university_id' => $university->id, 'student_number' => 'S-1']);
    $owner = userWithRole('landlord');
    $owner->forceFill(['status' => UserStatus::Suspended])->save();
    $staff = staffWithPermissions(['users.view']);

    Sanctum::actingAs($staff);

    $ids = fn (string $query) => collect($this->getJson('/api/v1/admin/users'.$query)->assertOk()->json('data'))->pluck('id')->all();

    expect($ids(''))->toEqualCanonicalizing([$student->id, $owner->id])
        ->and($ids('?filter[role]=landlord'))->toBe([$owner->id])
        ->and($ids('?filter[status]=suspended'))->toBe([$owner->id])
        ->and($ids('?filter[university_id]='.$university->id))->toBe([$student->id])
        ->and($ids('?filter[q]=sara'))->toBe([$student->id]);

    $this->getJson('/api/v1/admin/users?filter[foo]=1')->assertUnprocessable()->assertJsonValidationErrors('filter');
    $this->getJson('/api/v1/admin/users?filter[role]=platform_owner')->assertUnprocessable();
    $this->getJson('/api/v1/admin/users/'.$staff->id)->assertNotFound();
});

test('phone and student number appear only with users.view_sensitive', function () {
    $student = userWithRole('tenant');
    $student->forceFill(['phone' => '+201000000001'])->save();
    $student->studentProfile()->create(['student_number' => 'S-77']);

    Sanctum::actingAs(staffWithPermissions(['users.view']));
    $this->getJson('/api/v1/admin/users/'.$student->id)->assertOk()
        ->assertJsonPath('data.role', 'tenant')
        ->assertJsonMissingPath('data.phone')
        ->assertJsonMissingPath('data.student_profile.student_number')
        ->assertJsonPath('data.status_history', []);

    Sanctum::actingAs(staffWithPermissions(['users.view', 'users.view_sensitive']));
    $this->getJson('/api/v1/admin/users/'.$student->id)->assertOk()
        ->assertJsonPath('data.phone', '+201000000001')
        ->assertJsonPath('data.student_profile.student_number', 'S-77');
});

test('suspend revokes tokens and records the reason; activate restores access', function () {
    $owner = userWithRole('landlord');
    $owner->createToken('phone');
    $staff = staffWithPermissions(['users.view', 'users.manage']);
    Sanctum::actingAs($staff);

    $this->postJson("/api/v1/admin/users/{$owner->id}/suspend", [])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson("/api/v1/admin/users/{$owner->id}/suspend", ['reason' => 'Fake listings'])->assertOk()
        ->assertJsonPath('data.status', 'suspended')
        ->assertJsonPath('data.status_history.0.to', 'suspended')
        ->assertJsonPath('data.status_history.0.note', 'Fake listings')
        ->assertJsonPath('data.status_history.0.actor.id', $staff->id);

    expect($owner->tokens()->count())->toBe(0)
        ->and(StatusHistory::query()->where('subject_type', 'user')->where('subject_id', $owner->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'user.suspended')->value('new_values'))->toBe(['status' => 'suspended', 'reason' => 'Fake listings']);

    $this->postJson("/api/v1/admin/users/{$owner->id}/suspend", ['reason' => 'Again'])->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
    $this->postJson("/api/v1/admin/users/{$owner->id}/activate")->assertOk()->assertJsonPath('data.status', 'active');
    $this->postJson("/api/v1/admin/users/{$owner->id}/activate")->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
});

test('block needs users.block and unblock leaves the account suspended', function () {
    $student = userWithRole('tenant');

    Sanctum::actingAs(staffWithPermissions(['users.view', 'users.manage']));
    $this->postJson("/api/v1/admin/users/{$student->id}/block", ['reason' => 'Abuse'])->assertForbidden();

    Sanctum::actingAs(staffWithPermissions(['users.view', 'users.block']));
    $this->postJson("/api/v1/admin/users/{$student->id}/block", ['reason' => 'Abuse'])->assertOk()->assertJsonPath('data.status', 'blocked');
    $this->postJson("/api/v1/admin/users/{$student->id}/unblock")->assertOk()->assertJsonPath('data.status', 'suspended');
    $this->postJson("/api/v1/admin/users/{$student->id}/suspend", ['reason' => 'x'])->assertForbidden();
});

test('user endpoints need users.view and the write permissions', function () {
    $student = userWithRole('tenant');
    Sanctum::actingAs(staffWithPermissions(['dashboard.view']));

    $this->getJson('/api/v1/admin/users')->assertForbidden();
    $this->postJson("/api/v1/admin/users/{$student->id}/suspend", ['reason' => 'x'])->assertForbidden();
    Sanctum::actingAs(userWithRole('landlord'));
    $this->getJson('/api/v1/admin/users')->assertForbidden();
});

test('a suspended cookie-session user is signed out with 403 instead of a server error', function () {
    $student = userWithRole('tenant');
    $student->forceFill(['status' => UserStatus::Suspended])->save();

    $this->actingAs(User::query()->findOrFail($student->id), 'web')
        ->getJson('/api/v1/tenant/favorites')
        ->assertForbidden()
        ->assertJsonPath('code', 'account_suspended');
});
