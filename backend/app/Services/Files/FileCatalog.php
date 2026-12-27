<?php

namespace App\Services\Files;

use App\Exceptions\ApiException;
use App\Models\PropertyImage;
use App\Models\ReportExport;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Media\PropertyImageService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Admin file catalog (7.6): one read-only view over every stored file. Paths, disks and URLs are never returned.
 * Only property images and finished-with exports may be deleted by hand; contracts, verification documents,
 * maintenance/support evidence and subscription receipts are removed by their retention rules only.
 */
class FileCatalog
{
    /** kind => [table, parent type, parent column, owner column, path prefix] */
    public const KINDS = [
        'property_image' => ['property_images', 'property', 'property_id', 'uploaded_by', 'properties/'],
        'contract' => ['rental_contracts', 'rental', 'rental_id', 'uploaded_by', 'contracts/'],
        'verification' => ['verification_documents', 'verification_request', 'verification_request_id', 'uploaded_by', 'verification/'],
        'maintenance' => ['maintenance_attachments', 'maintenance_request', 'maintenance_request_id', 'uploaded_by', 'maintenance/'],
        'support' => ['support_case_attachments', 'support_case', 'support_case_id', 'uploaded_by', 'support/'],
        'export' => ['report_exports', 'report_export', 'id', 'requested_by', 'exports/'],
        'subscription_receipt' => ['subscription_requests', 'subscription_request', 'id', 'user_id', 'subscription-receipts/'],
    ];

    public function __construct(private AuditLogger $audit, private PropertyImageService $images) {}

    /**
     * @param  array{kind?: string, uploaded_by?: int|string, min_size?: int|string}  $filter
     */
    public function query(array $filter): Builder
    {
        $kinds = isset($filter['kind']) ? [$filter['kind']] : array_keys(self::KINDS);
        $union = null;
        foreach ($kinds as $kind) {
            [$table, $parentType, $parentColumn, $ownerColumn] = self::KINDS[$kind];
            $select = DB::table($table)->select([
                DB::raw("'{$kind}' as kind"), "{$table}.id", DB::raw("'{$parentType}' as parent_type"), DB::raw("{$table}.{$parentColumn} as parent_id"),
                DB::raw("{$table}.{$ownerColumn} as uploaded_by"),
                DB::raw($kind === 'export' ? $this->concat("{$table}.report_key", "'.'", "{$table}.format").' as name' : "{$table}.original_name as name"),
                DB::raw($kind === 'export' ? 'null as mime_type' : "{$table}.mime_type as mime_type"),
                "{$table}.size_bytes", "{$table}.created_at",
                DB::raw($kind === 'export' ? "{$table}.status as state" : 'null as state'),
                DB::raw($kind === 'export' ? "{$table}.expires_at as expires_at" : 'null as expires_at'),
            ]);
            if ($kind === 'export') {
                $select->whereNotNull("{$table}.path");
            }
            $union = $union === null ? $select : $union->unionAll($select);
        }

        return DB::query()->fromSub($union, 'files')
            ->when($filter['uploaded_by'] ?? null, fn (Builder $q, $id) => $q->where('uploaded_by', (int) $id))
            ->when($filter['min_size'] ?? null, fn (Builder $q, $size) => $q->where('size_bytes', '>=', (int) $size));
    }

    private function concat(string ...$parts): string
    {
        return DB::getDriverName() === 'sqlite' ? implode(' || ', $parts) : 'concat('.implode(', ', $parts).')';
    }

    /** @param  object{kind: string, state: ?string, expires_at: ?string}  $row */
    public static function deletable(object $row): bool
    {
        return match ($row->kind) {
            'property_image' => true,
            'export' => in_array($row->state, ['failed', 'expired'], true) || ($row->expires_at !== null && Carbon::parse($row->expires_at)->isPast()),
            default => false,
        };
    }

    public function delete(string $kind, int $id, User $actor): void
    {
        if (! isset(self::KINDS[$kind])) {
            abort(404);
        }
        $row = $this->query(['kind' => $kind])->where('id', $id)->first();
        if ($row === null) {
            abort(404);
        }
        if (! self::deletable($row)) {
            throw new ApiException('file_not_deletable', 'This file is kept by its retention rule and cannot be deleted by hand.', 422);
        }
        $snapshot = ['kind' => $kind, 'name' => $row->name, 'size_bytes' => (int) $row->size_bytes, 'parent' => "{$row->parent_type}:{$row->parent_id}"];
        if ($kind === 'property_image') {
            $image = PropertyImage::query()->with('property')->findOrFail($id);
            $this->images->delete($image->property, $image);
            $this->audit->record('file.deleted', $image->property, $snapshot, null, $actor);

            return;
        }
        $export = ReportExport::query()->findOrFail($id);
        DB::transaction(function () use ($export, $snapshot, $actor): void {
            $disk = $export->disk;
            $path = $export->path;
            $export->forceFill(['status' => 'expired', 'path' => null, 'size_bytes' => null])->save();
            $this->audit->record('file.deleted', $export, $snapshot, null, $actor);
            DB::afterCommit(fn () => $disk && $path ? Storage::disk($disk)->delete($path) : null);
        });
    }

    /**
     * Files under the known prefixes that no row references and that are older than the grace period
     * (so uploads in flight are never touched).
     *
     * @return list<array{disk: string, path: string}>
     */
    public function orphans(int $graceHours = 24): array
    {
        $known = [];
        foreach (self::KINDS as [$table]) {
            DB::table($table)->whereNotNull('path')->select(['disk', 'path'])->orderBy('id')
                ->each(function (object $row) use (&$known): void {
                    $known[$row->disk."\0".$row->path] = true;
                });
        }
        $disks = array_unique([(string) config('media.disk'), (string) config('filesystems.private_disk', 'private')]);
        $cutoff = now()->subHours($graceHours)->getTimestamp();
        $orphans = [];
        foreach ($disks as $disk) {
            $storage = Storage::disk($disk);
            foreach (self::KINDS as [, , , , $prefix]) {
                foreach ($storage->allFiles(rtrim($prefix, '/')) as $path) {
                    if (! isset($known[$disk."\0".$path]) && $storage->lastModified($path) < $cutoff) {
                        $orphans[] = ['disk' => $disk, 'path' => $path];
                    }
                }
            }
        }

        return $orphans;
    }
}
