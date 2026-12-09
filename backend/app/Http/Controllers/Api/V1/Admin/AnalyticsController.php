<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReportExport;
use App\Services\Analytics\AnalyticsService;
use App\Support\AnalyticsRange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET /admin/analytics/{report}` (7.4): users, properties, occupancy, bookings, financial, maintenance.
 * Each report needs its own `analytics.{report}` permission.
 */
class AnalyticsController extends Controller
{
    public function __invoke(Request $request, string $report, AnalyticsService $analytics): JsonResponse
    {
        abort_unless($request->user()->can(ReportExport::permission($report)), 403);
        $filter = (array) $request->query('filter', []);
        $filters = $analytics->filters($report, $filter);
        $range = AnalyticsRange::make($filter['from'] ?? null, $filter['to'] ?? null, $request->query('interval'));

        return response()->json(['data' => $analytics->report($report, $range, $filters)]);
    }
}
