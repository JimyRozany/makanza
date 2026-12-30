<?php

namespace App\Models;

use App\Enums\FeaturedSource;
use App\Enums\ListingAudience;
use App\Enums\ListingPurpose;
use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Enums\SalePaymentMethod;
use Database\Factories\RentalListingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalListing extends Model
{
    /** @use HasFactory<RentalListingFactory> */
    use HasFactory;

    /** purpose, unit_id, status and the review fields are set by the workflow, never mass-assigned. */
    protected $fillable = [
        'title', 'description', 'contact_phone', 'contact_whatsapp', 'price_amount', 'currency_code', 'audience',
        'price_negotiable', 'payment_method', 'installment_details',
        'deposit_amount', 'min_duration_months', 'included_utilities', 'available_from', 'available_until',
    ];

    protected function casts(): array
    {
        return [
            'status' => RentalListingStatus::class,
            'purpose' => ListingPurpose::class,
            'audience' => ListingAudience::class,
            'payment_method' => SalePaymentMethod::class,
            'price_negotiable' => 'boolean',
            'included_utilities' => 'array',
            'min_duration_months' => 'integer',
            'edited_needs_review' => 'boolean',
            'edited_at' => 'datetime',
            'expires_at' => 'datetime',
            'plan_paused_at' => 'datetime',
            'featured_at' => 'datetime',
            'featured_until' => 'datetime',
            'featured_source' => FeaturedSource::class,
            'priority_tier' => 'integer',
            'unit_id' => 'integer',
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
        return $query->whereIn('status', RentalListingStatus::nonTerminal());
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(PropertyUnit::class);
    }

    /** The rental mode of a rent listing lives on the hidden unit (one rent listing per unit, D110 (2)); sale is whole. */
    public function rentalMode(): RentalMode
    {
        return $this->purpose === ListingPurpose::Rent ? ($this->unit?->rental_mode ?? RentalMode::WholeUnit) : RentalMode::WholeUnit;
    }

    public function isPerPlace(): bool
    {
        return $this->rentalMode() !== RentalMode::WholeUnit;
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

    /** Stage R D94: the campaign that placed this listing in featured. */
    public function featuredCampaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'featured_campaign_id');
    }

    /** Featured now: placed and not past its end (an admin placement without an end runs until removed). */
    public function isFeatured(): bool
    {
        return $this->featured_at !== null && ($this->featured_until === null || $this->featured_until->isFuture());
    }

    /** @param Builder<RentalListing> $query */
    public function scopeFeatured(Builder $query): void
    {
        $query->whereNotNull('rental_listings.featured_at')
            ->where(fn (Builder $q) => $q->whereNull('rental_listings.featured_until')->orWhere('rental_listings.featured_until', '>', now()));
    }
}
