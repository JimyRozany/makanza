<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;

/**
 * Effective plan of an advertiser (Stage R D92): the plan of the open (active or grace) subscription, otherwise
 * the default plan (Free). Before plans are seeded there is no default plan and no limit applies.
 */
class PlanResolver
{
    public function current(User $user): ?Subscription
    {
        return Subscription::query()->open()->where('user_id', $user->id)->with('plan')->first();
    }

    public function defaultPlan(): ?Plan
    {
        return Plan::query()->where('is_default', true)->first();
    }

    public function effectivePlan(User $user): ?Plan
    {
        return $this->current($user)?->plan ?? $this->defaultPlan();
    }
}
