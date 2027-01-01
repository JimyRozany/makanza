<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\UserResource;
use App\Models\User;
use App\Services\UserAccountService;
use App\Services\UserStatusService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
            ->with(['roles', 'studentProfile.university', 'studentProfile.faculty', 'landlordProfile', 'latestIdentityRequest'])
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

    /** `POST /admin/users` (`users.create`, 7.2-B): a `pending` student or owner who gets a set-password email. */
    public function store(Request $request, UserAccountService $accounts): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in(['tenant', 'landlord'])],
            'phone' => ['nullable', 'string', 'max:32'],
            'locale' => ['nullable', Rule::in(['en', 'ar'])],
        ]);
        $user = $accounts->invite($data, $request->user());

        return $this->fresh($user)->response()->setStatusCode(201)->header('Location', url('/api/v1/admin/users/'.$user->id));
    }

    /** `PATCH /admin/users/{id}` (`users.update`, 7.2-B): name, phone, locale, role (tenant ⇄ landlord without obligations). */
    public function update(Request $request, int $user, UserAccountService $accounts): UserResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'locale' => ['sometimes', 'required', Rule::in(['en', 'ar'])],
            'role' => ['sometimes', 'required', Rule::in(['tenant', 'landlord'])],
        ]);

        return $this->fresh($accounts->update($this->find($user), $data, $request->user()));
    }

    public function destroy(Request $request, int $user, UserAccountService $accounts): Response
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $accounts->delete($this->find($user), $request->user(), $data['reason'] ?? null);

        return response()->noContent();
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
        return $this->managed()->with(['roles', 'studentProfile.university', 'studentProfile.faculty', 'landlordProfile', 'latestIdentityRequest'])->findOrFail($id);
    }

    private function fresh(User $user): UserResource
    {
        return new UserResource($this->find($user->id)->load(['statusHistories.actor']));
    }
}
