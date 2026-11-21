<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContractResource;
use App\Models\Rental;
use App\Models\RentalContract;
use App\Services\AuditLogger;
use App\Services\ContractService;
use App\Support\ApiResponse;
use App\Support\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractController extends Controller
{
    public function index(Request $request, Rental $rental): JsonResponse
    {
        $contracts = $rental->contracts()->orderByDesc('version')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($contracts, ContractResource::class, $request);
    }

    public function download(Request $request, RentalContract $contract, AuditLogger $auditLogger): StreamedResponse
    {
        $auditLogger->record('contract.downloaded', $contract, null, ['rental_id' => $contract->rental_id], $request->user());

        return PrivateFile::contract($contract);
    }

    public function approve(Request $request, RentalContract $contract, ContractService $service): ContractResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return new ContractResource($service->approve($contract, $request->user(), $data['note'] ?? null));
    }

    public function reject(Request $request, RentalContract $contract, ContractService $service): ContractResource
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        return new ContractResource($service->reject($contract, $request->user(), $data['note']));
    }
}
