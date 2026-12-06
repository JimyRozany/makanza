<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationBroadcast extends Model
{
    public const CANCELLABLE = ['draft', 'scheduled', 'queued'];

    protected $fillable = ['title', 'body', 'audience', 'channels', 'scheduled_at'];

    protected function casts(): array
    {
        return [
            'audience' => 'array', 'channels' => 'array', 'scheduled_at' => 'datetime',
            'started_at' => 'datetime', 'finished_at' => 'datetime', 'recipients_count' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(NotificationTemplate::class, 'template_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class);
    }
}
