<?php

namespace App\Policies;

use App\Models\RentalListing;
use App\Models\User;

class RentalListingPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('landlord');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, RentalListing $rentalListing): bool
    {
        return $user->hasRole('landlord') && $rentalListing->created_by === $user->id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('landlord');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, RentalListing $rentalListing): bool
    {
        return $user->hasRole('landlord') && $rentalListing->created_by === $user->id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, RentalListing $rentalListing): bool
    {
        return $user->hasRole('landlord') && $rentalListing->created_by === $user->id;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, RentalListing $rentalListing): bool
    {
        return $user->hasRole('landlord') && (int) $rentalListing->created_by === $user->id;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, RentalListing $rentalListing): bool
    {
        return false;
    }
}
