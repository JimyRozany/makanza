<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AbuseReport extends Model
{
    use HasFactory;

    protected $attributes = [
        'status' => 'open',
    ];

    protected static function booted(): void
    {
        static::saving(function (AbuseReport $report): void {
            $open = in_array($report->status, ['open', 'reviewing'], true);
            $report->open_key = $open
                ? hash('sha256', implode(':', [
                    $report->reporter_id ?? '',
                    $report->reportable_type,
                    $report->reportable_id,
                ]))
                : null;
        });
    }

    protected $fillable = [
        'reporter_id',
        'reportable_type',
        'reportable_id',
        'reason',
        'details',
    ];

    protected function casts(): array
    {
        return [
            'handled_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo(
            __FUNCTION__,
            'reportable_type',
            'reportable_id',
        );
    }
}
