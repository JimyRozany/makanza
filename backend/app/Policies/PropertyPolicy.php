<?php

namespace App\Policies;

use App\Models\Property;
use App\Models\User;

/**
 * The single place that decides who may manage a property (and, through it, its units,
 * images and listings). MVP rule: the primary landlord. To support co-owners or agencies
 * later, extend ONLY this method (see docs/ROLES_AND_PERMISSIONS.md §7).
 */
class PropertyPolicy
{
    public function manage(User $user, Property $property): bool
    {
        return $user->hasRole('landlord') && $property->landlord_id === $user->id;
    }
}
