<?php

namespace App\Services;

use App\Enums\PropertyApprovalStatus;
use App\Exceptions\ApiException;
use App\Models\Campaign;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PropertyApprovalService
{
    public function __construct(
        private StatusHistoryRecorder $historyRecorder,
        private AuditLogger $auditLogger,
        private ListingWorkflowService $listingWorkflow,
        private Notifier $notifier,
    ) {}

    public function approve(Property $property, User $actor): Property
    {
        return $this->transition($property, $actor, PropertyApprovalStatus::Approved, null, [PropertyApprovalStatus::Pending], 'property.approved');
    }

    public function reject(Property $property, User $actor, string $reason): Property
    {
        return $this->transition($property, $actor, PropertyApprovalStatus::Rejected, $reason, [PropertyApprovalStatus::Pending], 'property.rejected');
    }

    public function revoke(Property $property, User $actor, string $reason): Property
    {
        return $this->transition($property, $actor, PropertyApprovalStatus::Rejected, $reason, [PropertyApprovalStatus::Approved], 'property.approval_revoked');
    }

    public function resubmit(Property $property, User $actor): Property
    {
        return $this->transition($property, $actor, PropertyApprovalStatus::Pending, null, [PropertyApprovalStatus::Rejected], 'property.resubmitted');
    }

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

    /** Tell the owner about a review decision on their property (resubmission is the owner's own action). */
    private function notifyOwner(Property $property, string $action, ?string $reason): void
    {
        [$title, $body] = match ($action) {
            'property.approved' => ['Property approved', "\"{$property->title}\" was approved. Its listings are published once MAKANZA approves them."],
            'property.rejected' => ['Property not approved', "\"{$property->title}\" was not approved: {$reason} Edit it and submit it again."],
            'property.approval_revoked' => ['Property approval withdrawn', "\"{$property->title}\" is no longer approved: {$reason} Its listings are hidden until it is approved again."],
            default => [null, null],
        };
        if ($title !== null) {
            $this->notifier->send($property->landlord, $action, $title, $body, ['property_id' => $property->id]);
        }
    }

    /** @param list<PropertyApprovalStatus> $allowedFrom */
    private function transition(
        Property $property,
        User $actor,
        PropertyApprovalStatus $to,
        ?string $note,
        array $allowedFrom,
        string $action,
    ): Property {
        return DB::transaction(function () use ($property, $actor, $to, $note, $allowedFrom, $action): Property {
            $lockedProperty = Property::query()->lockForUpdate()->findOrFail($property->id);
            $from = $lockedProperty->approval_status;
            if (! in_array($from, $allowedFrom, true)) {
                throw new ApiException('invalid_transition', 'The property approval transition is not allowed.', 422);
            }

            $lockedProperty->forceFill([
                'approval_status' => $to,
                'approval_reviewed_by' => $to === PropertyApprovalStatus::Pending ? null : $actor->id,
                'approval_reviewed_at' => $to === PropertyApprovalStatus::Pending ? null : now(),
                'approval_rejection_reason' => $to === PropertyApprovalStatus::Rejected ? $note : null,
            ])->save();

            $this->historyRecorder->record($lockedProperty, $from->value, $to->value, $actor->id, $note, 'property_approval');
            $this->auditLogger->record(
                $action,
                $lockedProperty,
                ['approval_status' => $from->value],
                ['approval_status' => $to->value, 'approval_rejection_reason' => $to === PropertyApprovalStatus::Rejected ? $note : null],
                $actor,
            );
            if ($from === PropertyApprovalStatus::Approved && $to !== PropertyApprovalStatus::Approved) {
                $this->listingWorkflow->pausePublishedForProperty($lockedProperty, $actor, 'Property approval was revoked.');
            }
            if ($to === PropertyApprovalStatus::Rejected) {
                $this->listingWorkflow->returnPendingToDraftForProperty($lockedProperty, $actor, $note ?? 'The property was rejected.');
            }
            $this->notifyOwner($lockedProperty, $action, $note);

            return $lockedProperty->refresh();
        });
    }
}
