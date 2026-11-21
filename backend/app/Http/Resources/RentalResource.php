<?php

namespace App\Http\Resources;

use App\Models\Rental;
use App\Models\StatusHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Rental */
class RentalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $listing = $this->listing;
        $owner = $this->owner;
        $property = $this->property;

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'booking_id' => $this->booking_id,
            'listing' => $listing ? [
                'id' => $listing->id,
                'slug' => $listing->slug,
                'title' => $listing->title,
            ] : null,
            'property' => $property ? ['id' => $property->id, 'title' => $property->title] : null,
            'unit_id' => $this->unit_id,
            'rentable' => ['type' => $this->rentable_type, 'id' => $this->rentable_id],
            'student' => $this->student ? [
                'id' => $this->student->id,
                'name' => $this->student->name,
            ] : null,
            'owner' => $owner ? [
                'id' => $owner->id,
                'name' => $owner->landlordProfile?->display_name ?? $owner->name,
            ] : null,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'occupants_count' => $this->occupants_count,
            'price' => ['amount' => $this->price_amount, 'currency' => $this->currency_code],
            'rental_period' => $this->rental_period,
            'deposit' => $this->deposit_amount === null
                ? null
                : ['amount' => $this->deposit_amount, 'currency' => $this->currency_code],
            'activated_at' => $this->activated_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'cancellation_reason_code' => $this->cancellation_reason_code,
            'cancellation_note' => $this->cancellation_note,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'history' => $this->whenLoaded('histories', fn () => $this->histories->map(fn (StatusHistory $history): array => [
                'from_status' => $history->from_status,
                'to_status' => $history->to_status,
                'actor_id' => $history->actor_id,
                'note' => $history->note,
                'created_at' => $history->created_at?->toIso8601String(),
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
