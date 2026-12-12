<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\EventPerformance;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Results of timed events: one recorded performance (e.g. a race time in
 * milliseconds) per confirmed participant, ranked by value. Ranks are always
 * computed, never stored, so a corrected time re-ranks everyone.
 */
class PerformanceService
{
    /**
     * One row per confirmed participant, with its performance and rank.
     *
     * @return Collection<int, array{participant_id: string, participant: array{id: string, name: string, name_ms: ?string}, value: ?int, status: string, notes: ?string, rank: ?int, tie_decided: bool}>
     */
    public function sheet(Event $event): Collection
    {
        $performances = EventPerformance::query()
            ->where('event_id', $event->id)
            ->get()
            ->keyBy('participant_id');

        $rows = EventParticipant::query()
            ->where('event_id', $event->id)
            ->where('status', EventParticipant::STATUS_CONFIRMED)
            ->with('participant:id,name,name_ms')
            ->get()
            ->filter(fn (EventParticipant $entry) => $entry->participant !== null)
            ->map(function (EventParticipant $entry) use ($performances): array {
                $performance = $performances->get($entry->participant_id);

                return [
                    'participant_id' => $entry->participant_id,
                    'participant' => $entry->participant->only(['id', 'name', 'name_ms']),
                    'value' => $performance?->value,
                    'status' => $performance?->status ?? EventPerformance::STATUS_OK,
                    'notes' => $performance?->notes,
                ];
            });

        return self::rank($rows, $event->performanceOrder(), $event->performance_tie_order ?? []);
    }

    /**
     * Rank rows by value. Equal values share a rank (1, 2, 2, 4), unless the
     * organisers decided the tie: teams in $tieOrder (participant ids, best
     * first) are placed in that order among the teams level with them, ahead
     * of any they left out. Rows that did not finish, did not start, were
     * disqualified or have no value yet get no rank and are listed last.
     *
     * @param  Collection<int, array{participant_id?: string, value: ?int, status: string}>  $rows
     * @param  list<string>  $tieOrder
     */
    public static function rank(Collection $rows, string $order = 'asc', array $tieOrder = []): Collection
    {
        $decided = array_flip(array_values($tieOrder));
        $position = fn (array $row): int => $decided[$row['participant_id'] ?? ''] ?? PHP_INT_MAX;

        $ranked = $rows->filter(fn (array $row) => self::isRankable($row))
            ->sort(fn (array $a, array $b) => ($order === 'desc' ? $b['value'] <=> $a['value'] : $a['value'] <=> $b['value']) ?: $position($a) <=> $position($b))
            ->values();

        $level = $ranked->countBy('value');
        $previous = null;
        $ranked = $ranked->map(function (array $row, int $index) use (&$previous, $position, $level): array {
            $shares = $previous !== null && $previous['value'] === $row['value'] && $position($previous) === $position($row);
            $row['rank'] = $shares ? $previous['rank'] : $index + 1;
            $row['tie_decided'] = $level[$row['value']] > 1 && $position($row) !== PHP_INT_MAX;
            $previous = $row;

            return $row;
        });

        $statusOrder = array_flip(EventPerformance::STATUSES);
        $unranked = $rows->reject(fn (array $row) => self::isRankable($row))
            ->sortBy(fn (array $row) => [$row['value'] === null && $row['status'] === EventPerformance::STATUS_OK ? 0 : 1, $statusOrder[$row['status']] ?? 9])
            ->map(fn (array $row) => [...$row, 'rank' => null, 'tie_decided' => false])
            ->values();

        return $ranked->concat($unranked)->values();
    }

    /**
     * Save the recorded performances of an event. Rows left empty are removed.
     *
     * @param  array<int, array{participant_id: string, value?: ?int, status?: ?string, notes?: ?string}>  $rows
     */
    public function save(Event $event, array $rows): void
    {
        DB::transaction(function () use ($event, $rows): void {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $this->assertTimed($event);

            if ($event->performancesApproved()) {
                throw ValidationException::withMessages([
                    'rows' => ['These results are official. Withdraw the approval before changing them.'],
                ]);
            }

            $confirmed = EventParticipant::query()
                ->where('event_id', $event->id)
                ->where('status', EventParticipant::STATUS_CONFIRMED)
                ->pluck('participant_id')
                ->all();

            foreach ($rows as $index => $row) {
                $participantId = $row['participant_id'];
                if (! in_array($participantId, $confirmed, true)) {
                    throw ValidationException::withMessages([
                        "rows.$index.participant_id" => ['This participant is not confirmed for the event.'],
                    ]);
                }

                $status = $row['status'] ?? EventPerformance::STATUS_OK;
                $value = $status === EventPerformance::STATUS_OK ? ($row['value'] ?? null) : null;
                $notes = filled($row['notes'] ?? null) ? trim($row['notes']) : null;

                $existing = EventPerformance::query()
                    ->where('event_id', $event->id)
                    ->where('participant_id', $participantId)
                    ->first();

                if ($status === EventPerformance::STATUS_OK && $value === null && $notes === null) {
                    $existing?->delete();

                    continue;
                }

                $attributes = ['value' => $value, 'status' => $status, 'notes' => $notes];
                if ($existing) {
                    $existing->update($attributes);
                } else {
                    EventPerformance::query()->create([
                        ...$attributes,
                        'organization_id' => $event->organization_id,
                        'event_id' => $event->id,
                        'participant_id' => $participantId,
                    ]);
                }
            }
        });

        $this->forgetPublicCache($event);
    }

    /**
     * Save the top four of each race of a place-count event (e.g. indoor
     * rowing) or a race-points event (e.g. kayak), and work out every
     * confirmed participant's place counts or points from them. With no
     * places filled in, the values are left as they are, so place counts can
     * still be typed in by hand.
     *
     * @param  array<int, array{name: string, places: array<int, ?string>, points?: ?array<int, ?int>, tiebreak?: ?bool}>  $races
     */
    public function saveRaceResults(Event $event, array $races): void
    {
        DB::transaction(function () use ($event, $races): void {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            if (! $event->usesRaceResults()) {
                throw ValidationException::withMessages([
                    'races' => ['Results by race are only kept for place-count and race-points events.'],
                ]);
            }

            $racePoints = $event->isRacePoints();
            if ($racePoints && collect($races)->filter(fn (array $race) => (bool) ($race['tiebreak'] ?? false))->count() > 1) {
                throw ValidationException::withMessages([
                    'races' => ['Only one race can break a tie.'],
                ]);
            }

            if ($event->performancesApproved()) {
                throw ValidationException::withMessages([
                    'races' => ['These results are official. Withdraw the approval before changing them.'],
                ]);
            }

            $confirmed = EventParticipant::query()
                ->where('event_id', $event->id)
                ->where('status', EventParticipant::STATUS_CONFIRMED)
                ->pluck('participant_id')
                ->all();

            $normalised = [];
            foreach (array_values($races) as $index => $race) {
                $places = array_map(fn ($id) => filled($id) ? $id : null, array_values($race['places']));
                $filled = array_values(array_filter($places));

                foreach ($filled as $participantId) {
                    if (! in_array($participantId, $confirmed, true)) {
                        throw ValidationException::withMessages([
                            "races.$index.places" => ['This participant is not confirmed for the event.'],
                        ]);
                    }
                }

                if (count($filled) !== count(array_unique($filled))) {
                    throw ValidationException::withMessages([
                        "races.$index.places" => ['A participant can only take one place in a race.'],
                    ]);
                }

                // The lane draw of the heats, kept as drawn (empty lanes included).
                $lanes = array_map(fn ($id) => filled($id) ? $id : null, array_pad(array_values($race['lanes'] ?? []), Event::RACE_LANES, null));
                $drawn = array_values(array_filter($lanes));
                if (array_diff($drawn, $confirmed) !== []) {
                    throw ValidationException::withMessages([
                        "races.$index.lanes" => ['This participant is not confirmed for the event.'],
                    ]);
                }
                if (count($drawn) !== count(array_unique($drawn))) {
                    throw ValidationException::withMessages([
                        "races.$index.lanes" => ['A participant can only have one lane in a race.'],
                    ]);
                }

                $normalised[] = ['name' => trim($race['name']), 'places' => $places, ...($drawn !== [] ? ['lanes' => $lanes] : []), ...($racePoints ? [
                    'points' => array_map(fn ($points) => (int) ($points ?? 0), array_pad(array_values($race['points'] ?? []), Event::PLACINGS_PLACES, 0)),
                    'tiebreak' => (bool) ($race['tiebreak'] ?? false),
                ] : [])];
            }

            $event->forceFill(['race_results' => $normalised === [] ? null : $normalised])->save();

            $counts = [];
            foreach ($normalised as $race) {
                foreach ($race['places'] as $place => $participantId) {
                    if ($participantId !== null) {
                        $counts[$participantId][$place] = ($counts[$participantId][$place] ?? 0) + 1;
                    }
                }
            }

            if ($counts === []) {
                return;
            }

            // Race points: the points of each place won; a place in the tie-break race scores 4 (1st) to 1 (4th).
            $totals = [];
            $tiebreaks = [];
            foreach ($racePoints ? $normalised : [] as $race) {
                foreach ($race['places'] as $place => $participantId) {
                    if ($participantId !== null) {
                        $totals[$participantId] = ($totals[$participantId] ?? 0) + $race['points'][$place];
                        if ($race['tiebreak']) {
                            $tiebreaks[$participantId] = Event::PLACINGS_PLACES - $place;
                        }
                    }
                }
            }

            // Every confirmed participant gets a value, 0-0-0-0 or no points included, so the ranking is complete.
            foreach ($confirmed as $participantId) {
                $won = $counts[$participantId] ?? [];
                $value = $racePoints
                    ? Event::encodeRacePoints($totals[$participantId] ?? 0, $tiebreaks[$participantId] ?? 0)
                    : Event::encodePlacings($won[0] ?? 0, $won[1] ?? 0, $won[2] ?? 0, $won[3] ?? 0);

                EventPerformance::query()->updateOrCreate(
                    ['event_id' => $event->id, 'participant_id' => $participantId],
                    ['organization_id' => $event->organization_id, 'value' => $value, 'status' => EventPerformance::STATUS_OK],
                );
            }
        });

        $this->forgetPublicCache($event);
    }

    /**
     * Put teams that are still level after every tie-break in the order the
     * organisers decided (participant ids, best first). Only teams level with
     * another listed team can be listed; an empty list takes the decision back.
     *
     * @param  list<string>  $participantIds
     */
    public function saveTieOrder(Event $event, array $participantIds, User $actor): void
    {
        DB::transaction(function () use ($event, $participantIds, $actor): void {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $this->assertTimed($event);

            if ($event->performancesApproved()) {
                throw ValidationException::withMessages([
                    'tie_order' => ['These results are official. Withdraw the approval before changing them.'],
                ]);
            }

            $participantIds = array_values($participantIds);
            if (count($participantIds) !== count(array_unique($participantIds))) {
                throw ValidationException::withMessages([
                    'tie_order' => ['A team can only be listed once.'],
                ]);
            }

            $values = $this->sheet($event)->whereNotNull('rank')->pluck('value', 'participant_id');
            foreach ($participantIds as $participantId) {
                if (! $values->has($participantId)) {
                    throw ValidationException::withMessages([
                        'tie_order' => ['Only teams with a recorded result can be placed.'],
                    ]);
                }
            }

            $listed = collect($participantIds)->countBy(fn (string $id) => $values[$id]);
            if ($listed->contains(fn (int $count) => $count < 2)) {
                throw ValidationException::withMessages([
                    'tie_order' => ['Only teams that are level with each other can be placed.'],
                ]);
            }

            $previous = $event->performance_tie_order ?? [];
            $event->forceFill(['performance_tie_order' => $participantIds === [] ? null : $participantIds])->save();

            activity()->performedOn($event)->causedBy($actor)->event('performance_tie_decided')
                ->withProperties(['old' => $previous, 'new' => $participantIds])
                ->log($participantIds === [] ? 'Tie decision withdrawn' : 'Tie decided by the organisers');
        });

        $this->forgetPublicCache($event);
    }

    /**
     * Make the results official: they appear on public pages and award medals.
     */
    public function approve(Event $event, User $actor): void
    {
        DB::transaction(function () use ($event, $actor): void {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $this->assertTimed($event);

            $ranked = $this->sheet($event)->whereNotNull('rank');
            if ($ranked->isEmpty()) {
                throw ValidationException::withMessages([
                    'rows' => ['Record at least one finishing time before approving.'],
                ]);
            }

            $event->forceFill([
                'performances_approved_by' => $actor->uuid,
                'performances_approved_at' => now(),
            ])->save();

            activity()->performedOn($event)->causedBy($actor)->event('performances_approved')->log('Timed results approved');
        });

        $this->forgetPublicCache($event);
    }

    /**
     * Take the official status back so the results can be corrected.
     */
    public function unapprove(Event $event, User $actor, string $reason): void
    {
        DB::transaction(function () use ($event, $actor, $reason): void {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $this->assertTimed($event);

            $event->forceFill([
                'performances_approved_by' => null,
                'performances_approved_at' => null,
            ])->save();

            activity()->performedOn($event)->causedBy($actor)->event('performances_unapproved')
                ->withProperties(['reason' => $reason])
                ->log('Timed results approval withdrawn');
        });

        $this->forgetPublicCache($event);
    }

    /**
     * @param  array{value: ?int, status: string}  $row
     */
    private static function isRankable(array $row): bool
    {
        return $row['status'] === EventPerformance::STATUS_OK && $row['value'] !== null;
    }

    private function assertTimed(Event $event): void
    {
        if (! $event->recordsPerformances()) {
            throw ValidationException::withMessages([
                'event' => ['This event is not a timed event.'],
            ]);
        }
    }

    private function forgetPublicCache(Event $event): void
    {
        if ($event->organization_id) {
            app(PublicPortalService::class)->forgetForOrganization($event->organization_id);
        }
    }
}
