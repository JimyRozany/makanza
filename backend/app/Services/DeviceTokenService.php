<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class DeviceTokenService
{
    /**
     * Registers (or refreshes) a device token for the user. Idempotent on the token.
     * A token that belongs to another user answers 404 exactly like an unknown one (no ownership leak).
     *
     * @param  array<string, mixed>  $data  platform, token, device_name?, app_version?, locale?
     * @return array{0: DeviceToken, 1: bool} the device and whether it was newly created
     */
    public function register(User $user, array $data): array
    {
        $hash = DeviceToken::hashFor($data['token']);

        return DB::transaction(function () use ($user, $data, $hash): array {
            $existing = DeviceToken::query()->where('token_hash', $hash)->lockForUpdate()->first();
            if ($existing !== null) {
                return [$this->refresh($existing, $user, $data), false];
            }

            $active = DeviceToken::query()->where('user_id', $user->id)->active()->count();
            if ($active >= (int) config('push.max_devices_per_user')) {
                throw new ApiException('too_many_devices', 'The maximum number of registered devices was reached.', 422);
            }

            try {
                $device = new DeviceToken($this->metadata($data));
                $device->forceFill([
                    'user_id' => $user->id, 'token' => $data['token'], 'token_hash' => $hash, 'last_used_at' => now(),
                ])->save();
            } catch (UniqueConstraintViolationException) {
                $existing = DeviceToken::query()->where('token_hash', $hash)->firstOrFail();

                return [$this->refresh($existing, $user, $data), false];
            }

            return [$device->refresh(), true];
        });
    }

    /** Revokes one of the user's devices (idempotent). */
    public function revoke(DeviceToken $device): void
    {
        if ($device->revoked_at === null) {
            $device->forceFill(['revoked_at' => now()])->save();
        }
    }

    private function refresh(DeviceToken $existing, User $user, array $data): DeviceToken
    {
        if ($existing->user_id !== $user->id) {
            throw new ApiException('not_found', 'Device not found.', 404);
        }
        $existing->fill($this->metadata($data))->forceFill(['revoked_at' => null, 'last_used_at' => now()])->save();

        return $existing;
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function metadata(array $data): array
    {
        return array_intersect_key($data, array_flip(['platform', 'device_name', 'app_version', 'locale']));
    }
}
