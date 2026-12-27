<?php

namespace App\Http\Requests\Admin;

use App\Enums\PropertyCategory;
use App\Models\PropertyType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PUT/PATCH). Permission is enforced by route middleware. */
class SavePropertyTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $locales = implode(',', config('app.supported_locales'));
        /** @var PropertyType|null $current */
        $current = $this->route('propertyType');

        // The key is a stable identifier used by clients: it can be set on create, never changed.
        $keyRule = $current
            ? [Rule::in([$current->key])]
            : ['required', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/', 'unique:property_types,key'];

        return [
            'key' => $keyRule,
            'name' => [$required, 'string', 'max:100'],
            'name_translations' => ['nullable', 'array:'.$locales],
            'name_translations.*' => ['string', 'max:100'],
            'category' => ['sometimes', Rule::enum(PropertyCategory::class)],
            'allows_room_rental' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'between:0,65535'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
