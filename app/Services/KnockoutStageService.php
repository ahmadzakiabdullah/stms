<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Pool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class KnockoutStageService
{
    public const STAGE_GROUP = 'group';

    public const STAGE_QUARTER_FINAL = 'quarter_final';

    public const STAGE_SEMI_FINAL = 'semi_final';

    public const STAGE_BRONZE = 'bronze';

    public const STAGE_FINAL = 'final';

    /** Event format of a round robin that ends with its league table. */
    public const FORMAT_LEAGUE = 'league';

    /**
     * Seeded bracket slots: quarter-final n (round n) is played by these two
     * qualification seeds. Winners of QF1/QF2 meet in SF1, of QF3/QF4 in SF2,
     * so seeds 1 and 2 can only meet in the final.
     */
    public const SEEDED_QUARTER_FINALS = [1 => [1, 8], 2 => [4, 5], 3 => [2, 7], 4 => [3, 6]];

    /** With four qualifiers the bracket starts at the semi-finals: 1v4 and 2v3. */
    public const SEEDED_SEMI_FINALS = [1 => [1, 4], 2 => [2, 3]];

    public const KNOCKOUT_STAGES = [
        self::STAGE_QUARTER_FINAL,
        self::STAGE_SEMI_FINAL,
        self::STAGE_BRONZE,
        self::STAGE_FINAL,
        DoubleEliminationService::STAGE_UPPER_R1,
        DoubleEliminationService::STAGE_LOWER_R1,
        DoubleEliminationService::STAGE_UPPER_FINAL,
        DoubleEliminationService::STAGE_LOWER_FINAL,
        PlateBracketService::STAGE_SEMI_FINAL,
        PlateBracketService::STAGE_BRONZE,
        PlateBracketService::STAGE_FINAL,
    ];

    public function __construct(
        private readonly LeagueTableService $leagueTableService,
    ) {}

    /**
     * Whether a seeded-knockout event can have its bracket generated now:
     * its qualification scores are approved and no bracket exists yet.
     */
    public function canSeed(Event $event): bool
    {
        return $event->isSeededKnockout()
            && $event->performancesApproved()
            && ! $this->hasKnockoutStage($event);
    }

    /**
     * Build the knockout bracket of a seeded-knockout event from its approved
     * qualification ranking: the top 8 play quarter-finals (1v8, 4v5, 2v7,
     * 3v6), or the top 4 play semi-finals (1v4, 2v3) when fewer than 8 rank.
     * The semi-finals, 3rd place match and final then fill from the results.
     *
     * @return int number of fixtures created
     */
    public function generateSeeded(Event $event): int
    {
        if (! $event->isSeededKnockout()) {
            throw new \InvalidArgumentException('This event is not seeded from a qualification round.');
        }

        if (! $event->performancesApproved()) {
            throw new \InvalidArgumentException('Approve the qualification scores before generating the bracket.');
        }

        $ranked = app(PerformanceService::class)->sheet($event)
            ->filter(fn (array $row) => $row['rank'] !== null)
            ->values();
        $size = $ranked->count() >= 8 ? 8 : 4;

        if ($ranked->count() < 4) {
            throw new \InvalidArgumentException('At least 4 ranked entries are needed for a seeded knockout.');
        }

        // A tie across the cut-off decides who qualifies: the organisers break it first.
        if ($ranked->count() > $size && $ranked[$size - 1]['rank'] === $ranked[$size]['rank']) {
            throw new \InvalidArgumentException("Qualification places {$size} and ".($size + 1).' are tied. Break the tie (e.g. shoot-off) and correct the scores before generating.');
        }

        $seeds = $ranked->take($size)->pluck('participant_id')->values();
        $seed = fn (int $number) => $seeds[$number - 1];

        $count = DB::transaction(function () use ($event, $size, $seed) {
            Event::query()->whereKey($event->id)->lockForUpdate()->first();

            if ($this->hasKnockoutStage($event)) {
                throw new \InvalidArgumentException('The knockout stage already exists for this event.');
            }

            Fixture::parkTrashed($event->id);
            $matchNumber = ((int) Fixture::query()->where('event_id', $event->id)->max('match_number')) + 1;
            $plan = [];

            if ($size === 8) {
                foreach (self::SEEDED_QUARTER_FINALS as $round => [$home, $away]) {
                    $plan[] = ['stage' => self::STAGE_QUARTER_FINAL, 'round' => $round, 'home' => $seed($home), 'away' => $seed($away)];
                }
                $plan[] = ['stage' => self::STAGE_SEMI_FINAL, 'round' => 1, 'home' => null, 'away' => null];
                $plan[] = ['stage' => self::STAGE_SEMI_FINAL, 'round' => 2, 'home' => null, 'away' => null];
            } else {
                foreach (self::SEEDED_SEMI_FINALS as $round => [$home, $away]) {
                    $plan[] = ['stage' => self::STAGE_SEMI_FINAL, 'round' => $round, 'home' => $seed($home), 'away' => $seed($away)];
                }
            }
            $plan[] = ['stage' => self::STAGE_BRONZE, 'round' => 3, 'home' => null, 'away' => null];
            $plan[] = ['stage' => self::STAGE_FINAL, 'round' => 4, 'home' => null, 'away' => null];

            $rows = [];
            foreach ($plan as $fixture) {
                $rows[] = [
                    'id' => (string) Str::uuid(),
                    'organization_id' => $event->organization_id,
                    'event_id' => $event->id,
                    'pool_id' => null,
                    'stage' => $fixture['stage'],
                    'round' => $fixture['round'],
                    'match_number' => $matchNumber++,
                    'home_participant_id' => $fixture['home'],
                    'away_participant_id' => $fixture['away'],
                    'status' => 'scheduled',
                ];
            }
            Fixture::insert($rows);

            Log::info('Seeded knockout created', ['event_id' => $event->id, 'qualifiers' => $size, 'fixtures' => count($plan)]);

            return count($plan);
        });

        $this->forgetPublicCache($event);

        return $count;
    }

    /**
     * The league stage is complete when every group fixture has a result.
     */
    public function leagueComplete(Event $event): bool
    {
        $groupFixtureCount = Fixture::query()
            ->where('event_id', $event->id)
            ->where('stage', self::STAGE_GROUP)
            ->count();

        if ($groupFixtureCount === 0) {
            return false;
        }

        $completedCount = Fixture::query()
            ->where('event_id', $event->id)
            ->where('stage', self::STAGE_GROUP)
            ->where('status', 'completed')
            ->count();

        return $groupFixtureCount === $completedCount;
    }

    /** Whether the main (Cup) bracket exists; a Plate alone does not count. */
    public function hasKnockoutStage(Event $event): bool
    {
        return Fixture::query()
            ->where('event_id', $event->id)
            ->whereIn('stage', array_values(array_diff(self::KNOCKOUT_STAGES, PlateBracketService::STAGES)))
            ->exists();
    }

    /**
     * Both semi-finals exist and have both participants.
     */
    public function semiFinalsResolved(Event $event): bool
    {
        $semis = $this->semiFinals($event);

        return $semis->count() >= 2
            && $semis->every(fn (Fixture $semi) => $semi->home_participant_id && $semi->away_participant_id);
    }

    /**
     * Create the knockout fixtures ahead of the league, with no participants,
     * so organisers can publish their code, time and venue early. The
     * semi-finals are filled by generate() once the league is complete.
     *
     * @return int number of fixtures created
     */
    public function scheduleBracket(Event $event): int
    {
        $this->assertNotLeagueFormat($event);
        $this->assertBracketSupported($event);

        if (! Fixture::query()->where('event_id', $event->id)->where('stage', self::STAGE_GROUP)->exists()) {
            throw new \InvalidArgumentException('Generate the group fixtures before scheduling the knockout stage.');
        }

        $created = DB::transaction(function () use ($event) {
            Event::query()->whereKey($event->id)->lockForUpdate()->first();

            if ($this->hasKnockoutStage($event)) {
                throw new \InvalidArgumentException('The knockout stage already exists for this event.');
            }

            return $this->createBracket($event, null, null, null, null);
        });

        $this->forgetPublicCache($event);

        return $created;
    }

    /**
     * Generate the knockout stage once the league is complete.
     *
     * Standard cross-pool bracket for two groups:
     *   Semi-final 1: Group A #1 vs Group B #2
     *   Semi-final 2: Group B #1 vs Group A #2
     *   Bronze: losers of SF1/SF2 (participants resolved from results)
     *   Final:  winners of SF1/SF2 (participants resolved from results)
     *
     * When the bracket was already scheduled early, the existing semi-finals
     * are filled in place, keeping their code, time and venue.
     *
     * @return int number of fixtures created or filled
     */
    public function generate(Event $event): int
    {
        if (! $this->leagueComplete($event)) {
            throw new \InvalidArgumentException('The league stage must be fully completed before generating the knockout stage.');
        }

        // A single-group league followed by a double-elimination playoff.
        $doubleElimination = app(DoubleEliminationService::class);
        if ($doubleElimination->exists($event)) {
            $count = $doubleElimination->seed($event);
            $this->forgetPublicCache($event);

            return $count;
        }

        $this->assertNotLeagueFormat($event);

        if ($this->semiFinalsResolved($event)) {
            throw new \InvalidArgumentException('Knockout stage already generated for this event.');
        }

        $pools = $this->assertBracketSupported($event);

        $qualifiers = $pools->mapWithKeys(function ($pool) use ($event) {
            $qualified = $this->leagueTableService->standings($pool)
                ->take($event->qualifiers_per_pool)
                ->pluck('participant_id')
                ->values();

            if ($qualified->count() < $event->qualifiers_per_pool) {
                throw new \InvalidArgumentException("Group {$pool->name} does not have enough participants to qualify.");
            }

            return [$pool->id => $qualified];
        });

        $count = DB::transaction(function () use ($event, $pools, $qualifiers) {
            Event::query()->whereKey($event->id)->lockForUpdate()->first();

            if ($this->semiFinalsResolved($event)) {
                throw new \InvalidArgumentException('Knockout stage already generated for this event.');
            }

            $poolA = $pools->get(0);
            $poolB = $pools->get(1);

            $sf1Home = $qualifiers[$poolA->id]->get(0);
            $sf1Away = $qualifiers[$poolB->id]->get(1);
            $sf2Home = $qualifiers[$poolB->id]->get(0);
            $sf2Away = $qualifiers[$poolA->id]->get(1);

            if (! $this->hasKnockoutStage($event)) {
                return $this->createBracket($event, $sf1Home, $sf1Away, $sf2Home, $sf2Away);
            }

            $semis = $this->semiFinals($event);
            if ($semis->count() < 2) {
                throw new \InvalidArgumentException('The scheduled knockout stage is missing a semi-final. Reset it before generating.');
            }

            $semis[0]->update(['home_participant_id' => $sf1Home, 'away_participant_id' => $sf1Away]);
            $semis[1]->update(['home_participant_id' => $sf2Home, 'away_participant_id' => $sf2Away]);

            Log::info('Scheduled knockout semi-finals filled', ['event_id' => $event->id]);

            return 2;
        });

        $count += app(PlateBracketService::class)->seed($event);

        $this->forgetPublicCache($event);

        return $count;
    }

    /**
     * Labels for knockout sides whose participant is not known yet, e.g.
     * "Group A winner" / "Johan Kumpulan A" or "Winner BC13" / "Pemenang BC13".
     *
     * @return array{home: ?array{name: string, name_ms: string}, away: ?array{name: string, name_ms: string}}
     */
    public function placeholders(Fixture $fixture): array
    {
        $none = ['home' => null, 'away' => null];

        if (! in_array($fixture->stage, self::KNOCKOUT_STAGES, true)
            || ($fixture->home_participant_id && $fixture->away_participant_id)) {
            return $none;
        }

        if (PlateBracketService::isBracketStage($fixture->stage)) {
            return app(PlateBracketService::class)->placeholders($fixture);
        }

        $doubleElimination = app(DoubleEliminationService::class);
        if (DoubleEliminationService::isBracketStage($fixture->stage)
            || ($fixture->stage === self::STAGE_FINAL && $doubleElimination->exists($fixture->event ?? $fixture->event()->first()))) {
            return $doubleElimination->placeholders($fixture);
        }

        $event = $fixture->event ?? $fixture->event()->first();
        if ($event?->isSeededKnockout()) {
            return $this->seededPlaceholders($fixture, $event);
        }

        $context = $this->bracketContext($fixture->event_id);
        if ($context === null) {
            return $none;
        }

        [$poolA, $poolB, $semis] = $context;

        $group = fn (string $pool, bool $winner) => [
            'name' => $pool.' '.($winner ? 'winner' : 'runner-up'),
            'name_ms' => ($winner ? 'Johan ' : 'Naib Johan ').preg_replace('/^Group\b/i', 'Kumpulan', $pool),
        ];
        $fromSemi = fn (?string $code, bool $winner) => $code === null ? null : [
            'name' => ($winner ? 'Winner ' : 'Loser ').$code,
            'name_ms' => ($winner ? 'Pemenang ' : 'Kalah ').$code,
        ];

        $semiIndex = $semis->search(fn (?Fixture $semi) => $semi?->id === $fixture->id);

        $labels = match (true) {
            $fixture->stage === self::STAGE_SEMI_FINAL && $semiIndex === 0 => [$group($poolA, true), $group($poolB, false)],
            $fixture->stage === self::STAGE_SEMI_FINAL && $semiIndex === 1 => [$group($poolB, true), $group($poolA, false)],
            $fixture->stage === self::STAGE_FINAL => [$fromSemi($semis[0]?->display_code, true), $fromSemi($semis[1]?->display_code, true)],
            $fixture->stage === self::STAGE_BRONZE => [$fromSemi($semis[0]?->display_code, false), $fromSemi($semis[1]?->display_code, false)],
            default => [null, null],
        };

        return [
            'home' => $fixture->home_participant_id ? null : $labels[0],
            'away' => $fixture->away_participant_id ? null : $labels[1],
        ];
    }

    /**
     * "Winner QF1-code" for a semi-final side, "Winner/Loser SF-code" for the
     * final and 3rd place match of a seeded bracket.
     *
     * @return array{home: ?array{name: string, name_ms: string}, away: ?array{name: string, name_ms: string}}
     */
    private function seededPlaceholders(Fixture $fixture, Event $event): array
    {
        $byStage = fn (string $stage) => Fixture::query()->where('event_id', $event->id)->where('stage', $stage)->get()
            ->each->setRelation('event', $event)
            ->keyBy('round');
        $from = fn (?Fixture $source, bool $winner) => $source === null ? null : [
            'name' => ($winner ? 'Winner ' : 'Loser ').$source->display_code,
            'name_ms' => ($winner ? 'Pemenang ' : 'Kalah ').$source->display_code,
        ];

        $labels = [null, null];
        if ($fixture->stage === self::STAGE_SEMI_FINAL) {
            $quarters = $byStage(self::STAGE_QUARTER_FINAL);
            $first = $fixture->round === 1 ? 1 : 3;
            $labels = [$from($quarters->get($first), true), $from($quarters->get($first + 1), true)];
        } elseif (in_array($fixture->stage, [self::STAGE_FINAL, self::STAGE_BRONZE], true)) {
            $semis = $byStage(self::STAGE_SEMI_FINAL);
            $winner = $fixture->stage === self::STAGE_FINAL;
            $labels = [$from($semis->get(1), $winner), $from($semis->get(2), $winner)];
        }

        return [
            'home' => $fixture->home_participant_id ? null : $labels[0],
            'away' => $fixture->away_participant_id ? null : $labels[1],
        ];
    }

    /** @var array<string, array{0: string, 1: string, 2: Collection<int, Fixture>}|null> */
    private array $bracketContexts = [];

    /** @return array{0: string, 1: string, 2: Collection<int, Fixture>}|null */
    private function bracketContext(string $eventId): ?array
    {
        if (! array_key_exists($eventId, $this->bracketContexts)) {
            $event = Event::query()->with(['sport:id,name', 'sportCategory:id,name'])->find($eventId);
            $pools = $event?->pools()->orderBy('sort_order')->pluck('name');
            $semis = $event ? $this->semiFinals($event)->each->setRelation('event', $event)->values() : collect();

            $this->bracketContexts[$eventId] = ($pools && $pools->count() >= 2)
                ? [(string) $pools[0], (string) $pools[1], collect([$semis->get(0), $semis->get(1)])]
                : null;
        }

        return $this->bracketContexts[$eventId];
    }

    /** @return Collection<int, Fixture> */
    private function semiFinals(Event $event): Collection
    {
        return Fixture::query()
            ->where('event_id', $event->id)
            ->where('stage', self::STAGE_SEMI_FINAL)
            ->orderBy('round')
            ->orderBy('match_number')
            ->get();
    }

    /** @return Collection<int, Pool> */
    private function assertNotLeagueFormat(Event $event): void
    {
        if ($event->format === self::FORMAT_LEAGUE) {
            throw new \InvalidArgumentException('This event is a league (round robin): it has no knockout stage.');
        }
    }

    private function assertBracketSupported(Event $event): Collection
    {
        $pools = $event->pools()->orderBy('sort_order')->get();

        if ($pools->count() < 2) {
            throw new \InvalidArgumentException('Knockout stage requires at least 2 groups.');
        }

        return $pools;
    }

    private function createBracket(Event $event, ?string $sf1Home, ?string $sf1Away, ?string $sf2Home, ?string $sf2Away): int
    {
        Fixture::parkTrashed($event->id);
        $matchNumber = ((int) Fixture::query()->where('event_id', $event->id)->max('match_number')) + 1;

        $fixtures = [];
        foreach ([
            ['stage' => self::STAGE_SEMI_FINAL, 'round' => 1, 'home' => $sf1Home, 'away' => $sf1Away],
            ['stage' => self::STAGE_SEMI_FINAL, 'round' => 2, 'home' => $sf2Home, 'away' => $sf2Away],
            ['stage' => self::STAGE_BRONZE, 'round' => 3, 'home' => null, 'away' => null],
            ['stage' => self::STAGE_FINAL, 'round' => 4, 'home' => null, 'away' => null],
        ] as $fixture) {
            $fixtures[] = [
                'id' => (string) Str::uuid(),
                'organization_id' => $event->organization_id,
                'event_id' => $event->id,
                'pool_id' => null,
                'stage' => $fixture['stage'],
                'round' => $fixture['round'],
                'match_number' => $matchNumber++,
                'home_participant_id' => $fixture['home'],
                'away_participant_id' => $fixture['away'],
                'status' => 'scheduled',
            ];
        }

        Fixture::insert($fixtures);

        Log::info('Knockout stage created', ['event_id' => $event->id, 'fixtures' => count($fixtures)]);

        return count($fixtures);
    }

    private function forgetPublicCache(Event $event): void
    {
        if ($event->organization_id) {
            app(PublicPortalService::class)->forgetForOrganization($event->organization_id);
        }
    }

    /**
     * Resolve Bronze and Final participants from completed semi-final results.
     * Each side is filled as soon as its semi-final has a winner:
     *   SF1 winner -> Final home, SF1 loser -> Bronze home
     *   SF2 winner -> Final away, SF2 loser -> Bronze away
     */
    public function syncBracket(Event $event): void
    {
        $plate = app(PlateBracketService::class);
        if ($plate->exists($event)) {
            $plate->sync($event);
        }

        $doubleElimination = app(DoubleEliminationService::class);
        if ($doubleElimination->exists($event)) {
            $doubleElimination->sync($event);

            return;
        }

        $this->syncQuarterFinals($event);

        $semis = $event->matches()
            ->where('stage', self::STAGE_SEMI_FINAL)
            ->with('result')
            ->orderBy('round')
            ->get();

        if ($semis->count() < 2) {
            return;
        }

        $updates = [];
        foreach ($semis as $semi) {
            $result = $semi->result;

            if (! $result || ! $result->winner_participant_id) {
                continue;
            }

            $winner = $result->winner_participant_id;
            $loser = $winner === $semi->home_participant_id ? $semi->away_participant_id : $semi->home_participant_id;

            if ($semi->round === 1) {
                $updates['final']['home_participant_id'] = $winner;
                $updates['bronze']['home_participant_id'] = $loser;
            } else {
                $updates['final']['away_participant_id'] = $winner;
                $updates['bronze']['away_participant_id'] = $loser;
            }
        }

        if ($updates === []) {
            return;
        }

        DB::transaction(function () use ($event, $updates) {
            $event->matches()->where('stage', self::STAGE_FINAL)->update($updates['final'] ?? []);
            $event->matches()->where('stage', self::STAGE_BRONZE)->update($updates['bronze'] ?? []);
        });

        Log::info('Knockout bracket synced', ['event_id' => $event->id]);
    }

    /**
     * Fill the semi-finals from quarter-final winners (seeded bracket):
     *   QF1 winner -> SF1 home, QF2 winner -> SF1 away
     *   QF3 winner -> SF2 home, QF4 winner -> SF2 away
     */
    private function syncQuarterFinals(Event $event): void
    {
        $quarters = $event->matches()
            ->where('stage', self::STAGE_QUARTER_FINAL)
            ->with('result')
            ->get()
            ->keyBy('round');

        if ($quarters->isEmpty()) {
            return;
        }

        $updates = [];
        foreach ([1 => [1, 'home_participant_id'], 2 => [1, 'away_participant_id'], 3 => [2, 'home_participant_id'], 4 => [2, 'away_participant_id']] as $round => [$semiRound, $side]) {
            $winner = $quarters->get($round)?->result?->winner_participant_id;
            if ($winner) {
                $updates[$semiRound][$side] = $winner;
            }
        }

        foreach ($updates as $semiRound => $sides) {
            $event->matches()->where('stage', self::STAGE_SEMI_FINAL)->where('round', $semiRound)->update($sides);
        }
    }

    /**
     * Knockout fixtures in display order (quarter-finals, semi-finals, bronze,
     * final), then the Plate in the same order.
     */
    public function fixtures(Event $event): Collection
    {
        return $event->matches()
            ->with(['homeParticipant', 'awayParticipant', 'result'])
            ->whereIn('stage', self::KNOCKOUT_STAGES)
            ->orderByRaw("CASE WHEN stage = 'quarter_final' THEN 0 WHEN stage LIKE 'plate%' THEN 2 ELSE 1 END")
            ->orderBy('round')
            ->orderBy('match_number')
            ->get();
    }
}
