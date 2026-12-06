<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationDelivery extends Model
{
    protected $fillable = ['notification_broadcast_id', 'user_id', 'channel'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
