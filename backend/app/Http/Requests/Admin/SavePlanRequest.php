<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Stage R R5 (D92): admins edit plans; the key never changes and plans are deactivated, never deleted. */
class SavePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $required = $creating ? 'required' : 'sometimes';

        return [
            'key' => $creating ? ['required', 'string', 'regex:/^[a-z0-9_]{2,30}$/', 'unique:plans,key'] : ['prohibited'],
            'name_en' => [$required, 'string', 'max:100'],
            'name_ar' => [$required, 'string', 'max:100'],
            'price_amount' => [$required, 'numeric', 'min:0', 'max:99999999'],
            'currency_code' => [$required, 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)],
            'listings_limit' => [$required, 'integer', 'min:0', 'max:10000'],
            'featured_credits' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'priority_tier' => ['sometimes', 'integer', 'min:0', 'max:9'],
            'stats_level' => ['sometimes', Rule::in(['none', 'basic', 'detailed', 'advanced'])],
            'support_level' => ['sometimes', Rule::in(['normal', 'priority', 'premium'])],
            'listing_duration_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
