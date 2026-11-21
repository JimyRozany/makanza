<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Rental;
use App\Models\RentalContract;
use App\Models\User;
use App\Support\SettingsRegistry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\MimeTypes;

class ContractService
{
    public function __construct(
        private AuditLogger $auditLogger,
        private SettingsRegistry $settings,
    ) {}

    public function upload(Rental $rental, User $actor, UploadedFile $file): RentalContract
    {
        $disk = $this->privateDisk();
        $mime = (string) $file->getMimeType();
        $allowed = $this->settings->value('files.contract_mime_types');

        if (! is_array($allowed) || ! in_array($mime, $allowed, true)) {
            throw new ApiException('invalid_contract_type', 'The contract file type is not allowed.', 422, [
                'file' => ['The contract file type is not allowed.'],
            ]);
        }

        $maxKb = $this->settings->value('files.contract_max_kb');
        if (is_numeric($maxKb) && (int) $maxKb > 0 && $file->getSize() > (int) $maxKb * 1024) {
            throw new ApiException('contract_too_large', 'The contract file is too large.', 422, [
                'file' => ['The contract file is too large.'],
            ]);
        }

        $contents = (string) file_get_contents($file->getRealPath());
        $extension = $this->extensionFor($mime);
        $path = 'contracts/'.$rental->id.'/'.Str::uuid().'.'.$extension;

        Storage::disk($disk)->put($path, $contents);

        try {
            return DB::transaction(function () use ($rental, $actor, $file, $disk, $path, $mime, $contents): RentalContract {
                $locked = Rental::query()->lockForUpdate()->findOrFail($rental->id);
                $version = (int) ($locked->contracts()->max('version') ?? 0) + 1;

                $locked->contracts()
                    ->whereIn('status', ['uploaded', 'approved', 'rejected'])
                    ->update(['status' => 'superseded']);

                $contract = (new RentalContract)->forceFill([
                    'rental_id' => $locked->id,
                    'uploaded_by' => $actor->id,
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 190),
                    'mime_type' => $mime,
                    'size_bytes' => strlen($contents),
                    'sha256' => hash('sha256', $contents),
                    'version' => $version,
                    'status' => 'uploaded',
                ]);
                $contract->save();

                $this->auditLogger->record('contract.uploaded', $contract, null, [
                    'rental_id' => $locked->id,
                    'version' => $version,
                    'mime_type' => $mime,
                    'size_bytes' => strlen($contents),
                ], $actor);

                return $contract->refresh();
            });
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($path);

            throw $exception;
        }
    }

    public function approve(RentalContract $contract, User $actor, ?string $note = null): RentalContract
    {
        return $this->review($contract, $actor, 'approved', $note);
    }

    public function reject(RentalContract $contract, User $actor, string $note): RentalContract
    {
        return $this->review($contract, $actor, 'rejected', $note);
    }

    public function deleteFile(RentalContract $contract): void
    {
        Storage::disk($contract->disk)->delete($contract->path);
    }

    private function review(RentalContract $contract, User $actor, string $status, ?string $note): RentalContract
    {
        return DB::transaction(function () use ($contract, $actor, $status, $note): RentalContract {
            $locked = RentalContract::query()->lockForUpdate()->findOrFail($contract->id);
            if ($locked->status !== 'uploaded') {
                throw new ApiException('invalid_transition', 'Only an uploaded contract can be reviewed.', 422);
            }

            $from = $locked->status;
            $locked->forceFill([
                'status' => $status,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();

            $this->auditLogger->record('contract.'.$status, $locked, ['status' => $from], ['status' => $status, 'note' => $note], $actor);

            return $locked->refresh();
        });
    }

    private function privateDisk(): string
    {
        $disk = (string) config('filesystems.private_disk', 'private');

        if (config('filesystems.disks.'.$disk.'.serve') !== false) {
            throw new ApiException('private_disk_misconfigured', 'The private disk is not configured safely.', 500);
        }

        return $disk;
    }

    private function extensionFor(string $mime): string
    {
        $extensions = MimeTypes::getDefault()->getExtensions($mime);

        return $extensions[0] ?? 'bin';
    }
}
