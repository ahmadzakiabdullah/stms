<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->hasAnyRole(['super-admin', 'org-admin', 'admin-sport', 'technical-sport', 'tournament-manager'])) {
            return true;
        }

        return $user->hasPermissionTo('view events');
    }

    public function view(User $user, Event $event): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($user->organization_id !== $event->organization_id) {
            return false;
        }

        if ($user->hasAnyRole(User::SPORT_MANAGER_ROLES)) {
            return $user->canManageSport($event->sport_id);
        }

        return true;
    }

    public function create(User $user): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->hasPermissionTo('create events') || $user->hasRole('tournament-manager') || $user->hasRole('org-admin');
    }

    public function update(User $user, Event $event): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->organization_id === $event->organization_id && ($user->hasPermissionTo('edit events') || $user->hasRole('org-admin'));
    }

    public function delete(User $user, Event $event): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->organization_id === $event->organization_id && ($user->hasPermissionTo('delete events') || $user->hasRole('org-admin'));
    }

    /**
     * Record times of a timed event: the same people who enter match results.
     */
    public function recordPerformances(User $user, Event $event): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($user->organization_id !== $event->organization_id) {
            return false;
        }

        if ($user->hasRole('org-admin')) {
            return true;
        }

        if ($user->hasAnyRole(User::SPORT_MANAGER_ROLES)) {
            return $user->canManageSport($event->sport_id);
        }

        return $user->hasPermissionTo('manage_results');
    }

    /**
     * Make timed results official (or withdraw that), like approving a match result.
     */
    public function approvePerformances(User $user, Event $event): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($user->organization_id !== $event->organization_id) {
            return false;
        }

        // The sports centre (technical-sport) signs off results, timed or not.
        return $user->hasRole('org-admin')
            || ($user->hasRole('technical-sport') && $user->canManageSport($event->sport_id));
    }
}
