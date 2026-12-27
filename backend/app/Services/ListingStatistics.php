<?php

namespace App\Services;

use App\Enums\PlanStatsLevel;
use App\Exceptions\ApiException;
use App\Models\RentalListing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Listing statistics (Stage R D96). A view = one per visitor per listing per day; the owner's own views are not
 * counted; the visitor is identified by an HMAC of the user id or of a random first-party visitor id (no IP).
 * Levels by plan: basic = total views; detailed = + daily views (30 days), favorites added, requests;
 * advanced = + comparison across all the advertiser's listings with a period.
 */
class ListingStatistics
{
    public const DETAIL_DAYS = 30;

    public const MAX_PERIOD_DAYS = 366;

    private const LEVELS = ['none' => 0, 'basic' => 1, 'detailed' => 2, 'advanced' => 3];

    public function __construct(private PlanResolver $plans) {}

    /** Records a view; false when it was the owner or the visitor was already counted today. */
    public function recordView(RentalListing $listing, ?User $user, string $visitorId): bool
    {
        if ($user !== null && $user->id === (int) $listing->created_by) {
            return false;
        }
        $key = hash_hmac('sha256', $user !== null ? 'u:'.$user->id : 'v:'.$visitorId, (string) config('app.key'));
        $today = now()->toDateString();
        $inserted = DB::table('listing_view_visits')->insertOrIgnore([
            'listing_id' => $listing->id, 'visitor_key' => $key, 'view_date' => $today, 'created_at' => now(),
        ]);
        if ($inserted === 0) {
            return false;
        }
        DB::table('listing_daily_stats')->insertOrIgnore(['listing_id' => $listing->id, 'date' => $today, 'views' => 0]);
        DB::table('listing_daily_stats')->where('listing_id', $listing->id)->where('date', $today)->increment('views');

        return true;
    }

    public function level(User $user): PlanStatsLevel
    {
        $plan = $this->plans->effectivePlan($user);

        // No plans seeded = no plan restrictions (same rule as the listing quota).
        return $plan === null ? PlanStatsLevel::Advanced : $plan->stats_level;
    }

    /** `403 plan_feature_unavailable` unless the advertiser's plan includes at least `$required`. */
    public function assertLevel(User $user, PlanStatsLevel $required): PlanStatsLevel
    {
        $level = $this->level($user);
        if (self::LEVELS[$level->value] < self::LEVELS[$required->value]) {
            $message = 'Your plan does not include these statistics. Upgrade your plan to see them.';
            throw new ApiException('plan_feature_unavailable', $message, 403, ['stats_level' => [$message]]);
        }

        return $level;
    }

    /** @return array<string, mixed> */
    public function forListing(RentalListing $listing, PlanStatsLevel $level): array
    {
        $data = [
            'level' => $level->value,
            'listing_id' => $listing->id,
            'views_total' => (int) DB::table('listing_daily_stats')->where('listing_id', $listing->id)->sum('views'),
        ];
        if (self::LEVELS[$level->value] < self::LEVELS['detailed']) {
            return $data;
        }
        $to = CarbonImmutable::today();
        $from = $to->subDays(self::DETAIL_DAYS - 1);
        $daily = $this->dailyViews([$listing->id], $from, $to);

        return $data + [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'views_period' => array_sum(array_column($daily, 'views')),
            'daily' => $daily,
            'favorites' => [
                'total' => DB::table('favorites')->where('rental_listing_id', $listing->id)->count(),
                'added_period' => $this->countSince('favorites', [$listing->id], $from, $to)[$listing->id] ?? 0,
            ],
            'requests_period' => [
                'bookings' => $this->countSince('bookings', [$listing->id], $from, $to)[$listing->id] ?? 0,
                'viewings' => $this->countSince('viewing_appointments', [$listing->id], $from, $to)[$listing->id] ?? 0,
                'conversations' => $this->countSince('conversations', [$listing->id], $from, $to)[$listing->id] ?? 0,
            ],
        ];
    }

    /**
     * Advanced: every listing of the advertiser over a period (default the last 30 days, at most 366 days).
     *
     * @return array<string, mixed>
     */
    public function overview(User $owner, CarbonInterface $from, CarbonInterface $to): array
    {
        $from = CarbonImmutable::parse($from->toDateString());
        $to = CarbonImmutable::parse($to->toDateString());
        $listings = RentalListing::query()->where('created_by', $owner->id)->orderByDesc('id')->get(['id', 'title', 'status', 'purpose']);
        $ids = $listings->pluck('id')->all();
        $views = $ids === [] ? collect() : DB::table('listing_daily_stats')->whereIn('listing_id', $ids)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('listing_id')->select('listing_id', DB::raw('SUM(views) as views'))->pluck('views', 'listing_id');
        $favorites = $this->countSince('favorites', $ids, $from, $to);
        $bookings = $this->countSince('bookings', $ids, $from, $to);
        $viewings = $this->countSince('viewing_appointments', $ids, $from, $to);
        $conversations = $this->countSince('conversations', $ids, $from, $to);

        $rows = $listings->map(fn (RentalListing $l): array => [
            'listing_id' => $l->id, 'title' => $l->title, 'status' => $l->status->value, 'purpose' => $l->purpose?->value,
            'views' => (int) ($views[$l->id] ?? 0), 'favorites_added' => $favorites[$l->id] ?? 0,
            'bookings' => $bookings[$l->id] ?? 0, 'viewings' => $viewings[$l->id] ?? 0, 'conversations' => $conversations[$l->id] ?? 0,
        ])->all();
        $totals = [];
        foreach (['views', 'favorites_added', 'bookings', 'viewings', 'conversations'] as $metric) {
            $totals[$metric] = array_sum(array_column($rows, $metric));
        }

        return [
            'level' => PlanStatsLevel::Advanced->value,
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'totals' => $totals,
            'daily' => $this->dailyViews($ids, $from, $to),
            'listings' => $rows,
        ];
    }

    /** Deletes dedupe rows of past days and daily counts older than the retention. @return array{visits: int, daily: int} */
    public function prune(?int $retentionDays): array
    {
        $visits = DB::table('listing_view_visits')->where('view_date', '<', now()->subDay()->toDateString())->delete();
        $daily = is_int($retentionDays) && $retentionDays > 0
            ? DB::table('listing_daily_stats')->where('date', '<', now()->subDays($retentionDays)->toDateString())->delete()
            : 0;

        return ['visits' => $visits, 'daily' => $daily];
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{date: string, views: int}> one row per day, zero-filled
     */
    private function dailyViews(array $ids, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $byDay = $ids === [] ? collect() : DB::table('listing_daily_stats')->whereIn('listing_id', $ids)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('date')->select('date', DB::raw('SUM(views) as views'))->pluck('views', 'date')
            ->mapWithKeys(fn ($views, $date) => [substr((string) $date, 0, 10) => (int) $views]);
        $rows = [];
        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $rows[] = ['date' => $day->toDateString(), 'views' => $byDay[$day->toDateString()] ?? 0];
        }

        return $rows;
    }

    /**
     * Rows created in the period per listing, for tables with `rental_listing_id` and `created_at`.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function countSince(string $table, array $ids, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table($table)->whereIn('rental_listing_id', $ids)
            ->where('created_at', '>=', $from->startOfDay())->where('created_at', '<=', $to->endOfDay())
            ->groupBy('rental_listing_id')->select('rental_listing_id', DB::raw('COUNT(*) as total'))
            ->pluck('total', 'rental_listing_id')->map(fn ($n) => (int) $n)->all();
    }
}
