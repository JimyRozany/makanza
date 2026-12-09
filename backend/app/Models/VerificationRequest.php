<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A student, owner-identity or property-ownership verification request (7.2-E, D37). */
class VerificationRequest extends Model
{
    public const TYPES = ['student', 'owner_identity', 'property_ownership'];

    public const STATUSES = ['pending', 'approved', 'rejected', 'needs_info'];

    protected $fillable = ['subject_type', 'subject_id', 'type', 'status', 'submitted_by', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(VerificationDocument::class);
    }

    /** Staff permission that covers this request's subject. */
    public function permission(): string
    {
        return $this->subject_type === 'property' ? 'properties.verify' : 'users.verify';
    }
}
