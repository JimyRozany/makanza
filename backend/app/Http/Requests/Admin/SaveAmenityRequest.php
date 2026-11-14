<?php

namespace App\Http\Requests\Admin;

use App\Models\Amenity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PUT/PATCH). Permission is enforced by route middleware. */
class SaveAmenityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $locales = implode(',', config('app.supported_locales'));
        /** @var Amenity|null $current */
        $current = $this->route('amenity');

        // The key is a stable identifier used by clients: it can be set on create, never changed.
        $keyRule = $current
            ? [Rule::in([$current->key])]
            : ['required', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/', 'unique:amenities,key'];

        return [
            'key' => $keyRule,
            'name' => [$required, 'string', 'max:100'],
            'name_translations' => ['nullable', 'array:'.$locales],
            'name_translations.*' => ['string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['sometimes', 'integer', 'between:0,65535'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
