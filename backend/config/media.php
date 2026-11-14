<?php

return [
    /*
    | Disk used for property images (environment based, so moving from local storage to an
    | S3-compatible bucket needs no code change). `visibility` is passed to every upload.
    */
    'disk' => env('MEDIA_DISK', 'public'),
    'visibility' => env('MEDIA_VISIBILITY', 'public'),

    /*
    | Upload limits. The server re-encodes every image, so the real format is verified by
    | decoding, not by trusting the extension or the client-sent MIME type.
    */
    'max_size_kb' => (int) env('MEDIA_MAX_SIZE_KB', 5120),
    'max_per_request' => (int) env('MEDIA_MAX_PER_REQUEST', 20),
    'max_per_property' => (int) env('MEDIA_MAX_PER_PROPERTY', 30),

    // Original dimensions: long side >= min_long_side AND short side >= min_short_side.
    'min_long_side' => 800,
    'min_short_side' => 600,
    // Decompression-bomb guard. Decoding needs roughly 4 bytes per pixel (plus a resized copy),
    // so keep PHP memory_limit >= 256M if you raise this.
    'max_pixels' => (int) env('MEDIA_MAX_PIXELS', 24_000_000),

    // Stored images are downscaled so their long side never exceeds this.
    'resize_long_side' => (int) env('MEDIA_RESIZE_LONG_SIDE', 2560),
    'jpeg_quality' => 85,
    'webp_quality' => 82,
];
