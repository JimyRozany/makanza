<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Models\Concerns\HasStatusHistory;
use Database\Factories\BedFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Bed extends Model
{
    /** @use HasFactory<BedFactory> */
    use HasFactory, HasStatusHistory, SoftDeletes;

    protected $fillable = ['label', 'price_amount'];

    protected function casts(): array
    {
        return ['status' => RecordStatus::class, 'price_amount' => 'decimal:3'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function isArchived(): bool
    {
        return $this->status === RecordStatus::Archived;
    }
}
