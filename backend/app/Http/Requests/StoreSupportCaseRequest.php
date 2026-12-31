<?php

namespace App\Http\Requests;

use App\Support\SettingsRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupportCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['ticket', 'complaint', 'dispute'])],
            'subject' => ['required', 'string', 'max:190'],
            'description' => ['required', 'string', 'max:5000'],
            'category' => ['nullable', 'string', 'max:30'],
            'rental_id' => ['nullable', 'integer', 'min:1'],
            'booking_id' => ['nullable', 'integer', 'min:1'],
            'property_id' => ['nullable', 'integer', 'min:1'],
            'against_user_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $categories = app(SettingsRegistry::class)->value('support.categories');
            if (is_array($categories) && $categories !== [] && $this->filled('category') && ! in_array($this->input('category'), $categories, true)) {
                $validator->errors()->add('category', __('The selected support category is not configured.'));
            }
            if ($this->input('type') === 'dispute' && ! $this->filled('rental_id')) {
                $validator->errors()->add('rental_id', __('A dispute requires a rental.'));
            }
        });
    }
}
