<?php

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\LandlordProfile;
use App\Models\LoginHistory;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('deleting a student soft-deletes, revokes tokens and blocks sign-in', function () {
    $student = userWithRole('tenant');
    $student->createToken('phone');
    $admin = staffWithPermissions(['users.view', 'users.delete']);
    Sanctum::actingAs($admin);

    $this->deleteJson("/api/v1/admin/users/{$student->id}", ['reason' => 'Asked by the student'])->assertNoContent();

    expect(User::withTrashed()->find($student->id)->trashed())->toBeTrue()
        ->and($student->tokens()->count())->toBe(0)
        ->and(LoginHistory::query()->where('user_id', $student->id)->where('event', 'token_revoked')->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'user.deleted')->where('auditable_id', $student->id)->value('new_values'))->toBe(['reason' => 'Asked by the student']);
    $this->getJson("/api/v1/admin/users/{$student->id}")->assertNotFound();

    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/login', ['email' => $student->email, 'password' => 'password'])->assertUnprocessable();
});

test('delete is refused while the account has obligations', function () {
    $student = userWithRole('tenant');
    Booking::factory()->create(['tenant_id' => $student->id, 'status' => 'pending']);
    Sanctum::actingAs(staffWithPermissions(['users.view', 'users.delete']));

    $this->deleteJson("/api/v1/admin/users/{$student->id}")
        ->assertStatus(409)
        ->assertJsonPath('code', 'user_has_active_obligations')
        ->assertJsonPath('errors.obligations', ['bookings']);

    expect(User::query()->find($student->id))->not->toBeNull();
});

test('delete needs users.delete and only reaches students and owners', function () {
    $student = userWithRole('tenant');
    $staff = staffWithPermissions(['users.view']);
    Sanctum::actingAs($staff);
    $this->deleteJson("/api/v1/admin/users/{$student->id}")->assertForbidden();

    Sanctum::actingAs(staffWithPermissions(['users.view', 'users.delete']));
    $this->deleteJson("/api/v1/admin/users/{$staff->id}")->assertNotFound();
});

test('the anonymize job clears personal data after the retention period', function () {
    $old = userWithRole('landlord');
    $old->forceFill(['phone' => '+201000000000'])->save();
    LandlordProfile::query()->create(['user_id' => $old->id, 'display_name' => 'Old Owner', 'contact_phone' => '+201000000000', 'contact_email' => $old->email, 'verification_status' => 'unverified']);
    $recent = userWithRole('tenant');
    $email = $old->email;
    $old->delete();
    $recent->delete();
    User::withTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(400)]);
    User::withTrashed()->whereKey($recent->id)->update(['deleted_at' => now()->subDays(10)]);

    Setting::query()->create(['key' => 'retention.user_anonymize_after_days', 'value' => null]);
    $this->artisan('users:anonymize')->assertSuccessful();
    expect(User::withTrashed()->find($old->id)->anonymized_at)->toBeNull();

    Setting::query()->whereKey('retention.user_anonymize_after_days')->delete();
    $this->artisan('users:anonymize')->assertSuccessful();

    $anon = User::withTrashed()->find($old->id);
    expect($anon->anonymized_at)->not->toBeNull()
        ->and($anon->name)->toBe('Deleted user')
        ->and($anon->email)->toBe("deleted-user-{$old->id}@anonymized.invalid")
        ->and($anon->phone)->toBeNull()
        ->and(LandlordProfile::query()->where('user_id', $old->id)->first()->only(['display_name', 'contact_phone', 'contact_email']))
        ->toBe(['display_name' => 'Deleted owner', 'contact_phone' => null, 'contact_email' => null])
        ->and(User::withTrashed()->find($recent->id)->anonymized_at)->toBeNull()
        ->and(AuditLog::query()->where('action', 'user.anonymized')->where('auditable_id', $old->id)->exists())->toBeTrue()
        ->and(User::withTrashed()->where('email', $email)->exists())->toBeFalse();
});
