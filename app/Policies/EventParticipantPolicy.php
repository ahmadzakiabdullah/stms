<?php

namespace App\Policies;

use App\Models\EventParticipant;
use App\Models\User;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

class EventParticipantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('super-admin') || $user->hasRole('org-admin') || $this->hasPermission($user, 'view event participants');
    }

    /**
     * Viewing a single registration exposes the team form (squad identity
     * numbers, matric numbers and phone numbers), so it is limited to the
     * owning faculty and to users who manage registrations or the sport.
     */
    public function view(User $user, EventParticipant $eventParticipant): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if (! $this->sameOrganization($user, $eventParticipant)) {
            return false;
        }

        if ($user->hasRole('org-admin')) {
            return true;
        }

        if ($this->isFacultyScoped($user)) {
            return $this->ownsEntry($user, $eventParticipant);
        }

        if ($user->hasAnyRole(User::SPORT_MANAGER_ROLES)) {
            $sportId = $eventParticipant->event?->sport_id;

            return $sportId !== null && $user->canManageSport($sportId);
        }

        return $user->hasRole('sport-coordinator')
            || $this->hasPermission($user, 'view event participants')
            || $this->hasPermission($user, 'edit event participants');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('super-admin') || $user->hasRole('org-admin') || $this->hasPermission($user, 'create event participants');
    }

    /**
     * Generic edits (e.g. withdrawing). Faculty representatives and deans are
     * limited to their own faculty's entries.
     */
    public function update(User $user, EventParticipant $eventParticipant): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if (! $this->sameOrganization($user, $eventParticipant)) {
            return false;
        }

        if ($user->hasRole('org-admin')) {
            return true;
        }

        if (! $this->hasPermission($user, 'edit event participants')) {
            return false;
        }

        return ! $this->isFacultyScoped($user) || $this->ownsEntry($user, $eventParticipant);
    }

    /**
     * Approval-type status decisions (confirm/reject/disqualify) through the
     * generic status endpoints. Faculty representatives and deans never get
     * this: deans verify through DeanVerificationController only.
     */
    public function decideStatus(User $user, EventParticipant $eventParticipant): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if (! $this->sameOrganization($user, $eventParticipant)) {
            return false;
        }

        if ($user->hasRole('org-admin')) {
            return true;
        }

        if ($this->isFacultyScoped($user) || ! $this->hasPermission($user, 'edit event participants')) {
            return false;
        }

        if ($user->hasAnyRole(User::SPORT_MANAGER_ROLES)) {
            $sportId = $eventParticipant->event?->sport_id;

            return $sportId !== null && $user->canManageSport($sportId);
        }

        return true;
    }

    public function delete(User $user, EventParticipant $eventParticipant): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if (! $this->sameOrganization($user, $eventParticipant)) {
            return false;
        }

        if ($user->hasRole('org-admin')) {
            return true;
        }

        if (! $this->hasPermission($user, 'delete event participants')) {
            return false;
        }

        return ! $this->isFacultyScoped($user) || $this->ownsEntry($user, $eventParticipant);
    }

    /**
     * Faculty representatives and deans act on behalf of one faculty only,
     * unless they also hold an organization-wide administrative role.
     */
    private function isFacultyScoped(User $user): bool
    {
        return $user->hasAnyRole(['faculty-representative', 'dean'])
            && ! $user->hasAnyRole(['org-admin', 'super-admin']);
    }

    private function ownsEntry(User $user, EventParticipant $eventParticipant): bool
    {
        return filled($user->participant_id)
            && $user->participant_id === $eventParticipant->participant_id;
    }

    private function sameOrganization(User $user, EventParticipant $eventParticipant): bool
    {
        return $user->organization_id !== null
            && $user->organization_id === $eventParticipant->event?->organization_id;
    }

    private function hasPermission(User $user, string $permission): bool
    {
        try {
            return $user->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }
}
