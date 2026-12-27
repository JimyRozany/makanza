<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Campaign;
use App\Models\RentalListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Campaign lifecycle and featured-placement expiry (8.2, #41/#44). All transitions are row-locked and idempotent.
 */
class CampaignService
{
    public function __construct(private AuditLogger $audit) {}

    /** draft → active (starts now or already started) or scheduled (starts later). */
    public function start(Campaign $campaign, User $actor): Campaign
    {
        return DB::transaction(function () use ($campaign, $actor): Campaign {
            $c = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
            if ($c->status !== 'draft') {
                throw new ApiException('campaign_invalid_status', 'Only a draft campaign can be started.', 422);
            }
            if ($c->ends_at !== null && $c->ends_at->isPast()) {
                throw new ApiException('campaign_ended_window', 'The campaign end date has already passed.', 422);
            }
            $future = $c->starts_at !== null && $c->starts_at->isFuture();
            $c->forceFill(['status' => $future ? 'scheduled' : 'active', 'starts_at' => $c->starts_at ?? now()])->save();
            $this->audit->record('campaign.started', $c, ['status' => 'draft'], ['status' => $c->status], $actor);

            return $c;
        });
    }

    /** active → ended; draft|scheduled → cancelled. Featured placements of the campaign are removed. */
    public function end(Campaign $campaign, ?User $actor): Campaign
    {
        return DB::transaction(function () use ($campaign, $actor): Campaign {
            $c = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
            $old = $c->status;
            if (! in_array($old, ['draft', 'scheduled', 'active'], true)) {
                throw new ApiException('campaign_invalid_status', 'The campaign has already finished.', 422);
            }
            $ended = $old === 'active';
            $c->forceFill([
                'status' => $ended ? 'ended' : 'cancelled',
                'ends_at' => $ended && ($c->ends_at === null || $c->ends_at->isFuture()) ? now() : $c->ends_at,
            ])->save();
            $this->audit->record($ended ? 'campaign.ended' : 'campaign.cancelled', $c, ['status' => $old], ['status' => $c->status], $actor);
            $this->clearPlacements(RentalListing::query()->where('featured_campaign_id', $c->id), 'listing.feature_campaign_ended');

            return $c;
        });
    }

    /**
     * Scheduled tick: start scheduled campaigns that are due, end active ones whose `ends_at` passed,
     * and remove featured placements whose `featured_until` passed.
     *
     * @return array{started: int, ended: int, unfeatured: int}
     */
    public function tick(): array
    {
        $started = 0;
        foreach (Campaign::query()->where('status', 'scheduled')->where('starts_at', '<=', now())->pluck('id') as $id) {
            $started += DB::transaction(function () use ($id): int {
                $c = Campaign::query()->lockForUpdate()->find($id);
                if ($c === null || $c->status !== 'scheduled' || $c->starts_at?->isFuture()) {
                    return 0;
                }
                $c->forceFill(['status' => 'active'])->save();
                $this->audit->record('campaign.activated', $c, ['status' => 'scheduled'], ['status' => 'active']);

                return 1;
            });
        }
        $ended = 0;
        foreach (Campaign::query()->whereIn('status', ['scheduled', 'active'])->whereNotNull('ends_at')->where('ends_at', '<=', now())->get() as $c) {
            $c->refresh();
            if (in_array($c->status, ['scheduled', 'active'], true)) {
                $this->end($c, null);
                $ended++;
            }
        }
        $unfeatured = $this->clearPlacements(
            RentalListing::query()->whereNotNull('featured_at')->whereNotNull('featured_until')->where('featured_until', '<=', now()),
            'listing.feature_expired',
        );

        return ['started' => $started, 'ended' => $ended, 'unfeatured' => $unfeatured];
    }

    /** Stage R D94: placements live on listings (credit, admin and campaign placements alike). */
    private function clearPlacements(Builder $query, string $action): int
    {
        $n = 0;
        foreach ((clone $query)->pluck('id') as $id) {
            $n += DB::transaction(function () use ($id, $action): int {
                $listing = RentalListing::query()->lockForUpdate()->find($id);
                if ($listing === null || ($listing->featured_at === null && $listing->featured_campaign_id === null)) {
                    return 0;
                }
                $old = ['featured_until' => $listing->featured_until?->toIso8601String(), 'featured_source' => $listing->featured_source?->value, 'featured_campaign_id' => $listing->featured_campaign_id];
                $listing->forceFill(['featured_at' => null, 'featured_until' => null, 'featured_source' => null, 'featured_campaign_id' => null])->save();
                $this->audit->record($action, $listing, $old, ['featured_until' => null, 'featured_source' => null, 'featured_campaign_id' => null]);

                return 1;
            });
        }

        return $n;
    }
}
