<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AuditLogResource;
use App\Models\AuditLog;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.actor_id' => ['nullable', 'integer', 'min:1'],
            'filter.action' => ['nullable', 'string', 'max:100'],
            'filter.auditable_type' => ['nullable', 'string', 'max:255'],
            'filter.auditable_id' => ['nullable', 'string', 'max:64'],
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.from'],
        ]);
        $filters = (array) $request->query('filter', []);
        $logs = AuditLog::query()
            ->when($filters['actor_id'] ?? null, fn ($query, $value) => $query->where('actor_id', $value))
            ->when($filters['action'] ?? null, fn ($query, $value) => $query->where('action', $value))
            ->when($filters['auditable_type'] ?? null, fn ($query, $value) => $query->where('auditable_type', $value))
            ->when($filters['auditable_id'] ?? null, fn ($query, $value) => $query->where('auditable_id', $value))
            ->when($filters['from'] ?? null, fn ($query, $value) => $query->whereDate('created_at', '>=', $value))
            ->when($filters['to'] ?? null, fn ($query, $value) => $query->whereDate('created_at', '<=', $value))
            ->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($logs, AuditLogResource::class, $request);
    }
}
