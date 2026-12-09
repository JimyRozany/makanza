<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AuditLogResource;
use App\Http\Resources\Admin\StaffResource;
use App\Models\AuditLog;
use App\Models\LoginHistory;
use App\Models\User;
use App\Services\StaffService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Staff accounts (7.5): `staff.manage`. Students and owners are 404 here (they live under /admin/users).
 */
class StaffController extends Controller
{
    public function __construct(private StaffService $staff) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(UserStatus::class)],
            'filter.role' => ['nullable', 'string', 'max:50'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = (array) $request->query('filter', []);
        $page = $this->withLastLogin(StaffService::query())->with('roles.permissions')
            ->when($filter['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filter['role'] ?? null, fn ($q, $role) => $q->whereHas('roles', fn ($r) => $r->where('name', $role)))
            ->when($filter['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")))
            ->orderBy('name')->orderBy('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, StaffResource::class, $request);
    }

    public function show(int $staff): StaffResource
    {
        return new StaffResource($this->find($staff));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:32'],
            'locale' => ['nullable', Rule::in(['en', 'ar'])],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'distinct'],
        ]);
        $user = $this->staff->invite($data, $request->user());

        return (new StaffResource($this->find($user->id)))->response()->setStatusCode(201);
    }

    public function update(Request $request, int $staff): StaffResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'locale' => ['sometimes', 'required', Rule::in(['en', 'ar'])],
        ]);
        $this->staff->update($this->find($staff), $data, $request->user());

        return new StaffResource($this->find($staff));
    }

    public function suspend(Request $request, int $staff): StaffResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->staff->suspend($this->find($staff), $request->user(), $data['reason']);

        return new StaffResource($this->find($staff));
    }

    public function activate(Request $request, int $staff): StaffResource
    {
        $this->staff->activate($this->find($staff), $request->user());

        return new StaffResource($this->find($staff));
    }

    public function roles(Request $request, int $staff): StaffResource
    {
        $data = $request->validate(['roles' => ['required', 'array', 'min:1'], 'roles.*' => ['string', 'distinct']]);
        $this->staff->syncRoles($this->find($staff), $data['roles'], $request->user());

        return new StaffResource($this->find($staff));
    }

    /** Audit log entries where this staff member is the actor. */
    public function activity(Request $request, int $staff): JsonResponse
    {
        $request->validate([
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.from'],
        ]);
        $user = $this->find($staff);
        $filter = (array) $request->query('filter', []);
        $logs = AuditLog::query()->where('actor_id', $user->id)
            ->when($filter['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($filter['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->orderByDesc('id')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($logs, AuditLogResource::class, $request);
    }

    private function find(int $id): User
    {
        return $this->withLastLogin(StaffService::query())->with('roles.permissions')->findOrFail($id);
    }

    /** @param  Builder<User>  $query */
    private function withLastLogin(Builder $query): Builder
    {
        return $query->select('users.*')->addSelect(['last_login_at' => LoginHistory::query()->select('created_at')
            ->whereColumn('login_history.user_id', 'users.id')->where('event', 'login')->latest('id')->limit(1)]);
    }
}
