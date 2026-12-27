<?php

namespace App\Http\Resources;

use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Subscription */
class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'plan' => $this->whenLoaded('plan', fn () => new PlanResource($this->plan)),
            'next_plan' => $this->whenLoaded('nextPlan', fn () => $this->nextPlan ? new PlanResource($this->nextPlan) : null),
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'grace_ends_at' => $this->grace_ends_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'keep_listing_id' => $this->keep_listing_id,
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
