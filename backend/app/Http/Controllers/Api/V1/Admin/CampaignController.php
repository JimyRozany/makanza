<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\CampaignResource;
use App\Models\Campaign;
use App\Services\Analytics\CampaignAnalyticsService;
use App\Services\AuditLogger;
use App\Services\CampaignService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Campaigns (8.2, #41): `campaigns.manage`. Records only — reach/clicks are not tracked (Q32).
 */
class CampaignController extends Controller
{
    public function __construct(private AuditLogger $audit, private CampaignService $campaigns) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::in(Campaign::STATUSES)],
            'filter.type' => ['nullable', Rule::in(Campaign::TYPES)],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $page = Campaign::query()->with('creator:id,name')->withCount('featuredProperties')
            ->when($request->input('filter.status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('filter.type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->input('filter.q'), fn ($q, $v) => $q->where('name', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->orderByDesc('id')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, CampaignResource::class, $request);
    }

    public function show(Campaign $campaign): CampaignResource
    {
        return new CampaignResource($campaign->load('creator:id,name')->loadCount('featuredProperties'));
    }

    public function store(Request $request): JsonResponse
    {
        $campaign = new Campaign($this->validated($request, null));
        $campaign->forceFill(['status' => 'draft', 'created_by' => $request->user()->id])->save();
        $this->audit->recordCreated('campaign.created', $campaign, $request->user());

        return (new CampaignResource($campaign->refresh()->load('creator:id,name')->loadCount('featuredProperties')))->response()->setStatusCode(201);
    }

    /** Draft: every field; scheduled/active: name, description and dates (type is fixed once started). */
    public function update(Request $request, Campaign $campaign): CampaignResource
    {
        if (! $campaign->isEditable()) {
            throw new ApiException('campaign_invalid_status', 'A finished campaign cannot be edited.', 422);
        }
        $data = $this->validated($request, $campaign);
        if ($campaign->status !== 'draft' && isset($data['type']) && $data['type'] !== $campaign->type) {
            throw new ApiException('campaign_type_locked', 'The type cannot change after the campaign started.', 422);
        }
        if ($campaign->status === 'active' && array_key_exists('starts_at', $data) && $campaign->starts_at?->ne($data['starts_at'] ?? null)) {
            throw new ApiException('campaign_start_locked', 'The start date cannot change after the campaign started.', 422);
        }
        $old = $campaign->attributesToArray();
        $campaign->fill($data)->save();
        $this->audit->recordUpdated('campaign.updated', $campaign, $old, $request->user());

        return $this->show($campaign);
    }

    public function start(Request $request, Campaign $campaign): CampaignResource
    {
        return $this->show($this->campaigns->start($campaign, $request->user()));
    }

    public function end(Request $request, Campaign $campaign): CampaignResource
    {
        return $this->show($this->campaigns->end($campaign, $request->user()));
    }

    /** 8.5: `GET /admin/marketing/campaigns/{id}/analytics` (`marketing_analytics.view`). */
    public function analytics(Campaign $campaign, CampaignAnalyticsService $analytics): JsonResponse
    {
        return response()->json(['data' => $analytics->forCampaign($campaign)]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Campaign $campaign): array
    {
        $req = $campaign === null ? 'required' : 'sometimes';
        $data = $request->validate([
            'name' => [$req, 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'type' => [$req, Rule::in(Campaign::TYPES)],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
        ]);
        $starts = array_key_exists('starts_at', $data) ? $data['starts_at'] : $campaign?->starts_at;
        $ends = array_key_exists('ends_at', $data) ? $data['ends_at'] : $campaign?->ends_at;
        if ($starts !== null && $ends !== null && strtotime((string) $ends) <= strtotime((string) $starts)) {
            throw ValidationException::withMessages(['ends_at' => ['The end must be after the start.']]);
        }

        return $data;
    }
}
