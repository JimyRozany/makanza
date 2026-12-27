<?php

namespace App\Http\Requests\Landlord;

use App\Enums\Furnishing;
use App\Models\Room;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRoomRequest extends FormRequest
{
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
        $room = $this->route('landlordRoom');
        $unit = $this->route('landlordUnit') ?? ($room instanceof Room ? $room->unit : null);
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:100', Rule::unique('rooms', 'name')->where('unit_id', $unit?->id)->ignore($room?->id)],
            'capacity' => ['sometimes', 'integer', 'between:1,50'],
            'area_sqm' => ['nullable', 'numeric', 'between:1,100000'],
            'furnishing' => ['nullable', Rule::enum(Furnishing::class)],
            'description' => ['nullable', 'string', 'max:5000'],
            // Stage R D93: monthly price of this room on a per-room rent listing.
            'price_amount' => ['nullable', 'string', 'regex:/^(?=.*[1-9])\d{1,11}(\.\d{1,3})?$/'],
        ];
    }
}
