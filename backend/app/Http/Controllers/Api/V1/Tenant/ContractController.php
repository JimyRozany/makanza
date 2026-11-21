<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContractResource;
use App\Models\Rental;
use App\Models\RentalContract;
use App\Services\ContractService;
use App\Support\ApiResponse;
use App\Support\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractController extends Controller
{
    public function index(Request $request, Rental $tenantRental): JsonResponse
    {
        $contracts = $tenantRental->contracts()->orderByDesc('version')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($contracts, ContractResource::class, $request);
    }

    public function store(Request $request, Rental $tenantRental, ContractService $service): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);

        $contract = $service->upload($tenantRental, $request->user(), $request->file('file'));

        return (new ContractResource($contract))->response()->setStatusCode(201);
    }

    public function download(RentalContract $tenantContract): StreamedResponse
    {
        return PrivateFile::contract($tenantContract);
    }
}
