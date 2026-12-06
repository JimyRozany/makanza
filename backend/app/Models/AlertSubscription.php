<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertSubscription extends Model
{
    protected $fillable = ['user_id', 'alert_key', 'is_enabled'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }
}
