<?php

namespace App\Jobs;

use App\Services\Analytics\ReportExportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateReportExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public int $exportId) {}

    public function handle(ReportExportService $service): void
    {
        $service->generate($this->exportId);
    }
}
