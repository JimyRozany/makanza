<?php

namespace App\Models;

use App\Enums\PlanSupportLevel;
use App\Enums\SupportCaseStatus;
use App\Enums\SupportCaseType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupportCase extends Model
{
    use HasFactory;

    protected $fillable = [
        'category', 'subject', 'description',
    ];

    protected function casts(): array
    {
        return [
            'type' => SupportCaseType::class,
            'status' => SupportCaseStatus::class,
            'priority' => PlanSupportLevel::class,
            'assigned_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function againstUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'against_user_id');
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportCaseMessage::class)->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SupportCaseAttachment::class)->orderByDesc('id');
    }
}
