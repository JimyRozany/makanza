<?php

use App\Enums\RentalListingStatus;
use App\Models\LandlordProfile;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\VerificationRequest;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/* D116 (owner, 2027-01-01): a seeker's identity (national ID front and back) must be approved by an admin before
   messaging an owner, requesting a viewing or booking; one approved identity counts for both roles. */

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Storage::fake('private');
});

function seekerGateListing(): RentalListing
{
    $owner = verifiedLandlord();
    $property = Property::factory()->ownedBy($owner)->create();
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);

    return RentalListing::factory()->create([
        'unit_id' => $unit->id,
        'created_by' => $owner->id, 'status' => RentalListingStatus::Published, 'published_at' => now(),
    ]);
}

function identityCard(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%test\n");
}

test('an unverified seeker gets 403 identity_unverified when contacting an owner', function (string $uri) {
    Sanctum::actingAs(userWithRole('tenant'));

    $this->postJson($uri, [], ['Accept-Language' => 'ar'])
        ->assertForbidden()
        ->assertJsonPath('code', 'identity_unverified')
        ->assertJsonPath('message', 'وثّق هويتك الأول (صورة البطاقة وش وضهر) عشان تكلّم المالك أو تطلب معاينة أو حجز.');
})->with([
    'message the owner' => ['/api/v1/conversations'],
    'request a viewing' => ['/api/v1/tenant/appointments'],
    'request a booking' => ['/api/v1/tenant/bookings'],
]);

test('a seeker sends the ID, stays blocked while it is pending and may contact the owner once an admin approves', function () {
    $listing = seekerGateListing();
    $seeker = userWithRole('tenant');
    Sanctum::actingAs($seeker);

    $requestId = $this->postJson('/api/v1/tenant/verification-requests', [
        'type' => 'owner_identity', 'documents' => [identityCard('id-front.pdf'), identityCard('id-back.pdf')],
    ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
    $this->getJson('/api/v1/me')
        ->assertJsonPath('data.identity_verification.status', 'pending')
        ->assertJsonPath('data.identity_verification.verified', false);
    $this->postJson('/api/v1/conversations', ['listing_id' => $listing->id, 'body' => 'Still available?'])
        ->assertForbidden()->assertJsonPath('code', 'identity_unverified');

    Sanctum::actingAs(staffWithPermissions(['users.verify']));
    $this->postJson("/api/v1/admin/verification-requests/{$requestId}/approve")->assertOk();

    Sanctum::actingAs($seeker->fresh());
    $this->getJson('/api/v1/me')->assertJsonPath('data.identity_verification.verified', true);
    $this->postJson('/api/v1/conversations', ['listing_id' => $listing->id, 'body' => 'Still available?'])->assertCreated();
});

test('the seeker side of an existing conversation must be verified to write', function () {
    $listing = seekerGateListing();
    $seeker = verifiedSeeker();
    Sanctum::actingAs($seeker);
    $conversationId = $this->postJson('/api/v1/conversations', ['listing_id' => $listing->id, 'body' => 'Hello'])
        ->assertCreated()->json('data.id');

    VerificationRequest::query()->where('subject_id', $seeker->id)->delete();

    $this->postJson("/api/v1/conversations/{$conversationId}/messages", ['body' => 'Are pets allowed?'])
        ->assertForbidden()->assertJsonPath('code', 'identity_unverified');
});

test('a verified advertiser who also looks for a place does not verify again', function () {
    $listing = seekerGateListing();
    $user = verifiedLandlord();
    $user->assignRole('tenant');
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/conversations', ['listing_id' => $listing->id, 'body' => 'Still available?'])->assertCreated();
});

test('a verified seeker who enables advertising starts with a verified advertiser profile', function () {
    $seeker = verifiedSeeker();
    Sanctum::actingAs($seeker);

    $this->postJson('/api/v1/me/advertiser')
        ->assertCreated()
        ->assertJsonPath('data.advertiser_verification.status', 'verified')
        ->assertJsonPath('data.advertiser_verification.verified', true);

    expect(LandlordProfile::query()->where('user_id', $seeker->id)->value('verification_status')->value)->toBe('verified');
});

test('staff see a seeker waiting for identity review in the users list', function () {
    $seeker = userWithRole('tenant');
    VerificationRequest::query()->create([
        'subject_type' => 'user', 'subject_id' => $seeker->id, 'type' => 'owner_identity',
        'status' => 'pending', 'submitted_by' => $seeker->id,
    ]);
    Sanctum::actingAs(staffWithPermissions(['users.view']));

    $row = collect($this->getJson('/api/v1/admin/users?filter[role]=tenant')->assertOk()->json('data'))->firstWhere('id', $seeker->id);

    expect($row['identity_verification']['status'])->toBe('pending')
        ->and($row['identity_verification']['verified'])->toBeFalse();
});
