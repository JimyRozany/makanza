<?php

use App\Enums\RentalListingStatus;
use App\Models\Commission;
use App\Models\Currency;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Refund;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\RentPayment;
use App\Models\Setting;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    $this->owner = verifiedLandlord();
    $this->student = userWithRole('tenant');
    $this->student->studentProfile()->create([]);
    $property = Property::factory()->ownedBy($this->owner)->create();
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);
    $this->listing = RentalListing::factory()->create([
        'unit_id' => $unit->id,
        'created_by' => $this->owner->id, 'status' => RentalListingStatus::Published, 'published_at' => now(),
    ]);
});

function admSlot(int $days = 3, int $hours = 10): array
{
    return ['starts_at' => now()->addDays($days)->setTime($hours, 0)->toIso8601String(), 'ends_at' => now()->addDays($days)->setTime($hours + 1, 0)->toIso8601String()];
}

function admRental($t): Rental
{
    Sanctum::actingAs($t->student);
    $id = $t->postJson('/api/v1/tenant/bookings', ['listing_id' => $t->listing->id])->assertCreated()->json('data.id');
    Sanctum::actingAs($t->owner);
    $t->postJson("/api/v1/landlord/bookings/{$id}/accept")->assertOk();
    $t->postJson("/api/v1/landlord/bookings/{$id}/complete", ['start_date' => now()->addDays(5)->toDateString(), 'end_date' => now()->addDays(95)->toDateString()])->assertSuccessful();

    return Rental::query()->latest('id')->firstOrFail();
}

test('appointments: student proposes, only the other party confirms, parties can cancel', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/tenant/appointments', ['listing_id' => $this->listing->id] + admSlot())->assertCreated()->json('data.id');
    $this->postJson("/api/v1/tenant/appointments/{$id}/confirm")->assertStatus(422);
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/appointments/{$id}/confirm")->assertOk();
    $this->postJson("/api/v1/landlord/appointments/{$id}/confirm")->assertStatus(422);
    $this->postJson("/api/v1/landlord/appointments/{$id}/cancel", ['reason' => 'busy'])->assertOk();
    $this->postJson("/api/v1/landlord/appointments/{$id}/cancel")->assertStatus(422);
});

test('Stage R D104: the viewer sees the owner contact only once the viewing is confirmed', function () {
    $this->owner->landlordProfile()->updateOrCreate([], ['display_name' => 'Owner Homes', 'contact_phone' => '+201234567890']);
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/tenant/appointments', ['listing_id' => $this->listing->id] + admSlot())
        ->assertCreated()->assertJsonPath('data.owner_contact', null)->json('data.id');

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/appointments/{$id}/confirm")->assertOk()->assertJsonPath('data.owner_contact', null);

    Sanctum::actingAs($this->student);
    $row = collect($this->getJson('/api/v1/tenant/appointments')->assertOk()->json('data'))->firstWhere('id', $id);
    expect($row['owner_contact'])->toBe(['name' => 'Owner Homes', 'phone' => '+201234567890']);
});

test('appointments: owner counter-proposes, student confirms, owner closes as done or no-show only after the start', function () {
    Sanctum::actingAs($this->student);
    $original = $this->postJson('/api/v1/tenant/appointments', ['listing_id' => $this->listing->id] + admSlot(3, 10))->assertCreated()->json('data.id');

    Sanctum::actingAs($this->owner);
    $done = $this->postJson('/api/v1/landlord/appointments', ['listing_id' => $this->listing->id, 'tenant_id' => $this->student->id, 'note' => 'Afternoon works better'] + admSlot(3, 14))
        ->assertCreated()->assertJsonPath('data.status', 'proposed')->assertJsonPath('data.proposed_by', $this->owner->id)->json('data.id');
    $this->postJson("/api/v1/landlord/appointments/{$original}/cancel", ['reason' => 'Afternoon works better'])->assertOk();
    $this->postJson("/api/v1/landlord/appointments/{$done}/confirm")->assertStatus(422);
    $missed = $this->postJson('/api/v1/landlord/appointments', ['listing_id' => $this->listing->id, 'tenant_id' => $this->student->id] + admSlot(4, 14))->assertCreated()->json('data.id');

    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/tenant/appointments/{$done}/confirm")->assertOk();
    $this->postJson("/api/v1/tenant/appointments/{$missed}/confirm")->assertOk();

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/appointments/{$done}/complete")->assertStatus(422)->assertJsonPath('code', 'invalid_transition');

    $this->travel(5)->days();
    $this->postJson("/api/v1/landlord/appointments/{$done}/complete")->assertOk()->assertJsonPath('data.status', 'completed');
    $this->postJson("/api/v1/landlord/appointments/{$missed}/no-show")->assertOk()->assertJsonPath('data.status', 'no_show');
    $this->postJson("/api/v1/landlord/appointments/{$done}/no-show")->assertStatus(422)->assertJsonPath('code', 'invalid_transition');
});

test('appointments: overlap rejected, past slot rejected, validation enforced', function () {
    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/tenant/appointments', ['listing_id' => $this->listing->id] + admSlot())->assertCreated();
    $other = userWithRole('tenant');
    Sanctum::actingAs($other);
    $this->postJson('/api/v1/tenant/appointments', ['listing_id' => $this->listing->id] + admSlot())->assertStatus(409);
    $this->postJson('/api/v1/tenant/appointments', ['listing_id' => $this->listing->id, 'starts_at' => now()->subDay()->toIso8601String(), 'ends_at' => now()->subDay()->addHour()->toIso8601String()])->assertStatus(422);
    $this->postJson('/api/v1/tenant/appointments', ['listing_id' => $this->listing->id, 'starts_at' => 'x', 'ends_at' => 'y'])->assertStatus(422);
});

test('appointments: IDOR on show, confirm and cancel for non-parties', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/tenant/appointments', ['listing_id' => $this->listing->id] + admSlot())->assertCreated()->json('data.id');
    Sanctum::actingAs(userWithRole('tenant'));
    $this->getJson("/api/v1/tenant/appointments/{$id}")->assertNotFound();
    $this->postJson("/api/v1/tenant/appointments/{$id}/cancel")->assertNotFound();
    Sanctum::actingAs(verifiedLandlord());
    $this->postJson("/api/v1/landlord/appointments/{$id}/confirm")->assertNotFound();
    $this->postJson("/api/v1/landlord/appointments/{$id}/cancel")->assertNotFound();
    $this->getJson('/api/v1/landlord/appointments')->assertOk()->assertJsonCount(0, 'data');
});

test('appointments: owner cannot propose on another owner listing; student cannot use foreign booking', function () {
    Sanctum::actingAs(verifiedLandlord());
    $this->postJson('/api/v1/landlord/appointments', ['listing_id' => $this->listing->id, 'tenant_id' => $this->student->id] + admSlot())->assertStatus(404);
    $other = userWithRole('tenant');
    Sanctum::actingAs($this->student);
    $bid = $this->postJson('/api/v1/tenant/bookings', ['listing_id' => $this->listing->id])->json('data.id');
    Sanctum::actingAs($other);
    $this->postJson('/api/v1/tenant/appointments', ['listing_id' => $this->listing->id, 'booking_id' => $bid] + admSlot(4))->assertStatus(422);
});

test('admin endpoints: guests 401, owners/students 403, staff without permission 403', function () {
    $this->getJson('/api/v1/admin/bookings')->assertUnauthorized();
    foreach (['bookings', 'rentals', 'rent-payments', 'refunds', 'commissions'] as $p) {
        Sanctum::actingAs($this->owner);
        $this->getJson("/api/v1/admin/{$p}")->assertForbidden();
        Sanctum::actingAs($this->student);
        $this->getJson("/api/v1/admin/{$p}")->assertForbidden();
        Sanctum::actingAs(staffWithPermissions(['listings.view_all']));
        $this->getJson("/api/v1/admin/{$p}")->assertForbidden();
    }
});

test('admin: view vs manage permissions split on bookings and rentals', function () {
    $rental = admRental($this);
    $viewer = staffWithPermissions(['bookings.view_all', 'rentals.view_all']);
    Sanctum::actingAs($viewer);
    $this->getJson('/api/v1/admin/bookings')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/admin/rentals/{$rental->id}")->assertOk();
    $this->postJson("/api/v1/admin/rentals/{$rental->id}/end")->assertForbidden();
    Sanctum::actingAs(staffWithPermissions(['rentals.view_all', 'rentals.manage']));
    $this->postJson("/api/v1/admin/rentals/{$rental->id}/cancel", ['reason_code' => 'admin'])->assertSuccessful();
    expect($rental->refresh()->status->value)->toBe('cancelled');
});

test('admin: refund approve/process lifecycle, rejection needs a note, no double decision', function () {
    $rental = admRental($this);
    $payment = RentPayment::query()->where('rental_id', $rental->id)->orderBy('id')->firstOrFail();
    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/report-paid")->assertOk();
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/rent-payments/{$payment->id}/confirm")->assertOk();
    $staff = staffWithPermissions(['payments.view', 'payments.record_platform', 'refunds.view', 'refunds.manage']);
    Sanctum::actingAs($staff);
    $this->postJson("/api/v1/admin/rent-payments/{$payment->id}/mark-platform-collected")->assertOk();
    Sanctum::actingAs($this->student);
    $r1 = $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/refunds", ['amount' => '100.00', 'reason' => 'a'])->assertCreated()->json('data.id');
    $r2 = $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/refunds", ['amount' => '50.00', 'reason' => 'b'])->assertCreated()->json('data.id');
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/admin/refunds/{$r1}/approve")->assertForbidden();
    Sanctum::actingAs($staff);
    $this->postJson("/api/v1/admin/refunds/{$r2}/reject")->assertStatus(422);
    $this->postJson("/api/v1/admin/refunds/{$r2}/reject", ['note' => 'no'])->assertOk();
    $this->postJson("/api/v1/admin/refunds/{$r2}/approve")->assertStatus(422);
    $this->postJson("/api/v1/admin/refunds/{$r1}/process")->assertStatus(422);
    $this->postJson("/api/v1/admin/refunds/{$r1}/approve")->assertOk();
    $this->postJson("/api/v1/admin/refunds/{$r1}/approve")->assertStatus(422);
    $this->postJson("/api/v1/admin/refunds/{$r1}/process")->assertOk();
    expect(Refund::find($r1)->status->value)->toBe('processed')->and(Refund::find($r2)->status->value)->toBe('rejected');
});

test('admin: commissions collect/waive once, permission gated', function () {
    foreach (['commission.payer' => 'student', 'commission.type' => 'fixed', 'commission.student_value' => '100', 'commission.due_trigger' => 'rental_created', 'commission.due_after_days' => 0] as $k => $v) {
        Setting::query()->create(['key' => $k, 'value' => $v]);
    }
    $rental = admRental($this);
    $c = Commission::query()->where('rental_id', $rental->id)->firstOrFail();
    Sanctum::actingAs(staffWithPermissions(['commissions.view']));
    $this->getJson('/api/v1/admin/commissions')->assertOk();
    $this->postJson("/api/v1/admin/commissions/{$c->id}/collect")->assertForbidden();
    Sanctum::actingAs(staffWithPermissions(['commissions.view', 'commissions.manage']));
    $this->postJson("/api/v1/admin/commissions/{$c->id}/collect")->assertOk();
    $this->postJson("/api/v1/admin/commissions/{$c->id}/collect")->assertStatus(422);
    $this->postJson("/api/v1/admin/commissions/{$c->id}/waive", ['note' => 'x'])->assertStatus(422);
});

test('admin payments: record requires permission and cannot overpay a paid row', function () {
    $rental = admRental($this);
    $p = RentPayment::query()->where('rental_id', $rental->id)->orderBy('id')->firstOrFail();
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/admin/rent-payments/{$p->id}/record", ['method' => 'cash', 'paid_at' => now()->toDateString()])->assertForbidden();
    Sanctum::actingAs(staffWithPermissions(['payments.view', 'payments.record']));
    $this->postJson("/api/v1/admin/rent-payments/{$p->id}/record", ['method' => 'cash', 'paid_at' => now()->toDateString()])->assertSuccessful();
    $this->postJson("/api/v1/admin/rent-payments/{$p->id}/record", ['method' => 'cash', 'paid_at' => now()->toDateString()])->assertStatus(422);
});
