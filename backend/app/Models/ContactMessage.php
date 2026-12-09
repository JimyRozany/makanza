<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message from the public contact form (8.1, #40). `phone` is optional (the website form asks for a mobile, D84 note).
 */
class ContactMessage extends Model
{
    protected $fillable = ['name', 'email', 'phone', 'subject', 'message'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
