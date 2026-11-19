<?php

namespace App\Models;

use App\Enums\StudentVerificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentProfile extends Model
{
    protected $fillable = ['university_id', 'faculty_id', 'student_number', 'year_of_study'];

    protected function casts(): array
    {
        return ['verification_status' => StudentVerificationStatus::class, 'verified_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    /** @param list<string>|null $requiredFields */
    public function isComplete(?array $requiredFields): bool
    {
        return collect($requiredFields ?? [])->every(fn (string $field): bool => filled($this->{$field}));
    }
}
