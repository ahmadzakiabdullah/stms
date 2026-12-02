<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventPerformance;
use App\Models\Fixture;
use Illuminate\Support\Collection;

/**
 * Official final placings of an event, whatever its format:
 *  - knockout: final winner 1st, final loser 2nd, 3rd-place match winner 3rd, loser 4th
 *    (double-elimination playoff: see DoubleEliminationService::placings);
 *  - league: the single group's table, once every match has an official result;
 *  - timed: the ranked performances, once they are approved.
 *
 * Only official data is used, so medal tables never show an unverified result.
 * Equal placings share a rank (two 3rds when a league table is fully tied).
 */
class EventPodiumService
{
    public const PLACES = 4;

    public function __construct(
        private readonly LeagueTableService $leagueTableService,
        private readonly PerformanceService $performanceService,
    ) {}

    /**
     * @return Collection<int, array{participant_id: string, rank: int}>
     */
    public function placings(Event $event): Collection
    {
        $placings = match (true) {
            $event->isTimed() => $this->timedPlacings($event),
            $event->format === 'league' => $this->leaguePlacings($event),
            default => $this->knockoutPlacings($event),
        };

        return $placings->filter(fn (array $row) => $row['rank'] <= self::PLACES)->values();
    }

    /**
     * Participant ids holding gold, silver and bronze.
     *
     * @return array{gold: list<string>, silver: list<string>, bronze: list<string>}
     */
    public function medals(Event $event): array
    {
        $placings = $this->placings($event);
        $at = fn (int $rank) => $placings->where('rank', $rank)->pluck('participant_id')->values()->all();

        return ['gold' => $at(1), 'silver' => $at(2), 'bronze' => $at(3)];
    }

    private function timedPlacings(Event $event): Collection
    {
        if (! $event->performancesApproved()) {
            return collect();
        }

        $rows = EventPerformance::query()
            ->where('event_id', $event->id)
            ->get(['participant_id', 'value', 'status'])
            ->map(fn (EventPerformance $performance) => $performance->only(['participant_id', 'value', 'status']));

        return PerformanceService::rank($rows, $event->performanceOrder())
            ->whereNotNull('rank')
            ->map(fn (array $row) => ['participant_id' => $row['participant_id'], 'rank' => $row['rank']])
            ->values();
    }

    private function leaguePlacings(Event $event): Collection
    {
        $pools = $event->pools()->get();
        if ($pools->count() !== 1) {
            return collect();
        }

        $fixtures = Fixture::query()->where('event_id', $event->id)->where('stage', KnockoutStageService::STAGE_GROUP);
        $total = (clone $fixtures)->count();
        $official = (clone $fixtures)
            ->where('status', 'completed')
            ->whereHas('result', fn ($query) => $query->publiclyVisible())
            ->count();

        if ($total === 0 || $official !== $total) {
            return collect();
        }

        $key = fn (array $row) => [$row['points'], $row['goal_difference'], $row['goals_for']];
        $previous = null;

        return $this->leagueTableService->standings($pools->first(), officialOnly: true)
            ->values()
            ->map(function (array $row, int $index) use (&$previous, $key): array {
                $rank = $previous !== null && $key($previous) === $key($row) ? $previous['rank'] : $index + 1;
                $previous = [...$row, 'rank' => $rank];

                return ['participant_id' => $row['participant_id'], 'rank' => $rank];
            });
    }

    private function knockoutPlacings(Event $event): Collection
    {
        $doubleElimination = app(DoubleEliminationService::class);
        if ($doubleElimination->exists($event)) {
            return $doubleElimination->placings($event);
        }

        $matches = Fixture::query()
            ->where('event_id', $event->id)
            ->whereIn('stage', [KnockoutStageService::STAGE_FINAL, KnockoutStageService::STAGE_BRONZE])
            ->where('status', 'completed')
            ->whereHas('result', fn ($query) => $query->publiclyVisible())
            ->with('result')
            ->get();

        $placings = collect();
        foreach ([KnockoutStageService::STAGE_FINAL => 1, KnockoutStageService::STAGE_BRONZE => 3] as $stage => $winnerRank) {
            $match = $matches->firstWhere('stage', $stage);
            $winner = $match?->result?->winner_participant_id;
            if (! $winner) {
                continue;
            }

            $placings->push(['participant_id' => $winner, 'rank' => $winnerRank]);
            $loser = $match->home_participant_id === $winner ? $match->away_participant_id : $match->home_participant_id;
            if ($loser) {
                $placings->push(['participant_id' => $loser, 'rank' => $winnerRank + 1]);
            }
        }

        return $placings->sortBy('rank')->values();
    }
}
