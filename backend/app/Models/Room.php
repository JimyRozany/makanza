<?php

namespace App\Models;

use App\Enums\Furnishing;
use App\Enums\RecordStatus;
use App\Models\Concerns\HasStatusHistory;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory, HasStatusHistory, SoftDeletes;

    protected $fillable = ['name', 'capacity', 'area_sqm', 'furnishing', 'description', 'price_amount'];

    protected function casts(): array
    {
        return ['status' => RecordStatus::class, 'furnishing' => Furnishing::class, 'capacity' => 'integer', 'price_amount' => 'decimal:3'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(PropertyUnit::class, 'unit_id');
    }

    public function beds(): HasMany
    {
        return $this->hasMany(Bed::class);
    }

    public function isArchived(): bool
    {
        return $this->status === RecordStatus::Archived;
    }
}
