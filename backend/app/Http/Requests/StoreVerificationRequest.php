<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** 7.2-E: 1–5 documents, PDF/JPEG/PNG, up to `media.max_size_kb` each (owner decision, 2026-12-09). */
class StoreVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // D116: identity (national ID) is open to seekers too; one approved identity counts for both roles.
        $user = $this->user();
        $types = array_values(array_unique(array_merge(
            $user?->hasRole('tenant') ? ['student', 'owner_identity'] : [],
            $user?->hasRole('landlord') ? ['owner_identity', 'property_ownership'] : [],
        )));

        return [
            'type' => ['required', Rule::in($types)],
            'property_id' => ['nullable', 'required_if:type,property_ownership', 'prohibited_unless:type,property_ownership', 'integer', 'min:1'],
            'documents' => ['required', 'array', 'min:1', 'max:5'],
            'documents.*' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.(int) config('media.max_size_kb', 5120)],
        ];
    }
}
