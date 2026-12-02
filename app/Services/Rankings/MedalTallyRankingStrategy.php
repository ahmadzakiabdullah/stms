<?php

namespace App\Services\Rankings;

use App\Contracts\RankingStrategy;
use App\Models\Participant;
use App\Services\EventPodiumService;
use Illuminate\Support\Collection;

class MedalTallyRankingStrategy implements RankingStrategy
{
    public function key(): string
    {
        return 'medal_tally';
    }

    public function label(array $rules): string
    {
        return 'Medal Tally';
    }

    public function __construct(
        private readonly EventPodiumService $podiumService,
    ) {}

    public function rank(Collection $stats, array $rules, ?Collection $tournaments = null): Collection
    {
        $medals = [];

        // Official placings only (approved/locked results, approved timed
        // results), matching the public rule that unapproved data stays hidden.
        ($tournaments ?? collect())
            ->flatMap(fn ($tournament) => $tournament->events)
            ->each(function ($event) use (&$medals): void {
                foreach ($this->podiumService->medals($event) as $medal => $participantIds) {
                    foreach ($participantIds as $participantId) {
                        $this->award($medals, $participantId, $medal);
                    }
                }
            });

        $stats = $this->withMedallistsWithoutMatches($stats, array_keys($medals));
        $order = $rules['tiebreakers'];

        return $stats->map(function (array $row) use ($medals): array {
            $row['gold'] = $medals[$row['participant_id']]['gold'] ?? 0;
            $row['silver'] = $medals[$row['participant_id']]['silver'] ?? 0;
            $row['bronze'] = $medals[$row['participant_id']]['bronze'] ?? 0;
            $row['total_medals'] = $row['gold'] + $row['silver'] + $row['bronze'];

            return $row;
        })->sort(function (array $left, array $right) use ($order): int {
            foreach ($order as $field) {
                $comparison = ($right[$field] ?? 0) <=> ($left[$field] ?? 0);
                if ($comparison !== 0) {
                    return $comparison;
                }
            }

            return strcmp($left['participant_name'], $right['participant_name']);
        })->values()->reduce(function (Collection $ranked, array $row) use ($order): Collection {
            $previous = $ranked->last();
            $isTie = $previous && collect($order)->every(fn (string $field): bool => ($previous[$field] ?? 0) === ($row[$field] ?? 0));
            $row['rank'] = $isTie ? $previous['rank'] : $ranked->count() + 1;
            $ranked->push($row);

            return $ranked;
        }, collect());
    }

    /**
     * Stats rows come from match results, so a faculty whose only medal is from
     * a timed event (no matches) would be missing. Add an empty row for it.
     *
     * @param  list<string>  $participantIds
     */
    private function withMedallistsWithoutMatches(Collection $stats, array $participantIds): Collection
    {
        $missing = array_values(array_diff($participantIds, $stats->keys()->all()));
        if ($missing === []) {
            return $stats;
        }

        $stats = $stats->collect();
        Participant::query()->whereIn('id', $missing)->get()->each(function (Participant $participant) use ($stats): void {
            $stats->put($participant->id, [
                'participant_id' => $participant->id,
                'participant_name' => $participant->name,
                'participant_name_ms' => $participant->name_ms,
                'participant_type' => $participant->participant_type ?? 'individual',
                'team_name' => $participant->team_name,
                'logo_url' => $participant->logo_url,
                'inverse_logo_url' => $participant->inverse_logo_url,
                'matches_played' => 0,
                'wins' => 0,
                'draws' => 0,
                'losses' => 0,
                'score_for' => 0,
                'score_against' => 0,
                'gold' => 0,
                'silver' => 0,
                'bronze' => 0,
            ]);
        });

        return $stats;
    }

    private function award(array &$medals, string $participantId, string $medal): void
    {
        $medals[$participantId] ??= ['gold' => 0, 'silver' => 0, 'bronze' => 0];
        $medals[$participantId][$medal]++;
    }
}
