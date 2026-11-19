<?php

namespace App\Models;

use App\Enums\RentalListingStatus;
use Database\Factories\RentalListingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class RentalListing extends Model
{
    /** @use HasFactory<RentalListingFactory> */
    use HasFactory;

    protected $fillable = [
        'title', 'description', 'price_amount', 'currency_code', 'rental_period',
        'deposit_amount', 'available_from', 'available_until',
    ];

    protected function casts(): array
    {
        return [
            'status' => RentalListingStatus::class,
            'unit_id' => 'integer',
            'rentable_id' => 'integer',
            'created_by' => 'integer',
            'reviewed_by' => 'integer',
            'price_amount' => 'decimal:3',
            'deposit_amount' => 'decimal:3',
            'available_from' => 'date',
            'available_until' => 'date',
            'submitted_at' => 'datetime',
            'published_at' => 'datetime',
            'archived_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function scopeNonTerminal(Builder $query): Builder
    {
        return $query->whereIn('status', [
            RentalListingStatus::Draft,
            RentalListingStatus::PendingReview,
            RentalListingStatus::Published,
            RentalListingStatus::Paused,
        ]);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(PropertyUnit::class);
    }

    public function rentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
