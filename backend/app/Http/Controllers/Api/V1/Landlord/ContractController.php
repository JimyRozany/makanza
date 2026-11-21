<?php

namespace App\Http\Controllers\Api\V1\Landlord;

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
    public function index(Request $request, Rental $landlordRental): JsonResponse
    {
        $contracts = $landlordRental->contracts()->orderByDesc('version')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($contracts, ContractResource::class, $request);
    }

    public function store(Request $request, Rental $landlordRental, ContractService $service): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);

        $contract = $service->upload($landlordRental, $request->user(), $request->file('file'));

        return (new ContractResource($contract))->response()->setStatusCode(201);
    }

    public function download(RentalContract $landlordContract): StreamedResponse
    {
        return PrivateFile::contract($landlordContract);
    }
}
