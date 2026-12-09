<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\RoleResource;
use App\Services\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Roles and permissions (7.5): `roles.manage`.
 */
class RoleController extends Controller
{
    public function __construct(private RoleService $roles) {}

    public function index(): AnonymousResourceCollection
    {
        $counts = $this->userCounts();
        $roles = Role::query()->where('guard_name', 'web')->with('permissions:id,name')->orderBy('name')->get()
            ->each(fn (Role $role) => $role->setAttribute('users_count', $counts[$role->id] ?? 0));

        return RoleResource::collection($roles);
    }

    public function show(Role $role): RoleResource
    {
        return new RoleResource($role->load('permissions:id,name')->setAttribute('users_count', $this->userCounts()[$role->id] ?? 0));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{2,49}$/', Rule::unique('roles', 'name')->where('guard_name', 'web')],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct'],
        ]);
        $role = $this->roles->create($data['name'], $data['permissions'], $request->user());

        return (new RoleResource($role->setAttribute('users_count', 0)))->response()->setStatusCode(201);
    }

    public function update(Request $request, Role $role): RoleResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'regex:/^[a-z][a-z0-9_]{2,49}$/', Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($role->id)],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct'],
        ]);
        $role = $this->roles->update($role->load('permissions'), $data['name'] ?? null, $data['permissions'], $request->user());

        return new RoleResource($role->setAttribute('users_count', $this->userCounts()[$role->id] ?? 0));
    }

    public function destroy(Request $request, Role $role): Response
    {
        $this->roles->delete($role->load('permissions'), $request->user());

        return response()->noContent();
    }

    /**
     * Holders per role id, read from the pivot: Spatie's `users()` relation resolves its model from the current
     * default guard (`sanctum`, which has no provider), so `withCount('users')` cannot be used here.
     *
     * @return array<int, int>
     */
    private function userCounts(): array
    {
        return DB::table(config('permission.table_names.model_has_roles'))
            ->selectRaw('role_id, count(*) as aggregate')->groupBy('role_id')->pluck('aggregate', 'role_id')
            ->map(fn ($count): int => (int) $count)->all();
    }

    /** All permission names with their section (the part before the first dot). */
    public function permissions(): JsonResponse
    {
        return response()->json(['data' => Permission::query()->where('guard_name', 'web')->orderBy('name')->pluck('name')
            ->map(fn (string $name): array => ['name' => $name, 'group' => explode('.', $name)[0]])->values()]);
    }
}
