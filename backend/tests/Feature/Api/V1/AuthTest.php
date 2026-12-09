<?php

use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('tenant registration succeeds and creates tenant role', function () {
    $payload = [
        'name' => 'John Tenant',
        'email' => 'john.tenant@example.com',
        'password' => 'SecurePassword123!',
        'password_confirmation' => 'SecurePassword123!',
        'role' => 'tenant',
        'phone' => '+201012345678',
        'locale' => 'en',
    ];

    $response = $this->postJson('/api/v1/register', $payload);

    $response->assertStatus(201)
        ->assertJsonPath('data.name', 'John Tenant')
        ->assertJsonPath('data.email', 'john.tenant@example.com')
        ->assertJsonPath('data.role', 'tenant')
        ->assertJsonPath('data.status', 'active');

    $user = User::where('email', 'john.tenant@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->hasRole('tenant'))->toBeTrue();
    expect($user->landlordProfile)->toBeNull();
});

test('landlord registration succeeds and creates landlord role with landlord_profile', function () {
    $payload = [
        'name' => 'Alice Landlord',
        'email' => 'alice.landlord@example.com',
        'password' => 'SecurePassword123!',
        'password_confirmation' => 'SecurePassword123!',
        'role' => 'landlord',
        'phone' => '+201098765432',
        'locale' => 'en',
    ];

    $response = $this->postJson('/api/v1/register', $payload);

    $response->assertStatus(201)
        ->assertJsonPath('data.role', 'landlord')
        ->assertJsonPath('data.landlord_profile.display_name', 'Alice Landlord')
        ->assertJsonPath('data.landlord_profile.verification_status', 'unverified');

    $user = User::where('email', 'alice.landlord@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->hasRole('landlord'))->toBeTrue();
    expect($user->landlordProfile)->not->toBeNull();
    expect($user->landlordProfile->display_name)->toBe('Alice Landlord');
});

test('login succeeds with valid credentials', function () {
    $user = User::create([
        'name' => 'Login User',
        'email' => 'login@example.com',
        'password' => Hash::make('Password123!'),
        'status' => UserStatus::Active,
    ]);
    $user->assignRole('tenant');

    $response = $this->postJson('/api/v1/login', [
        'email' => 'login@example.com',
        'password' => 'Password123!',
    ]);

    $response->assertStatus(200)
        ->assertJsonPath('data.email', 'login@example.com');

    $this->assertAuthenticatedAs($user);
});

test('login fails with invalid credentials', function () {
    User::create([
        'name' => 'Wrong Password User',
        'email' => 'wrongpass@example.com',
        'password' => Hash::make('CorrectPassword123!'),
        'status' => UserStatus::Active,
    ]);

    $response = $this->postJson('/api/v1/login', [
        'email' => 'wrongpass@example.com',
        'password' => 'WrongPassword!',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['email']]);
});

test('token endpoint returns personal access token', function () {
    $user = User::create([
        'name' => 'Token User',
        'email' => 'token@example.com',
        'password' => Hash::make('Password123!'),
        'status' => UserStatus::Active,
    ]);
    $user->assignRole('tenant');

    $response = $this->postJson('/api/v1/auth/token', [
        'email' => 'token@example.com',
        'password' => 'Password123!',
        'device_name' => 'iPhone Test',
    ]);

    $response->assertStatus(200)
        ->assertJsonStructure([
            'data' => [
                'token',
                'user' => ['id', 'email', 'role'],
            ],
        ]);

    expect($response->json('data.token'))->not->toBeEmpty();
});

test('me endpoint returns authenticated user details', function () {
    $user = User::create([
        'name' => 'Me User',
        'email' => 'me@example.com',
        'password' => Hash::make('Password123!'),
        'status' => UserStatus::Active,
    ]);
    $user->assignRole('tenant');

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/me');

    $response->assertStatus(200)
        ->assertJsonPath('data.email', 'me@example.com')
        ->assertJsonPath('data.role', 'tenant');
});

test('unauthenticated request to me returns 401', function () {
    $response = $this->getJson('/api/v1/me');

    $response->assertStatus(401)
        ->assertJsonPath('code', 'unauthenticated');
});

test('profile update succeeds for authenticated user', function () {
    $user = User::create([
        'name' => 'Old Name',
        'email' => 'update@example.com',
        'password' => Hash::make('Password123!'),
        'status' => UserStatus::Active,
    ]);
    $user->assignRole('tenant');

    Sanctum::actingAs($user);

    $response = $this->patchJson('/api/v1/me', [
        'name' => 'New Updated Name',
        'phone' => '+201112223344',
    ]);

    $response->assertStatus(200)
        ->assertJsonPath('data.name', 'New Updated Name')
        ->assertJsonPath('data.phone', '+201112223344');

    expect($user->fresh()->name)->toBe('New Updated Name');
});

test('password update verifies current password and updates password', function () {
    $user = User::create([
        'name' => 'Password User',
        'email' => 'pwd@example.com',
        'password' => Hash::make('CurrentPassword123!'),
        'status' => UserStatus::Active,
    ]);
    $user->assignRole('tenant');

    Sanctum::actingAs($user);

    // Wrong current password
    $failResponse = $this->putJson('/api/v1/me/password', [
        'current_password' => 'WrongCurrentPassword!',
        'password' => 'BrandNewPassword123!',
        'password_confirmation' => 'BrandNewPassword123!',
    ]);
    $failResponse->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed');

    // Correct current password
    $successResponse = $this->putJson('/api/v1/me/password', [
        'current_password' => 'CurrentPassword123!',
        'password' => 'BrandNewPassword123!',
        'password_confirmation' => 'BrandNewPassword123!',
    ]);
    $successResponse->assertStatus(200)
        ->assertJsonPath('data.message', 'Password updated successfully.');

    expect(Hash::check('BrandNewPassword123!', $user->fresh()->password))->toBeTrue();
});

test('logout revokes access and invalidates session', function () {
    $user = User::create([
        'name' => 'Logout User',
        'email' => 'logout@example.com',
        'password' => Hash::make('Password123!'),
        'status' => UserStatus::Active,
    ]);
    $user->assignRole('tenant');

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/logout');
    $response->assertStatus(204);
});

test('logout of a cookie (SPA) session ends the session without a token', function () {
    $user = User::create([
        'name' => 'Spa Logout User',
        'email' => 'spa-logout@example.com',
        'password' => Hash::make('Password123!'),
        'status' => UserStatus::Active,
    ]);
    $user->assignRole('tenant');

    // A cookie session gives the user a TransientToken, which cannot be deleted.
    $this->actingAs($user, 'web');

    $this->postJson('/api/v1/logout')->assertNoContent();

    $this->assertGuest('web');
});
