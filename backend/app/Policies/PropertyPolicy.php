<?php

namespace App\Policies;

use App\Models\Property;
use App\Models\User;

/**
 * The single place that decides who may manage a property (and, through it, its units,
 * images and listings). Owners and permissioned staff are decided here so the rule stays
 * consistent across the property hierarchy.
 */
class PropertyPolicy
{
    public function manage(User $user, Property $property): bool
    {
        return ($user->hasRole('landlord') && $property->landlord_id === $user->id)
            || (! $user->hasRole('tenant') && ($user->can('properties.manage') || $user->can('units.manage')));
    }
}
