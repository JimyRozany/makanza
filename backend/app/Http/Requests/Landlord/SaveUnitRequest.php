<?php

namespace App\Http\Requests\Landlord;

use App\Enums\Furnishing;
use App\Enums\PropertyCategory;
use App\Models\Amenity;
use App\Models\Property;
use App\Models\PropertyUnit;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST, under a property) and update (PUT/PATCH) of a unit. */
class SaveUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = 'sometimes';
        /** @var PropertyUnit|null $unit */
        $unit = $this->route('landlordUnit');
        /** @var Property|null $property */
        $property = $this->route('landlordProperty') ?? $unit?->property;

        // Stage R D101: a commercial unit (shop) has no bedrooms/furnishing; residential has no shop fields.
        $residential = $property?->propertyType?->category !== PropertyCategory::Commercial;
        $currentAmenityIds = $unit?->amenities()->pluck('amenities.id')->all() ?? [];

        return [
            // Unique per property, archived units included (mirrors the DB unique index).
            'name' => [$required, 'string', 'max:100', Rule::unique('property_units', 'name')
                ->where('property_id', $property?->id)->ignore($unit?->id)],
            'bedrooms' => [$residential ? 'sometimes' : 'prohibited', 'integer', 'between:0,20'],
            'bathrooms' => ['sometimes', 'numeric', 'between:0,20', 'multiple_of:0.5'],
            'area_sqm' => ['nullable', 'numeric', 'between:1,100000'],
            'floor' => ['nullable', 'integer', 'between:-5,200'],
            'furnishing' => [$residential ? 'nullable' : 'prohibited', Rule::enum(Furnishing::class)],
            'max_occupants' => [$residential ? 'nullable' : 'prohibited', 'integer', 'between:1,50'],
            'floors_count' => [$residential ? 'nullable' : 'prohibited', 'integer', 'between:1,20'],
            'frontage_width_m' => [$residential ? 'prohibited' : 'nullable', 'numeric', 'between:0.5,1000'],
            'utilities' => [$residential ? 'prohibited' : 'nullable', 'array:electricity,water,bathroom'],
            'utilities.*' => ['boolean'],
            'allowed_activity' => [$residential ? 'prohibited' : 'nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'amenity_ids' => ['sometimes', 'array', 'max:50'],
            'amenity_ids.*' => ['integer', 'distinct', function (string $attribute, mixed $value, Closure $fail) use ($currentAmenityIds): void {
                $amenity = Amenity::query()->find($value);
                if (! $amenity || (! $amenity->is_active && ! in_array((int) $value, $currentAmenityIds, true))) {
                    $fail('The selected value is not available.');
                }
            }],
        ];
    }
}
