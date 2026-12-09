<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\AbuseReportResource;
use App\Models\AbuseReport;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AbuseReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', 'in:open,reviewing,resolved,dismissed'],
            'filter.reportable_type' => ['nullable', 'in:listing,property,review,user'],
        ]);
        $filter = (array) $request->query('filter', []);

        $reports = AbuseReport::query()
            ->with(['reporter', 'handledBy'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['reportable_type'] ?? null, fn ($query, $type) => $query->where('reportable_type', $type))
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 WHEN status = 'reviewing' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($reports, AbuseReportResource::class, $request);
    }

    public function show(AbuseReport $report, AuditLogger $audit): AbuseReportResource
    {
        if ($report->status === 'open') {
            $old = $report->attributesToArray();
            $report->forceFill(['status' => 'reviewing'])->save();
            $audit->recordUpdated('abuse_report.review_started', $report, $old, request()->user());
        }

        return new AbuseReportResource($report->load(['reporter', 'handledBy']));
    }

    public function resolve(Request $request, AbuseReport $report, AuditLogger $audit): AbuseReportResource
    {
        $validated = $request->validate([
            'note' => ['required', 'string', 'max:2000'],
        ]);

        if (! in_array($report->status, ['open', 'reviewing'], true)) {
            throw new ApiException('invalid_transition', 'Only an open or reviewing report can be resolved.', 422);
        }

        $old = $report->attributesToArray();
        $report->forceFill([
            'status' => 'resolved',
            'handled_by' => $request->user()->id,
            'handled_at' => now(),
            'resolution_note' => $validated['note'],
        ])->save();
        $audit->recordUpdated('abuse_report.resolved', $report, $old, $request->user());

        return new AbuseReportResource($report->load(['reporter', 'handledBy']));
    }

    public function dismiss(Request $request, AbuseReport $report, AuditLogger $audit): AbuseReportResource
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! in_array($report->status, ['open', 'reviewing'], true)) {
            throw new ApiException('invalid_transition', 'Only an open or reviewing report can be dismissed.', 422);
        }

        $old = $report->attributesToArray();
        $report->forceFill([
            'status' => 'dismissed',
            'handled_by' => $request->user()->id,
            'handled_at' => now(),
            'resolution_note' => $validated['note'] ?? null,
        ])->save();
        $audit->recordUpdated('abuse_report.dismissed', $report, $old, $request->user());

        return new AbuseReportResource($report->load(['reporter', 'handledBy']));
    }
}
