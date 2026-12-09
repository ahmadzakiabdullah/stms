<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Fixture;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Plate: a second knockout for the teams that do not qualify for the Cup
 * (e.g. rugby). With two groups and two qualifiers per group, the 3rd and 4th
 * of each group play it:
 *
 *   plate_semi_final #1   Group A 3rd vs Group B 4th
 *   plate_semi_final #2   Group B 3rd vs Group A 4th
 *   plate_bronze          Losers of the plate semi-finals
 *   plate_final           Winners of the plate semi-finals
 *
 * The Cup is the standard knockout (semi_final, bronze, final) and alone
 * decides the medals. An event has a Plate only when organisers create its
 * plate fixtures, so every other event is unaffected.
 */
class PlateBracketService
{
    public const STAGE_SEMI_FINAL = 'plate_semi_final';

    public const STAGE_BRONZE = 'plate_bronze';

    public const STAGE_FINAL = 'plate_final';

    public const STAGES = [self::STAGE_SEMI_FINAL, self::STAGE_BRONZE, self::STAGE_FINAL];

    /**
     * slot => [stage, index within stage, home source, away source].
     * A source is ['place', pool index, place after the Cup qualifiers],
     * ['winner', slot] or ['loser', slot].
     */
    private const BRACKET = [
        'sf1' => [self::STAGE_SEMI_FINAL, 0, ['place', 0, 1], ['place', 1, 2]],
        'sf2' => [self::STAGE_SEMI_FINAL, 1, ['place', 1, 1], ['place', 0, 2]],
        'bronze' => [self::STAGE_BRONZE, 0, ['loser', 'sf1'], ['loser', 'sf2']],
        'final' => [self::STAGE_FINAL, 0, ['winner', 'sf1'], ['winner', 'sf2']],
    ];

    public function __construct(
        private readonly LeagueTableService $leagueTableService,
    ) {}

    public function exists(Event $event): bool
    {
        return Fixture::query()->where('event_id', $event->id)->whereIn('stage', self::STAGES)->exists();
    }

    public static function isBracketStage(?string $stage): bool
    {
        return in_array($stage, self::STAGES, true);
    }

    /**
     * Fill the plate semi-finals from the group tables once the group stage is
     * complete. Fixtures that already have a result are left alone. Returns
     * the number of fixtures filled.
     */
    public function seed(Event $event): int
    {
        if (! $this->exists($event)) {
            return 0;
        }

        $pools = $event->pools()->orderBy('sort_order')->get();
        if ($pools->count() < 2) {
            throw new \InvalidArgumentException('The Plate needs at least 2 groups.');
        }

        $qualifiers = (int) $event->qualifiers_per_pool;
        $tables = $pools->take(2)->map(fn ($pool) => $this->leagueTableService->standings($pool)->pluck('participant_id')->values())->values();

        $filled = DB::transaction(function () use ($event, $tables, $qualifiers): int {
            Event::query()->whereKey($event->id)->lockForUpdate()->first();
            $slots = $this->slots($event);
            $count = 0;

            foreach (['sf1', 'sf2'] as $slot) {
                $fixture = $slots[$slot] ?? null;
                if (! $fixture || $fixture->result()->exists()) {
                    continue;
                }

                [, , $home, $away] = self::BRACKET[$slot];
                $homeId = $tables[$home[1]]->get($qualifiers + $home[2] - 1);
                $awayId = $tables[$away[1]]->get($qualifiers + $away[2] - 1);
                if (! $homeId || ! $awayId) {
                    continue;
                }

                $fixture->update(['home_participant_id' => $homeId, 'away_participant_id' => $awayId]);
                $count++;
            }

            return $count;
        });

        $this->sync($event);
        Log::info('Plate seeded', ['event_id' => $event->id, 'fixtures' => $filled]);

        return $filled;
    }

    /**
     * Move plate semi-final winners to the plate final and losers to the plate
     * 3rd place match. Sides whose semi-final has no winner yet are untouched.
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
                    if ($kind === 'place') {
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
     * Labels for sides without a participant yet, e.g. "Group A 3rd" /
     * "Ketiga Kumpulan A", "Winner RB13" / "Pemenang RB13".
     *
     * @return array{home: ?array{name: string, name_ms: string}, away: ?array{name: string, name_ms: string}}
     */
    public function placeholders(Fixture $fixture): array
    {
        $event = $fixture->event ?? $fixture->event()->first();
        $slots = $this->slots($event);
        $slot = $slots->search(fn (Fixture $candidate) => $candidate->id === $fixture->id);
        if ($slot === false) {
            return ['home' => null, 'away' => null];
        }

        $pools = $event->pools()->orderBy('sort_order')->pluck('name')->values();
        $qualifiers = (int) $event->qualifiers_per_pool;

        [, , $home, $away] = self::BRACKET[$slot];
        $label = function (array $source) use ($slots, $pools, $qualifiers): ?array {
            if ($source[0] === 'place') {
                $pool = $pools->get($source[1]);
                if ($pool === null) {
                    return null;
                }
                $place = $qualifiers + $source[2];

                return [
                    'name' => $pool.' '.self::ordinal($place),
                    'name_ms' => self::ordinalMs($place).' '.preg_replace('/^Group\b/i', 'Kumpulan', (string) $pool),
                ];
            }

            [$kind, $value] = $source;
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

    private static function ordinal(int $place): string
    {
        return $place.match (true) {
            $place % 100 >= 11 && $place % 100 <= 13 => 'th',
            $place % 10 === 1 => 'st',
            $place % 10 === 2 => 'nd',
            $place % 10 === 3 => 'rd',
            default => 'th',
        };
    }

    private static function ordinalMs(int $place): string
    {
        return match ($place) {
            3 => 'Ketiga',
            4 => 'Keempat',
            5 => 'Kelima',
            6 => 'Keenam',
            default => 'Ke-'.$place,
        };
    }

    /**
     * Plate fixtures keyed by slot, ordered by round then match number within
     * each stage.
     *
     * @return Collection<string, Fixture>
     */
    private function slots(Event $event): Collection
    {
        $fixtures = Fixture::query()
            ->where('event_id', $event->id)
            ->whereIn('stage', self::STAGES)
            ->with(['result', 'event.sport', 'event.sportCategory'])
            ->orderBy('round')
            ->orderBy('match_number')
            ->get()
            ->groupBy('stage');

        return collect(self::BRACKET)
            ->map(fn (array $definition) => $fixtures->get($definition[0])?->get($definition[1]))
            ->filter();
    }
}
