<?php

namespace App\Http\Requests\Landlord;

use App\Models\Bed;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveBedRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $bed = $this->route('landlordBed');
        $room = $this->route('landlordRoom') ?? ($bed instanceof Bed ? $bed->room : null);
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'label' => [$required, 'string', 'max:50', Rule::unique('beds', 'label')->where('room_id', $room?->id)->ignore($bed?->id)],
            // Stage R D93: monthly price of this bed on a per-bed rent listing.
            'price_amount' => ['nullable', 'string', 'regex:/^(?=.*[1-9])\d{1,11}(\.\d{1,3})?$/'],
        ];
    }
}
