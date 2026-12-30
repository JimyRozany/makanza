<?php

namespace App\Http\Resources;

use App\Models\Booking;
use App\Models\StatusHistory;
use App\Support\ListingContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Booking */
class BookingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $listing = $this->listing;
        $status = $this->status->value;
        $showContact = in_array($status, ['accepted', 'completed'], true);

        return [
            'id' => $this->id,
            'status' => $status,
            'listing' => $listing ? [
                'id' => $listing->id,
                'slug' => $listing->slug,
                'title' => $listing->title,
            ] : null,
            'rentable' => ['type' => $this->rentable_type, 'id' => $this->rentable_id],
            'student' => $this->tenant ? [
                'id' => $this->tenant->id,
                'name' => $this->tenant->name,
                'university' => $this->tenant->studentProfile?->university?->localizedName(),
                'faculty' => $this->tenant->studentProfile?->faculty?->localizedName(),
                'verification_status' => $this->tenant->studentProfile?->verification_status?->value,
                'email' => $showContact ? $this->tenant->email : null,
                'phone' => $showContact ? $this->tenant->phone : null,
            ] : null,
            // D111: the student sees the listing's numbers once the owner accepted the request.
            'owner_contact' => $showContact && $request->user()?->id === $this->tenant_id ? ListingContact::forListing($listing) : null,
            'message' => $this->message,
            'desired_move_in' => $this->desired_move_in?->toDateString(),
            'occupants' => $this->occupants,
            'stay_length_periods' => $this->stay_length_periods,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'response_note' => $this->response_note,
            'responded_at' => $this->responded_at?->toIso8601String(),
            'cancel_reason_code' => $this->cancel_reason_code,
            'cancel_note' => $this->cancel_note,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'rental_id' => $this->whenLoaded('rental', fn () => $this->rental?->id),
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
