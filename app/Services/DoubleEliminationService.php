<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Fixture;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Double-elimination playoff for the top 4 of a single-group league
 * (e.g. e-sports). The bracket is data, not code paths:
 *
 *   upper_r1 #1   Rank 1 vs Rank 4
 *   upper_r1 #2   Rank 2 vs Rank 3
 *   lower_r1      Loser UR1 #1 vs Loser UR1 #2          (loser is 4th)
 *   upper_final   Winner UR1 #1 vs Winner UR1 #2
 *   lower_final   Winner lower_r1 vs Loser upper_final  (loser is 3rd)
 *   final         Winner upper_final vs Winner lower_final
 *
 * Fixtures are identified by stage and their order within the stage
 * (round, then match number). Each side is filled as soon as its source is
 * known, so organisers never edit playoff teams by hand.
 */
class DoubleEliminationService
{
    public const STAGE_UPPER_R1 = 'upper_r1';

    public const STAGE_LOWER_R1 = 'lower_r1';

    public const STAGE_UPPER_FINAL = 'upper_final';

    public const STAGE_LOWER_FINAL = 'lower_final';

    /** Stages only used by this bracket ('final' is shared with the standard knockout). */
    public const STAGES = [
        self::STAGE_UPPER_R1,
        self::STAGE_LOWER_R1,
        self::STAGE_UPPER_FINAL,
        self::STAGE_LOWER_FINAL,
    ];

    /** The playoff takes the top four of the league table. */
    public const QUALIFIERS = 4;

    /**
     * slot => [stage, index within stage, home source, away source].
     * A source is ['rank', n], ['winner', slot] or ['loser', slot].
     */
    private const BRACKET = [
        'ur1a' => [self::STAGE_UPPER_R1, 0, ['rank', 1], ['rank', 4]],
        'ur1b' => [self::STAGE_UPPER_R1, 1, ['rank', 2], ['rank', 3]],
        'lr1' => [self::STAGE_LOWER_R1, 0, ['loser', 'ur1a'], ['loser', 'ur1b']],
        'uf' => [self::STAGE_UPPER_FINAL, 0, ['winner', 'ur1a'], ['winner', 'ur1b']],
        'lf' => [self::STAGE_LOWER_FINAL, 0, ['winner', 'lr1'], ['loser', 'uf']],
        'final' => [KnockoutStageService::STAGE_FINAL, 0, ['winner', 'uf'], ['winner', 'lf']],
    ];

    public function __construct(
        private readonly LeagueTableService $leagueTableService,
    ) {}

    public function exists(Event $event): bool
    {
        return Fixture::query()->where('event_id', $event->id)->where('stage', self::STAGE_UPPER_R1)->exists();
    }

    public static function isBracketStage(?string $stage): bool
    {
        return in_array($stage, self::STAGES, true);
    }

    /**
     * Fill the first upper-bracket round from the league table once every
     * group match is completed. Returns the number of fixtures filled.
     */
    public function seed(Event $event): int
    {
        $pool = $event->pools()->orderBy('sort_order')->first();
        if (! $pool || $event->pools()->count() !== 1) {
            throw new \InvalidArgumentException('A double-elimination playoff needs a single group.');
        }

        $standings = $this->leagueTableService->standings($pool)->pluck('participant_id')->values();
        if ($standings->count() < self::QUALIFIERS) {
            throw new \InvalidArgumentException('The group needs at least 4 participants for the playoff.');
        }

        $filled = DB::transaction(function () use ($event, $standings): int {
            Event::query()->whereKey($event->id)->lockForUpdate()->first();
            $slots = $this->slots($event);
            $count = 0;

            foreach (['ur1a', 'ur1b'] as $slot) {
                $fixture = $slots[$slot] ?? null;
                if (! $fixture || $fixture->result()->exists()) {
                    continue;
                }

                [, , $home, $away] = self::BRACKET[$slot];
                $fixture->update([
                    'home_participant_id' => $standings[$home[1] - 1],
                    'away_participant_id' => $standings[$away[1] - 1],
                ]);
                $count++;
            }

            return $count;
        });

        $this->sync($event);
        Log::info('Double-elimination playoff seeded', ['event_id' => $event->id, 'fixtures' => $filled]);

        return $filled;
    }

    /**
     * Move winners and losers to the fixtures that depend on them. Sides whose
     * source match has no winner yet are left untouched.
     */
    public function sync(Event $event): void
    {
        $slots = $this->slots($event);
        $outcome = function (string $kind, string $source) use ($slots): ?string {
            $fixture = $slots[$source] ?? null;
            $winner = $fixture?->result?->winner_participant_id;
            if (! $winner) {
                return null;
            }

            return $kind === 'winner'
                ? $winner
                : ($winner === $fixture->home_participant_id ? $fixture->away_participant_id : $fixture->home_participant_id);
        };

        DB::transaction(function () use ($slots, $outcome): void {
            foreach (self::BRACKET as $slot => [, , $home, $away]) {
                $fixture = $slots[$slot] ?? null;
                if (! $fixture) {
                    continue;
                }

                $updates = [];
                foreach (['home_participant_id' => $home, 'away_participant_id' => $away] as $side => [$kind, $source]) {
                    if ($kind === 'rank') {
                        continue;
                    }
                    $participant = $outcome($kind, $source);
                    if ($participant && $fixture->{$side} !== $participant) {
                        $updates[$side] = $participant;
                    }
                }

                if ($updates !== []) {
                    $fixture->update($updates);
                }
            }
        });
    }

    /**
     * Labels for sides without a participant yet, e.g. "Rank 1" / "Kedudukan 1",
     * "Winner ML29" / "Pemenang ML29", "Loser ML29" / "Kalah ML29".
     *
     * @return array{home: ?array{name: string, name_ms: string}, away: ?array{name: string, name_ms: string}}
     */
    public function placeholders(Fixture $fixture): array
    {
        $slots = $this->slots($fixture->event()->first());
        $slot = $slots->search(fn (Fixture $candidate) => $candidate->id === $fixture->id);
        if ($slot === false) {
            return ['home' => null, 'away' => null];
        }

        [, , $home, $away] = self::BRACKET[$slot];
        $label = function (array $source) use ($slots): ?array {
            [$kind, $value] = $source;
            if ($kind === 'rank') {
                return ['name' => "Rank {$value}", 'name_ms' => "Kedudukan {$value}"];
            }

            $code = $slots->get($value)?->display_code;
            if (! $code) {
                return null;
            }

            return $kind === 'winner'
                ? ['name' => "Winner {$code}", 'name_ms' => "Pemenang {$code}"]
                : ['name' => "Loser {$code}", 'name_ms' => "Kalah {$code}"];
        };

        return [
            'home' => $fixture->home_participant_id ? null : $label($home),
            'away' => $fixture->away_participant_id ? null : $label($away),
        ];
    }

    /**
     * Official placings 1-4 from approved results: final winner and loser,
     * then the loser of the lower final, then the loser of lower round 1.
     *
     * @return Collection<int, array{participant_id: string, rank: int}>
     */
    public function placings(Event $event): Collection
    {
        $slots = $this->slots($event, officialOnly: true);
        $placings = collect();

        $decided = function (string $slot) use ($slots): ?array {
            $fixture = $slots[$slot] ?? null;
            $winner = $fixture?->result?->winner_participant_id;
            if (! $winner) {
                return null;
            }

            return [$winner, $winner === $fixture->home_participant_id ? $fixture->away_participant_id : $fixture->home_participant_id];
        };

        if ($final = $decided('final')) {
            $placings->push(['participant_id' => $final[0], 'rank' => 1]);
            if ($final[1]) {
                $placings->push(['participant_id' => $final[1], 'rank' => 2]);
            }
        }
        if (($lowerFinal = $decided('lf')) && $lowerFinal[1]) {
            $placings->push(['participant_id' => $lowerFinal[1], 'rank' => 3]);
        }
        if (($lowerRound = $decided('lr1')) && $lowerRound[1]) {
            $placings->push(['participant_id' => $lowerRound[1], 'rank' => 4]);
        }

        return $placings;
    }

    /**
     * Bracket fixtures keyed by slot. With $officialOnly, results that are
     * not approved/locked are ignored (as if the match had not been played).
     *
     * @return Collection<string, Fixture>
     */
    private function slots(Event $event, bool $officialOnly = false): Collection
    {
        $fixtures = Fixture::query()
            ->where('event_id', $event->id)
            ->whereIn('stage', [...self::STAGES, KnockoutStageService::STAGE_FINAL])
            ->with(['result' => fn ($query) => $officialOnly ? $query->publiclyVisible() : $query, 'event.sport', 'event.sportCategory'])
            ->orderBy('round')
            ->orderBy('match_number')
            ->get()
            ->groupBy('stage');

        return collect(self::BRACKET)
            ->map(fn (array $definition) => $fixtures->get($definition[0])?->get($definition[1]))
            ->filter();
    }
}
