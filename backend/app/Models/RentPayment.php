<?php

namespace App\Models;

use App\Enums\RentPaymentStatus;
use Database\Factories\RentPaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentPayment extends Model
{
    /** @use HasFactory<RentPaymentFactory> */
    use HasFactory;

    protected $fillable = ['due_date', 'amount', 'note'];

    protected function casts(): array
    {
        return [
            'status' => RentPaymentStatus::class,
            'period_start' => 'date',
            'period_end' => 'date',
            'due_date' => 'date',
            'amount' => 'decimal:3',
            'collected_via_platform' => 'boolean',
            'paid_at' => 'datetime',
            'reported_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'overdue_at' => 'datetime',
        ];
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }
}
