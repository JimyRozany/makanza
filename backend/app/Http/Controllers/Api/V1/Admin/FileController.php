<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\FileResource;
use App\Models\User;
use App\Services\Files\FileCatalog;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * File catalog (7.6): `files.view` to list, `files.delete` to remove allowed kinds. Never returns paths or URLs.
 */
class FileController extends Controller
{
    public function __construct(private FileCatalog $catalog) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.kind' => ['nullable', Rule::in(array_keys(FileCatalog::KINDS))],
            'filter.uploaded_by' => ['nullable', 'integer', 'min:1'],
            'filter.min_size' => ['nullable', 'integer', 'min:0'],
            'sort' => ['nullable', Rule::in(['created_at', '-created_at', 'size_bytes', '-size_bytes'])],
        ]);
        $sort = (string) $request->query('sort', '-created_at');
        $page = $this->catalog->query((array) $request->query('filter', []))
            ->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')->orderBy('kind')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));
        $users = User::query()->whereIn('id', $page->getCollection()->pluck('uploaded_by')->filter()->unique())->get(['id', 'name', 'email'])->keyBy('id');
        $page->setCollection($page->getCollection()->map(fn (object $row): array => [
            'kind' => $row->kind,
            'id' => (int) $row->id,
            'name' => $row->name,
            'mime_type' => $row->mime_type,
            'size_bytes' => $row->size_bytes !== null ? (int) $row->size_bytes : null,
            'parent' => ['type' => $row->parent_type, 'id' => (int) $row->parent_id],
            'uploaded_by' => ($u = $users->get($row->uploaded_by)) ? ['id' => $u->id, 'name' => $u->name, 'email' => $u->email] : null,
            'status' => $row->state,
            'expires_at' => $row->expires_at ? Carbon::parse($row->expires_at)->toIso8601String() : null,
            'deletable' => FileCatalog::deletable($row),
            'created_at' => $row->created_at ? Carbon::parse($row->created_at)->toIso8601String() : null,
        ]));

        return ApiResponse::paginated($page, FileResource::class, $request);
    }

    public function destroy(Request $request, string $kind, int $id): Response
    {
        $this->catalog->delete($kind, $id, $request->user());

        return response()->noContent();
    }
}
