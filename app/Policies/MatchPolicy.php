<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\User;

class MatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('manage_matches')
            || $user->hasRole(['super-admin', 'org-admin', 'admin-sport', 'technical-sport']);
    }

    public function view(User $user, Fixture $match): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->organization_id === $match->organization_id;
    }

    public function create(User $user, ?string $sportId = null): bool
    {
        if ($user->hasRole('super-admin') || $user->hasRole('org-admin')) {
            return true;
        }

        if ($user->hasAnyRole(User::SPORT_MANAGER_ROLES)) {
            return $sportId !== null && $user->canManageSport($sportId);
        }

        return $user->hasPermissionTo('manage_matches');
    }

    public function update(User $user, Fixture $match): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($user->organization_id !== $match->organization_id) {
            return false;
        }

        if ($user->hasRole('org-admin')) {
            return true;
        }

        return $user->canManageSport($match->event->sport_id);
    }

    /**
     * Moving a match into another event needs update rights on the match
     * and management rights on the target event's sport.
     */
    public function moveToEvent(User $user, Fixture $match, Event $target): bool
    {
        if (! $this->update($user, $match)) {
            return false;
        }

        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($user->organization_id !== $target->organization_id) {
            return false;
        }

        return $user->hasRole('org-admin') || $user->canManageSport($target->sport_id);
    }

    public function delete(User $user, Fixture $match): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($user->organization_id !== $match->organization_id) {
            return false;
        }

        if ($user->hasRole('org-admin')) {
            return true;
        }

        return $user->canManageSport($match->event->sport_id);
    }
}
