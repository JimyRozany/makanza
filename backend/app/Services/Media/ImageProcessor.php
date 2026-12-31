<?php

namespace App\Services\Media;

use App\Exceptions\ApiException;
use GdImage;

/**
 * Validates and sanitizes uploaded images with GD.
 *
 * The file is fully decoded and re-encoded, which (1) proves it is a real JPEG/PNG/WebP,
 * (2) drops EXIF/GPS and any other metadata, and (3) destroys payloads hidden in the file
 * (polyglots, trailing PHP code). EXIF orientation is applied before metadata is dropped.
 */
class ImageProcessor
{
    private const TYPES = [
        IMAGETYPE_JPEG => ['image/jpeg', 'jpg'],
        IMAGETYPE_PNG => ['image/png', 'png'],
        IMAGETYPE_WEBP => ['image/webp', 'webp'],
    ];

    public function process(string $contents): ProcessedImage
    {
        if (! $this->gdAvailable()) {
            // A server misconfiguration, not a client error: log it loudly, tell the client plainly.
            logger()->critical('Image upload attempted but the PHP GD extension is not available.');
            throw new ApiException('image_processing_unavailable', 'Image uploads are temporarily unavailable.', 503);
        }

        // Header-only inspection first: cheap, and protects memory before any decoding.
        $info = @getimagesizefromstring($contents);
        if ($info === false) {
            throw new InvalidImageException(__('The file is not a valid image.'));
        }
        [$width, $height, $type] = $info;

        if (! isset(self::TYPES[$type])) {
            throw new InvalidImageException(__('Only JPEG, PNG and WebP images are allowed.'));
        }
        [$mime, $extension] = self::TYPES[$type];

        if ($width * $height > config('media.max_pixels')) {
            throw new InvalidImageException(__('The image has too many pixels. Please upload a smaller image.'));
        }
        if (max($width, $height) < config('media.min_long_side') || min($width, $height) < config('media.min_short_side')) {
            throw new InvalidImageException(__('The image is too small. Minimum size is :long×:short pixels.', [
                'long' => config('media.min_long_side'),
                'short' => config('media.min_short_side'),
            ]));
        }

        $image = @imagecreatefromstring($contents);
        if (! $image instanceof GdImage) {
            throw new InvalidImageException(__('The image could not be read. It may be corrupted.'));
        }

        if ($mime === 'image/jpeg') {
            $image = $this->applyExifOrientation($image, $contents);
        }
        $image = $this->downscale($image);

        $bytes = $this->encode($image, $mime);

        return new ProcessedImage($bytes, $mime, $extension, imagesx($image), imagesy($image));
    }

    protected function gdAvailable(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagecreatetruecolor');
    }

    private function applyExifOrientation(GdImage $image, string $contents): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($contents));
        $degrees = match ($exif['Orientation'] ?? 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($degrees === 0) {
            return $image;
        }

        return imagerotate($image, $degrees, 0) ?: $image;
    }

    private function downscale(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $max = config('media.resize_long_side');
        if (max($width, $height) <= $max) {
            return $image;
        }

        $ratio = $max / max($width, $height);
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));

        $resized = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagefill($resized, 0, 0, imagecolorallocatealpha($resized, 0, 0, 0, 127));
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $resized;
    }

    private function encode(GdImage $image, string $mime): string
    {
        ob_start();
        match ($mime) {
            'image/jpeg' => imagejpeg($image, null, config('media.jpeg_quality')),
            'image/webp' => imagewebp($image, null, config('media.webp_quality')),
            default => $this->encodePng($image),
        };

        return (string) ob_get_clean();
    }

    private function encodePng(GdImage $image): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagepng($image, null, 6);
    }
}
