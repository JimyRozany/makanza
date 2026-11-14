<?php

namespace App\Policies;

use App\Models\PropertyUnit;
use App\Models\User;

/** Units are managed by whoever may manage their property. */
class PropertyUnitPolicy
{
    public function manage(User $user, PropertyUnit $unit): bool
    {
        return $user->can('manage', $unit->property);
    }
}
