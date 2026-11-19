<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

class StatusHistory extends Model
{
    public $timestamps = false;

    protected $fillable = ['subject_type', 'subject_id', 'from_status', 'to_status', 'actor_id', 'note'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Status history records are append-only.'));
        static::deleting(fn (): never => throw new LogicException('Status history records are append-only.'));
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
