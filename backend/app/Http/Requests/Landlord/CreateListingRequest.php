<?php

namespace App\Http\Requests\Landlord;

use App\Enums\ListingAudience;
use App\Enums\ListingPurpose;
use App\Enums\RentalMode;
use App\Enums\SalePaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Stage R D101/D102: a listing is a sale or rent offer on one of the owner's properties. Sale-only and rent-only
 * fields are refused for the other purpose; the type-specific matrix is checked by ListingWorkflowService.
 */
class CreateListingRequest extends FormRequest
{
    public const PRICE = 'regex:/^(?=.*[1-9])\d{1,11}(\.\d{1,3})?$/';

    public const AMOUNT = 'regex:/^\d{1,11}(\.\d{1,3})?$/';

    public const UTILITIES = ['electricity', 'water', 'gas', 'internet'];

    /** D111: a phone or WhatsApp number: digits with an optional leading +, spaces or dashes (7–15 digits). */
    public const PHONE = 'regex:/^\+?(?:[0-9][ -]?){6,14}[0-9]$/';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $sale = $this->input('purpose') === ListingPurpose::Sale->value;
        $perPlace = in_array($this->input('rental_mode'), [RentalMode::PerRoom->value, RentalMode::PerBed->value], true);

        return [
            'property_id' => ['required', 'integer', 'min:1'],
            'purpose' => ['required', Rule::enum(ListingPurpose::class)],
            'audience' => [$sale ? 'prohibited' : 'required', Rule::enum(ListingAudience::class)],
            'rental_mode' => [$sale ? 'prohibited' : 'nullable', Rule::enum(RentalMode::class)],
        ] + self::offerRules($sale, $perPlace ? 'nullable' : 'required', 'required');
    }

    /**
     * Rules shared by create and update.
     *
     * @return array<string, array<mixed>>
     */
    public static function offerRules(bool $sale, string $priceRequired, string $required): array
    {
        $saleOnly = $sale ? 'nullable' : 'prohibited';
        $rentOnly = $sale ? 'prohibited' : 'nullable';

        return [
            'title' => [$required, 'string', 'min:3', 'max:190'],
            'description' => ['nullable', 'string', 'max:5000'],
            'contact_phone' => ['nullable', 'string', 'max:32', self::PHONE],
            'contact_whatsapp' => ['nullable', 'string', 'max:32', self::PHONE],
            'price_amount' => [$priceRequired, 'string', self::PRICE],
            'currency_code' => [$required, 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)],
            'price_negotiable' => [$saleOnly, 'boolean'],
            'payment_method' => [$saleOnly, Rule::enum(SalePaymentMethod::class)],
            'installment_details' => [$saleOnly, 'string', 'max:2000'],
            'deposit_amount' => [$rentOnly, 'string', self::AMOUNT],
            'min_duration_months' => [$rentOnly, 'integer', 'between:1,60'],
            'included_utilities' => [$rentOnly, 'array', 'max:10'],
            'included_utilities.*' => ['string', 'distinct', Rule::in(self::UTILITIES)],
            'available_from' => [$rentOnly, 'date_format:Y-m-d'],
            'available_until' => [$rentOnly, 'date_format:Y-m-d', 'after_or_equal:available_from'],
        ];
    }
}
