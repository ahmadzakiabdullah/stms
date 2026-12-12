<?php

namespace App\Services;

use App\Models\Pool;
use App\Support\LeagueRules;
use Illuminate\Support\Collection;

class LeagueTableService
{
    /**
     * Build a league table (standings) for the given pool.
     *
     * Every participant in the pool is included, even before their first
     * completed fixture (they appear with zeroed stats). Fixtures with a
     * recorded result contribute to the table. Points and tiebreakers follow
     * the sport's league rules (LeagueRules); by default 3/1/0 ranked on
     * points, then score difference, then score for.
     *
     * Each row carries a rank: teams level on points and every tiebreaker
     * share it. Teams that share a rank keep their pool order.
     *
     * Each row also carries round_points: the league points earned in each
     * round (fixture round number), as a list of {round, points} ordered by
     * round. A fixture without a round number is listed with round null.
     *
     * With $officialOnly, only approved/locked results count, so public pages
     * never reflect a score that is still awaiting verification.
     */
    public function standings(Pool $pool, bool $officialOnly = false): Collection
    {
        $pool->loadMissing('event.sport');
        $rules = LeagueRules::forSport($pool->event?->sport);
        $rows = $this->seedParticipantRows($pool);
        $matches = [];

        $pool->fixtures()
            ->where('status', 'completed')
            ->when($officialOnly, fn ($query) => $query->whereHas('result', fn ($result) => $result->publiclyVisible()))
            ->with('result')
            ->get()
            ->each(function ($fixture) use ($rows, $rules, &$matches) {
                $result = $fixture->result;
                if (! $result || ! $fixture->home_participant_id || ! $fixture->away_participant_id) {
                    return;
                }

                $home = $result->score_home ?? 0;
                $away = $result->score_away ?? 0;
                $this->applyOutcome($rows, $fixture->home_participant_id, $home, $away, $rules, $fixture->round);
                $this->applyOutcome($rows, $fixture->away_participant_id, $away, $home, $rules, $fixture->round);
                $matches[] = [$fixture->home_participant_id, $fixture->away_participant_id, $home, $away];
            });

        $this->applySonnebornBerger($rows, $matches);
        $rows->transform(fn (array $row) => [...$row, 'round_points' => $this->roundPointsList($row['round_points'])]);

        return $this->rank($rows->values()->all(), $matches, $rules);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array{0: string, 1: string, 2: int|float, 3: int|float}>  $matches
     */
    protected function rank(array $rows, array $matches, LeagueRules $rules): Collection
    {
        $ranked = [];
        foreach ($this->tieGroups($rows, ['points', ...$rules->tiebreakers], $matches, $rules, $rules->tiebreakers) as $group) {
            $rank = count($ranked) + 1;
            foreach ($group as $row) {
                $ranked[] = [...$row, 'rank' => $rank];
            }
        }

        return collect($ranked);
    }

    /**
     * Splits rows into ordered groups that stay level on every criterion.
     *
     * Head-to-head is worked out only among the rows still level. When a
     * criterion separates some teams but leaves a smaller group level, and
     * the sport ranks on head-to-head, that group starts again from the
     * sport's first tiebreaker. So in a three-way tie that head-to-head
     * cannot split (A beat B, B beat C, C beat A), once score difference
     * drops one team, the match between the other two decides.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $criteria
     * @param  list<string>  $tiebreakers  the sport's full tiebreaker order
     * @return list<list<array<string, mixed>>>
     */
    protected function tieGroups(array $rows, array $criteria, array $matches, LeagueRules $rules, array $tiebreakers): array
    {
        if (count($rows) <= 1 || $criteria === []) {
            return [$rows];
        }

        $criterion = array_shift($criteria);
        $values = $criterion === LeagueRules::HEAD_TO_HEAD
            ? $this->headToHeadPoints($rows, $matches, $rules)
            : array_map(fn (array $row) => $row[$criterion] ?? 0, $rows);

        $buckets = [];
        foreach ($rows as $index => $row) {
            $buckets[sprintf('%.4F', $values[$index])][] = $row;
        }
        uksort($buckets, fn (string $left, string $right) => (float) $right <=> (float) $left);

        $restart = in_array(LeagueRules::HEAD_TO_HEAD, $tiebreakers, true);

        $groups = [];
        foreach ($buckets as $bucket) {
            $narrowed = count($bucket) > 1 && count($bucket) < count($rows);
            $next = $restart && $narrowed ? $tiebreakers : $criteria;
            array_push($groups, ...$this->tieGroups($bucket, $next, $matches, $rules, $tiebreakers));
        }

        return $groups;
    }

    /**
     * Points each row earned in matches among the given rows only.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<int|float>
     */
    protected function headToHeadPoints(array $rows, array $matches, LeagueRules $rules): array
    {
        $ids = array_column($rows, 'participant_id');
        $points = array_fill_keys($ids, 0);

        foreach ($matches as [$home, $away, $homeScore, $awayScore]) {
            if (! array_key_exists($home, $points) || ! array_key_exists($away, $points)) {
                continue;
            }

            $points[$home] += $rules->pointsFor($this->outcome($homeScore, $awayScore));
            $points[$away] += $rules->pointsFor($this->outcome($awayScore, $homeScore));
        }

        return array_map(fn (string $id) => $points[$id], $ids);
    }

    /**
     * Sonneborn-Berger: the final points of every opponent beaten, plus half
     * the points of every opponent drawn with.
     */
    protected function applySonnebornBerger(Collection $rows, array $matches): void
    {
        $scores = $rows->map(fn (array $row) => 0)->all();

        foreach ($matches as [$home, $away, $homeScore, $awayScore]) {
            $homePoints = $rows->get($home)['points'] ?? 0;
            $awayPoints = $rows->get($away)['points'] ?? 0;
            $scores[$home] = ($scores[$home] ?? 0) + $this->sonnebornShare($homeScore, $awayScore, $awayPoints);
            $scores[$away] = ($scores[$away] ?? 0) + $this->sonnebornShare($awayScore, $homeScore, $homePoints);
        }

        foreach ($scores as $participantId => $score) {
            if ($rows->has($participantId)) {
                $rows->put($participantId, [...$rows->get($participantId), 'sonneborn_berger' => $this->tidy($score)]);
            }
        }
    }

    protected function sonnebornShare(int|float $for, int|float $against, int|float $opponentPoints): int|float
    {
        return match ($this->outcome($for, $against)) {
            'win' => $opponentPoints,
            'draw' => $opponentPoints / 2,
            default => 0,
        };
    }

    protected function outcome(int|float $for, int|float $against): string
    {
        if ($for > $against) {
            return 'win';
        }

        if ($for < $against) {
            return 'loss';
        }

        return 'draw';
    }

    protected function seedParticipantRows(Pool $pool): Collection
    {
        $rows = collect();

        // Pool order: seed (draw position), then registration. Teams that
        // share a rank keep it, so a knockout draw from a tied table does not
        // depend on the order the database happens to return rows in.
        $participants = $pool->relationLoaded('eventParticipants')
            ? $pool->eventParticipants
            : $pool->eventParticipants()
                ->orderByRaw('CASE WHEN seed_number IS NULL THEN 1 ELSE 0 END')
                ->orderBy('seed_number')
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

        $participants
            ->loadMissing('participant')
            ->pluck('participant')
            ->filter()
            ->each(function ($participant) use ($rows) {
                $rows->put($participant->id, $this->emptyRow($participant->id));
            });

        return $rows;
    }

    protected function emptyRow(string $participantId): array
    {
        return [
            'participant_id' => $participantId,
            'played' => 0,
            'won' => 0,
            'drawn' => 0,
            'lost' => 0,
            'wins' => 0,
            'goals_for' => 0,
            'goals_against' => 0,
            'goal_difference' => 0,
            'points' => 0,
            'sonneborn_berger' => 0,
            'round_points' => [],
        ];
    }

    protected function applyOutcome(Collection $rows, string $participantId, int|float $goalsFor, int|float $goalsAgainst, LeagueRules $rules, ?int $round = null): void
    {
        $row = $rows->get($participantId) ?? $this->emptyRow($participantId);
        $outcome = $this->outcome($goalsFor, $goalsAgainst);

        $row['played']++;
        $row['goals_for'] = $this->tidy($row['goals_for'] + $goalsFor);
        $row['goals_against'] = $this->tidy($row['goals_against'] + $goalsAgainst);
        $row['goal_difference'] = $this->tidy($row['goals_for'] - $row['goals_against']);

        match ($outcome) {
            'win' => $row['won']++,
            'draw' => $row['drawn']++,
            'loss' => $row['lost']++,
        };
        $row['wins'] = $row['won'];

        // Keyed while building ('' for no round); turned into a list at the end.
        $roundKey = $round === null ? '' : (string) $round;
        $row['round_points'][$roundKey] = $this->tidy(($row['round_points'][$roundKey] ?? 0) + $rules->pointsFor($outcome));

        $row['points'] = $this->tidy(($row['won'] * $rules->winPoints) + ($row['drawn'] * $rules->drawPoints) + ($row['lost'] * $rules->lossPoints));

        $rows->put($participantId, $row);
    }

    /**
     * @param  array<string, int|float>  $byRound
     * @return list<array{round: int|null, points: int|float}>
     */
    protected function roundPointsList(array $byRound): array
    {
        $list = [];
        foreach ($byRound as $round => $points) {
            $list[] = ['round' => $round === '' ? null : (int) $round, 'points' => $points];
        }
        usort($list, fn (array $left, array $right) => ($left['round'] ?? PHP_INT_MAX) <=> ($right['round'] ?? PHP_INT_MAX));

        return $list;
    }

    /** Whole numbers as int, others rounded to two decimals (no 0.30000000004). */
    protected function tidy(int|float $value): int|float
    {
        $number = round((float) $value, 2);

        return floor($number) === $number ? (int) $number : $number;
    }
}
