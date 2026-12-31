<?php

namespace App\Http\Requests\Tenant;

use App\Models\Faculty;
use App\Models\StudentProfile;
use App\Models\University;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveStudentProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $profile = $this->user()?->studentProfile()->first();
        $universityId = $this->input('university_id', $profile?->university_id);

        return [
            'university_id' => ['sometimes', 'nullable', 'integer', 'exists:universities,id'],
            'faculty_id' => ['sometimes', 'nullable', 'integer', 'exists:faculties,id'],
            'student_number' => [
                'sometimes', 'nullable', 'string', 'max:50',
                Rule::unique('student_profiles', 'student_number')
                    ->where(fn ($query) => $query->where('university_id', $universityId))
                    ->ignore($profile?->id),
            ],
            'year_of_study' => ['sometimes', 'nullable', 'integer', 'between:1,20'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var StudentProfile|null $profile */
            if (! $this->user()) {
                return;
            }
            $profile = $this->user()->studentProfile()->first();
            $universityId = $this->input('university_id', $profile?->university_id);
            $facultyId = $this->input('faculty_id', $profile?->faculty_id);
            $universityChanged = $this->has('university_id') && (int) $universityId !== (int) $profile?->university_id;
            $facultyChanged = $this->has('faculty_id') && (int) $facultyId !== (int) $profile?->faculty_id;

            if ($facultyId !== null) {
                $faculty = Faculty::query()->find($facultyId);
                if (! $faculty || (int) $faculty->university_id !== (int) $universityId) {
                    $validator->errors()->add('faculty_id', __('The selected faculty must belong to the selected university.'));
                } elseif (($facultyChanged && ! $faculty->is_active) || ($universityChanged && ! $faculty->university->is_active)) {
                    $validator->errors()->add('faculty_id', __('The selected faculty and university must be active.'));
                }
            }

            if ($universityChanged && $universityId !== null) {
                $university = University::query()->find($universityId);
                if ($university && ! $university->is_active) {
                    $validator->errors()->add('university_id', __('The selected university is inactive.'));
                }
            }
        }];
    }
}
