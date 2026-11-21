<?php

namespace App\Services;

use App\Models\StatusHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class StatusHistoryRecorder
{
    public function record(
        Model $subject,
        ?string $fromStatus,
        string $toStatus,
        ?int $actorId = null,
        ?string $note = null,
        ?string $subjectType = null,
        bool $system = false,
    ): StatusHistory {
        return StatusHistory::query()->create([
            'subject_type' => $subjectType ?? $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_id' => $system ? null : ($actorId ?? Auth::id()),
            'note' => $note,
        ]);
    }
}
