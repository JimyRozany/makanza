<?php

namespace App\Policies;

use App\Models\Room;
use App\Models\User;

class RoomPolicy
{
    public function manage(User $user, Room $room): bool
    {
        return $user->can('manage', $room->unit->property);
    }
}
