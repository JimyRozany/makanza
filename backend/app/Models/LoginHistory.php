<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One authentication event (7.2-D, D39). Append-only; only the retention job deletes rows. */
class LoginHistory extends Model
{
    public const EVENTS = ['login', 'logout', 'failed', 'token_issued', 'token_revoked', 'password_reset', 'locked_out'];

    protected $table = 'login_history';

    public $timestamps = false;

    protected $fillable = ['user_id', 'identifier_hash', 'event', 'guard', 'ip_address', 'user_agent', 'request_id', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Login history records are append-only.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
