<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceToken extends Model
{
    protected $fillable = ['platform', 'device_name', 'app_version', 'locale'];

    /** The token is a secret: never serialized. */
    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime',
        ];
    }

    public static function hashFor(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @param Builder<DeviceToken> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('revoked_at');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
