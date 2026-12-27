<?php

namespace App\Http\Requests\Landlord;

use App\Enums\ListingAudience;
use App\Enums\ListingPurpose;
use App\Enums\RentalMode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Stage R: edits of a listing. Purpose and property never change; audience and rental mode change only before the
 * first submission (checked by ListingWorkflowService), and only on rent listings.
 */
class SaveListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $listing = $this->route('landlordListing');
        $sale = $listing?->purpose === ListingPurpose::Sale;

        return [
            'property_id' => ['prohibited'],
            'purpose' => ['prohibited'],
            'audience' => [$sale ? 'prohibited' : 'sometimes', Rule::enum(ListingAudience::class)],
            'rental_mode' => [$sale ? 'prohibited' : 'sometimes', Rule::enum(RentalMode::class)],
        ] + CreateListingRequest::offerRules($sale, 'sometimes', 'sometimes');
    }
}
