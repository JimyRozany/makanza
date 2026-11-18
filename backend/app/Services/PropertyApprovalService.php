<?php

namespace App\Services;

use App\Enums\PropertyApprovalStatus;
use App\Exceptions\ApiException;
use App\Models\Property;
use App\Models\StatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PropertyApprovalService
{
    public function approve(Property $property, User $actor): Property
    {
        return $this->transition($property, $actor, PropertyApprovalStatus::Approved, null, [PropertyApprovalStatus::Pending]);
    }

    public function reject(Property $property, User $actor, string $reason): Property
    {
        return $this->transition($property, $actor, PropertyApprovalStatus::Rejected, $reason, [PropertyApprovalStatus::Pending]);
    }

    public function revoke(Property $property, User $actor, string $reason): Property
    {
        return $this->transition($property, $actor, PropertyApprovalStatus::Rejected, $reason, [PropertyApprovalStatus::Approved]);
    }

    public function resubmit(Property $property, User $actor): Property
    {
        return $this->transition($property, $actor, PropertyApprovalStatus::Pending, null, [PropertyApprovalStatus::Rejected]);
    }

    public function setFeatured(Property $property, bool $featured): Property
    {
        return DB::transaction(function () use ($property, $featured): Property {
            $lockedProperty = Property::query()->lockForUpdate()->findOrFail($property->id);
            $lockedProperty->forceFill([
                'is_featured' => $featured,
                'featured_at' => $featured ? now() : null,
            ])->save();

            return $lockedProperty->refresh();
        });
    }

    /** @param list<PropertyApprovalStatus> $allowedFrom */
    private function transition(Property $property, User $actor, PropertyApprovalStatus $to, ?string $note, array $allowedFrom): Property
    {
        return DB::transaction(function () use ($property, $actor, $to, $note, $allowedFrom): Property {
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

            StatusHistory::query()->create([
                'subject_type' => 'property_approval',
                'subject_id' => $lockedProperty->id,
                'from_status' => $from->value,
                'to_status' => $to->value,
                'actor_id' => $actor->id,
                'note' => $note,
            ]);

            return $lockedProperty->refresh();
        });
    }
}
