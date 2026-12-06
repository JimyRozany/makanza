<?php

namespace App\Http\Requests;

use App\Support\SettingsRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StoreMaintenanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'rental_id' => ['required', 'integer', 'min:1'],
            'category' => ['required', 'string', 'max:30'],
            'title' => ['required', 'string', 'max:190'],
            'description' => ['required', 'string', 'max:5000'],
            'room_id' => ['nullable', 'integer', 'min:1'],
            'bed_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $categories = app(SettingsRegistry::class)->value('maintenance.categories');
            if (is_array($categories) && $categories !== [] && ! in_array($this->input('category'), $categories, true)) {
                $validator->errors()->add('category', 'The selected maintenance category is not configured.');
            }
        });
    }
}
