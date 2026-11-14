<?php

namespace App\Http\Requests\Landlord;

use App\Models\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('landlordProperty');

        return [
            'alt_text' => ['sometimes', 'nullable', 'string', 'max:190'],
            'unit_id' => ['sometimes', 'nullable', 'integer', Rule::exists('property_units', 'id')
                ->where('property_id', $property->id)->whereNull('deleted_at')],
        ];
    }
}
