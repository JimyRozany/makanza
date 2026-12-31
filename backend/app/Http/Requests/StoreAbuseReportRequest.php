<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class StoreAbuseReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'reportable_type' => ['required', Rule::in(['listing', 'property', 'review', 'user'])],
            'reportable_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::in(['spam', 'fraud', 'inaccurate', 'inappropriate', 'other'])],
            'details' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $type = $this->input('reportable_type');
            $id = $this->integer('reportable_id');

            $tables = [
                'listing' => ['rental_listings', 'id'],
                'property' => ['properties', 'id'],
                'review' => ['reviews', 'id'],
                'user' => ['users', 'id'],
            ];

            if (! isset($tables[$type]) || $id < 1) {
                return;
            }

            [$table, $column] = $tables[$type];
            if (! Schema::hasTable($table) || ! DB::table($table)->where($column, $id)->exists()) {
                $validator->errors()->add('reportable_id', __('The selected report target does not exist.'));
            }
        });
    }
}
