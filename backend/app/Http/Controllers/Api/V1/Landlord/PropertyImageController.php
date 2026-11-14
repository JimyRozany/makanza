<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\ReorderImagesRequest;
use App\Http\Requests\Landlord\UpdateImageRequest;
use App\Http\Requests\Landlord\UploadImagesRequest;
use App\Http\Resources\PropertyImageResource;
use App\Models\Property;
use App\Services\Media\PropertyImageService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Images of the landlord's own property. The property is resolved through the ownership
 * scoped binding `landlordProperty`; the image is then looked up *within* that property,
 * so an image of any other property is a 404 even for the same landlord.
 */
class PropertyImageController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly PropertyImageService $images) {}

    /** All images in display order (at most media.max_per_property, so not paginated). */
    public function index(Property $landlordProperty): JsonResponse
    {
        $this->authorize('manage', $landlordProperty);

        return PropertyImageResource::collection($landlordProperty->images()->get())->response();
    }

    public function store(UploadImagesRequest $request, Property $landlordProperty): JsonResponse
    {
        $this->authorize('manage', $landlordProperty);
        $this->ensureNotArchived($landlordProperty);

        $created = $this->images->upload(
            $landlordProperty,
            $request->user(),
            $request->file('images'),
            $request->filled('unit_id') ? (int) $request->input('unit_id') : null,
        );

        return PropertyImageResource::collection($created)->response()->setStatusCode(201);
    }

    public function update(UpdateImageRequest $request, Property $landlordProperty, int $image): PropertyImageResource
    {
        $this->authorize('manage', $landlordProperty);
        $this->ensureNotArchived($landlordProperty);
        $record = $landlordProperty->images()->findOrFail($image);

        $data = $request->validated();
        $record->forceFill($data)->save();

        return new PropertyImageResource($record->refresh());
    }

    public function reorder(ReorderImagesRequest $request, Property $landlordProperty): JsonResponse
    {
        $this->authorize('manage', $landlordProperty);
        $this->ensureNotArchived($landlordProperty);

        $this->images->reorder($landlordProperty, array_map('intval', $request->validated('ids')));

        return PropertyImageResource::collection($landlordProperty->images()->get())->response();
    }

    public function cover(Property $landlordProperty, int $image): PropertyImageResource
    {
        $this->authorize('manage', $landlordProperty);
        $this->ensureNotArchived($landlordProperty);
        $record = $landlordProperty->images()->findOrFail($image);

        return new PropertyImageResource($this->images->setCover($landlordProperty, $record));
    }

    public function destroy(Property $landlordProperty, int $image): Response
    {
        $this->authorize('manage', $landlordProperty);
        $this->ensureNotArchived($landlordProperty);
        $record = $landlordProperty->images()->findOrFail($image);

        $this->images->delete($landlordProperty, $record);

        return response()->noContent();
    }

    private function ensureNotArchived(Property $property): void
    {
        if ($property->isArchived()) {
            throw new ApiException('property_archived', 'This property is archived. Restore it before changing its images.', 422);
        }
    }
}
