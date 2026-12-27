<?php

use App\Enums\RentalListingStatus;
use App\Enums\UserStatus;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\StatusHistory;
use App\Models\User;
use App\Services\ListingWorkflowService;
use App\Services\StatusHistoryRecorder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Auth;

test('status changes are recorded through the generic recorder with morph aliases', function () {
    $user = User::factory()->create(['status' => UserStatus::Active]);
    Auth::login($user);

    $user->update(['status' => UserStatus::Pending]);

    $history = StatusHistory::query()->sole();
    expect($history->subject_type)->toBe('user')
        ->and($history->subject_id)->toBe($user->id)
        ->and($history->from_status)->toBe('active')
        ->and($history->to_status)->toBe('pending')
        ->and($history->actor_id)->toBe($user->id)
        ->and($history->subject)->toBeInstanceOf(User::class)
        ->and($history->subject->is($user))->toBeTrue();
});

test('listing histories use the listing morph alias and retain actor and reason', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $actor = userWithRole('platform_owner');
    $property = Property::factory()->create();
    $listing = RentalListing::factory()->create([
        'unit_id' => PropertyUnit::factory()->create(['property_id' => $property->id])->id,
        'created_by' => $property->landlord_id,
        'status' => RentalListingStatus::PendingReview,
    ]);

    app(ListingWorkflowService::class)->reject($listing, $actor, 'Missing documents');

    $history = StatusHistory::query()->sole();
    expect($history->subject_type)->toBe('listing')
        ->and($history->subject_id)->toBe($listing->id)
        ->and($history->from_status)->toBe(RentalListingStatus::PendingReview->value)
        ->and($history->to_status)->toBe(RentalListingStatus::Rejected->value)
        ->and($history->actor_id)->toBe($actor->id)
        ->and($history->note)->toBe('Missing documents')
        ->and($history->subject)->toBeInstanceOf(RentalListing::class)
        ->and($history->subject->is($listing))->toBeTrue();
});

test('status history records cannot be updated or deleted', function () {
    $subject = User::factory()->create();
    $history = app(StatusHistoryRecorder::class)->record($subject, null, 'active');

    expect(fn () => $history->update(['note' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $history->delete())->toThrow(LogicException::class);
});

test('property and rentable status changes are recorded with their model aliases', function () {
    $property = Property::factory()->create();
    $property->status = 'archived';
    $property->save();

    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);
    $unit->status = 'archived';
    $unit->save();

    expect(StatusHistory::query()->orderBy('id')->pluck('subject_type')->all())
        ->toBe(['property', 'unit']);
});
