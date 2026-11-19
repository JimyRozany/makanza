<?php

namespace App\Http\Requests\Admin;

use App\Models\Faculty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveFacultyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->isMethod('POST') && ! $this->filled('slug') && is_string($this->input('name'))) {
            $slug = Str::slug($this->input('name'));
            $this->merge(['slug' => $slug !== '' ? $slug : 'faculty-'.Str::lower(Str::random(8))]);
        }
    }

    public function rules(): array
    {
        /** @var Faculty|null $faculty */
        $faculty = $this->route('faculty');
        $universityId = $faculty?->university_id ?? $this->route('university')?->id;
        $locales = implode(',', config('app.supported_locales'));

        return [
            'name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:190'],
            'name_translations' => ['sometimes', 'nullable', 'array:'.$locales],
            'name_translations.*' => ['string', 'max:190'],
            'slug' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:190', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('faculties', 'slug')->where('university_id', $universityId)->ignore($faculty?->id)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
