<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Marketing campaign (8.2, #41). Lifecycle: draft → scheduled|active (start) → ended (end / ends_at passes);
 * draft|scheduled → cancelled (end before it ran). Featured campaigns own property placements (#44).
 */
class Campaign extends Model
{
    public const TYPES = ['discount', 'featured', 'announcement'];

    public const STATUSES = ['draft', 'scheduled', 'active', 'ended', 'cancelled'];

    protected $fillable = ['name', 'description', 'type', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Stage R D94: listings this campaign placed in featured. */
    public function featuredListings(): HasMany
    {
        return $this->hasMany(RentalListing::class, 'featured_campaign_id');
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'scheduled', 'active'], true);
    }
}
