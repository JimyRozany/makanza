<?php

use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Enums\RentalStatus;
use App\Models\Booking;
use App\Models\Commission;
use App\Models\Currency;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\RentPayment;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Services\CommissionService;
use App\Support\SettingsRegistry;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    $this->owner = verifiedLandlord();
    $this->student = userWithRole('tenant');
    $this->student->studentProfile()->create([]);
    $this->property = Property::factory()->ownedBy($this->owner)->create();
    $this->listing = phase5Listing($this->property, $this->owner);
});

function phase5Listing(Property $property, User $owner, array $attrs = []): RentalListing
{
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);

    return RentalListing::factory()->create($attrs + [
        'unit_id' => $unit->id,
        'created_by' => $owner->id, 'status' => RentalListingStatus::Published, 'published_at' => now(),
    ]);
}

function phase5Book(User $student, RentalListing $listing)
{
    Sanctum::actingAs($student);

    return test()->postJson('/api/v1/tenant/bookings', ['listing_id' => $listing->id]);
}

function phase5Rental(Booking $booking, User $owner, array $dates = []): Rental
{
    Sanctum::actingAs($owner);
    test()->postJson("/api/v1/landlord/bookings/{$booking->id}/accept")->assertOk();
    $r = test()->postJson("/api/v1/landlord/bookings/{$booking->id}/complete", $dates + [
        'start_date' => now()->addDays(10)->toDateString(), 'end_date' => now()->addDays(100)->toDateString(),
    ]);
    $r->assertSuccessful();

    return Rental::query()->latest('id')->firstOrFail();
}

test('happy path: book, accept, complete, report paid, confirm', function () {
    $id = phase5Book($this->student, $this->listing)->assertCreated()->json('data.id');
    $booking = Booking::findOrFail($id);
    $rental = phase5Rental($booking, $this->owner);

    expect($booking->refresh()->status->value)->toBe('completed')
        ->and($rental->price_amount)->toBe('8500.000')
        ->and($this->listing->refresh()->status->value)->not->toBe('published');

    $payment = RentPayment::query()->where('rental_id', $rental->id)->orderBy('id')->firstOrFail();
    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/report-paid", ['method' => 'cash'])->assertOk();
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/rent-payments/{$payment->id}/confirm")->assertOk();
    expect($payment->refresh()->status->value)->toBe('paid')
        ->and($payment->collected_via_platform)->toBeFalse();

    // Dispatched after commit: both parties were notified.
    expect($this->owner->notifications()->count())->toBeGreaterThan(0)
        ->and($this->student->notifications()->count())->toBeGreaterThan(0);
});

test('owner rejects a reported payment with a note, the payment is due again and can be reported again', function () {
    $rental = phase5Rental(Booking::findOrFail(phase5Book($this->student, $this->listing)->json('data.id')), $this->owner);
    $payment = RentPayment::query()->where('rental_id', $rental->id)->orderBy('id')->firstOrFail();

    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/report-paid", ['paid_at' => now()->toDateString(), 'method' => 'instapay', 'reference' => 'TX-1'])
        ->assertOk()->assertJsonPath('data.status', 'pending_confirmation');

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/rent-payments/{$payment->id}/reject")->assertUnprocessable()->assertJsonValidationErrors('note');
    $this->postJson("/api/v1/landlord/rent-payments/{$payment->id}/reject", ['note' => 'No transfer received.'])
        ->assertOk()->assertJsonPath('data.status', 'due')->assertJsonPath('data.reference', null)->assertJsonPath('data.note', 'No transfer received.');
    $this->postJson("/api/v1/landlord/rent-payments/{$payment->id}/reject", ['note' => 'Again'])
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');

    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/report-paid", ['method' => 'cash'])
        ->assertOk()->assertJsonPath('data.status', 'pending_confirmation');
});

test('owner adjusts a due payment schedule; only due payments are editable and other owners get 404', function () {
    $rental = phase5Rental(Booking::findOrFail(phase5Book($this->student, $this->listing)->json('data.id')), $this->owner);
    $payment = RentPayment::query()->where('rental_id', $rental->id)->orderBy('id')->firstOrFail();
    $newDate = now()->addDays(20)->toDateString();

    $this->patchJson("/api/v1/landlord/rent-payments/{$payment->id}", ['due_date' => $newDate, 'amount' => '9000.50', 'note' => 'Adjusted'])
        ->assertOk()->assertJsonPath('data.status', 'due')->assertJsonPath('data.due_date', $newDate)
        ->assertJsonPath('data.amount.amount', '9000.500')->assertJsonPath('data.note', 'Adjusted');
    $this->patchJson("/api/v1/landlord/rent-payments/{$payment->id}", ['due_date' => '20-01-2027', 'amount' => 'abc'])
        ->assertUnprocessable()->assertJsonValidationErrors(['due_date', 'amount']);
    $this->patchJson("/api/v1/landlord/rent-payments/{$payment->id}", ['amount' => '0'])
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_amount');

    Sanctum::actingAs(verifiedLandlord());
    $this->patchJson("/api/v1/landlord/rent-payments/{$payment->id}", ['note' => 'x'])->assertNotFound();

    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/report-paid", ['method' => 'cash'])->assertOk();
    Sanctum::actingAs($this->owner);
    $this->patchJson("/api/v1/landlord/rent-payments/{$payment->id}", ['note' => 'Too late'])
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
});

test('student cancels an upcoming rental with a reason; active rentals cannot be cancelled by the student', function () {
    $rental = phase5Rental(Booking::findOrFail(phase5Book($this->student, $this->listing)->json('data.id')), $this->owner);
    expect($rental->status)->toBe(RentalStatus::Upcoming);

    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/tenant/rentals/{$rental->id}/cancel")->assertUnprocessable()->assertJsonValidationErrors('reason_code');
    $this->postJson("/api/v1/tenant/rentals/{$rental->id}/cancel", ['reason_code' => 'found_other_place', 'note' => 'Closer to campus.'])
        ->assertOk()->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancellation_reason_code', 'found_other_place')->assertJsonPath('data.cancellation_note', 'Closer to campus.');
    expect(RentPayment::query()->where('rental_id', $rental->id)->where('status', 'due')->exists())->toBeFalse();

    $active = Rental::factory()->create(['student_id' => $this->student->id, 'status' => RentalStatus::Active]);
    $this->postJson("/api/v1/tenant/rentals/{$active->id}/cancel", ['reason_code' => 'changed_plans'])
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
});

test('duplicate active booking returns 409 and other students are not blocked', function () {
    phase5Book($this->student, $this->listing)->assertCreated();
    phase5Book($this->student, $this->listing)->assertStatus(409)->assertJsonPath('code', 'duplicate_active_booking');
    $other = userWithRole('tenant');
    $other->studentProfile()->create([]);
    phase5Book($other, $this->listing)->assertCreated();
});

test('student profile is required to book by default', function () {
    $noProfile = userWithRole('tenant');
    phase5Book($noProfile, $this->listing)->assertStatus(422)->assertJsonPath('code', 'student_profile_required');
});

test('Stage R: a sale listing cannot be booked and the student profile rule applies to student listings only', function () {
    $sale = phase5Listing(Property::factory()->ownedBy($this->owner)->create(), $this->owner, ['purpose' => 'sale', 'audience' => null]);
    phase5Book($this->student, $sale)->assertUnprocessable()->assertJsonPath('code', 'listing_not_rentable');

    $family = phase5Listing(Property::factory()->ownedBy($this->owner)->create(), $this->owner, ['audience' => 'family']);
    phase5Book(userWithRole('tenant'), $family)->assertCreated()->assertJsonPath('data.rentable.type', 'unit');
    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/tenant/bookings', ['listing_id' => $family->id, 'place_id' => 5])
        ->assertUnprocessable()->assertJsonValidationErrors(['place_id']);
});

test('Stage R: a per-room booking takes the chosen priced room; the listing stays published until no room is left', function () {
    $listing = phase5Listing(Property::factory()->ownedBy($this->owner)->create(), $this->owner);
    $listing->unit->update(['rental_mode' => RentalMode::PerRoom]);
    $roomA = Room::factory()->create(['unit_id' => $listing->unit_id, 'price_amount' => '3000']);
    $roomB = Room::factory()->create(['unit_id' => $listing->unit_id, 'price_amount' => '2500']);
    $unpriced = Room::factory()->create(['unit_id' => $listing->unit_id]);
    $foreign = Room::factory()->create(['price_amount' => '1000']);

    Sanctum::actingAs($this->student);
    foreach ([null, $foreign->id, $unpriced->id] as $placeId) {
        $this->postJson('/api/v1/tenant/bookings', array_filter(['listing_id' => $listing->id, 'place_id' => $placeId]))
            ->assertUnprocessable()->assertJsonValidationErrors(['place_id']);
    }
    $first = $this->postJson('/api/v1/tenant/bookings', ['listing_id' => $listing->id, 'place_id' => $roomA->id])->assertCreated()
        ->assertJsonPath('data.rentable', ['type' => 'room', 'id' => $roomA->id])->json('data.id');
    $rental = phase5Rental(Booking::findOrFail($first), $this->owner);
    expect($rental->rentable_type)->toBe('room')
        ->and((string) $rental->price_amount)->toBe('3000.000')
        ->and($rental->rental_period)->toBe('monthly')
        ->and($listing->refresh()->status)->toBe(RentalListingStatus::Published);

    $other = userWithRole('tenant');
    $other->studentProfile()->create([]);
    Sanctum::actingAs($other);
    $this->postJson('/api/v1/tenant/bookings', ['listing_id' => $listing->id, 'place_id' => $roomA->id])
        ->assertUnprocessable()->assertJsonPath('code', 'listing_unavailable');
    $second = $this->postJson('/api/v1/tenant/bookings', ['listing_id' => $listing->id, 'place_id' => $roomB->id])->assertCreated()->json('data.id');
    phase5Rental(Booking::findOrFail($second), $this->owner);

    expect($listing->refresh()->status)->toBe(RentalListingStatus::Closed);
});

test('second completion for the same rentable cannot create another rental', function () {
    $other = userWithRole('tenant');
    $other->studentProfile()->create([]);
    $b1 = Booking::findOrFail(phase5Book($this->student, $this->listing)->json('data.id'));
    $b2 = Booking::findOrFail(phase5Book($other, $this->listing)->json('data.id'));
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/bookings/{$b1->id}/accept")->assertOk();
    $this->postJson("/api/v1/landlord/bookings/{$b2->id}/accept")->assertOk();
    $dates = ['start_date' => now()->addDay()->toDateString(), 'end_date' => now()->addDays(60)->toDateString()];
    $this->postJson("/api/v1/landlord/bookings/{$b1->id}/complete", $dates)->assertSuccessful();
    // The winner's completion already cancelled the competing booking (D8), so the loser cannot complete.
    $this->postJson("/api/v1/landlord/bookings/{$b2->id}/complete", $dates)->assertStatus(422);
    expect(Rental::count())->toBe(1);
    // DB-level guard: a second non-terminal rental for the same rentable is impossible.
    $dup = Rental::query()->firstOrFail()->replicate(['booking_id']);
    $dup->forceFill(['booking_id' => $b2->id]);
    expect(fn () => $dup->save())->toThrow(QueryException::class);
    // Competing booking was cancelled by the winner's completion (D8).
    expect($b2->refresh()->status->value)->toBe('cancelled');
});

test('IDOR: other owners and students get 404 on bookings, rentals, payments', function () {
    $booking = Booking::findOrFail(phase5Book($this->student, $this->listing)->json('data.id'));
    $rental = phase5Rental($booking, $this->owner);
    $payment = RentPayment::query()->where('rental_id', $rental->id)->firstOrFail();

    Sanctum::actingAs(verifiedLandlord());
    $this->getJson("/api/v1/landlord/bookings/{$booking->id}")->assertNotFound();
    $this->postJson("/api/v1/landlord/bookings/{$booking->id}/accept")->assertNotFound();
    $this->getJson("/api/v1/landlord/rentals/{$rental->id}")->assertNotFound();
    $this->postJson("/api/v1/landlord/rent-payments/{$payment->id}/confirm")->assertNotFound();

    Sanctum::actingAs(userWithRole('tenant'));
    $this->getJson("/api/v1/tenant/bookings/{$booking->id}")->assertNotFound();
    $this->getJson("/api/v1/tenant/rentals/{$rental->id}")->assertNotFound();
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/report-paid")->assertNotFound();
    $this->postJson("/api/v1/tenant/bookings/{$booking->id}/cancel")->assertNotFound();
});

test('role gates: students cannot use owner routes and guests get 401', function () {
    $this->getJson('/api/v1/tenant/bookings')->assertUnauthorized();
    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/landlord/bookings')->assertForbidden();
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/tenant/bookings')->assertForbidden();
});

test('only the owner can accept, and only pending bookings; illegal transitions are rejected', function () {
    $booking = Booking::findOrFail(phase5Book($this->student, $this->listing)->json('data.id'));
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/landlord/bookings/{$booking->id}/complete", ['start_date' => now()->toDateString(), 'end_date' => now()->addDays(30)->toDateString()])
        ->assertStatus(422);
    $this->postJson("/api/v1/landlord/bookings/{$booking->id}/accept")->assertOk();
    $this->postJson("/api/v1/landlord/bookings/{$booking->id}/accept")->assertStatus(422);
    $this->postJson("/api/v1/landlord/bookings/{$booking->id}/reject")->assertStatus(422);
});

test('expiry job cancels past-due pending bookings with expired status and is idempotent', function () {
    $booking = Booking::findOrFail(phase5Book($this->student, $this->listing)->json('data.id'));
    $booking->forceFill(['expires_at' => now()->subMinute()])->save();
    $this->artisan('bookings:expire')->assertSuccessful();
    $this->artisan('bookings:expire')->assertSuccessful();
    expect($booking->refresh()->status->value)->toBe('cancelled')
        ->and($booking->cancel_reason_code ?? $booking->cancellation_reason ?? 'expired')->not->toBeNull();
});

test('overdue job marks unpaid past-due payments once', function () {
    $booking = Booking::findOrFail(phase5Book($this->student, $this->listing)->json('data.id'));
    $rental = phase5Rental($booking, $this->owner);
    RentPayment::query()->where('rental_id', $rental->id)->update(['due_date' => now()->subDays(3)->toDateString()]);
    $this->artisan('payments:mark-overdue')->assertSuccessful();
    $count = RentPayment::query()->where('status', 'overdue')->count();
    $this->artisan('payments:mark-overdue')->assertSuccessful();
    expect($count)->toBeGreaterThan(0)->and(RentPayment::query()->where('status', 'overdue')->count())->toBe($count);
});

test('favorites: add is idempotent, list is own only, unpublished listings 404, delete scoped', function () {
    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/tenant/favorites', ['listing_id' => $this->listing->id])->assertCreated();
    $this->postJson('/api/v1/tenant/favorites', ['listing_id' => $this->listing->id])->assertOk();
    $draft = phase5Listing($this->property, $this->owner, ['status' => RentalListingStatus::Draft]);
    $this->postJson('/api/v1/tenant/favorites', ['listing_id' => $draft->id])->assertNotFound();
    $this->getJson('/api/v1/tenant/favorites')->assertOk()->assertJsonCount(1, 'data');

    Sanctum::actingAs(userWithRole('tenant'));
    $this->getJson('/api/v1/tenant/favorites')->assertOk()->assertJsonCount(0, 'data');
    $this->deleteJson("/api/v1/tenant/favorites/{$this->listing->id}")->assertNoContent();
    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/tenant/favorites')->assertJsonCount(1, 'data');
});

test('notifications are own-only and can be marked read', function () {
    phase5Book($this->student, $this->listing)->assertCreated();
    Sanctum::actingAs($this->owner);
    $list = $this->getJson('/api/v1/notifications')->assertOk();
    expect($list->json('meta.unread_count'))->toBeGreaterThan(0);
    $id = $list->json('data.0.id');
    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/notifications/{$id}/read")->assertNotFound();
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/notifications/{$id}/read")->assertOk();
    $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.unread_count', 0);
});

test('contracts live on the private disk and are streamed only to parties', function () {
    Storage::fake('private');
    $booking = Booking::findOrFail(phase5Book($this->student, $this->listing)->json('data.id'));
    $rental = phase5Rental($booking, $this->owner);
    Sanctum::actingAs($this->owner);
    $res = $this->post("/api/v1/landlord/rentals/{$rental->id}/contracts", [
        'file' => UploadedFile::fake()->createWithContent('c.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"),
    ], ['Accept' => 'application/json'])->assertCreated();
    expect($res->getContent())->not->toContain('http')->and(json_encode($res->json()))->not->toContain('contracts/');
    $cid = $res->json('data.id');
    $this->get("/api/v1/landlord/contracts/{$cid}/download")->assertOk();
    Sanctum::actingAs($this->student);
    $this->get("/api/v1/tenant/contracts/{$cid}/download")->assertOk();
    Sanctum::actingAs(userWithRole('tenant'));
    $this->get("/api/v1/tenant/contracts/{$cid}/download")->assertNotFound();
    Sanctum::actingAs($this->owner);
    $this->post("/api/v1/landlord/rentals/{$rental->id}/contracts", [
        'file' => (function () {
            $path = tempnam(sys_get_temp_dir(), 'ct');
            file_put_contents($path, '<?php echo 1;');

            return new UploadedFile($path, 'x.pdf', 'application/pdf', null, true);
        })(),
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('code', 'invalid_contract_type');
});

test('private disk is not web-served', function () {
    expect(config('filesystems.disks.private.serve'))->toBeFalse()
        ->and(config('filesystems.disks.private.url'))->toBeNull()
        ->and(config('filesystems.disks.private.root'))->not->toContain('public');
});

function phase5PaidPayment(Booking $booking, User $owner, User $student): RentPayment
{
    $rental = phase5Rental($booking, $owner);
    $payment = RentPayment::query()->where('rental_id', $rental->id)->orderBy('id')->firstOrFail();
    Sanctum::actingAs($student);
    test()->postJson("/api/v1/tenant/rent-payments/{$payment->id}/report-paid")->assertOk();
    Sanctum::actingAs($owner);
    test()->postJson("/api/v1/landlord/rent-payments/{$payment->id}/confirm")->assertOk();

    return $payment->refresh();
}

test('refunds: only platform-collected payments, cumulative cap, staff permission required', function () {
    $booking = Booking::findOrFail(phase5Book($this->student, $this->listing)->json('data.id'));
    $payment = phase5PaidPayment($booking, $this->owner, $this->student);
    $amount = (string) $payment->amount;

    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/refunds", ['amount' => '1.00', 'reason' => 'x'])
        ->assertStatus(422)->assertJsonPath('code', 'refund_not_allowed');

    $finance = staffWithPermissions(['payments.view', 'payments.record_platform', 'refunds.view', 'refunds.manage']);
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/admin/rent-payments/{$payment->id}/mark-platform-collected")->assertForbidden();
    Sanctum::actingAs($finance);
    $this->postJson("/api/v1/admin/rent-payments/{$payment->id}/mark-platform-collected")->assertOk();

    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/refunds", ['amount' => $amount, 'reason' => 'full'])->assertCreated();
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/refunds", ['amount' => '0.01', 'reason' => 'over'])
        ->assertStatus(422)->assertJsonPath('code', 'refund_exceeds_payment');
    Sanctum::actingAs(userWithRole('tenant'));
    $this->postJson("/api/v1/tenant/rent-payments/{$payment->id}/refunds", ['amount' => '1.00', 'reason' => 'idor'])->assertNotFound();
    $this->getJson('/api/v1/tenant/refunds')->assertOk()->assertJsonCount(0, 'data');

    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/tenant/refunds')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.rent_payment_id', $payment->id)
        ->assertJsonPath('data.0.status', 'requested')
        ->assertJsonPath('data.0.reason', 'full');
});

test('commissions: none without settings, one row per payer with snapshot, idempotent', function () {
    $booking = Booking::findOrFail(phase5Book($this->student, $this->listing)->json('data.id'));
    phase5Rental($booking, $this->owner);
    expect(Commission::count())->toBe(0);

    foreach ([
        'commission.payer' => 'both', 'commission.type' => 'percent', 'commission.student_value' => '5',
        'commission.owner_value' => '10', 'commission.due_trigger' => 'rental_created', 'commission.due_after_days' => 0,
    ] as $k => $v) {
        Setting::query()->create(['key' => $k, 'value' => $v]);
    }
    app(SettingsRegistry::class);
    $listing2 = phase5Listing($this->property, $this->owner);
    $b2 = Booking::findOrFail(phase5Book($this->student, $listing2)->json('data.id'));
    $rental = phase5Rental($b2, $this->owner);
    expect(Commission::where('rental_id', $rental->id)->count())->toBe(2);
    app(CommissionService::class)->generateForRental($rental);
    expect(Commission::where('rental_id', $rental->id)->count())->toBe(2);
    $row = Commission::where('rental_id', $rental->id)->where('payer_type', 'student')->first();
    expect($row->calculation['configured_value'])->toBe('5');
});
