<?php

namespace App\Http\Requests\Landlord;

use App\Enums\Furnishing;
use App\Enums\PropertyCategory;
use App\Models\Amenity;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyType;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) and update (PUT/PATCH) of a property. landlord_id and status are never
 * accepted from the client. Route binding already scoped the property to its owner.
 */
class SavePropertyRequest extends FormRequest
{
    /** D114: at most 10 owner-typed amenities, each up to 40 characters. */
    public const CUSTOM_AMENITIES_MAX = 10;

    public const CUSTOM_AMENITY_LENGTH = 40;

    public function authorize(): bool
    {
        return true;
    }

    /** D114: blank owner-typed amenities are dropped (the middleware already trims them and turns "" into null). */
    protected function prepareForValidation(): void
    {
        $custom = $this->input('custom_amenities');
        if (is_array($custom)) {
            $this->merge(['custom_amenities' => array_values(array_filter($custom, fn ($v) => ! (is_null($v) || (is_string($v) && trim($v) === ''))))]);
        }
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        /** @var Property|null $current */
        $current = $this->route('landlordProperty') ?? $this->route('property');
        $typeId = $this->input('property_type_id', $current?->property_type_id);
        $residential = (is_numeric($typeId) ? PropertyType::query()->find((int) $typeId)?->category : null) !== PropertyCategory::Commercial;

        return [
            'property_type_id' => [$required, 'integer', $this->activeOrCurrent(PropertyType::class, $current?->property_type_id)],
            'location_id' => [$required, 'integer', $this->activeOrCurrent(Location::class, $current?->location_id)],
            'title' => [$required, 'string', 'min:3', 'max:190'],
            'description' => ['nullable', 'string', 'max:5000'],
            'address_line' => [$required, 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'hide_exact_address' => ['sometimes', 'boolean'],
            // Stage R D101: specs of the hidden unit; each category accepts only its own fields.
            'specs' => ['sometimes', 'array'],
            'specs.bathrooms' => ['nullable', 'numeric', 'between:0,20', 'multiple_of:0.5'],
            'specs.area_sqm' => ['nullable', 'numeric', 'between:1,100000'],
            'specs.floor' => ['nullable', 'integer', 'between:-5,200'],
            'specs.bedrooms' => [$residential ? 'nullable' : 'prohibited', 'integer', 'between:0,20'],
            'specs.furnishing' => [$residential ? 'nullable' : 'prohibited', Rule::enum(Furnishing::class)],
            'specs.max_occupants' => [$residential ? 'nullable' : 'prohibited', 'integer', 'between:1,50'],
            'specs.floors_count' => [$residential ? 'nullable' : 'prohibited', 'integer', 'between:1,20'],
            'specs.frontage_width_m' => [$residential ? 'prohibited' : 'nullable', 'numeric', 'between:0.5,1000'],
            'specs.utilities' => [$residential ? 'prohibited' : 'nullable', 'array:electricity,water,bathroom'],
            'specs.utilities.*' => ['boolean'],
            'specs.allowed_activity' => [$residential ? 'prohibited' : 'nullable', 'string', 'max:150'],
            'amenity_ids' => ['sometimes', 'array', 'max:50'],
            'amenity_ids.*' => ['integer', 'distinct', $this->activeOrCurrent(Amenity::class, null, $current?->amenities()->pluck('amenities.id')->all() ?? [])],
            // D114: amenities typed by the owner, besides the catalog ones (null or [] clears them).
            'custom_amenities' => ['sometimes', 'nullable', 'array', 'max:'.self::CUSTOM_AMENITIES_MAX],
            'custom_amenities.*' => ['required', 'string', 'max:'.self::CUSTOM_AMENITY_LENGTH, 'distinct:ignore_case'],
        ];
    }

    /**
     * Reference data must be active when newly chosen, but a record keeps its existing
     * (possibly since-deactivated) reference when it is resubmitted unchanged.
     *
     * @param  class-string<Model>  $model
     * @param  list<int>  $alsoAllowed
     */
    private function activeOrCurrent(string $model, ?int $currentId, array $alsoAllowed = []): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($model, $currentId, $alsoAllowed): void {
            $row = $model::query()->find($value);
            if (! $row) {
                $fail('The selected value is invalid.');

                return;
            }
            $kept = (int) $value === $currentId || in_array((int) $value, $alsoAllowed, true);
            if (! $row->is_active && ! $kept) {
                $fail('The selected value is not available.');
            }
        };
    }
}
