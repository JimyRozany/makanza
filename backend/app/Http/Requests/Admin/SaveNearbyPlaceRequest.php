<?php

namespace App\Http\Requests\Admin;

use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveNearbyPlaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $locales = implode(',', config('app.supported_locales'));

        return [
            'location_id' => ['sometimes', 'nullable', 'integer', 'exists:locations,id'],
            'name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:190'],
            'name_translations' => ['sometimes', 'nullable', 'array:'.$locales],
            'name_translations.*' => ['string', 'max:190'],
            'category' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:50', 'regex:/^[a-z0-9_]+$/'],
            'address_line' => ['sometimes', 'nullable', 'string', 'max:255'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $categories = Setting::query()->find('nearby_place.categories')?->value;
            if (is_array($categories) && $categories !== [] && $this->has('category') && ! in_array($this->input('category'), $categories, true)) {
                $validator->errors()->add('category', __('The selected category is not configured.'));
            }
        }];
    }
}
