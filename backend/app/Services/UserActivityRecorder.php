<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\MaintenanceRequest;
use App\Models\Review;
use App\Models\SupportCase;
use App\Models\UserActivity;
use Illuminate\Database\Eloquent\Model;

/**
 * `user_activities` (7.2-D, D39): non-sensitive domain events, ids only. The first set is what a
 * student or owner starts themselves: bookings, reviews, maintenance requests and support cases.
 * Sensitive and staff actions stay in `audit_logs`.
 */
class UserActivityRecorder
{
    /** Hooks the `created` event of the models whose creation is a user activity. */
    public static function listen(): void
    {
        Booking::created(fn (Booking $booking) => app(self::class)->record($booking->tenant_id, 'booking.created', $booking, ['listing_id' => $booking->rental_listing_id]));
        Review::created(fn (Review $review) => app(self::class)->record($review->author_id, 'review.created', $review, ['rental_id' => $review->rental_id]));
        MaintenanceRequest::created(fn (MaintenanceRequest $request) => app(self::class)->record($request->student_id, 'maintenance_request.created', $request, ['rental_id' => $request->rental_id]));
        SupportCase::created(fn (SupportCase $case) => app(self::class)->record($case->opened_by, 'support_case.opened', $case, ['type' => $case->type instanceof \BackedEnum ? $case->type->value : $case->type]));
    }

    /** @param array<string, int|string|null> $metadata */
    public function record(?int $userId, string $action, ?Model $subject = null, array $metadata = []): ?UserActivity
    {
        if ($userId === null) {
            return null;
        }

        return UserActivity::query()->create([
            'user_id' => $userId,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => array_filter($metadata, fn ($value) => $value !== null) ?: null,
            'created_at' => now(),
        ]);
    }
}
