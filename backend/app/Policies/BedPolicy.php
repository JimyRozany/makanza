<?php

namespace App\Policies;

use App\Models\Bed;
use App\Models\User;

class BedPolicy
{
    public function manage(User $user, Bed $bed): bool
    {
        return $user->can('manage', $bed->room->unit->property);
    }
}
