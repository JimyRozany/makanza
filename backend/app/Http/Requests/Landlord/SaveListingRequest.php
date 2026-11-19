<?php

namespace App\Http\Requests\Landlord;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'min:3', 'max:190'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price_amount' => ['sometimes', 'string', 'regex:/^(?=.*[1-9])\d{1,11}(\.\d{1,3})?$/'],
            'currency_code' => ['sometimes', 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)],
            'rental_period' => ['sometimes', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
            'deposit_amount' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
            'available_from' => ['nullable', 'date_format:Y-m-d'],
            'available_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:available_from'],
        ];
    }
}
