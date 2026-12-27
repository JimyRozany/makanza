<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Campaign;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Property-level featuring (8.2, #44). Property approval was removed in Stage R (D103); featuring moves to
 * listings in R6 (D94).
 */
class PropertyFeatureService
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * Feature or unfeature a property. 8.2 (#44): optional `featured_until` and featuring campaign; with an active
     * `featured` campaign and no explicit end, the placement ends with the campaign.
     */
    public function setFeatured(Property $property, bool $featured, User $actor, ?\DateTimeInterface $until = null, ?Campaign $campaign = null): Property
    {
        return DB::transaction(function () use ($property, $featured, $actor, $until, $campaign): Property {
            $lockedProperty = Property::query()->lockForUpdate()->findOrFail($property->id);
            if ($campaign !== null) {
                $campaign = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
                if ($campaign->type !== 'featured' || $campaign->status !== 'active') {
                    throw new ApiException('campaign_not_active', 'Featured placements need an active featured campaign.', 422);
                }
                if ($until === null) {
                    $until = $campaign->ends_at;
                } elseif ($campaign->ends_at !== null && $until > $campaign->ends_at) {
                    throw new ApiException('featured_until_after_campaign', 'The placement cannot outlast its campaign.', 422);
                }
            }
            $old = ['is_featured' => $lockedProperty->is_featured, 'featured_until' => $lockedProperty->featured_until?->toIso8601String(), 'featured_campaign_id' => $lockedProperty->featured_campaign_id];
            $lockedProperty->forceFill([
                'is_featured' => $featured,
                'featured_at' => $featured ? now() : null,
                'featured_until' => $featured ? $until : null,
                'featured_campaign_id' => $featured ? $campaign?->id : null,
            ])->save();
            $this->auditLogger->record(
                $featured ? 'property.featured' : 'property.unfeatured',
                $lockedProperty,
                $old,
                ['is_featured' => $featured, 'featured_until' => $lockedProperty->featured_until?->toIso8601String(), 'featured_campaign_id' => $lockedProperty->featured_campaign_id],
                $actor,
            );

            return $lockedProperty->refresh();
        });
    }
}
