<?php

namespace App\Http\Requests\Admin;

use App\Models\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PUT/PATCH). Permission is enforced by route middleware. */
class SaveCurrencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper($this->input('code'))]);
        }
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        /** @var Currency|null $current */
        $current = $this->route('currency');

        return [
            'code' => $current
                ? [Rule::in([$current->code])]
                : ['required', 'regex:/^[A-Z]{3}$/', 'unique:currencies,code'],
            'name' => [$required, 'string', 'max:60'],
            'symbol' => [$required, 'string', 'max:8'],
            'minor_unit' => [$required, 'integer', 'between:0,3'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
