<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\CurrencyResource;
use App\Models\Currency;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CurrencyController extends Controller
{
    /** Active records only, in display order. */
    public function index(Request $request): JsonResponse
    {
        $items = Currency::query()->active()->orderBy('code')->paginate(ApiResponse::perPage($request, 100, 200));

        return ApiResponse::paginated($items, CurrencyResource::class, $request);
    }
}
