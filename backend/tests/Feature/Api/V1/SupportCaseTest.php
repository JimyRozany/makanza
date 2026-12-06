<?php

use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\SupportCase;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->student = userWithRole('tenant');
    $this->owner = userWithRole('landlord');
    $this->property = Property::factory()->ownedBy($this->owner)->create();
    $this->unit = PropertyUnit::factory()->create(['property_id' => $this->property->id]);
    $this->listing = RentalListing::factory()->create([
        'unit_id' => $this->unit->id,
        'rentable_type' => 'unit',
        'rentable_id' => $this->unit->id,
        'created_by' => $this->owner->id,
        'status' => \App\Enums\RentalListingStatus::Published,
        'published_at' => now(),
    ]);
    $this->booking = \App\Models\Booking::factory()->create([
        'rental_listing_id' => $this->listing->id,
        'tenant_id' => $this->student->id,
        'status' => \App\Enums\BookingStatus::Completed,
    ]);
    $this->rental = Rental::factory()->create([
        'booking_id' => $this->booking->id,
        'rental_listing_id' => $this->listing->id,
        'unit_id' => $this->unit->id,
        'property_id' => $this->property->id,
        'student_id' => $this->student->id,
        'owner_id' => $this->owner->id,
        'status' => \App\Enums\RentalStatus::Active,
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
