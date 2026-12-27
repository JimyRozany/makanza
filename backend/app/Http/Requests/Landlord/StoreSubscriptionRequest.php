<?php

namespace App\Http\Requests\Landlord;

use App\Support\SettingsRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Stage R R5 (D90): a paid, active plan; one of the admin-configured payment methods; reference and receipt. */
class StoreSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $methods = collect(app(SettingsRegistry::class)->value('subscription.payment_methods') ?? [])->pluck('key')->filter()->all();

        return [
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where(fn ($query) => $query->where('is_active', true)->where('price_amount', '>', 0))],
            'payment_method' => ['required', 'string', Rule::in($methods)],
            'payment_reference' => ['required', 'string', 'max:100'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'receipt' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.(int) config('media.max_size_kb', 5120)],
        ];
    }
}
