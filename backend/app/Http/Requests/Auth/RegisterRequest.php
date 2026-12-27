<?php

namespace App\Http\Requests\Auth;

use App\Exceptions\ApiException;
use App\Support\SettingsRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('referral_code'))) {
            $this->merge(['referral_code' => mb_strtoupper(trim($this->input('referral_code'))) ?: null]);
        }
        // Stage R D91: while referrals are paused a code is refused, not ignored (D85).
        if ($this->filled('referral_code') && ! app(SettingsRegistry::class)->value('referral.enabled')) {
            throw new ApiException('referrals_paused', 'Referral codes are not accepted at the moment.', 422);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string', 'in:tenant,landlord'],
            'phone' => ['nullable', 'string', 'max:32'],
            'locale' => ['nullable', 'string', 'in:en,ar'],
            // 8.4: optional referral code of an active code owner (students only).
            'referral_code' => ['nullable', 'string', 'max:20', 'prohibited_unless:role,tenant', Rule::exists('referral_codes', 'code')->where('is_active', true)],
        ];
    }
}
