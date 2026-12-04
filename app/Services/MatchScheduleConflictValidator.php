<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\SquadMember;
use App\Support\VenueLabel;
use Illuminate\Support\Carbon;

final class MatchScheduleConflictValidator
{
    /** Match length assumed when an event does not set match_duration_minutes. */
    public const DEFAULT_DURATION_MINUTES = 120;

    /** @var array<string, array<string, string>> athlete key => name, per "participant|event" squad */
    private array $squadAthletes = [];

    /**
     * Detect scheduling conflicts for the supplied fixture data, ignoring the
     * fixture identified by $exceptId (used when rescheduling an existing
     * match so it does not clash with itself).
     *
     * Each fixture occupies [start, start + duration), where duration is its
     * event's match_duration_minutes (default 120). Two fixtures clash when
     * their intervals overlap and:
     *  - they play at the same venue on the same unit (court / table); a
     *    fixture without a unit books the whole venue, so it clashes with
     *    every unit there; or
     *  - the same participant plays in both fixtures of the SAME event (or the
     *    event is unknown); or
     *  - the same participant plays in fixtures of DIFFERENT events and at
     *    least one active athlete is in both squads. A participant is a whole
     *    faculty contingent, so different sports normally field different
     *    people and may play at the same time.
     *
     * Legacy combined venues ("Dewan Sukan – Gelanggang A", no unit) are
     * read as venue + unit, so results match before and after the split.
     *
     * @return array<int, array{
     *     fixture_id: string,
     *     match_number: string,
     *     match_code: string,
     *     event: ?string,
     *     venue: ?string,
     *     scheduled_at: string,
     *     kind: string,
     *     athletes: array<int, string>,
     * }>
     */
    public function conflictsFor(Organization $organization, array $data, ?string $exceptId = null): array
    {
        $this->squadAthletes = [];
        $scheduledAt = isset($data['scheduled_at']) ? Carbon::parse($data['scheduled_at']) : null;
        [$venue, $unit] = VenueLabel::clashKeys($data['venue'] ?? null, $data['venue_unit'] ?? null);
        $home = $data['home_participant_id'] ?? null;
        $away = $data['away_participant_id'] ?? null;

        if ($scheduledAt === null || ($venue === '' && ! $home && ! $away)) {
            return [];
        }

        $eventId = $data['event_id'] ?? ($exceptId
            ? Fixture::query()->where('organization_id', $organization->id)->whereKey($exceptId)->value('event_id')
            : null);
        $duration = $this->durationFor($eventId ? Event::query()->where('organization_id', $organization->id)->find($eventId) : null);
        $end = $scheduledAt->copy()->addMinutes($duration);

        // Durations are capped at 600 minutes, so a wide window catches matches spanning midnight.
        $query = Fixture::query()
            ->where('organization_id', $organization->id)
            ->whereNotNull('scheduled_at')
            ->whereBetween('scheduled_at', [$scheduledAt->copy()->subDay(), $end]);

        if ($exceptId) {
            $query->where('id', '!=', $exceptId);
        }

        $fixtures = $query
            ->with([
                'event:id,name,sport_id,sport_category_id,match_duration_minutes',
                'event.sport:id,name',
                'event.sportCategory:id,name',
            ])
            ->get(['id', 'match_number', 'match_code', 'event_id', 'home_participant_id', 'away_participant_id', 'venue', 'venue_unit', 'scheduled_at']);

        $conflicts = [];

        foreach ($fixtures as $fixture) {
            $fixtureStart = $fixture->scheduled_at;
            $fixtureEnd = $fixtureStart->copy()->addMinutes($this->durationFor($fixture->event));

            if (! ($scheduledAt->lt($fixtureEnd) && $fixtureStart->lt($end))) {
                continue;
            }

            [$fixtureVenue, $fixtureUnit] = VenueLabel::clashKeys($fixture->venue, $fixture->venue_unit);
            $venueClash = $venue !== ''
                && $venue === $fixtureVenue
                && ($unit === '' || $fixtureUnit === '' || $unit === $fixtureUnit);
            $sharedParticipants = array_values(array_intersect(
                array_filter([$home, $away]),
                array_filter([$fixture->home_participant_id, $fixture->away_participant_id]),
            ));

            $participantClash = false;
            $athletes = [];
            if ($sharedParticipants !== []) {
                if ($eventId === null || $fixture->event_id === $eventId) {
                    $participantClash = true;
                } else {
                    foreach ($sharedParticipants as $participantId) {
                        $athletes = [...$athletes, ...$this->sharedAthletes($participantId, $eventId, $fixture->event_id)];
                    }
                    $athletes = array_values(array_unique($athletes));
                }
            }
            $athleteClash = $athletes !== [];

            if (! $venueClash && ! $participantClash && ! $athleteClash) {
                continue;
            }

            $kind = $participantClash ? 'participant' : ($athleteClash ? 'athlete' : null);

            $conflicts[] = [
                'fixture_id' => $fixture->id,
                'match_number' => (string) ($fixture->match_number ?? '-'),
                'match_code' => (string) ($fixture->display_code ?: ($fixture->match_number ?? '-')),
                'event' => $fixture->event?->name,
                'venue' => $fixture->venue_label,
                'scheduled_at' => $fixtureStart->format('Y-m-d H:i'),
                'kind' => $venueClash ? ($kind ? "venue_and_{$kind}" : 'venue') : $kind,
                'athletes' => $athletes,
            ];
        }

        return $conflicts;
    }

    /**
     * Names of active athletes registered for $participantId in both events,
     * matched by matric number, or by identification number when the matric
     * number is missing.
     *
     * @return array<int, string>
     */
    private function sharedAthletes(string $participantId, string $eventA, string $eventB): array
    {
        $a = $this->athletesFor($participantId, $eventA);
        $b = $this->athletesFor($participantId, $eventB);

        return array_values(array_intersect_key($a, $b));
    }

    /** @return array<string, string> */
    private function athletesFor(string $participantId, string $eventId): array
    {
        $cacheKey = "{$participantId}|{$eventId}";

        if (! array_key_exists($cacheKey, $this->squadAthletes)) {
            $members = SquadMember::query()
                ->whereIn('event_participant_id', EventParticipant::query()
                    ->where('participant_id', $participantId)
                    ->where('event_id', $eventId)
                    ->select('id'))
                ->whereIn('role', SquadMember::ATHLETE_ROLES)
                ->where('is_active', true)
                ->get(['name', 'matrix_no', 'identification_no']);

            $athletes = [];
            foreach ($members as $member) {
                $key = self::athleteKey($member->matrix_no) ?? self::athleteKey($member->identification_no);
                if ($key !== null) {
                    $athletes[$key] = (string) $member->name;
                }
            }

            $this->squadAthletes[$cacheKey] = $athletes;
        }

        return $this->squadAthletes[$cacheKey];
    }

    private static function athleteKey(?string $value): ?string
    {
        $normalized = strtoupper((string) preg_replace('/[\s\-]+/', '', (string) $value));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Conflicts that must stop the save: the same venue and court / table, or
     * the same team twice in one event. An athlete in two squads is only a
     * warning, because the student chooses which sport to play.
     *
     * @param  array<int, array{kind: string}>  $conflicts
     * @return array<int, array{kind: string}>
     */
    public static function blocking(array $conflicts): array
    {
        return array_values(array_filter($conflicts, fn (array $conflict) => ($conflict['kind'] ?? '') !== 'athlete'));
    }

    /**
     * Conflicts caused only by athletes in both squads; they are reported as
     * a warning and do not stop the save.
     *
     * @param  array<int, array{kind: string}>  $conflicts
     * @return array<int, array{kind: string}>
     */
    public static function warnings(array $conflicts): array
    {
        return array_values(array_filter($conflicts, fn (array $conflict) => ($conflict['kind'] ?? '') === 'athlete'));
    }

    /**
     * Human-readable summary of the first conflicts, e.g.
     * "BC3 (Badminton — Campuran) at Dewan Sukan · Gelanggang C, 2026-12-04 20:00
     * — same venue and court / table".
     */
    public static function describe(array $conflicts, int $limit = 2): string
    {
        return collect($conflicts)->take($limit)->map(function (array $conflict) {
            $text = $conflict['match_code'] ?? $conflict['match_number'] ?? '-';
            if (! empty($conflict['event'])) {
                $text .= " ({$conflict['event']})";
            }
            if (! empty($conflict['venue'])) {
                $text .= " at {$conflict['venue']}";
            }
            $text .= ", {$conflict['scheduled_at']}";

            $reasons = [];
            $kind = (string) ($conflict['kind'] ?? '');
            if (str_starts_with($kind, 'venue')) {
                $reasons[] = 'same venue and court / table';
            }
            if (str_ends_with($kind, 'participant')) {
                $reasons[] = 'the same team already plays in this event at that time';
            }
            if (str_ends_with($kind, 'athlete')) {
                $reasons[] = 'athlete(s) in both squads: '.implode(', ', array_slice($conflict['athletes'] ?? [], 0, 3));
            }

            return $reasons === [] ? $text : $text.' — '.implode('; ', $reasons);
        })->implode('; ');
    }

    public function durationFor(?Event $event): int
    {
        $minutes = (int) ($event?->match_duration_minutes ?? 0);

        return $minutes > 0 ? $minutes : self::DEFAULT_DURATION_MINUTES;
    }
}
