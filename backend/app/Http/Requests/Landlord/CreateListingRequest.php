<?php

namespace App\Http\Requests\Landlord;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rentableTables = ['unit' => 'property_units', 'room' => 'rooms', 'bed' => 'beds'];
        $rentableType = $this->input('rentable_type');
        $rentableRule = is_string($rentableType) && isset($rentableTables[$rentableType])
            ? Rule::exists($rentableTables[$rentableType], 'id')
            : 'integer';

        return [
            'rentable_type' => ['required', Rule::in(array_keys($rentableTables))],
            'rentable_id' => ['required', 'integer', 'min:1', $rentableRule],
            'title' => ['required', 'string', 'min:3', 'max:190'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price_amount' => ['required', 'string', 'regex:/^(?=.*[1-9])\d{1,11}(\.\d{1,3})?$/'],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)],
            'rental_period' => ['required', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
            'deposit_amount' => ['nullable', 'string', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
            'available_from' => ['nullable', 'date_format:Y-m-d'],
            'available_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:available_from'],
        ];
    }
}
