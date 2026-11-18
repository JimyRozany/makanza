<?php

namespace App\Enums;

enum UserStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Deactivated = 'deactivated';
    case Pending = 'pending';
    case Blocked = 'blocked';

    public function isActive(): bool
    {
        return $this === self::Active;
    }

    public function isSuspended(): bool
    {
        return $this === self::Suspended;
    }

    public function isDeactivated(): bool
    {
        return $this === self::Deactivated;
    }

    public function isPending(): bool
    {
        return $this === self::Pending;
    }

    public function isBlocked(): bool
    {
        return $this === self::Blocked;
    }
}
