<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePlanRequest;
use App\Http\Resources\PlanResource;
use App\Models\Plan;
use App\Services\AuditLogger;
use App\Services\ListingPriority;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * Plan management (Stage R D92, `plans.manage`). No delete: deactivate with `is_active=false`. Exactly one active
 * default plan; a new default replaces the old one. Changes apply at once to every advertiser on the plan.
 */
class PlanController extends Controller
{
    public function __construct(private AuditLogger $audit, private ListingPriority $priority) {}

    public function index(): AnonymousResourceCollection
    {
        return PlanResource::collection(Plan::query()->orderBy('sort_order')->orderBy('id')->get());
    }

    public function show(Plan $plan): PlanResource
    {
        return new PlanResource($plan);
    }

    public function store(SavePlanRequest $request): JsonResponse
    {
        $plan = DB::transaction(function () use ($request): Plan {
            $data = $request->validated();
            $plan = new Plan($data + ['is_default' => false, 'is_active' => true]);
            $this->assertDefaultRules($plan);
            if ($plan->is_default) {
                Plan::query()->where('is_default', true)->update(['is_default' => false]);
            }
            $plan->save();
            $this->audit->recordCreated('plan.created', $plan, $request->user());

            return $plan;
        });
        if ($plan->is_default) {
            $this->priority->syncAll();
        }

        return (new PlanResource($plan->refresh()))->response()->setStatusCode(201);
    }

    public function update(SavePlanRequest $request, Plan $plan): PlanResource
    {
        $saved = DB::transaction(function () use ($request, $plan): Plan {
            $locked = Plan::query()->lockForUpdate()->findOrFail($plan->id);
            $old = $locked->attributesToArray();
            $data = $request->validated();
            if ($locked->is_default && array_key_exists('is_default', $data) && ! $data['is_default']) {
                throw new ApiException('validation_failed', 'Make another plan the default instead.', 422, ['is_default' => ['Make another plan the default instead.']]);
            }
            $locked->fill($data);
            $this->assertDefaultRules($locked);
            if ($locked->is_default && ! $old['is_default']) {
                Plan::query()->whereKeyNot($locked->id)->where('is_default', true)->update(['is_default' => false]);
            }
            $locked->save();
            $this->audit->recordUpdated('plan.updated', $locked, $old, $request->user());

            return $locked->refresh();
        });
        if ($request->hasAny(['priority_tier', 'is_default'])) {
            $this->priority->syncAll();
        }

        return new PlanResource($saved);
    }

    private function assertDefaultRules(Plan $plan): void
    {
        if ($plan->is_default && ! $plan->is_active) {
            throw new ApiException('validation_failed', 'The default plan must stay active.', 422, ['is_active' => ['The default plan must stay active.']]);
        }
        if ($plan->is_default && $plan->isPaid()) {
            throw new ApiException('validation_failed', 'The default plan must be free.', 422, ['is_default' => ['The default plan must be free.']]);
        }
    }
}
