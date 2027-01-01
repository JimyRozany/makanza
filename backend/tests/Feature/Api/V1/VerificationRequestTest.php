<?php

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\LandlordProfile;
use App\Models\Property;
use App\Models\VerificationDocument;
use App\Models\VerificationRequest;
use App\Services\UserAccountService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Storage::fake('private');
});

function pdfDocument(string $name = 'card.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%test\n");
}

test('a student submits documents and the profile becomes pending', function () {
    $student = userWithRole('tenant');
    $student->studentProfile()->create([]);
    Sanctum::actingAs($student);

    $id = $this->postJson('/api/v1/tenant/verification-requests', [
        'type' => 'student',
        'documents' => [pdfDocument(), UploadedFile::fake()->image('id.jpg', 800, 600)],
    ])->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.subject', ['type' => 'user', 'id' => $student->id, 'name' => $student->name])
        ->assertJsonCount(2, 'data.documents')
        ->json('data.id');

    expect($student->studentProfile()->value('verification_status')->value)->toBe('pending');
    $document = VerificationDocument::query()->where('verification_request_id', $id)->first();
    Storage::disk('private')->assertExists($document->path);
    expect($document->sha256)->toHaveLength(64);

    $this->postJson('/api/v1/tenant/verification-requests', ['type' => 'student', 'documents' => [pdfDocument()]])
        ->assertStatus(409)->assertJsonPath('code', 'verification_already_pending');
    $this->getJson('/api/v1/tenant/verification-requests')->assertOk()->assertJsonCount(1, 'data');
});

test('submission rules: types per role, file types, profile and property ownership', function () {
    $student = userWithRole('tenant');
    Sanctum::actingAs($student);
    $this->postJson('/api/v1/tenant/verification-requests', ['type' => 'student', 'documents' => [pdfDocument()]])
        ->assertStatus(422)->assertJsonPath('code', 'student_profile_missing');
    $student->studentProfile()->create([]);
    // D116: seekers may send an identity request (SeekerIdentityGateTest), but not a property ownership one.
    $this->postJson('/api/v1/tenant/verification-requests', ['type' => 'property_ownership', 'documents' => [pdfDocument()]])
        ->assertUnprocessable()->assertJsonValidationErrors('type');
    $this->postJson('/api/v1/tenant/verification-requests', ['type' => 'student', 'documents' => [UploadedFile::fake()->create('x.exe', 10)]])
        ->assertUnprocessable()->assertJsonValidationErrors('documents.0');
    $this->postJson('/api/v1/tenant/verification-requests', ['type' => 'student', 'documents' => array_map(fn ($i) => pdfDocument("d{$i}.pdf"), range(1, 6))])
        ->assertUnprocessable()->assertJsonValidationErrors('documents');

    $owner = userWithRole('landlord');
    $other = Property::factory()->create();
    Sanctum::actingAs($owner);
    $this->postJson('/api/v1/landlord/verification-requests', ['type' => 'property_ownership', 'property_id' => $other->id, 'documents' => [pdfDocument()]])
        ->assertNotFound();
    $mine = Property::factory()->create(['landlord_id' => $owner->id]);
    $this->postJson('/api/v1/landlord/verification-requests', ['type' => 'property_ownership', 'property_id' => $mine->id, 'documents' => [pdfDocument('deed.pdf')]])
        ->assertCreated()->assertJsonPath('data.subject.type', 'property')->assertJsonPath('data.subject.id', $mine->id);
});

test('a pending account can reach its verification requests', function () {
    $owner = userWithRole('landlord');
    $owner->forceFill(['status' => UserStatus::Pending])->save();
    Sanctum::actingAs($owner);

    $this->getJson('/api/v1/landlord/verification-requests')->assertOk();
    $this->getJson('/api/v1/landlord/properties')->assertForbidden();
});

test('staff approve, reject or ask for more information and the profile follows', function () {
    $owner = userWithRole('landlord');
    LandlordProfile::query()->create(['user_id' => $owner->id, 'display_name' => 'Owner', 'verification_status' => 'unverified']);
    Sanctum::actingAs($owner);
    $first = $this->postJson('/api/v1/landlord/verification-requests', ['type' => 'owner_identity', 'documents' => [pdfDocument()]])->json('data.id');

    Sanctum::actingAs(staffWithPermissions(['users.verify']));
    $this->postJson("/api/v1/admin/verification-requests/{$first}/request-info", [])->assertUnprocessable();
    $this->postJson("/api/v1/admin/verification-requests/{$first}/request-info", ['note' => 'Back side missing'])
        ->assertOk()->assertJsonPath('data.status', 'needs_info')->assertJsonPath('data.review_note', 'Back side missing');
    expect(LandlordProfile::query()->where('user_id', $owner->id)->value('verification_status')->value)->toBe('pending');
    $this->postJson("/api/v1/admin/verification-requests/{$first}/approve")->assertStatus(409)->assertJsonPath('code', 'verification_not_pending');

    Sanctum::actingAs($owner);
    $second = $this->postJson('/api/v1/landlord/verification-requests', ['type' => 'owner_identity', 'documents' => [pdfDocument()]])->assertCreated()->json('data.id');

    Sanctum::actingAs(staffWithPermissions(['users.verify']));
    $this->postJson("/api/v1/admin/verification-requests/{$second}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
    expect(LandlordProfile::query()->where('user_id', $owner->id)->value('verification_status')->value)->toBe('verified')
        ->and(AuditLog::query()->where('action', 'verification.approved')->where('auditable_id', $second)->exists())->toBeTrue();

    Sanctum::actingAs($owner);
    $this->postJson('/api/v1/landlord/verification-requests', ['type' => 'owner_identity', 'documents' => [pdfDocument()]])
        ->assertStatus(409)->assertJsonPath('code', 'already_verified');
});

test('the queue and documents follow the subject permission', function () {
    $student = userWithRole('tenant');
    $student->studentProfile()->create([]);
    Sanctum::actingAs($student);
    $userRequest = $this->postJson('/api/v1/tenant/verification-requests', ['type' => 'student', 'documents' => [pdfDocument()]])->json('data.id');
    $owner = userWithRole('landlord');
    $property = Property::factory()->create(['landlord_id' => $owner->id]);
    Sanctum::actingAs($owner);
    $propertyRequest = $this->postJson('/api/v1/landlord/verification-requests', ['type' => 'property_ownership', 'property_id' => $property->id, 'documents' => [pdfDocument()]])->json('data.id');

    Sanctum::actingAs(staffWithPermissions(['users.view']));
    $this->getJson('/api/v1/admin/verification-requests')->assertForbidden();

    Sanctum::actingAs(staffWithPermissions(['properties.verify']));
    $this->getJson('/api/v1/admin/verification-requests')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $propertyRequest);
    $this->getJson("/api/v1/admin/verification-requests/{$userRequest}")->assertNotFound();
    $this->postJson("/api/v1/admin/verification-requests/{$propertyRequest}/reject", ['note' => 'Unreadable'])->assertOk()->assertJsonPath('data.status', 'rejected');

    Sanctum::actingAs(staffWithPermissions(['users.verify']));
    $documentId = $this->getJson("/api/v1/admin/verification-requests/{$userRequest}")->assertOk()->json('data.documents.0.id');
    $this->get("/api/v1/admin/verification-requests/{$userRequest}/documents/{$documentId}")
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect(AuditLog::query()->where('action', 'verification.document_downloaded')->exists())->toBeTrue();
    $this->getJson('/api/v1/admin/verification-requests?filter[status]=pending&filter[type]=student')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/verification-requests?filter[foo]=1')->assertUnprocessable();
    $this->getJson("/api/v1/admin/verification-requests?filter[subject_type]=user&filter[subject_id]={$student->id}")->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $userRequest);
    $this->getJson('/api/v1/admin/verification-requests?filter[subject_type]=user&filter[subject_id]=999999')->assertOk()->assertJsonCount(0, 'data');
});

test('anonymization removes the documents but keeps the decision', function () {
    $student = userWithRole('tenant');
    $student->studentProfile()->create([]);
    Sanctum::actingAs($student);
    $id = $this->postJson('/api/v1/tenant/verification-requests', ['type' => 'student', 'documents' => [pdfDocument()]])->json('data.id');
    $path = VerificationDocument::query()->where('verification_request_id', $id)->value('path');

    $student->delete();
    app(UserAccountService::class)->anonymize($student);

    Storage::disk('private')->assertMissing($path);
    expect(VerificationDocument::query()->count())->toBe(0)
        ->and(VerificationRequest::query()->find($id))->not->toBeNull();
});
