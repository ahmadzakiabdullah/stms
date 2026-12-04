<?php

namespace App\Policies;

use App\Models\Result;
use App\Models\User;

class ResultPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('manage_results')
            || $user->hasRole(['super-admin', 'org-admin', 'admin-sport', 'technical-sport']);
    }

    public function view(User $user, Result $result): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->organization_id === $result->organization_id;
    }

    public function create(User $user, ?string $sportId = null): bool
    {
        if ($user->hasRole('super-admin') || $user->hasRole('org-admin')) {
            return true;
        }

        if ($user->hasAnyRole(User::SPORT_MANAGER_ROLES)) {
            return $sportId !== null && $user->canManageSport($sportId);
        }

        return $user->hasPermissionTo('manage_results');
    }

    public function update(User $user, Result $result): bool
    {
        if ($result->isLocked()) {
            return false;
        }

        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($user->organization_id !== $result->organization_id) {
            return false;
        }

        if ($user->hasRole('org-admin')) {
            return true;
        }

        return $user->canManageSport($result->match->event->sport_id);
    }

    public function delete(User $user, Result $result): bool
    {
        if ($result->isLocked()) {
            return false;
        }

        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($user->organization_id !== $result->organization_id) {
            return false;
        }

        if ($user->hasRole('org-admin')) {
            return true;
        }

        // An approved result is official: only someone who can approve it
        // (technical-sport, org-admin, super-admin) may delete it.
        if ($result->status === Result::STATUS_APPROVED && ! $this->canSignOff($user, $result)) {
            return false;
        }

        return $user->canManageSport($result->match->event->sport_id);
    }

    public function submit(User $user, Result $result): bool
    {
        return $this->update($user, $result);
    }

    public function approve(User $user, Result $result): bool
    {
        return ! $result->isLocked() && $this->canSignOff($user, $result);
    }

    public function lock(User $user, Result $result): bool
    {
        return $this->approve($user, $result);
    }

    public function unlock(User $user, Result $result): bool
    {
        return $this->canSignOff($user, $result);
    }

    /**
     * Approving, locking and unlocking results belongs to the sports centre /
     * chief technical officer (technical-sport) of the result's organization;
     * org-admin and super-admin keep it as a fallback.
     */
    private function canSignOff(User $user, Result $result): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->organization_id === $result->organization_id
            && $user->hasAnyRole(['org-admin', 'technical-sport']);
    }
}
