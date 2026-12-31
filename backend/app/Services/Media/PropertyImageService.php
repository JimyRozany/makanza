<?php

namespace App\Services\Media;

use App\Exceptions\ApiException;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Multi-step image workflows. Every mutation locks the property row inside a transaction so
 * concurrent uploads/reorders/cover changes cannot corrupt ordering, the image limit or the
 * single-cover rule. Files are removed from storage only after the database commit.
 */
class PropertyImageService
{
    public function __construct(private readonly ImageProcessor $processor) {}

    /**
     * @param  list<UploadedFile>  $files
     * @return Collection<int, PropertyImage>
     */
    public function upload(Property $property, User $uploader, array $files, ?int $unitId): Collection
    {
        // 1. Validate and sanitize every file first: an invalid file means nothing is stored.
        $processed = [];
        $errors = [];
        foreach (array_values($files) as $index => $file) {
            try {
                $processed[] = [$file, $this->processor->process($file->getContent())];
            } catch (InvalidImageException $e) {
                $errors["images.{$index}"] = [$e->getMessage()];
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $disk = config('media.disk');
        $written = [];

        try {
            return DB::transaction(function () use ($property, $uploader, $processed, $unitId, $disk, &$written) {
                $locked = Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();

                $limit = (int) config('media.max_per_property');
                if ($locked->images()->count() + count($processed) > $limit) {
                    throw new ApiException('image_limit_exceeded', "A property can have at most {$limit} images.", 422);
                }

                $order = (int) $locked->images()->reorder()->max('sort_order');
                $hasCover = $locked->images()->where('is_cover', true)->exists();
                $created = collect();

                foreach ($processed as [$file, $image]) {
                    $path = "properties/{$locked->id}/".Str::uuid().'.'.$image->extension;
                    Storage::disk($disk)->put($path, $image->bytes, ['visibility' => config('media.visibility')]);
                    $written[] = $path;

                    $record = new PropertyImage;
                    $record->forceFill([
                        'property_id' => $locked->id,
                        'unit_id' => $unitId,
                        'uploaded_by' => $uploader->id,
                        'disk' => $disk,
                        'path' => $path,
                        'original_name' => Str::limit($file->getClientOriginalName(), 190, ''),
                        'mime_type' => $image->mime,
                        'size_bytes' => strlen($image->bytes),
                        'width' => $image->width,
                        'height' => $image->height,
                        'sort_order' => ++$order,
                        'is_cover' => ! $hasCover, // the first image of a property becomes its cover
                    ])->save();
                    $hasCover = true;
                    $created->push($record->refresh());
                }

                return $created;
            });
        } catch (Throwable $e) {
            foreach ($written as $path) {
                Storage::disk($disk)->delete($path);
            }
            throw $e;
        }
    }

    public function setCover(Property $property, PropertyImage $image): PropertyImage
    {
        DB::transaction(function () use ($property, $image) {
            $this->lock($property);
            // Unset first: the unique cover index is checked per statement.
            PropertyImage::where('property_id', $property->id)->where('is_cover', true)->update(['is_cover' => false]);
            PropertyImage::whereKey($image->id)->update(['is_cover' => true]);
        });

        return $image->refresh();
    }

    /** @param  list<int>  $orderedIds  must be exactly the property's image ids */
    public function reorder(Property $property, array $orderedIds): void
    {
        DB::transaction(function () use ($property, $orderedIds) {
            $this->lock($property);
            $existing = PropertyImage::where('property_id', $property->id)->pluck('id')->all();

            $a = $existing;
            $b = $orderedIds;
            sort($a);
            sort($b);
            if ($a !== $b) {
                throw ValidationException::withMessages(['ids' => [__('The list must contain every image of this property exactly once.')]]);
            }

            foreach (array_values($orderedIds) as $position => $id) {
                PropertyImage::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });
    }

    public function delete(Property $property, PropertyImage $image): void
    {
        DB::transaction(function () use ($property, $image) {
            $this->lock($property);
            $wasCover = $image->is_cover;
            $disk = $image->disk;
            $path = $image->path;

            $image->delete();

            if ($wasCover) {
                // Promote the next image in display order.
                $next = PropertyImage::where('property_id', $property->id)->orderBy('sort_order')->orderBy('id')->first();
                $next?->forceFill(['is_cover' => true])->save();
            }

            DB::afterCommit(fn () => Storage::disk($disk)->delete($path));
        });
    }

    private function lock(Property $property): void
    {
        Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();
    }
}
