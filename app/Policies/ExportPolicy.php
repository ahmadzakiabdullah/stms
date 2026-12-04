<?php

namespace App\Policies;

use App\Models\User;

class ExportPolicy
{
    /**
     * Determine whether the user can export data.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('super-admin')
            || $user->hasRole('org-admin')
            || $user->hasRole('sport-coordinator')
            || $user->hasRole('tournament-manager')
            || $user->hasRole('technical-sport')
            || $user->hasRole('staff');
    }
}
