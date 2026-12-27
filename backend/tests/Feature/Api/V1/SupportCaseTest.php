<?php

use App\Enums\BookingStatus;
use App\Enums\RentalListingStatus;
use App\Enums\RentalStatus;
use App\Models\Booking;
use App\Models\Plan;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\Subscription;
use App\Models\SupportCase;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->student = userWithRole('tenant');
    $this->owner = userWithRole('landlord');
    $this->property = Property::factory()->ownedBy($this->owner)->create();
    $this->unit = PropertyUnit::factory()->create(['property_id' => $this->property->id]);
    $this->listing = RentalListing::factory()->create([
        'unit_id' => $this->unit->id,
        'created_by' => $this->owner->id,
        'status' => RentalListingStatus::Published,
        'published_at' => now(),
    ]);
    $this->booking = Booking::factory()->create([
        'rental_listing_id' => $this->listing->id,
        'tenant_id' => $this->student->id,
        'status' => BookingStatus::Completed,
    ]);
    $this->rental = Rental::factory()->create([
        'booking_id' => $this->booking->id,
        'rental_listing_id' => $this->listing->id,
        'unit_id' => $this->unit->id,
        'property_id' => $this->property->id,
        'student_id' => $this->student->id,
        'owner_id' => $this->owner->id,
        'status' => RentalStatus::Active,
    ]);
});

test('tickets and complaints can be opened and disputes derive both rental parties', function () {
    Sanctum::actingAs($this->student);
    $ticketId = $this->postJson('/api/v1/support-cases', [
        'type' => 'ticket',
        'subject' => 'Account help',
        'description' => 'I need help with my account.',
    ])->assertCreated()->json('data.id');

    $disputeId = $this->postJson('/api/v1/support-cases', [
        'type' => 'dispute',
        'rental_id' => $this->rental->id,
        'subject' => 'Deposit dispute',
        'description' => 'The deposit was not returned.',
    ])->assertCreated()->json('data.id');

    $dispute = SupportCase::findOrFail($disputeId);
    expect($dispute->opened_by)->toBe($this->student->id)
        ->and($dispute->against_user_id)->toBe($this->owner->id);

    $this->getJson("/api/v1/support-cases/{$ticketId}")
        ->assertOk()->assertJsonPath('data.type', 'ticket');
    $this->getJson("/api/v1/support-cases/{$disputeId}")
        ->assertOk()->assertJsonPath('data.status', 'open');

    Sanctum::actingAs($this->owner);
    $this->getJson("/api/v1/support-cases/{$disputeId}")
        ->assertOk();
    $this->getJson("/api/v1/support-cases/{$ticketId}")
        ->assertNotFound();
});

test('dispute requires the rental and unresolved parties cannot use another rental', function () {
    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/support-cases', [
        'type' => 'dispute',
        'subject' => 'Missing',
        'description' => 'Missing rental',
    ])->assertUnprocessable();

    $other = userWithRole('tenant');
    $this->postJson('/api/v1/support-cases', [
        'type' => 'dispute',
        'rental_id' => $this->rental->id,
        'subject' => 'Invalid',
        'description' => 'Not a party',
    ]);

    Sanctum::actingAs($other);
    $this->postJson('/api/v1/support-cases', [
        'type' => 'dispute',
        'rental_id' => $this->rental->id,
        'subject' => 'Invalid',
        'description' => 'Not a party',
    ])->assertForbidden()->assertJsonPath('code', 'support_not_allowed');
});

test('type-scoped staff can assign message resolve reopen and close without leaking internal notes', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/support-cases', [
        'type' => 'ticket',
        'subject' => 'Billing question',
        'description' => 'Please explain a charge.',
    ])->assertCreated()->json('data.id');

    $staff = staffWithPermissions([
        'tickets.view',
        'tickets.manage',
        'support.assign',
    ]);
    Sanctum::actingAs($staff);
    $this->postJson("/api/v1/admin/support-cases/{$id}/assign", ['assignee_id' => $staff->id])
        ->assertOk()->assertJsonPath('data.assigned_to.id', $staff->id);
    $this->postJson("/api/v1/admin/support-cases/{$id}/messages", [
        'body' => 'Internal note',
        'is_internal' => true,
    ])->assertCreated();
    $this->postJson("/api/v1/admin/support-cases/{$id}/status", [
        'status' => 'resolved',
        'note' => 'Explained the charge',
    ])->assertOk()->assertJsonPath('data.status', 'resolved');

    Sanctum::actingAs($this->student);
    $case = $this->getJson("/api/v1/support-cases/{$id}")
        ->assertOk();
    expect(json_encode($case->json()))->not->toContain('Internal note');

    $this->postJson("/api/v1/support-cases/{$id}/reopen")
        ->assertOk()->assertJsonPath('data.status', 'in_progress');

    Sanctum::actingAs($staff);
    $this->postJson("/api/v1/admin/support-cases/{$id}/status", [
        'status' => 'closed',
    ])->assertOk()->assertJsonPath('data.status', 'closed');
});

test('staff who are not a party can view a case and download its attachment through the admin routes', function () {
    Storage::fake('private');
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/support-cases', [
        'type' => 'ticket',
        'subject' => 'Receipt question',
        'description' => 'See the attached receipt.',
    ])->assertCreated()->json('data.id');
    $attachmentId = $this->post("/api/v1/support-cases/{$id}/attachments", [
        'file' => UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n%test\n"),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

    Sanctum::actingAs(staffWithPermissions(['tickets.view']));
    $this->getJson("/api/v1/admin/support-cases/{$id}")
        ->assertOk()->assertJsonPath('data.id', $id);
    $this->get("/api/v1/admin/support-attachments/{$attachmentId}/download")
        ->assertOk();

    Sanctum::actingAs(staffWithPermissions(['complaints.view']));
    $this->getJson("/api/v1/admin/support-cases/{$id}")->assertForbidden();
    $this->getJson("/api/v1/admin/support-attachments/{$attachmentId}/download")->assertForbidden();
});

test('case parties cannot write through the admin routes', function (string $action, array $payload) {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/support-cases', [
        'type' => 'ticket',
        'subject' => 'Account help',
        'description' => 'I need help with my account.',
    ])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/admin/support-cases/{$id}/{$action}", $payload)->assertForbidden();
    // The same answer for a case id that does not exist, so the route does not reveal which ids exist.
    $this->postJson('/api/v1/admin/support-cases/999999/'.$action, $payload)->assertForbidden();

    $case = SupportCase::findOrFail($id);
    expect($case->messages()->count())->toBe(0)
        ->and($case->attachments()->count())->toBe(0)
        ->and($case->status->value)->toBe('open')
        ->and($case->assigned_to)->toBeNull();
})->with([
    'messages' => ['messages', ['body' => 'Written as staff']],
    'status' => ['status', ['status' => 'closed']],
    'attachments' => ['attachments', []],
    'assign' => ['assign', ['assignee_id' => 1]],
]);

test('staff need the manage permission of the case type to write to it', function () {
    Storage::fake('private');
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/support-cases', [
        'type' => 'ticket',
        'subject' => 'Account help',
        'description' => 'I need help with my account.',
    ])->assertCreated()->json('data.id');

    Sanctum::actingAs(staffWithPermissions(['complaints.view', 'complaints.manage']));
    $this->postJson("/api/v1/admin/support-cases/{$id}/messages", ['body' => 'Wrong team'])->assertForbidden();
    $this->post("/api/v1/admin/support-cases/{$id}/attachments", [
        'file' => UploadedFile::fake()->createWithContent('note.pdf', "%PDF-1.4\n%test\n"),
    ], ['Accept' => 'application/json'])->assertForbidden();

    expect(SupportCase::findOrFail($id)->messages()->count())->toBe(0);
});

test('cases opened by Business and Premium subscribers are flagged and listed first (D97)', function () {
    $this->seed(PlanSeeder::class);
    $plans = Plan::query()->get()->keyBy('key');
    $business = userWithRole('landlord');
    $premium = userWithRole('landlord');
    foreach ([[$business, 'business'], [$premium, 'premium']] as [$user, $key]) {
        Subscription::factory()->create(['user_id' => $user->id, 'plan_id' => $plans[$key]->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29)]);
    }
    $open = fn ($user, string $subject) => $this->actingAs($user)->postJson('/api/v1/support-cases', [
        'type' => 'ticket', 'subject' => $subject, 'description' => 'Help needed.',
    ])->assertCreated();

    $open($premium, 'Premium')->assertJsonPath('data.priority', 'premium');
    $this->travel(1)->minutes();
    $open($business, 'Business')->assertJsonPath('data.priority', 'priority');
    $this->travel(1)->minutes();
    $open($this->owner, 'Free')->assertJsonPath('data.priority', 'normal');

    Sanctum::actingAs(staffWithPermissions(['tickets.view']));
    $this->getJson('/api/v1/admin/support-cases?filter[type]=ticket')->assertOk()
        ->assertJsonPath('data.0.subject', 'Premium')
        ->assertJsonPath('data.1.subject', 'Business')
        ->assertJsonPath('data.2.subject', 'Free');
    $this->getJson('/api/v1/admin/support-cases?filter[priority]=priority')->assertOk()->assertJsonCount(1, 'data');
});
