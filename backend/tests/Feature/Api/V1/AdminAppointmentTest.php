<?php

use App\Enums\AppointmentStatus;
use App\Models\ViewingAppointment;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('staff with booking or request access list and view appointments, filtered by status', function () {
    $proposed = ViewingAppointment::factory()->create();
    ViewingAppointment::factory()->create(['status' => AppointmentStatus::Cancelled, 'cancelled_at' => now()]);

    foreach (['bookings.view_all', 'requests.view_all'] as $permission) {
        Sanctum::actingAs(staffWithPermissions([$permission]));

        $this->getJson('/api/v1/admin/appointments')->assertOk()->assertJsonCount(2, 'data');
    }

    $this->getJson('/api/v1/admin/appointments?filter[status]=proposed')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $proposed->id)
        ->assertJsonPath('data.0.tenant.id', $proposed->tenant_id);

    $this->getJson("/api/v1/admin/appointments/{$proposed->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'proposed')
        ->assertJsonPath('data.listing.id', $proposed->rental_listing_id);
});

test('appointments are hidden from staff without access and from students', function () {
    $appointment = ViewingAppointment::factory()->create();

    Sanctum::actingAs(staffWithPermissions(['users.view']));
    $this->getJson('/api/v1/admin/appointments')->assertForbidden();
    $this->getJson("/api/v1/admin/appointments/{$appointment->id}")->assertForbidden();

    Sanctum::actingAs(userWithRole('tenant'));
    $this->getJson('/api/v1/admin/appointments')->assertForbidden();
});

test('an invalid status filter is rejected', function () {
    Sanctum::actingAs(staffWithPermissions(['bookings.view_all']));

    $this->getJson('/api/v1/admin/appointments?filter[status]=done')->assertUnprocessable();
});
