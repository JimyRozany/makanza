<?php

use App\Models\Booking;
use App\Models\LoginHistory;
use App\Models\Setting;
use App\Models\UserActivity;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('sign-in events are recorded, unknown emails only as a hash', function () {
    $student = userWithRole('tenant');

    $this->postJson('/api/v1/login', ['email' => $student->email, 'password' => 'wrong-password'])->assertUnprocessable();
    $this->postJson('/api/v1/login', ['email' => 'Nobody@Example.test', 'password' => 'wrong-password'])->assertUnprocessable();
    $this->postJson('/api/v1/login', ['email' => $student->email, 'password' => 'password'])->assertOk();
    $this->postJson('/api/v1/logout')->assertNoContent();
    $this->postJson('/api/v1/auth/token', ['email' => $student->email, 'password' => 'password', 'device_name' => 'phone'])->assertOk();
    $token = Password::broker()->createToken($student);
    $this->postJson('/api/v1/reset-password', ['token' => $token, 'email' => $student->email, 'password' => 'N3w!Password99', 'password_confirmation' => 'N3w!Password99'])->assertOk();

    expect(LoginHistory::query()->where('user_id', $student->id)->orderBy('id')->pluck('event')->all())
        ->toBe(['failed', 'login', 'logout', 'token_issued', 'password_reset']);

    $unknown = LoginHistory::query()->whereNull('user_id')->sole();
    expect($unknown->event)->toBe('failed')
        ->and($unknown->identifier_hash)->toBe(hash('sha256', 'nobody@example.test'));
});

test('suspending an account with tokens records token_revoked', function () {
    $owner = userWithRole('landlord');
    $owner->createToken('phone');
    Sanctum::actingAs(staffWithPermissions(['users.view', 'users.manage']));

    $this->postJson("/api/v1/admin/users/{$owner->id}/suspend", ['reason' => 'Check'])->assertOk();

    expect(LoginHistory::query()->where('user_id', $owner->id)->where('event', 'token_revoked')->exists())->toBeTrue();
});

test('the activity feed merges domain activity, sign-ins and status changes', function () {
    $student = userWithRole('tenant');
    $booking = Booking::factory()->create(['tenant_id' => $student->id]);
    $this->postJson('/api/v1/login', ['email' => $student->email, 'password' => 'password'])->assertOk();
    $this->postJson('/api/v1/logout')->assertNoContent();
    $this->app['auth']->forgetGuards();

    Sanctum::actingAs(staffWithPermissions(['users.view', 'users.manage', 'users.view_activity']));
    $this->postJson("/api/v1/admin/users/{$student->id}/suspend", ['reason' => 'Check'])->assertOk();

    $feed = $this->getJson("/api/v1/admin/users/{$student->id}/activity")->assertOk()->json('data');
    $byName = collect($feed)->keyBy('name');

    expect(collect($feed)->pluck('source')->unique()->sort()->values()->all())->toBe(['activity', 'login', 'status'])
        ->and($byName['booking.created']['subject'])->toBe(['type' => 'booking', 'id' => $booking->id])
        ->and($byName['suspended']['from_status'])->toBe('active')
        ->and($byName['suspended']['note'])->toBe('Check')
        ->and($byName['login']['note'])->toBe('web');

    $this->getJson("/api/v1/admin/users/{$student->id}/activity?filter[source]=login")->assertOk()
        ->assertJsonCount(2, 'data');
    $this->getJson("/api/v1/admin/users/{$student->id}/activity?filter[from]=2000-01-01&filter[to]=2000-01-02")->assertOk()
        ->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/admin/users/{$student->id}/activity?filter[foo]=1")->assertUnprocessable();
});

test('login history is filtered and needs login_history.view', function () {
    $student = userWithRole('tenant');
    $this->postJson('/api/v1/login', ['email' => $student->email, 'password' => 'wrong-password'])->assertUnprocessable();
    $this->postJson('/api/v1/login', ['email' => $student->email, 'password' => 'password'])->assertOk();
    $this->postJson('/api/v1/logout')->assertNoContent();
    $this->app['auth']->forgetGuards();

    Sanctum::actingAs(staffWithPermissions(['users.view', 'users.view_activity']));
    $this->getJson('/api/v1/admin/login-history')->assertForbidden();

    Sanctum::actingAs(staffWithPermissions(['login_history.view']));
    $this->getJson('/api/v1/admin/login-history?filter[user_id]='.$student->id.'&filter[event]=failed')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.user.id', $student->id);
    $this->getJson('/api/v1/admin/login-history?filter[event]=hacked')->assertUnprocessable();
});

test('activity needs users.view_activity', function () {
    $student = userWithRole('tenant');
    Sanctum::actingAs(staffWithPermissions(['users.view']));

    $this->getJson("/api/v1/admin/users/{$student->id}/activity")->assertForbidden();
});

test('the prune command keeps everything until retention is set', function () {
    $student = userWithRole('tenant');
    LoginHistory::query()->create(['user_id' => $student->id, 'event' => 'login', 'guard' => 'web', 'created_at' => now()->subDays(40)]);
    UserActivity::query()->create(['user_id' => $student->id, 'action' => 'booking.created', 'created_at' => now()->subDays(40)]);
    UserActivity::query()->create(['user_id' => $student->id, 'action' => 'review.created', 'created_at' => now()->subDays(5)]);

    $this->artisan('activity:prune')->assertSuccessful();
    expect(LoginHistory::query()->count())->toBe(1)->and(UserActivity::query()->count())->toBe(2);

    Setting::query()->create(['key' => 'retention.activity_days', 'value' => 30]);
    $this->artisan('activity:prune')->assertSuccessful();
    expect(LoginHistory::query()->count())->toBe(1)
        ->and(UserActivity::query()->pluck('action')->all())->toBe(['review.created']);
});

test('a throttled sign-in records locked_out and still answers 429', function () {
    $student = userWithRole('tenant');
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/api/v1/login', ['email' => $student->email, 'password' => 'wrong-password'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/login', ['email' => $student->email, 'password' => 'wrong-password'])->assertStatus(429);

    expect(LoginHistory::query()->where('user_id', $student->id)->where('event', 'locked_out')->count())->toBe(1);
});
