<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Review extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'author_id',
        'rental_id',
        'reviewable_type',
        'reviewable_id',
        'rating',
        'comment',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function reviewable(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'reviewable_type', 'reviewable_id');
    }

    public function abuseReports(): MorphMany
    {
        return $this->morphMany(AbuseReport::class, 'reportable');
    }

    /**
     * Published-review summary for a property in one grouped query (Phase 9: replaces 7 queries per listing).
     *
     * @return array{average: float|null, count: int, distribution: array<int, int>}
     */
    public static function publishedSummaryForProperty(int $propertyId): array
    {
        $byRating = static::query()
            ->where('reviewable_type', 'property')
            ->where('reviewable_id', $propertyId)
            ->where('status', 'published')
            ->groupBy('rating')
            ->selectRaw('rating, count(*) as total')
            ->pluck('total', 'rating');

        $distribution = [];
        $count = 0;
        $sum = 0;
        for ($rating = 1; $rating <= 5; $rating++) {
            $distribution[$rating] = (int) ($byRating[$rating] ?? 0);
            $count += $distribution[$rating];
            $sum += $rating * $distribution[$rating];
        }

        return ['average' => $count > 0 ? round($sum / $count, 2) : null, 'count' => $count, 'distribution' => $distribution];
    }
}
