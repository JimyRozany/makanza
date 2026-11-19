<?php

use App\Enums\PropertyApprovalStatus;
use App\Enums\UserStatus;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\StatusHistory;
use App\Models\User;
use App\Services\PropertyApprovalService;
use App\Services\StatusHistoryRecorder;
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

test('property approval histories use their dedicated morph alias and retain actor and reason', function () {
    $actor = User::factory()->create();
    $property = Property::factory()->pending()->create();

    app(PropertyApprovalService::class)->reject($property, $actor, 'Missing documents');

    $history = StatusHistory::query()->sole();
    expect($history->subject_type)->toBe('property_approval')
        ->and($history->subject_id)->toBe($property->id)
        ->and($history->from_status)->toBe(PropertyApprovalStatus::Pending->value)
        ->and($history->to_status)->toBe(PropertyApprovalStatus::Rejected->value)
        ->and($history->actor_id)->toBe($actor->id)
        ->and($history->note)->toBe('Missing documents')
        ->and($history->subject)->toBeInstanceOf(Property::class)
        ->and($history->subject->is($property))->toBeTrue();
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
