<?php

namespace App\Models;

use App\Enums\CommissionStatus;
use Database\Factories\CommissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Commission extends Model
{
    /** @use HasFactory<CommissionFactory> */
    use HasFactory;

    protected $fillable = ['amount'];

    protected function casts(): array
    {
        return [
            'status' => CommissionStatus::class,
            'amount' => 'decimal:3',
            'discount_amount' => 'decimal:3',
            'calculation' => 'array',
            'due_date' => 'date',
            'collected_at' => 'datetime',
            'waived_at' => 'datetime',
        ];
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_id');
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function waiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waived_by');
    }

    /** Coupon applied to this commission (8.3). */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}
