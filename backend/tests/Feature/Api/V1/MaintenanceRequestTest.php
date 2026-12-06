<?php

use App\Enums\RentalStatus;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Rental;
use App\Models\RentalListing;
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
        'status' => RentalStatus::Active,
    ]);
});

test('tenant can create and comment on a maintenance request only for an active rental', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/tenant/maintenance-requests', [
        'rental_id' => $this->rental->id,
        'category' => 'plumbing',
        'title' => 'Water leak',
        'description' => 'There is a leak under the sink.',
    ])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/tenant/maintenance-requests/{$id}/comments", [
        'body' => 'Please visit tomorrow.',
    ])->assertCreated()->assertJsonPath('data.body', 'Please visit tomorrow.');

    $this->getJson('/api/v1/tenant/maintenance-requests')->assertOk()->assertJsonCount(1, 'data');
    expect(MaintenanceRequest::first()->status->value)->toBe('pending');

    $this->rental->forceFill(['status' => RentalStatus::Ended])->save();
    $this->postJson('/api/v1/tenant/maintenance-requests', [
        'rental_id' => $this->rental->id,
        'category' => 'plumbing',
        'title' => 'Old leak',
        'description' => 'Not allowed.',
    ])->assertForbidden()->assertJsonPath('code', 'maintenance_not_allowed');
});

test('owner and staff can start resolve reject and assign maintenance requests', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/tenant/maintenance-requests', [
        'rental_id' => $this->rental->id,
        'category' => 'electrical',
        'title' => 'Light outage',
        'description' => 'The hallway light is out.',
    ])->assertCreated()->json('data.id');

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/start")
        ->assertOk()->assertJsonPath('data.status', 'in_progress');
    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/resolve", ['note' => 'Bulb replaced'])
        ->assertOk()->assertJsonPath('data.status', 'resolved');
    $this->postJson("/api/v1/landlord/maintenance-requests/{$id}/reject", ['reason' => 'Duplicate'])
        ->assertStatus(422);

    $second = new MaintenanceRequest();
    $second->forceFill([
        'rental_id' => $this->rental->id,
        'student_id' => $this->student->id,
        'property_id' => $this->property->id,
        'unit_id' => $this->unit->id,
        'category' => 'plumbing',
        'title' => 'Sink',
        'description' => 'Needs repair',
        'status' => 'pending',
    ]);
    $second->save();

    $this->postJson("/api/v1/landlord/maintenance-requests/{$second->id}/assign", ['assignee_id' => $this->owner->id])
        ->assertOk()->assertJsonPath('data.assigned_to.id', $this->owner->id);

    Sanctum::actingAs(staffWithPermissions(['maintenance.view_all', 'maintenance.manage', 'maintenance.assign']));
    $this->getJson('/api/v1/admin/maintenance-requests')->assertOk()->assertJsonCount(2, 'data');
    $this->postJson("/api/v1/admin/maintenance-requests/{$second->id}/reject", ['reason' => 'Outside scope'])
        ->assertOk()->assertJsonPath('data.status', 'rejected');
});

test('other users cannot read not-yours maintenance requests', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/tenant/maintenance-requests', [
        'rental_id' => $this->rental->id,
        'category' => 'general',
        'title' => 'Door',
        'description' => 'Door repair',
    ])->assertCreated()->json('data.id');

    $otherStudent = userWithRole('tenant');
    Sanctum::actingAs($otherStudent);
    $this->getJson("/api/v1/tenant/maintenance-requests/{$id}")->assertNotFound();
    $this->postJson("/api/v1/tenant/maintenance-requests/{$id}/comments", ['body' => 'no'])->assertNotFound();
});
