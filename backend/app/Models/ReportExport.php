<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A queued report export (7.4, #39): `queued → processing → ready | failed`, `ready → expired`.
 */
class ReportExport extends Model
{
    public const REPORTS = ['users', 'properties', 'occupancy', 'bookings', 'financial', 'maintenance'];

    public const FORMATS = ['csv', 'xlsx', 'pdf'];

    protected $fillable = ['report_key', 'format', 'filters'];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'size_bytes' => 'integer',
            'row_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** Permission a staff member needs to run or export this report. */
    public static function permission(string $report): string
    {
        return "analytics.{$report}";
    }
}
