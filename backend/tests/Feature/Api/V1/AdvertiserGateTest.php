<?php

use App\Enums\LandlordVerificationStatus;
use App\Enums\RentalListingStatus;
use App\Models\AuditLog;
use App\Models\LandlordProfile;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Notifications\IdentityVerificationRequiredNotification;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

/** An advertiser with an unverified landlord profile (the state right after registration). */
function unverifiedAdvertiser(): User
{
    $user = userWithRole('landlord');
    LandlordProfile::query()->create([
        'user_id' => $user->id, 'display_name' => $user->name,
        'verification_status' => LandlordVerificationStatus::Unverified,
    ]);

    return $user;
}

function gatePublishedListing(User $owner): RentalListing
{
    $property = Property::factory()->ownedBy($owner)->create();
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);

    return RentalListing::factory()->create([
        'unit_id' => $unit->id, 'rentable_type' => 'unit', 'rentable_id' => $unit->id,
        'created_by' => $owner->id, 'status' => RentalListingStatus::Published, 'published_at' => now(),
    ]);
}

test('an unverified advertiser gets 403 identity_unverified on every gated action', function (string $method, string $uri) {
    Sanctum::actingAs(unverifiedAdvertiser());

    $this->json($method, $uri, [])
        ->assertForbidden()
        ->assertJsonPath('code', 'identity_unverified');
})->with([
    'listing submit' => ['POST', '/api/v1/landlord/listings/999/submit'],
    'listing resume' => ['POST', '/api/v1/landlord/listings/999/resume'],
    'booking accept' => ['POST', '/api/v1/landlord/bookings/999/accept'],
    'booking complete' => ['POST', '/api/v1/landlord/bookings/999/complete'],
    'viewing propose' => ['POST', '/api/v1/landlord/appointments'],
    'viewing confirm' => ['POST', '/api/v1/landlord/appointments/999/confirm'],
]);

test('an unverified advertiser can still prepare drafts, browse own data and verify', function () {
    Sanctum::actingAs(unverifiedAdvertiser());

    $this->postJson('/api/v1/landlord/properties', [])->assertUnprocessable();
    $this->getJson('/api/v1/landlord/properties')->assertOk();
    $this->getJson('/api/v1/landlord/listings')->assertOk();
    $this->getJson('/api/v1/landlord/verification-requests')->assertOk();
    $this->getJson('/api/v1/landlord/bookings/999/accept')->assertStatus(405);
});

test('a verified advertiser passes the gate', function () {
    Sanctum::actingAs(verifiedLandlord());

    $this->postJson('/api/v1/landlord/bookings/999/accept')->assertNotFound();
    $this->postJson('/api/v1/landlord/listings/999/submit')->assertNotFound();
});

test('the advertiser side of a conversation must be verified to reply', function () {
    $owner = unverifiedAdvertiser();
    $listing = gatePublishedListing($owner);
    $student = userWithRole('tenant');
    Sanctum::actingAs($student);
    $conversationId = $this->postJson('/api/v1/conversations', ['listing_id' => $listing->id, 'body' => 'Still available?'])
        ->assertCreated()->json('data.id');

    Sanctum::actingAs($owner);
    $this->postJson("/api/v1/conversations/{$conversationId}/messages", ['body' => 'Yes'])
        ->assertForbidden()->assertJsonPath('code', 'identity_unverified');

    LandlordProfile::query()->where('user_id', $owner->id)->update(['verification_status' => 'verified']);
    Sanctum::actingAs($owner->fresh());
    $this->postJson("/api/v1/conversations/{$conversationId}/messages", ['body' => 'Yes'])->assertCreated();

    Sanctum::actingAs($student);
    $this->postJson("/api/v1/conversations/{$conversationId}/messages", ['body' => 'Great'])->assertCreated();
});

test('a seeker enables advertising once: landlord role added, profile created, notified and audited', function () {
    Notification::fake();
    $seeker = userWithRole('tenant');
    Sanctum::actingAs($seeker);

    $this->postJson('/api/v1/me/advertiser')
        ->assertCreated()
        ->assertJsonPath('data.advertiser_verification.status', 'unverified')
        ->assertJsonPath('data.advertiser_verification.verified', false)
        ->assertJsonPath('data.advertiser_verification.latest_request', null);

    expect($seeker->fresh()->getRoleNames()->sort()->values()->all())->toBe(['landlord', 'tenant'])
        ->and(LandlordProfile::query()->where('user_id', $seeker->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'user.advertising_enabled')->where('auditable_id', $seeker->id)->exists())->toBeTrue();
    Notification::assertSentTo($seeker, IdentityVerificationRequiredNotification::class);

    $this->postJson('/api/v1/me/advertiser')->assertOk();
    Notification::assertSentToTimes($seeker, IdentityVerificationRequiredNotification::class, 1);
});

test('staff accounts cannot enable advertising', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));

    $this->postJson('/api/v1/me/advertiser')->assertForbidden();
});

test('/me shows the latest identity request for the verification banner', function () {
    $owner = unverifiedAdvertiser();
    VerificationRequest::query()->create([
        'subject_type' => 'user', 'subject_id' => $owner->id, 'type' => 'owner_identity',
        'status' => 'needs_info', 'submitted_by' => $owner->id, 'review_note' => 'Back side missing',
    ]);
    Sanctum::actingAs($owner);

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.advertiser_verification.latest_request.status', 'needs_info')
        ->assertJsonPath('data.advertiser_verification.latest_request.review_note', 'Back side missing');
});

test('registering as an advertiser sends the identity verification notice; a seeker gets none', function () {
    Notification::fake();
    $payload = fn (string $role, string $email) => [
        'name' => 'New User', 'email' => $email, 'password' => 'password123',
        'password_confirmation' => 'password123', 'role' => $role,
    ];

    $this->postJson('/api/v1/register', $payload('landlord', 'owner-new@example.com'))->assertCreated();
    Notification::assertSentTo(User::query()->where('email', 'owner-new@example.com')->first(), IdentityVerificationRequiredNotification::class);

    auth()->guard('web')->logout();
    $this->postJson('/api/v1/register', $payload('tenant', 'seeker-new@example.com'))->assertCreated();
    Notification::assertNotSentTo(User::query()->where('email', 'seeker-new@example.com')->first(), IdentityVerificationRequiredNotification::class);
});
