<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stage R D94: one plan credit spent on a listing (7 days). Written only by ListingFeatureService. */
class ListingFeatureUse extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<RentalListing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(RentalListing::class, 'listing_id');
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
