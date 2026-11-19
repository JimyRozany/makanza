<?php

namespace App\Http\Resources;

use App\Models\Setting;
use App\Models\StudentProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StudentProfile */
class StudentProfileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $requiredFields = Setting::query()->find('student_profile.required_fields')?->value;

        return [
            'university' => $this->whenLoaded('university', fn () => $this->university ? [
                'id' => $this->university->id,
                'name' => $this->university->localizedName(),
                'slug' => $this->university->slug,
            ] : null),
            'faculty' => $this->whenLoaded('faculty', fn () => $this->faculty ? [
                'id' => $this->faculty->id,
                'name' => $this->faculty->localizedName(),
                'slug' => $this->faculty->slug,
            ] : null),
            'student_number' => $this->student_number,
            'year_of_study' => $this->year_of_study,
            'verification_status' => $this->verification_status->value,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'is_complete' => $this->isComplete(is_array($requiredFields) ? $requiredFields : null),
        ];
    }
}
