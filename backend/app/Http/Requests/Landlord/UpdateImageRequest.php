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
        /** @var Property|null $property */
        $property = $this->route('landlordProperty');
        $unitExists = Rule::exists('property_units', 'id')->whereNull('deleted_at');
        if ($property !== null) {
            $unitExists->where('property_id', $property->id);
        }

        return [
            'alt_text' => ['sometimes', 'nullable', 'string', 'max:190'],
            'unit_id' => ['sometimes', 'nullable', 'integer', $unitExists],
        ];
    }
}
