<?php

use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

/**
 * Scenario 5: Tenant calls /admin/* or /landlord/* -> 403.
 */
test('scenario 5: tenant calling admin or landlord routes receives 403 forbidden', function () {
    $tenant = User::create([
        'name' => 'Regular Tenant',
        'email' => 'tenant.scenario5@example.com',
        'password' => Hash::make('Password123!'),
        'status' => UserStatus::Active,
    ]);
    $tenant->assignRole('tenant');

    Sanctum::actingAs($tenant);

    // Call admin route
    $adminResponse = $this->getJson('/api/v1/admin/ping');
    $adminResponse->assertStatus(403)
        ->assertJsonPath('code', 'forbidden');

    // Call landlord route
    $landlordResponse = $this->getJson('/api/v1/landlord/ping');
    $landlordResponse->assertStatus(403)
        ->assertJsonPath('code', 'forbidden');

    // Tenant calling tenant route works
    $tenantResponse = $this->getJson('/api/v1/tenant/ping');
    $tenantResponse->assertStatus(200)
        ->assertJsonPath('data.message', 'tenant pong');
});

/**
 * Scenario 7: Client sends role=platform_owner or unauthorized fields in payload -> rejected / ignored.
 */
test('scenario 7: registration payload cannot escalate to platform_owner or admin', function () {
    $payload = [
        'name' => 'Attacker Escalation',
        'email' => 'attacker@example.com',
        'password' => 'SecurePassword123!',
        'password_confirmation' => 'SecurePassword123!',
        'role' => 'platform_owner', // Escalation attempt
    ];

    $response = $this->postJson('/api/v1/register', $payload);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['role']]);

    // Ensure user was never created
    expect(User::where('email', 'attacker@example.com')->exists())->toBeFalse();
});

test('scenario 7: registration payload cannot supply status or other guarded attributes', function () {
    $payload = [
        'name' => 'Status Override Attempt',
        'email' => 'statusoverride@example.com',
        'password' => 'SecurePassword123!',
        'password_confirmation' => 'SecurePassword123!',
        'role' => 'tenant',
        'status' => 'suspended', // should be ignored by the registration controller
    ];

    $response = $this->postJson('/api/v1/register', $payload);

    $response->assertStatus(201);
    $user = User::where('email', 'statusoverride@example.com')->first();
    expect($user->status)->toBe(UserStatus::Active);
});

/**
 * Scenario 9: Suspended user's existing session/token -> 403 on next request, tokens revoked.
 */
test('scenario 9: suspended user receives 403 account_suspended on subsequent request and tokens are revoked', function () {
    $user = User::create([
        'name' => 'Soon Suspended User',
        'email' => 'suspended.user@example.com',
        'password' => Hash::make('Password123!'),
        'status' => UserStatus::Active,
    ]);
    $user->assignRole('tenant');

    // Create a real Sanctum token
    $token = $user->createToken('test-mobile-token');
    $plainToken = $token->plainTextToken;

    // Verify token works while active
    $activeResponse = $this->withHeader('Authorization', 'Bearer '.$plainToken)
        ->getJson('/api/v1/me');
    $activeResponse->assertStatus(200);

    // Now suspend the user
    $user->update(['status' => UserStatus::Suspended]);
    auth()->forgetGuards();

    // Next request with existing token
    $suspendedResponse = $this->withHeader('Authorization', 'Bearer '.$plainToken)
        ->getJson('/api/v1/me');

    $suspendedResponse->assertStatus(403)
        ->assertJsonPath('code', 'account_suspended');

    // Verify token was revoked from database
    expect($user->tokens()->where('id', $token->accessToken->id)->exists())->toBeFalse();
});

test('scenario 9: login fails immediately for suspended user with 403 account_suspended', function () {
    $user = User::create([
        'name' => 'Suspended Login',
        'email' => 'suspended.login@example.com',
        'password' => Hash::make('Password123!'),
        'status' => UserStatus::Suspended,
    ]);
    $user->assignRole('tenant');

    $response = $this->postJson('/api/v1/login', [
        'email' => 'suspended.login@example.com',
        'password' => 'Password123!',
    ]);

    $response->assertStatus(403)
        ->assertJsonPath('code', 'account_suspended');

    $this->assertGuest();
});
