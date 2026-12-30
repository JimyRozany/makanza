<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RentalListingResource extends JsonResource
{
    /**
     * Stage R: the offer (sale or rent) on a property's hidden unit.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $unit = $this->unit;

        return [
            'id' => $this->id,
            'created_by' => $this->created_by,
            'property_id' => $unit?->property_id,
            'unit_id' => $this->unit_id,
            'purpose' => $this->purpose?->value,
            'audience' => $this->audience?->value,
            'rental_mode' => $this->rentalMode()->value,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            // D111: owner and admin only; seekers get them through owner_contact after acceptance.
            'contact_phone' => $this->contact_phone,
            'contact_whatsapp' => $this->contact_whatsapp,
            'price' => ['amount' => $this->price_amount, 'currency' => $this->currency_code],
            'price_negotiable' => (bool) $this->price_negotiable,
            'payment_method' => $this->payment_method?->value,
            'installment_details' => $this->installment_details,
            'deposit' => $this->deposit_amount === null
                ? null
                : ['amount' => $this->deposit_amount, 'currency' => $this->currency_code],
            'min_duration_months' => $this->min_duration_months,
            'included_utilities' => $this->included_utilities ?? [],
            'available_from' => $this->available_from?->toDateString(),
            'available_until' => $this->available_until?->toDateString(),
            'status' => $this->status->value,
            'expires_at' => $this->expires_at?->toIso8601String(),
            // Stage R D98: paused because the plan limit went down; comes back on the next subscription.
            'plan_paused' => $this->plan_paused_at !== null,
            // Stage R D94, D95: listing-level featuring and the plan priority used by the default search order.
            'is_featured' => $this->isFeatured(),
            'featured_until' => $this->featured_until?->toIso8601String(),
            'featured_source' => $this->featured_source?->value,
            'featured_campaign_id' => $this->featured_campaign_id,
            'priority_tier' => $this->priority_tier,
            'edited_needs_review' => (bool) $this->edited_needs_review,
            'edited_at' => $this->edited_at?->toIso8601String(),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'reviewed_by' => $this->reviewed_by,
            'rejection_reason' => $this->rejection_reason,
            'property' => $this->whenLoaded('unit', fn () => $unit?->relationLoaded('property') && $unit->property ? ['id' => $unit->property->id, 'title' => $unit->property->title] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
