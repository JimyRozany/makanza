<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveUniversityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->isMethod('POST') && ! $this->filled('slug') && is_string($this->input('name'))) {
            $slug = Str::slug($this->input('name'));
            $this->merge(['slug' => $slug !== '' ? $slug : 'university-'.Str::lower(Str::random(8))]);
        }
    }

    public function rules(): array
    {
        $university = $this->route('university');
        $locales = implode(',', config('app.supported_locales'));

        return [
            'location_id' => ['sometimes', 'nullable', 'integer', 'exists:locations,id'],
            'name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:190'],
            'name_translations' => ['sometimes', 'nullable', 'array:'.$locales],
            'name_translations.*' => ['string', 'max:190'],
            'slug' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:190', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('universities', 'slug')->ignore($university?->id)],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
