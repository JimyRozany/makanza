<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\CurrencyResource as PublicCurrencyResource;
use Illuminate\Http\Request;

/** Admin view: public fields plus management fields. */
class CurrencyResource extends PublicCurrencyResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [

            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
