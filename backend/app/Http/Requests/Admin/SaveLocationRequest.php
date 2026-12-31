<?php

namespace App\Http\Requests\Admin;

use App\Enums\LocationType;
use App\Models\Location;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PUT/PATCH) of a location. Permission is enforced by route middleware. */
class SaveLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $slug = $this->input('slug');
        if (($slug === null || $slug === '') && is_string($this->input('name')) && $this->isMethod('POST')) {
            $this->merge(['slug' => Str::slug($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $locales = implode(',', config('app.supported_locales'));

        return [
            'parent_id' => ['nullable', 'integer', 'exists:locations,id'],
            'type' => [$required, Rule::enum(LocationType::class)],
            'name' => [$required, 'string', 'max:150'],
            'name_translations' => ['nullable', 'array:'.$locales],
            'name_translations.*' => ['string', 'max:150'],
            'slug' => [$required, 'string', 'max:190', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Location|null $current */
            $current = $this->route('location');

            $parentId = array_key_exists('parent_id', $this->all()) ? $this->input('parent_id') : $current?->parent_id;
            $type = LocationType::from($this->input('type', $current?->type->value));
            $slug = $this->input('slug', $current?->slug);

            // Sibling slug uniqueness (MySQL unique indexes ignore NULL parents, so check explicitly).
            $clash = Location::query()
                ->where('slug', $slug)
                ->when($parentId, fn ($q) => $q->where('parent_id', $parentId), fn ($q) => $q->whereNull('parent_id'))
                ->when($current, fn ($q) => $q->whereKeyNot($current->id))
                ->exists();
            if ($clash) {
                $validator->errors()->add('slug', __('This slug is already used by another location at the same level.'));
            }

            // A child must be deeper in the hierarchy than its parent.
            if ($parentId) {
                $parent = Location::find($parentId);
                if ($current && $parent->id === $current->id) {
                    $validator->errors()->add('parent_id', __('A location cannot be its own parent.'));
                } elseif ($parent->type->rank() >= $type->rank()) {
                    $validator->errors()->add('type', __('A :type cannot be placed under a :parent.', ['type' => $type->value, 'parent' => $parent->type->value]));
                }
            }

            // Existing children must stay deeper than the (possibly changed) type.
            if ($current && $current->children()->get()->contains(fn ($child) => $child->type->rank() <= $type->rank())) {
                $validator->errors()->add('type', __('This type conflicts with existing child locations.'));
            }
        });
    }
}
