<?php

namespace App\Policies;

use App\Models\Certificate;
use App\Models\Event;
use App\Models\Participant;
use App\Models\User;

class CertificatePolicy
{
    private const ISSUER_ROLES = ['org-admin', 'technical-sport', 'admin-sport'];

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', ...self::ISSUER_ROLES, 'faculty-representative']);
    }

    /** The one template of a session: wording, signatory, background and public lookup. */
    public function manageTemplate(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'org-admin', 'technical-sport']);
    }

    public function issue(User $user, Event $event): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($user->organization_id === null || $user->organization_id !== $event->organization_id) {
            return false;
        }

        if ($user->hasRole('org-admin')) {
            return true;
        }

        return $user->hasAnyRole(User::SPORT_MANAGER_ROLES) && $user->canManageSport($event->sport_id);
    }

    /** See an event's certificates: issuers see all of them, a faculty only its own. */
    public function viewEvent(User $user, Event $event): bool
    {
        if ($this->issue($user, $event)) {
            return true;
        }

        return $user->hasRole('faculty-representative')
            && $user->participant_id !== null
            && $user->organization_id === $event->organization_id;
    }

    public function download(User $user, Certificate $certificate): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($user->organization_id === null || $user->organization_id !== $certificate->organization_id) {
            return false;
        }

        if ($user->hasRole('faculty-representative') && $user->participant_id === $certificate->participant_id) {
            return true;
        }

        return $certificate->event !== null && $this->issue($user, $certificate->event);
    }

    /**
     * Every certificate of one faculty in a session, across sports: the
     * template managers for any faculty, a faculty representative for its own.
     */
    public function downloadFaculty(User $user, Participant $faculty): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($user->organization_id === null || $user->organization_id !== $faculty->organization_id) {
            return false;
        }

        if ($this->manageTemplate($user)) {
            return true;
        }

        return $user->hasRole('faculty-representative') && $user->participant_id === $faculty->id;
    }

    public function revoke(User $user, Certificate $certificate): bool
    {
        return $certificate->event !== null && $this->issue($user, $certificate->event);
    }
}
