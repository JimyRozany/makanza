<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReportExportResource;
use App\Models\ReportExport;
use App\Services\Analytics\ReportExportService;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Report exports (7.4): staff see their own exports; `exports.download_all` sees everyone's.
 * Other staff get 404 for an export that is not theirs (scenario 20).
 */
class ReportExportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['filter.status' => ['nullable', Rule::in(['queued', 'processing', 'ready', 'failed', 'expired'])]]);
        $page = $this->visible($request)->with('requester:id,name')
            ->when(((array) $request->query('filter', []))['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('id')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, ReportExportResource::class, $request);
    }

    public function show(Request $request, int $export): ReportExportResource
    {
        return new ReportExportResource($this->visible($request)->with('requester:id,name')->findOrFail($export));
    }

    public function store(Request $request, ReportExportService $exports): JsonResponse
    {
        $data = $request->validate([
            'report' => ['required', Rule::in(ReportExport::REPORTS)],
            'format' => ['required', Rule::in(ReportExport::FORMATS)],
            'filters' => ['nullable', 'array'],
            'filters.interval' => ['nullable', Rule::in(['day', 'week', 'month'])],
        ]);
        abort_unless($request->user()->can(ReportExport::permission($data['report'])), 403);
        // Use the raw input: `validate()` would drop unknown keys, and unknown filters must be rejected (scenario 27).
        $filters = (array) $request->input('filters', []);
        $interval = $filters['interval'] ?? null;
        unset($filters['interval']);
        $export = $exports->request($request->user(), $data['report'], $data['format'], $filters + ['interval' => $interval]);

        return (new ReportExportResource($export->load('requester:id,name')))->response()->setStatusCode(202);
    }

    public function download(Request $request, int $export, AuditLogger $audit): StreamedResponse
    {
        $row = $this->visible($request)->findOrFail($export);
        if ($row->status === 'expired' || ($row->expires_at !== null && $row->expires_at->isPast())) {
            throw new ApiException('export_expired', 'This export has expired. Request a new one.', 410);
        }
        if ($row->status !== 'ready' || $row->path === null) {
            throw new ApiException('export_not_ready', 'This export is not ready yet.', 409);
        }
        $disk = Storage::disk($row->disk);
        abort_unless($disk->exists($row->path), 404);
        $audit->record('report_export.downloaded', $row, null, ['report' => $row->report_key, 'format' => $row->format], $request->user());
        $mime = ['csv' => 'text/csv; charset=UTF-8', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'pdf' => 'application/pdf'][$row->format];

        return response()->streamDownload(function () use ($disk, $row): void {
            $stream = $disk->readStream($row->path);
            fpassthru($stream);
            fclose($stream);
        }, basename($row->path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return Builder<ReportExport> */
    private function visible(Request $request): Builder
    {
        return ReportExport::query()->when(
            ! $request->user()->can('exports.download_all'),
            fn ($q) => $q->where('requested_by', $request->user()->id),
        );
    }
}
