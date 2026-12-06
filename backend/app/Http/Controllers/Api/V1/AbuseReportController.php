<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAbuseReportRequest;
use App\Http\Resources\AbuseReportResource;
use App\Models\AbuseReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Database\QueryException;

class AbuseReportController extends Controller
{
    public function store(StoreAbuseReportRequest $request): JsonResponse
    {
        $existing = AbuseReport::query()
            ->where('reporter_id', $request->user()->id)
            ->where('reportable_type', $request->validated('reportable_type'))
            ->where('reportable_id', $request->validated('reportable_id'))
            ->whereIn('status', ['open', 'reviewing'])
            ->lockForUpdate()
            ->exists();

        if ($existing) {
            return response()->json([
                'code' => 'duplicate_open_report',
                'message' => 'You already have an open report for this target.',
            ], 409);
        }

        try {
            $report = AbuseReport::query()->create([
                ...$request->safe()->only(['reportable_type', 'reportable_id', 'reason', 'details']),
                'reporter_id' => $request->user()->id,
            ]);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23000') {
                return response()->json([
                    'code' => 'duplicate_open_report',
                    'message' => 'You already have an open report for this target.',
                ], 409);
            }

            throw $exception;
        }

        return (new AbuseReportResource($report->load(['reporter', 'handledBy'])))->response()->setStatusCode(201);
    }
}
