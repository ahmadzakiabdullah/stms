<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\SportCategory;
use App\Models\User;

class FacultyDashboardService
{
    /**
     * Assemble the data required by the faculty dashboard page.
     *
     * The faculty dashboard lives on the main `/dashboard` route: faculty
     * representatives use it to register their faculty for events and to
     * manage squad members.
     *
     * @return array<string, mixed>
     */
    public function dataFor(User $user): array
    {
        $participant = $user->participant;
        $participant?->loadMissing('session');

        $registrations = collect();
        $totalMale = 0;
        $totalFemale = 0;
        $totalOfficials = 0;

        if ($participant) {
            $registrations = EventParticipant::with([
                'event.sport',
                'event.sportCategory',
                'event.tournament.session',
                'squadMembers' => fn ($q) => $q->ordered(),
            ])
                ->where('participant_id', $participant->id)
                ->orderBy('created_at', 'desc')
                ->get();

            // ⚡ Bolt Optimization: Replace multiple iteration loops over collection with a single pass using countBy.
            // Rather than looping through every registration and filtering its squadMembers three times,
            // we flatten all squadMembers into one collection, count by role, and extract the totals.
            // This reduces the time complexity and memory overhead of building multiple filtered collections.
            // Notice the += assignment operators to avoid overriding existing state regressions!
            $roleCounts = $registrations->flatMap->squadMembers->countBy('role');
            $totalMale += $roleCounts->get('athlete_male', 0);
            $totalFemale += $roleCounts->get('athlete_female', 0);
            $totalOfficials += $roleCounts->only(['assistant_manager', 'manager', 'coach', 'physio'])->sum();
        }

        $availableEvents = Event::with(['sport', 'sportCategory', 'tournament'])
            ->where('is_active', true)
            ->orderBy('start_date')
            ->get(['id', 'name', 'sport_id', 'sport_category_id', 'tournament_id', 'start_date', 'end_date', 'registration_deadline']);

        return [
            'participant' => $participant,
            'eventRegistrationStartDate' => $participant?->session?->event_registration_start_date,
            'eventRegistrationDeadline' => $participant?->session?->event_registration_deadline,
            'squadRegistrationStartDate' => $participant?->session?->squad_registration_start_date,
            'squadRegistrationDeadline' => $participant?->session?->squad_registration_deadline,
            'registrations' => $registrations,
            'totals' => [
                'male' => $totalMale,
                'female' => $totalFemale,
                'officials' => $totalOfficials,
            ],
            'availableEvents' => $availableEvents,
            'sportCategories' => SportCategory::with('sport')
                ->orderBy('name')
                ->get()
                ->map(fn ($sc) => array_merge(
                    $sc->only([
                        'id',
                        'name',
                        'sport_id',
                        'quota_mode',
                        'max_athletes_total',
                        'max_male_athletes',
                        'max_female_athletes',
                        'min_male_athletes',
                        'min_female_athletes',
                        'max_officials',
                    ]),
                    ['allowed_roles' => $sc->allowedAthleteRoles()]
                )),
        ];
    }
}
