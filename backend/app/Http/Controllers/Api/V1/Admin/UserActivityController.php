<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * 7.2-D (D39): `GET /admin/users/{id}/activity` (`users.view_activity`) — one feed of a student's or
 * owner's domain activity, sign-in events and account status changes; `GET /admin/login-history`
 * (`login_history.view`) — every authentication event.
 */
class UserActivityController extends Controller
{
    public function activity(Request $request, int $user): JsonResponse
    {
        $this->rejectUnknownFilters($request, ['from', 'to', 'source']);
        $request->validate([
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.from'],
            'filter.source' => ['nullable', Rule::in(['activity', 'login', 'status'])],
        ]);
        $subject = User::query()->role(['tenant', 'landlord'])->findOrFail($user);
        $filter = (array) $request->query('filter', []);
        $source = $filter['source'] ?? null;

        $parts = array_filter([
            $source === null || $source === 'activity' ? DB::table('user_activities')->where('user_id', $subject->id)
                ->selectRaw("'activity' as source, action as name, null as from_status, null as note, subject_type, subject_id, null as ip_address, created_at") : null,
            $source === null || $source === 'login' ? DB::table('login_history')->where('user_id', $subject->id)
                ->selectRaw("'login' as source, event as name, null as from_status, guard as note, null as subject_type, null as subject_id, ip_address, created_at") : null,
            $source === null || $source === 'status' ? DB::table('status_histories')->where('subject_type', 'user')->where('subject_id', $subject->id)
                ->selectRaw("'status' as source, to_status as name, from_status, note, null as subject_type, null as subject_id, null as ip_address, created_at") : null,
        ]);
        $union = array_shift($parts);
        foreach ($parts as $part) {
            $union->unionAll($part);
        }

        $page = DB::query()->fromSub($union, 'feed')
            ->when($filter['from'] ?? null, fn (Builder $query, string $from) => $query->where('created_at', '>=', $from.' 00:00:00'))
            ->when($filter['to'] ?? null, fn (Builder $query, string $to) => $query->where('created_at', '<=', $to.' 23:59:59'))
            ->orderByDesc('created_at')
            ->paginate(ApiResponse::perPage($request));

        return response()->json([
            'data' => collect($page->items())->map(fn (object $row): array => [
                'source' => $row->source,
                'name' => $row->name,
                'from_status' => $row->from_status,
                'note' => $row->note,
                'subject' => $row->subject_type ? ['type' => $row->subject_type, 'id' => (int) $row->subject_id] : null,
                'ip_address' => $row->ip_address,
                'at' => $row->created_at ? Carbon::parse($row->created_at)->toIso8601String() : null,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            'links' => ['next' => $page->nextPageUrl(), 'prev' => $page->previousPageUrl()],
        ]);
    }

    public function loginHistory(Request $request): JsonResponse
    {
        $this->rejectUnknownFilters($request, ['user_id', 'event', 'ip', 'from', 'to']);
        $request->validate([
            'filter.user_id' => ['nullable', 'integer', 'min:1'],
            'filter.event' => ['nullable', Rule::in(LoginHistory::EVENTS)],
            'filter.ip' => ['nullable', 'string', 'max:45'],
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.from'],
        ]);
        $filter = (array) $request->query('filter', []);

        $page = LoginHistory::query()->with('user:id,name,email')
            ->when($filter['user_id'] ?? null, fn ($query, $id) => $query->where('user_id', $id))
            ->when($filter['event'] ?? null, fn ($query, $event) => $query->where('event', $event))
            ->when($filter['ip'] ?? null, fn ($query, $ip) => $query->where('ip_address', $ip))
            ->when($filter['from'] ?? null, fn ($query, $from) => $query->where('created_at', '>=', $from.' 00:00:00'))
            ->when($filter['to'] ?? null, fn ($query, $to) => $query->where('created_at', '<=', $to.' 23:59:59'))
            ->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return response()->json([
            'data' => collect($page->items())->map(fn (LoginHistory $row): array => [
                'id' => $row->id,
                'event' => $row->event,
                'guard' => $row->guard,
                'user' => $row->user ? ['id' => $row->user->id, 'name' => $row->user->name, 'email' => $row->user->email] : null,
                'identifier_hash' => $row->identifier_hash,
                'ip_address' => $row->ip_address,
                'user_agent' => $row->user_agent,
                'request_id' => $row->request_id,
                'at' => $row->created_at?->toIso8601String(),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            'links' => ['next' => $page->nextPageUrl(), 'prev' => $page->previousPageUrl()],
        ]);
    }

    /** @param list<string> $allowed */
    private function rejectUnknownFilters(Request $request, array $allowed): void
    {
        $unknown = array_diff(array_keys((array) $request->query('filter', [])), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['filter' => [__('Unknown filter: :name.', ['name' => implode(', ', $unknown)])]]);
        }
    }
}
