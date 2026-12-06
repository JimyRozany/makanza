<?php

namespace App\Http\Resources;

use App\Models\AbuseReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AbuseReport */
class AbuseReportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reportable_type' => $this->reportable_type,
            'reportable_id' => $this->reportable_id,
            'reason' => $this->reason,
            'details' => $this->details,
            'status' => $this->status,
            'reporter' => $this->reporter ? ['id' => $this->reporter->id, 'name' => $this->reporter->name] : null,
            'handled_by' => $this->handledBy ? ['id' => $this->handledBy->id, 'name' => $this->handledBy->name] : null,
            'handled_at' => $this->handled_at?->toIso8601String(),
            'resolution_note' => $this->resolution_note,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
