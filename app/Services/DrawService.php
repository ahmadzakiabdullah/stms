<?php

namespace App\Services;

use App\Models\DrawVersion;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Fixture;
use App\Models\Pool;
use App\Support\MatchCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DrawService
{
    /**
     * Phase 1 of the draw: randomly assign confirmed participants into groups.
     * Deletes any previous pools/fixtures, creates new pools based on event
     * pool_size and confirmed participant count, then shuffles participants
     * into the pools. Fixtures are NOT generated — call generateFixtures().
     */
    public function drawGroups(Event $event): array
    {
        return $this->afterPublicChange($event, fn () => DB::transaction(function () use ($event) {
            // Serialize draw/reset/move operations for this event. The event row
            // is the stable lock target even when two requests start together.
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $confirmedParticipants = EventParticipant::where('event_id', $event->id)
                ->where('status', 'confirmed')
                ->with('participant')
                ->get();

            if ($confirmedParticipants->count() < 2) {
                throw new \InvalidArgumentException('Need at least 2 confirmed participants to draw.');
            }

            // Hard-delete previous fixtures (and their results via cascade) so
            // match numbers restart cleanly at 1 on every re-draw.
            Fixture::where('event_id', $event->id)->forceDelete();
            EventParticipant::where('event_id', $event->id)->update(['pool_id' => null]);
            Pool::where('event_id', $event->id)->forceDelete();

            $orgId = $event->organization_id ?? Auth::user()?->organization_id;
            $poolSize = $event->pool_size ?? 4;
            $total = $confirmedParticipants->count();

            $numPools = max(1, (int) ceil($total / $poolSize));

            $pools = [];
            $poolLetters = range('A', 'Z');
            for ($i = 0; $i < $numPools; $i++) {
                $pools[] = Pool::create([
                    'organization_id' => $orgId,
                    'event_id' => $event->id,
                    'name' => 'Group '.($poolLetters[$i] ?? ($i + 1)),
                    'sort_order' => $i,
                ]);
            }

            $seed = (string) Str::uuid();
            $shuffled = $confirmedParticipants
                ->sortBy(fn (EventParticipant $participant) => hash('sha256', $seed.$participant->id))
                ->values();
            $poolIndex = 0;
            $poolPositions = array_fill(0, $numPools, 0);
            foreach ($shuffled as $ep) {
                $poolPositions[$poolIndex]++;
                $ep->update([
                    'pool_id' => $pools[$poolIndex]->id,
                    'seed_number' => $poolPositions[$poolIndex],
                ]);
                $poolIndex = ($poolIndex + 1) % $numPools;
            }

            Log::info('Draw groups created', [
                'event_id' => $event->id,
                'pools' => $numPools,
                'participants' => $total,
            ]);

            $this->recordSnapshot($event, 'drawn', $seed);

            return [
                'pools' => $numPools,
                'participants' => $total,
                'seed' => $seed,
            ];
        }));
    }

    /**
     * Phase 2 of the draw: generate round-robin fixtures for every existing
     * pool and renumber them so match numbers run continuously from 1.
     */
    public function generateFixtures(Event $event): array
    {
        return $this->afterPublicChange($event, fn () => DB::transaction(function () use ($event) {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $pools = $event->pools()->orderBy('sort_order')->get();

            if ($pools->isEmpty()) {
                throw new \InvalidArgumentException('Cannot generate fixtures: no draw has been performed yet.');
            }

            // A retried/duplicate request must be a no-op once fixtures exist.
            if (Fixture::where('event_id', $event->id)->exists()) {
                return [
                    'pools' => $pools->count(),
                    'fixtures' => 0,
                ];
            }

            $fixturesCreated = 0;
            foreach ($pools as $pool) {
                $fixturesCreated += $this->generateRoundRobinFixtures($event, $pool);
            }

            if ($fixturesCreated > 0) {
                $this->renumberEventFixtures($event);
            }

            Log::info('Fixtures generated', [
                'event_id' => $event->id,
                'pools' => $pools->count(),
                'fixtures' => $fixturesCreated,
            ]);

            $this->recordSnapshot($event, 'fixtures_generated');

            return [
                'pools' => $pools->count(),
                'fixtures' => $fixturesCreated,
            ];
        }));
    }

    /**
     * Remove all pools and fixtures for an event so it can be drawn again.
     */
    public function resetDraw(Event $event): void
    {
        $this->afterPublicChange($event, fn () => DB::transaction(function () use ($event) {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $this->recordSnapshot($event, 'before_reset');
            Fixture::where('event_id', $event->id)->forceDelete();
            EventParticipant::where('event_id', $event->id)->update(['pool_id' => null]);
            Pool::where('event_id', $event->id)->delete();
        }));
    }

    /**
     * Perform a full draw in one step (groups + fixtures).
     * Kept for backward compatibility (used by tests).
     */
    public function drawAndGenerateFixtures(Event $event): array
    {
        $groups = $this->drawGroups($event);
        $fixtures = $this->generateFixtures($event);

        return [
            'pools' => $groups['pools'],
            'participants' => $groups['participants'],
            'fixtures' => $fixtures['fixtures'],
        ];
    }

    /**
     * Generate round-robin fixtures within a pool.
     * Uses Circle Method algorithm to ensure every participant plays every other participant once.
     */
    public function generateRoundRobinFixtures(Event $event, Pool $pool): int
    {
        $participantIds = EventParticipant::where('pool_id', $pool->id)
            ->where('status', 'confirmed')
            ->orderByRaw('CASE WHEN seed_number IS NULL THEN 1 ELSE 0 END')
            ->orderBy('seed_number')
            ->orderBy('created_at')
            ->pluck('participant_id')
            ->toArray();

        if (count($participantIds) < 2) {
            return 0;
        }

        Fixture::parkTrashed($event->id);
        $existingCount = Fixture::where('event_id', $event->id)->max('match_number') ?? 0;
        $orgId = $event->organization_id ?? Auth::user()->organization_id;
        $fixtures = [];
        $roundNumber = 1;

        $teams = $participantIds;
        $numTeams = count($teams);

        $hasBye = false;
        if ($numTeams % 2 !== 0) {
            $teams[] = null;
            $numTeams++;
            $hasBye = true;
        }

        $numRounds = $numTeams - 1;
        $half = $numTeams / 2;

        for ($round = 0; $round < $numRounds; $round++) {
            for ($match = 0; $match < $half; $match++) {
                $home = $teams[$match];
                $away = $teams[$numTeams - 1 - $match];

                if ($home === null || $away === null) {
                    continue;
                }

                $existingCount++;
                $fixtures[] = [
                    'id' => (string) Str::uuid(),
                    'organization_id' => $orgId,
                    'event_id' => $event->id,
                    'pool_id' => $pool->id,
                    'round' => $roundNumber,
                    'match_number' => $existingCount,
                    'home_participant_id' => $home,
                    'away_participant_id' => $away,
                    'status' => 'scheduled',
                ];
            }
            $roundNumber++;

            $first = $teams[0];
            $rest = array_slice($teams, 1);
            $last = array_pop($rest);
            array_unshift($rest, $last);
            $teams = array_merge([$first], $rest);
        }

        Fixture::insert($fixtures);

        return count($fixtures);
    }

    /**
     * Renumber all fixtures of an event so match numbers run continuously
     * from 1 to the last match, ordered by stage (group → semi-final →
     * bronze → final), then round, pool order and match number. Group
     * rounds are interleaved (A R1, B R1, A R2, B R2, ...) so every group
     * progresses together and teams rest between their matches.
     * Prevents gaps after fixtures are regenerated for individual pools.
     */
    public function renumberEventFixtures(Event $event): int
    {
        $stageOrder = [
            'group' => 1, 'semi_final' => 2, 'bronze' => 3,
            'upper_r1' => 2, 'lower_r1' => 3, 'upper_final' => 3, 'lower_final' => 4,
            'final' => 5,
            'plate_semi_final' => 2, 'plate_bronze' => 3, 'plate_final' => 4,
        ];
        Fixture::parkTrashed($event->id);

        $table = (new Fixture)->getTable();
        $fixtures = Fixture::where($table.'.event_id', $event->id)
            ->leftJoin('pools', 'pools.id', '=', $table.'.pool_id')
            ->select($table.'.*', 'pools.sort_order as pools_sort_order')
            ->get();

        // Collection::sortBy([...]) treats each closure as a two-argument
        // comparator, so build one explicit comparator over the sort key.
        $sortKey = fn ($fixture) => [
            $stageOrder[$fixture->stage ?? 'group'] ?? 0,
            $fixture->round ?? 0,
            $fixture->pools_sort_order ?? PHP_INT_MAX,
            $fixture->match_number ?? 0,
        ];
        $fixtures = $fixtures
            ->sort(fn ($a, $b) => $sortKey($a) <=> $sortKey($b))
            ->values();

        $ids = $fixtures->pluck('id')->all();
        if ($ids === []) {
            return 0;
        }

        // Temporarily park all match numbers out of sequence using a large
        // positive offset (never a negative, since match_number is UNSIGNED in
        // MySQL), keeping the (event_id, match_number) unique constraint intact.
        Fixture::whereIn('id', $ids)->update(['match_number' => DB::raw('match_number + 1000000000')]);

        $number = 1;
        foreach ($fixtures as $fixture) {
            Fixture::where('id', $fixture->id)->update(['match_number' => $number++]);
        }

        return $number - 1;
    }

    /**
     * Renumber an event's existing fixtures into the current match order
     * without touching groups or pairings. Only allowed before any match
     * has started, so printed match sheets and results never shift.
     */
    public function resequenceFixtures(Event $event): int
    {
        return $this->afterPublicChange($event, fn () => DB::transaction(function () use ($event) {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if (Fixture::where('event_id', $event->id)->whereIn('status', ['in_progress', 'completed'])->exists()) {
                throw new \InvalidArgumentException('Cannot renumber fixtures after a match has started.');
            }

            $codeClashes = MatchCode::duplicates($event);
            $renumbered = $this->withFriendlyUniqueErrors(fn () => $this->renumberEventFixtures($event));
            $this->assertNoNewCodeClashes($event, $codeClashes);
            if ($renumbered > 0) {
                $this->recordSnapshot($event, 'fixtures_renumbered');
            }

            return $renumbered;
        }));
    }

    /** Reorder an event's fixtures and assign consecutive match numbers. */
    public function reorderFixtures(Event $event, array $orderedIds): int
    {
        return $this->afterPublicChange($event, fn () => DB::transaction(function () use ($event, $orderedIds) {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if (Fixture::where('event_id', $event->id)->whereIn('status', ['in_progress', 'completed'])->exists()) {
                throw new \InvalidArgumentException('Cannot reorder fixtures after a match has started.');
            }

            $fixtures = Fixture::where('event_id', $event->id)->lockForUpdate()->get(['id', 'match_number']);
            $orderedIds = array_values($orderedIds);
            $fixtureIds = $fixtures->pluck('id')->all();
            if (count($orderedIds) !== count(array_unique($orderedIds))
                || count($orderedIds) !== count($fixtureIds)
                || array_diff($orderedIds, $fixtureIds) !== []) {
                throw new \InvalidArgumentException('The fixture list changed. Reload the page and try again.');
            }

            if ($orderedIds === []) {
                return 0;
            }

            $this->recordSnapshot($event, 'before_fixtures_reordered');
            $codeClashes = MatchCode::duplicates($event);

            $this->withFriendlyUniqueErrors(function () use ($event, $orderedIds) {
                Fixture::parkTrashed($event->id);

                Fixture::where('event_id', $event->id)
                    ->whereIn('id', $orderedIds)
                    ->update(['match_number' => DB::raw('match_number + 1000000000')]);

                foreach ($orderedIds as $index => $id) {
                    Fixture::where('event_id', $event->id)->whereKey($id)->update(['match_number' => $index + 1]);
                }
            });
            $this->assertNoNewCodeClashes($event, $codeClashes);

            $this->recordSnapshot($event, 'fixtures_reordered');

            return count($orderedIds);
        }));
    }

    /**
     * Move a participant while all fixtures are still scheduled.
     *
     * Existing group fixtures are regenerated atomically because their pairings
     * are no longer valid after a pool or seed change. Once any match has
     * started, the draw becomes immutable.
     */
    public function moveParticipantToPool(Event $event, string $eventParticipantId, string $targetPoolId, ?int $seedNumber = null): bool
    {
        return $this->afterPublicChange($event, fn () => DB::transaction(function () use ($event, $eventParticipantId, $targetPoolId, $seedNumber) {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if (Fixture::where('event_id', $event->id)->whereIn('status', ['in_progress', 'completed'])->exists()) {
                throw new \InvalidArgumentException('Cannot modify pools after a match has started.');
            }

            $hadFixtures = Fixture::where('event_id', $event->id)->exists();

            $ep = EventParticipant::where('id', $eventParticipantId)
                ->where('event_id', $event->id)
                ->firstOrFail();

            $sourcePoolId = $ep->pool_id;

            if ($sourcePoolId === $targetPoolId) {
                if ($seedNumber !== null) {
                    $ep->update(['seed_number' => $seedNumber]);
                }

                if ($seedNumber === null) {
                    return false;
                }
            } else {
                $targetPool = Pool::where('id', $targetPoolId)
                    ->where('event_id', $event->id)
                    ->firstOrFail();

                if ($seedNumber === null) {
                    $usedSeeds = EventParticipant::where('event_id', $event->id)
                        ->where('pool_id', $targetPool->id)
                        ->where('id', '!=', $ep->id)
                        ->whereNotNull('seed_number')
                        ->pluck('seed_number')
                        ->all();

                    $seedNumber = 1;
                    while (in_array($seedNumber, $usedSeeds, true)) {
                        $seedNumber++;
                    }
                }

                $ep->update(['pool_id' => $targetPool->id, 'seed_number' => $seedNumber]);
            }

            if ($hadFixtures) {
                // Keep an early-scheduled knockout stage (code, time, venue);
                // only the group fixtures depend on the pool membership.
                Fixture::where('event_id', $event->id)
                    ->where(fn ($query) => $query->whereNull('stage')->orWhereNotIn('stage', KnockoutStageService::KNOCKOUT_STAGES))
                    ->forceDelete();

                $fixturesCreated = 0;
                foreach ($event->pools()->orderBy('sort_order')->get() as $pool) {
                    $fixturesCreated += $this->generateRoundRobinFixtures($event, $pool);
                }

                if ($fixturesCreated > 0) {
                    $this->renumberEventFixtures($event);
                }
            }

            $this->recordSnapshot($event, 'participant_moved');

            return $hadFixtures;
        }));
    }

    /**
     * Set group positions (A1, A2, ...) in one step from an ordered list of
     * registration IDs. The list must contain exactly the pool's current
     * members. Positions are rewritten 1..n atomically, so reordering never
     * collides with an existing position. Only allowed before fixtures exist,
     * so schedule details (time, venue) entered on fixtures are never lost.
     *
     * @param  array<int, string>  $orderedIds
     */
    public function reorderPool(Event $event, Pool $pool, array $orderedIds): void
    {
        $this->afterPublicChange($event, fn () => DB::transaction(function () use ($event, $pool, $orderedIds) {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if (Fixture::where('event_id', $event->id)->exists()) {
                throw new \InvalidArgumentException('Group order can only be changed before fixtures are created. Reset fixtures first.');
            }

            if ($pool->event_id !== $event->id) {
                throw new \InvalidArgumentException('Group does not belong to this event.');
            }

            $memberIds = EventParticipant::where('event_id', $event->id)
                ->where('pool_id', $pool->id)
                ->pluck('id')
                ->all();

            $orderedIds = array_values($orderedIds);
            if (count($orderedIds) !== count(array_unique($orderedIds))
                || count($orderedIds) !== count($memberIds)
                || array_diff($orderedIds, $memberIds) !== []) {
                throw new \InvalidArgumentException('The group changed while you were reordering. Reload the page and try again.');
            }

            foreach ($orderedIds as $index => $id) {
                EventParticipant::whereKey($id)->update(['seed_number' => $index + 1]);
            }

            $this->recordSnapshot($event, 'pool_reordered');
        }));
    }

    public function rollback(Event $event, DrawVersion $version): void
    {
        if ($version->event_id !== $event->id || $version->organization_id !== $event->organization_id) {
            throw new \InvalidArgumentException('The selected draw version does not belong to this event.');
        }

        if (Fixture::where('event_id', $event->id)->whereIn('status', ['in_progress', 'completed'])->exists()) {
            throw new \InvalidArgumentException('Cannot roll back the draw after a match has started.');
        }

        $this->afterPublicChange($event, fn () => DB::transaction(function () use ($event, $version) {
            $this->recordSnapshot($event, 'before_rollback');
            Fixture::where('event_id', $event->id)->forceDelete();
            Fixture::parkTrashed($event->id);
            EventParticipant::where('event_id', $event->id)->update(['pool_id' => null]);
            Pool::where('event_id', $event->id)->delete();

            $poolMap = [];
            foreach ($version->snapshot['pools'] ?? [] as $poolData) {
                $pool = Pool::create([
                    'organization_id' => $event->organization_id,
                    'event_id' => $event->id,
                    'name' => $poolData['name'],
                    'sort_order' => $poolData['sort_order'],
                ]);
                $poolMap[$poolData['id']] = $pool->id;

                EventParticipant::where('event_id', $event->id)
                    ->whereIn('participant_id', $poolData['participant_ids'] ?? [])
                    ->update(['pool_id' => $pool->id]);
            }

            foreach ($version->snapshot['fixtures'] ?? [] as $fixture) {
                Fixture::create([
                    'organization_id' => $event->organization_id,
                    'event_id' => $event->id,
                    'pool_id' => $poolMap[$fixture['pool_id']] ?? null,
                    'stage' => $fixture['stage'],
                    'round' => $fixture['round'],
                    'match_number' => $fixture['match_number'],
                    'match_code' => $fixture['match_code'] ?? null,
                    'home_participant_id' => $fixture['home_participant_id'],
                    'away_participant_id' => $fixture['away_participant_id'],
                    'venue' => $fixture['venue'],
                    'venue_unit' => $fixture['venue_unit'] ?? null,
                    'scheduled_at' => $fixture['scheduled_at'],
                    'status' => $fixture['status'],
                    'notes' => $fixture['notes'],
                ]);
            }

            $this->recordSnapshot($event, 'rollback', $version->seed);
        }));
    }

    /**
     * Renumbering keeps custom match codes, so a shifted default code may
     * now equal a kept custom code. Reject orders that create a new clash
     * (existing clashes never block a reorder).
     *
     * @param  array<int, string>  $before
     */
    private function assertNoNewCodeClashes(Event $event, array $before): void
    {
        $new = array_values(array_diff(MatchCode::duplicates($event), $before));
        if ($new !== []) {
            throw new \InvalidArgumentException('This order would give two matches the same code ('
                .mb_strtoupper(implode(', ', $new)).'). Change the custom match code first.');
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function withFriendlyUniqueErrors(callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException) {
            throw new \InvalidArgumentException('The match order could not be saved because a match number or code is already in use. Reload the page and try again.');
        }
    }

    /**
     * Run a write that changes public fixtures/pools, then drop the cached
     * public pages so the new order or draw is visible immediately.
     *
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function afterPublicChange(Event $event, callable $write): mixed
    {
        $result = $write();

        if ($event->organization_id) {
            app(PublicPortalService::class)->forgetForOrganization($event->organization_id);
        }

        return $result;
    }

    private function recordSnapshot(Event $event, string $action, ?string $seed = null): DrawVersion
    {
        $pools = Pool::where('event_id', $event->id)->orderBy('sort_order')->get()
            ->map(fn (Pool $pool) => [
                'id' => $pool->id,
                'name' => $pool->name,
                'sort_order' => $pool->sort_order,
                'participant_ids' => EventParticipant::where('event_id', $event->id)
                    ->where('pool_id', $pool->id)->pluck('participant_id')->all(),
            ])->all();

        $fixtures = Fixture::where('event_id', $event->id)->orderBy('match_number')->get()
            ->map(fn (Fixture $fixture) => $fixture->only([
                'pool_id', 'stage', 'round', 'match_number', 'match_code', 'home_participant_id',
                'away_participant_id', 'venue', 'venue_unit', 'scheduled_at', 'status', 'notes',
            ]))->all();

        $nextVersion = ((int) DrawVersion::where('event_id', $event->id)->max('version')) + 1;

        return DrawVersion::create([
            'organization_id' => $event->organization_id,
            'event_id' => $event->id,
            'actor_id' => Auth::id(),
            'version' => $nextVersion,
            'action' => $action,
            'seed' => $seed,
            'snapshot' => ['pools' => $pools, 'fixtures' => $fixtures],
        ]);
    }
}
