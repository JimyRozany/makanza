<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCurrencyRequest;
use App\Http\Resources\Admin\CurrencyResource;
use App\Models\Currency;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Permission is enforced by route middleware. No delete: deactivate with is_active=false. */
class CurrencyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.is_active' => ['nullable', 'boolean'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = (array) $request->query('filter', []);

        $items = Currency::query()
            ->when(isset($filter['is_active']), fn ($q) => $q->where('is_active', filter_var($filter['is_active'], FILTER_VALIDATE_BOOLEAN)))
            ->when($filter['q'] ?? null, fn ($q, $v) => $q->where('name', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->orderBy('code')
            ->paginate(ApiResponse::perPage($request, 50, 200));

        return ApiResponse::paginated($items, CurrencyResource::class, $request);
    }

    public function show(Currency $currency): CurrencyResource
    {
        return new CurrencyResource($currency);
    }

    public function store(SaveCurrencyRequest $request, AuditLogger $auditLogger): JsonResponse
    {
        $item = Currency::create($request->validated());
        $auditLogger->recordCreated('currency.created', $item, $request->user());

        return (new CurrencyResource($item->refresh()))->response()->setStatusCode(201);
    }

    public function update(SaveCurrencyRequest $request, Currency $currency, AuditLogger $auditLogger): CurrencyResource
    {
        $oldAttributes = $currency->attributesToArray();
        $currency->update($request->validated());
        $auditLogger->recordUpdated('currency.updated', $currency, $oldAttributes, $request->user());

        return new CurrencyResource($currency->refresh());
    }
}
