<?php

namespace App\Support;

use App\Models\RentalContract;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Streams a contract from the private disk; never exposed through a public or signed URL. */
final class PrivateFile
{
    public static function contract(RentalContract $contract): StreamedResponse
    {
        $disk = Storage::disk($contract->disk);
        abort_unless($disk->exists($contract->path), 404);

        return response()->streamDownload(function () use ($disk, $contract): void {
            echo $disk->get($contract->path);
        }, $contract->original_name ?? 'contract', [
            'Content-Type' => $contract->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
