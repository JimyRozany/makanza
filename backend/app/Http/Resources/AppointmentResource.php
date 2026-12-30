<?php

namespace App\Http\Resources;

use App\Models\ViewingAppointment;
use App\Support\ListingContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ViewingAppointment */
class AppointmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $listing = $this->listing;

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'listing' => $listing ? [
                'id' => $listing->id,
                'slug' => $listing->slug,
                'title' => $listing->title,
            ] : null,
            'booking_id' => $this->booking_id,
            'tenant' => $this->tenant ? ['id' => $this->tenant->id, 'name' => $this->tenant->name] : null,
            'owner_contact' => $this->ownerContact($request),
            'proposed_by' => $this->proposed_by,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'timezone' => $this->timezone,
            'note' => $this->note,
            'cancellation_reason' => $this->cancellation_reason,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * Stage R D104: the viewer sees the owner's numbers once the owner confirmed the viewing (D111: the listing's).
     *
     * @return array{name: string, phone: string|null, whatsapp: string|null}|null
     */
    private function ownerContact(Request $request): ?array
    {
        if ($request->user()?->id !== $this->tenant_id || ! in_array($this->status->value, ['confirmed', 'completed'], true)) {
            return null;
        }

        return ListingContact::forListing($this->listing);
    }
}
