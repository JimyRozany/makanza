<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\CmsPageResource;
use App\Models\CmsPage;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * CMS pages (8.1): `cms_pages.manage`. System pages keep their key/slug and cannot be deleted.
 */
class CmsPageController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['filter.status' => ['nullable', Rule::in(['draft', 'published'])], 'filter.type' => ['nullable', Rule::in(['system', 'custom'])]]);
        $page = CmsPage::query()
            ->when($request->input('filter.status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('filter.type'), fn ($q, $v) => $q->where('type', $v))
            ->orderByRaw("case when type = 'system' then 0 else 1 end")->orderBy('title')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, CmsPageResource::class, $request);
    }

    public function show(CmsPage $cmsPage): CmsPageResource
    {
        return new CmsPageResource($cmsPage);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $page = new CmsPage;
        $page->forceFill(['key' => $data['slug'], 'slug' => $data['slug'], 'type' => 'custom', 'updated_by' => $request->user()->id]);
        $this->fill($page, $data)->save();
        $this->audit->recordCreated('cms_page.created', $page, $request->user());

        return (new CmsPageResource($page->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, CmsPage $cmsPage): CmsPageResource
    {
        $data = $this->validated($request, $cmsPage);
        $old = $cmsPage->attributesToArray();
        if (isset($data['slug']) && $cmsPage->type === 'custom') {
            $cmsPage->forceFill(['slug' => $data['slug'], 'key' => $data['slug']]);
        }
        $this->fill($cmsPage, $data)->forceFill(['updated_by' => $request->user()->id])->save();
        $this->audit->recordUpdated('cms_page.updated', $cmsPage, $old, $request->user());

        return new CmsPageResource($cmsPage);
    }

    public function destroy(Request $request, CmsPage $cmsPage): Response
    {
        if ($cmsPage->type === 'system') {
            throw new ApiException('cms_page_system', 'System pages cannot be deleted; unpublish them instead.', 422);
        }
        $this->audit->record('cms_page.deleted', $cmsPage, ['key' => $cmsPage->key, 'title' => $cmsPage->title], null, $request->user());
        $cmsPage->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?CmsPage $page): array
    {
        $creating = $page === null;
        $slugRule = ['string', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'max:190', Rule::notIn(CmsPage::SYSTEM_KEYS),
            Rule::unique('cms_pages', 'slug')->ignore($page?->id), Rule::unique('cms_pages', 'key')->ignore($page?->id)];

        return $request->validate([
            'slug' => $creating ? ['required', ...$slugRule] : ($page->type === 'system' ? ['prohibited'] : ['sometimes', ...$slugRule]),
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:190'],
            'body' => ['sometimes', 'nullable', 'string', 'max:100000'],
            'translations' => ['sometimes', 'nullable', 'array:ar'],
            'translations.ar' => ['nullable', 'array:title,body'],
            'translations.ar.title' => ['nullable', 'string', 'max:190'],
            'translations.ar.body' => ['nullable', 'string', 'max:100000'],
            'status' => ['sometimes', Rule::in(['draft', 'published'])],
            'seo_title' => ['sometimes', 'nullable', 'string', 'max:190'],
            'seo_description' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function fill(CmsPage $page, array $data): CmsPage
    {
        $page->fill(collect($data)->only(['title', 'body', 'translations', 'status', 'seo_title', 'seo_description'])->all());
        if (($data['status'] ?? null) === 'published' && $page->published_at === null) {
            $page->published_at = now();
        }
        if (($page->status ?? 'draft') === 'published' && blank($page->body)) {
            throw new ApiException('cms_page_empty', 'Add the page text before publishing.', 422, ['body' => ['Add the page text before publishing.']]);
        }

        return $page;
    }
}
