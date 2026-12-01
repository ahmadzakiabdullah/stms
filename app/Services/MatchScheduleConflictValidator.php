<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Organization;
use App\Support\VenueLabel;
use Illuminate\Support\Carbon;

final class MatchScheduleConflictValidator
{
    /** Match length assumed when an event does not set match_duration_minutes. */
    public const DEFAULT_DURATION_MINUTES = 120;

    /**
     * Detect scheduling conflicts for the supplied fixture data, ignoring the
     * fixture identified by $exceptId (used when rescheduling an existing
     * match so it does not clash with itself).
     *
     * Each fixture occupies [start, start + duration), where duration is its
     * event's match_duration_minutes (default 120). Two fixtures clash when
     * their intervals overlap and they either share a participant, or play at
     * the same venue on the same unit (court / table). A fixture without a
     * unit books the whole venue, so it clashes with every unit there.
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
     * }>
     */
    public function conflictsFor(Organization $organization, array $data, ?string $exceptId = null): array
    {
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
            $participantClash = ($home && in_array($home, [$fixture->home_participant_id, $fixture->away_participant_id], true))
                || ($away && in_array($away, [$fixture->home_participant_id, $fixture->away_participant_id], true));

            if (! $venueClash && ! $participantClash) {
                continue;
            }

            $conflicts[] = [
                'fixture_id' => $fixture->id,
                'match_number' => (string) ($fixture->match_number ?? '-'),
                'match_code' => (string) ($fixture->display_code ?: ($fixture->match_number ?? '-')),
                'event' => $fixture->event?->name,
                'venue' => $fixture->venue_label,
                'scheduled_at' => $fixtureStart->format('Y-m-d H:i'),
                'kind' => $venueClash && $participantClash ? 'venue_and_participant' : ($venueClash ? 'venue' : 'participant'),
            ];
        }

        return $conflicts;
    }

    /**
     * Human-readable summary of the first conflicts, e.g.
     * "BC3 (Badminton — Campuran) at Dewan Sukan · Gelanggang C, 2026-12-04 20:00".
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

            return $text.", {$conflict['scheduled_at']}";
        })->implode('; ');
    }

    public function durationFor(?Event $event): int
    {
        $minutes = (int) ($event?->match_duration_minutes ?? 0);

        return $minutes > 0 ? $minutes : self::DEFAULT_DURATION_MINUTES;
    }
}
