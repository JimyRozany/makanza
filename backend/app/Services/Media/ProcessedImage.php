<?php

namespace App\Services\Media;

/** A re-encoded, metadata-free image ready to be stored. */
final readonly class ProcessedImage
{
    public function __construct(
        public string $bytes,
        public string $mime,
        public string $extension,
        public int $width,
        public int $height,
    ) {}
}
