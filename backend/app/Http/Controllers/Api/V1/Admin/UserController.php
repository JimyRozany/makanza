<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\UserResource;
use App\Models\User;
use App\Services\UserStatusService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Students and owners for staff (7.2-A). Staff accounts are managed through `/admin/staff` (7.5), so
 * any other user id answers 404 here.
 */
class UserController extends Controller
{
    private const FILTERS = ['role', 'status', 'university_id', 'q'];

    private const SORTS = ['created_at', '-created_at', 'name', '-name'];

    public function index(Request $request): JsonResponse
    {
        $unknown = array_diff(array_keys((array) $request->query('filter', [])), self::FILTERS);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['filter' => [__('Unknown filter: :name.', ['name' => implode(', ', $unknown)])]]);
        }
        $request->validate([
            'filter' => ['nullable', 'array'],
            'filter.role' => ['nullable', Rule::in(['tenant', 'landlord'])],
            'filter.status' => ['nullable', Rule::enum(UserStatus::class)],
            'filter.university_id' => ['nullable', 'integer', 'min:1'],
            'filter.q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
        ]);
        $filter = (array) $request->query('filter', []);
        $sort = (string) $request->query('sort', '-created_at');

        $users = $this->managed()
            ->with(['roles', 'studentProfile.university', 'studentProfile.faculty', 'landlordProfile'])
            ->when($filter['role'] ?? null, fn (Builder $query, string $role) => $query->role($role))
            ->when($filter['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filter['university_id'] ?? null, fn (Builder $query, $id) => $query->whereHas('studentProfile', fn (Builder $profile) => $profile->where('university_id', $id)))
            ->when($filter['q'] ?? null, fn (Builder $query, string $term) => $query->where(fn (Builder $match) => $match
                ->where('name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%')))
            ->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($users, UserResource::class, $request);
    }

    public function show(int $user): UserResource
    {
        return new UserResource($this->find($user)->load(['statusHistories.actor']));
    }

    public function suspend(Request $request, int $user, UserStatusService $service): UserResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return $this->fresh($service->suspend($this->find($user), $request->user(), $data['reason']));
    }

    public function activate(Request $request, int $user, UserStatusService $service): UserResource
    {
        return $this->fresh($service->activate($this->find($user), $request->user()));
    }

    public function block(Request $request, int $user, UserStatusService $service): UserResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return $this->fresh($service->block($this->find($user), $request->user(), $data['reason']));
    }

    public function unblock(Request $request, int $user, UserStatusService $service): UserResource
    {
        return $this->fresh($service->unblock($this->find($user), $request->user()));
    }

    /** @return Builder<User> */
    private function managed(): Builder
    {
        return User::query()->role(['tenant', 'landlord']);
    }

    private function find(int $id): User
    {
        return $this->managed()->with(['roles', 'studentProfile.university', 'studentProfile.faculty', 'landlordProfile'])->findOrFail($id);
    }

    private function fresh(User $user): UserResource
    {
        return new UserResource($this->find($user->id)->load(['statusHistories.actor']));
    }
}
