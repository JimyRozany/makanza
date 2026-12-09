<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\BannerResource;
use App\Models\Banner;
use App\Services\AuditLogger;
use App\Services\Media\ImageProcessor;
use App\Services\Media\InvalidImageException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Banners and promos (8.1): `banners.manage`. The image is sent as multipart `image` on create, or replaced with
 * `POST /admin/banners/{id}/image`; it is re-encoded by ImageProcessor and stored on the media disk.
 */
class BannerController extends Controller
{
    public function __construct(private AuditLogger $audit, private ImageProcessor $images) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['filter.placement' => ['nullable', 'string', 'max:30'], 'filter.type' => ['nullable', Rule::in(['banner', 'promo'])]]);

        return BannerResource::collection(Banner::query()
            ->when($request->input('filter.placement'), fn ($q, $v) => $q->where('placement', $v))
            ->when($request->input('filter.type'), fn ($q, $v) => $q->where('type', $v))
            ->orderBy('placement')->orderBy('sort_order')->orderByDesc('id')->get());
    }

    public function show(Banner $banner): BannerResource
    {
        return new BannerResource($banner);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, true);
        $request->validate(['image' => ['required', 'file', 'max:5120']]);
        $banner = new Banner($data);
        $written = $this->storeImage($request->file('image'));
        try {
            $banner->forceFill(['image_disk' => $written[0], 'image_path' => $written[1], 'created_by' => $request->user()->id])->save();
        } catch (\Throwable $e) {
            Storage::disk($written[0])->delete($written[1]);
            throw $e;
        }
        $this->audit->recordCreated('banner.created', $banner, $request->user());

        return (new BannerResource($banner->refresh()))->response()->setStatusCode(201);
    }

    public function update(Request $request, Banner $banner): BannerResource
    {
        $old = $banner->attributesToArray();
        $banner->fill($this->validated($request, false))->save();
        $this->audit->recordUpdated('banner.updated', $banner, $old, $request->user());

        return new BannerResource($banner);
    }

    public function image(Request $request, Banner $banner): BannerResource
    {
        $request->validate(['image' => ['required', 'file', 'max:5120']]);
        [$disk, $path] = $this->storeImage($request->file('image'));
        $oldDisk = $banner->image_disk;
        $oldPath = $banner->image_path;
        $banner->forceFill(['image_disk' => $disk, 'image_path' => $path])->save();
        DB::afterCommit(fn () => Storage::disk($oldDisk)->delete($oldPath));
        $this->audit->record('banner.image_replaced', $banner, null, null, $request->user());

        return new BannerResource($banner);
    }

    public function destroy(Request $request, Banner $banner): Response
    {
        $this->audit->record('banner.deleted', $banner, ['title' => $banner->title, 'placement' => $banner->placement], null, $request->user());
        $disk = $banner->image_disk;
        $path = $banner->image_path;
        $banner->delete();
        Storage::disk($disk)->delete($path);

        return response()->noContent();
    }

    /** @return array{0: string, 1: string} disk and path */
    private function storeImage(UploadedFile $file): array
    {
        try {
            $image = $this->images->process($file->getContent());
        } catch (InvalidImageException $e) {
            throw ValidationException::withMessages(['image' => [$e->getMessage()]]);
        }
        $disk = (string) config('media.disk');
        $path = 'banners/'.Str::uuid().'.'.$image->extension;
        Storage::disk($disk)->put($path, $image->bytes, ['visibility' => config('media.visibility')]);

        return [$disk, $path];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'type' => [$req, Rule::in(['banner', 'promo'])],
            'title' => [$req, 'string', 'max:190'],
            'translations' => ['sometimes', 'nullable', 'array:ar'],
            'translations.ar' => ['nullable', 'array:title,alt_text'],
            'translations.ar.title' => ['nullable', 'string', 'max:190'],
            'translations.ar.alt_text' => ['nullable', 'string', 'max:190'],
            'alt_text' => ['sometimes', 'nullable', 'string', 'max:190'],
            // https URL or a site-relative path (never protocol-relative `//host`).
            'link_url' => ['sometimes', 'nullable', 'string', 'max:500', 'regex:#^(https://[^\s]+|/(?!/)[^\s]*)$#'],
            'placement' => [$req, 'string', 'max:30', 'regex:/^[a-z0-9_]+$/'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:32000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
