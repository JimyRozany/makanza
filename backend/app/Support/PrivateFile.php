<?php

namespace App\Support;

use App\Models\MaintenanceAttachment;
use App\Models\RentalContract;
use App\Models\SubscriptionRequest;
use App\Models\SupportCaseAttachment;
use App\Models\VerificationDocument;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Streams private files; never exposed through a public or signed URL. */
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

    public static function maintenance(MaintenanceAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        return response()->streamDownload(function () use ($disk, $attachment): void {
            echo $disk->get($attachment->path);
        }, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public static function support(SupportCaseAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        return response()->streamDownload(function () use ($disk, $attachment): void {
            echo $disk->get($attachment->path);
        }, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public static function verification(VerificationDocument $document): StreamedResponse
    {
        $disk = Storage::disk($document->disk);
        abort_unless($disk->exists($document->path), 404);

        return response()->streamDownload(function () use ($disk, $document): void {
            echo $disk->get($document->path);
        }, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Stage R R5 (D90): a subscription payment receipt. */
    public static function receipt(SubscriptionRequest $request): StreamedResponse
    {
        $disk = Storage::disk($request->disk);
        abort_unless($disk->exists($request->path), 404);

        return response()->streamDownload(function () use ($disk, $request): void {
            echo $disk->get($request->path);
        }, $request->original_name, [
            'Content-Type' => $request->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
