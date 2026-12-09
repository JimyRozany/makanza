<?php

namespace App\Services\Analytics;

use App\Exceptions\ApiException;
use App\Jobs\GenerateReportExport;
use App\Models\ReportExport;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\AnalyticsRange;
use App\Support\SettingsRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;
use Shuchkin\SimpleXLSXGen;
use Throwable;

/**
 * Queued report exports (7.4, #39). CSV streams rows in chunks; XLSX (SimpleXLSXGen, D82) and PDF summaries
 * (mPDF, D81) are written to a temp file, then moved to the private disk. Spreadsheet cells that start with
 * `=`, `+`, `-`, `@`, tab or carriage return are neutralised with a leading apostrophe (scenario 27).
 */
class ReportExportService
{
    /** XLSX is built in memory, so it is capped; larger exports must use CSV. */
    public const XLSX_MAX_ROWS = 100000;

    public function __construct(
        private AnalyticsService $analytics,
        private AuditLogger $audit,
        private SettingsRegistry $settings,
    ) {}

    /**
     * Validates and queues an export. Filters are stored resolved (from/to/interval always set).
     *
     * @param  array<string, mixed>  $filter  raw `filters` input
     */
    public function request(User $actor, string $report, string $format, array $filter): ReportExport
    {
        $filters = $this->analytics->filters($report, array_diff_key($filter, ['interval' => true]));
        $range = AnalyticsRange::make($filter['from'] ?? null, $filter['to'] ?? null, $filter['interval'] ?? null);

        $export = DB::transaction(function () use ($actor, $report, $format, $filters, $range): ReportExport {
            $export = new ReportExport(['report_key' => $report, 'format' => $format, 'filters' => $range->toArray() + $filters]);
            $export->requested_by = $actor->id;
            $export->status = 'queued';
            $export->disk = 'private';
            $export->save();
            $this->audit->record('report_export.requested', $export, null, ['report' => $report, 'format' => $format], $actor);

            return $export;
        });
        GenerateReportExport::dispatch($export->id)->afterCommit();

        return $export->refresh();
    }

    /** Runs a queued export once; a second run of the same export does nothing. */
    public function generate(int $exportId): void
    {
        $export = DB::transaction(function () use ($exportId): ?ReportExport {
            $locked = ReportExport::query()->lockForUpdate()->find($exportId);
            if ($locked === null || $locked->status !== 'queued') {
                return null;
            }
            $locked->forceFill(['status' => 'processing', 'started_at' => now()])->save();

            return $locked;
        });
        if ($export === null) {
            return;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'export');
        try {
            $filters = (array) $export->filters;
            $range = AnalyticsRange::make($filters['from'] ?? null, $filters['to'] ?? null, $filters['interval'] ?? null);
            $reportFilters = array_diff_key($filters, array_flip(['from', 'to', 'interval']));
            $rows = match ($export->format) {
                'csv' => $this->writeCsv($tmp, $export->report_key, $range, $reportFilters),
                'xlsx' => $this->writeXlsx($tmp, $export->report_key, $range, $reportFilters),
                'pdf' => $this->writePdf($tmp, $export->report_key, $range, $reportFilters),
            };
            $path = sprintf('exports/%d/%s-%s.%s', $export->id, $export->report_key, now()->format('Ymd-His'), $export->format);
            $stream = fopen($tmp, 'rb');
            Storage::disk($export->disk)->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            $days = $this->settings->value('retention.export_days');
            $export->forceFill([
                'status' => 'ready',
                'path' => $path,
                'size_bytes' => filesize($tmp) ?: 0,
                'row_count' => $rows,
                'finished_at' => now(),
                'expires_at' => is_int($days) && $days > 0 ? now()->addDays($days) : null,
            ])->save();
        } catch (Throwable $e) {
            Log::warning('report export failed', ['export_id' => $export->id, 'error' => $e->getMessage()]);
            $export->forceFill([
                'status' => 'failed',
                'error' => $e instanceof ApiException ? $e->getMessage() : 'The export could not be generated.',
                'finished_at' => now(),
            ])->save();
        } finally {
            @unlink($tmp);
        }
    }

    /** Marks ready exports past `expires_at` as expired and deletes their files. Returns the count. */
    public function expireDue(): int
    {
        $count = 0;
        ReportExport::query()->where('status', 'ready')->whereNotNull('expires_at')->where('expires_at', '<', now())
            ->chunkById(100, function ($exports) use (&$count): void {
                foreach ($exports as $export) {
                    if ($export->path !== null) {
                        Storage::disk($export->disk)->delete($export->path);
                    }
                    $export->forceFill(['status' => 'expired', 'path' => null])->save();
                    $count++;
                }
            });

        return $count;
    }

    /** Spreadsheet formula-injection guard. */
    public static function neutralize(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    private function writeCsv(string $file, string $report, AnalyticsRange $range, array $filters): int
    {
        $out = fopen($file, 'wb');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so spreadsheet apps read Arabic text correctly
        $rows = -1;
        foreach ($this->analytics->rows($report, $range, $filters) as $row) {
            fputcsv($out, array_map(self::neutralize(...), $row), ',', '"', '');
            $rows++;
        }
        fclose($out);

        return max($rows, 0);
    }

    private function writeXlsx(string $file, string $report, AnalyticsRange $range, array $filters): int
    {
        $data = [];
        foreach ($this->analytics->rows($report, $range, $filters) as $row) {
            if (count($data) > self::XLSX_MAX_ROWS) {
                throw new ApiException('export_too_large', 'Too many rows for XLSX; use CSV for this range.', 422);
            }
            // SimpleXLSXGen treats a leading "=" as a formula, so every text cell is neutralised and kept as text.
            $data[] = array_map(fn ($v) => is_string($v) ? "\0".self::neutralize($v) : $v, $row);
        }
        SimpleXLSXGen::fromArray($data, $report)->saveAs($file);

        return max(count($data) - 1, 0);
    }

    private function writePdf(string $file, string $report, AnalyticsRange $range, array $filters): int
    {
        $data = $this->analytics->report($report, $range, $filters);
        $tmpDir = storage_path('app/mpdf');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }
        $pdf = new Mpdf(['tempDir' => $tmpDir, 'mode' => 'utf-8', 'format' => 'A4', 'autoScriptToLang' => true, 'autoLangToFont' => true]);
        $pdf->SetTitle("MAKANZA — {$report}");
        $pdf->WriteHTML(view('exports.summary', ['data' => $data, 'generatedAt' => now()->toDateTimeString()])->render());
        $pdf->Output($file, 'F');

        return 0;
    }
}
