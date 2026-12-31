<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Enums\PlanStatsLevel;
use App\Http\Controllers\Controller;
use App\Models\RentalListing;
use App\Services\ListingStatistics;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Stage R D96: listing statistics by the advertiser's plan `stats_level`. */
class StatisticsController extends Controller
{
    /** Basic (total views) or detailed (+ last 30 days daily views, favorites, requests) for one own listing. */
    public function listing(Request $request, RentalListing $landlordListing, ListingStatistics $statistics): JsonResponse
    {
        Gate::authorize('view', $landlordListing);
        $level = $statistics->assertLevel($request->user(), PlanStatsLevel::Basic);

        return response()->json(['data' => $statistics->forListing($landlordListing, $level)]);
    }

    /** Advanced: all own listings compared over a period (default the last 30 days, at most 366 days). */
    public function overview(Request $request, ListingStatistics $statistics): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $statistics->assertLevel($request->user(), PlanStatsLevel::Advanced);
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : CarbonImmutable::today();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : $to->subDays(ListingStatistics::DETAIL_DAYS - 1);
        if ($from->greaterThan($to)) {
            throw ValidationException::withMessages(['from' => __('The start date must be on or before the end date.')]);
        }
        if ($from->diffInDays($to) + 1 > ListingStatistics::MAX_PERIOD_DAYS) {
            throw ValidationException::withMessages(['from' => __('The period may not be longer than :days days.', ['days' => ListingStatistics::MAX_PERIOD_DAYS])]);
        }

        return response()->json(['data' => $statistics->overview($request->user(), $from, $to)]);
    }
}
