<?php

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Property;
use App\Models\StatusHistory;
use App\Models\University;
use App\Models\User;
use App\Notifications\UserInvitedNotification;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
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

test('staff invite a pending owner who is activated by setting a password from the email', function () {
    Notification::fake();
    $staff = staffWithPermissions(['users.view', 'users.create']);
    Sanctum::actingAs($staff);

    $this->postJson('/api/v1/admin/users', ['name' => 'New Owner', 'email' => 'new.owner@example.test', 'role' => 'platform_owner'])
        ->assertUnprocessable()->assertJsonValidationErrors('role');

    $id = $this->postJson('/api/v1/admin/users', ['name' => 'New Owner', 'email' => 'new.owner@example.test', 'role' => 'landlord', 'locale' => 'ar'])
        ->assertCreated()
        ->assertHeader('Location')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.role', 'landlord')
        ->assertJsonPath('data.landlord_profile.verification_status', 'unverified')
        ->assertJsonPath('data.status_history.0.to', 'pending')
        ->json('data.id');

    $this->postJson('/api/v1/admin/users', ['name' => 'Dup', 'email' => 'new.owner@example.test', 'role' => 'tenant'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');

    $user = User::query()->findOrFail($id);
    $token = null;
    Notification::assertSentTo($user, UserInvitedNotification::class, function (UserInvitedNotification $notification) use (&$token, $user) {
        $token = $notification->token;

        return str_contains($notification->toMail($user)->actionUrl, '/reset-password?token=');
    });

    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/reset-password', [
        'token' => $token, 'email' => 'new.owner@example.test', 'password' => 'Str0ng!Pass123', 'password_confirmation' => 'Str0ng!Pass123',
    ])->assertOk();

    $user->refresh();
    expect($user->status)->toBe(UserStatus::Active)
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'user.invitation_accepted')->exists())->toBeTrue();
});

test('a password reset does not activate a pending account that was not invited', function () {
    $user = userWithRole('tenant');
    $user->forceFill(['status' => UserStatus::Pending])->save();
    $token = Password::broker()->createToken($user);

    $this->postJson('/api/v1/reset-password', [
        'token' => $token, 'email' => $user->email, 'password' => 'Str0ng!Pass123', 'password_confirmation' => 'Str0ng!Pass123',
    ])->assertOk();

    expect($user->refresh()->status)->toBe(UserStatus::Pending);
});

test('staff edit profile fields and change the role only without active obligations', function () {
    $student = userWithRole('tenant');
    Sanctum::actingAs(staffWithPermissions(['users.view', 'users.update']));

    $this->patchJson("/api/v1/admin/users/{$student->id}", ['name' => 'Renamed', 'locale' => 'ar', 'email' => 'ignored@example.test'])
        ->assertOk()->assertJsonPath('data.name', 'Renamed')->assertJsonPath('data.locale', 'ar');
    expect($student->refresh()->email)->not->toBe('ignored@example.test')
        ->and(AuditLog::query()->where('action', 'user.updated')->value('new_values'))->toBe(['name' => 'Renamed', 'locale' => 'ar']);

    Booking::factory()->create(['tenant_id' => $student->id]);
    $this->patchJson("/api/v1/admin/users/{$student->id}", ['role' => 'landlord'])
        ->assertStatus(409)->assertJsonPath('code', 'user_has_active_obligations');

    Booking::query()->where('tenant_id', $student->id)->update(['status' => 'cancelled']);
    $this->patchJson("/api/v1/admin/users/{$student->id}", ['role' => 'landlord'])
        ->assertOk()->assertJsonPath('data.role', 'landlord')->assertJsonPath('data.landlord_profile.verification_status', 'unverified');

    Property::factory()->ownedBy($student)->create();
    $this->patchJson("/api/v1/admin/users/{$student->id}", ['role' => 'tenant'])->assertStatus(409);
});

test('create and edit need users.create and users.update', function () {
    $student = userWithRole('tenant');
    Sanctum::actingAs(staffWithPermissions(['users.view', 'users.manage']));

    $this->postJson('/api/v1/admin/users', ['name' => 'X', 'email' => 'x@example.test', 'role' => 'tenant'])->assertForbidden();
    $this->patchJson("/api/v1/admin/users/{$student->id}", ['name' => 'X'])->assertForbidden();
});
