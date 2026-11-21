<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    protected $fillable = ['message', 'desired_move_in', 'occupants', 'stay_length_periods'];

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'desired_move_in' => 'date',
            'occupants' => 'integer',
            'stay_length_periods' => 'integer',
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(RentalListing::class, 'rental_listing_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    public function rentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function rental(): HasOne
    {
        return $this->hasOne(Rental::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(ViewingAppointment::class);
    }

    public function histories(): MorphMany
    {
        return $this->morphMany(StatusHistory::class, 'subject');
    }
}
