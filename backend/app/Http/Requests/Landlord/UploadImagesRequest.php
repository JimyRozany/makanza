<?php

namespace App\Http\Requests\Landlord;

use App\Models\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** multipart upload: images[] (+ optional unit_id). Content is verified again by ImageProcessor. */
class UploadImagesRequest extends FormRequest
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
            'images' => ['required', 'array', 'min:1', 'max:'.config('media.max_per_request')],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.max_size_kb')],
            'unit_id' => ['nullable', 'integer', Rule::exists('property_units', 'id')
                ->where('property_id', $property->id)->whereNull('deleted_at')],
        ];
    }
}
