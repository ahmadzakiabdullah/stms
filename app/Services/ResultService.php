<?php

namespace App\Services;

use App\Casts\Score;
use App\Models\Fixture;
use App\Models\MatchScoringEvent;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Result;
use App\Models\SquadMember;
use App\Models\User;
use App\Support\LeagueRules;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ResultService
{
    public function getAllByOrganization(Organization $organization, array $filters = []): LengthAwarePaginator
    {
        return $this->baseQuery($organization)
            ->with(['match.event.sport', 'match.pool', 'match.homeParticipant', 'match.awayParticipant', 'winner', 'scoringEvents.squadMember'])
            ->when($filters['event_id'] ?? null, fn ($q, $eventId) => $q->whereHas('match', fn ($m) => $m->where('event_id', $eventId)))
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 15);
    }

    public function getAllByOrganizationForSelect(Organization $organization): Collection
    {
        return $this->baseQuery($organization)
            ->with(['match'])
            ->get(['id', 'match_id', 'score_home', 'score_away']);
    }

    public function getById(Organization $organization, string $id, bool $forUpdate = false): Result
    {
        $query = $this->baseQuery($organization)
            ->with(['match.event.sport', 'match.homeParticipant', 'match.awayParticipant', 'winner', 'scoringEvents.squadMember'])
            ->where('results.id', $id);

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    public function getByMatchId(Organization $organization, string $matchId): ?Result
    {
        return $this->baseQuery($organization)
            ->with(['winner'])
            ->where('match_id', $matchId)
            ->first();
    }

    public function create(Organization $organization, array $data): Result
    {
        $result = DB::transaction(function () use ($organization, $data) {
            $data['organization_id'] = $organization->id;
            $match = Fixture::forOrganization($organization->id)
                ->whereKey($data['match_id'] ?? null)
                ->lockForUpdate()
                ->first();

            // match_id is unique, so a deleted result still holds the match's row.
            $deleted = null;
            if ($match) {
                $existing = Result::withTrashed()->where('match_id', $match->id)->lockForUpdate()->first();
                if ($existing && ! $existing->trashed()) {
                    throw ValidationException::withMessages([
                        'match_id' => ['A result already exists for this match.'],
                    ]);
                }
                $deleted = $existing;
            }

            $this->ensureRelationsBelongToOrganization($data, $organization->id);
            $this->validateScoringProfile($data);
            $data['status'] = Result::STATUS_SUBMITTED;
            $data['submitted_by'] = auth()->id();
            $data['submitted_at'] = now();
            $scoringEvents = $data['scoring_events'] ?? null;
            unset($data['scoring_events']);
            $result = $deleted ? $this->recordOverDeleted($deleted, $data) : Result::create($data);
            if ($scoringEvents !== null) {
                $this->syncScoringEvents($organization, $result, $scoringEvents);
            }
            $this->markMatchCompleted($result->match_id);
            $this->advanceKnockoutStage($result->match_id);
            Log::info('Result created', ['id' => $result->id, 'match_id' => $result->match_id, 'org_id' => $organization->id]);

            return $result;
        });

        app(PublicPortalService::class)->forgetForOrganization($organization->id);

        return $result;
    }

    /**
     * Re-records a match whose result was deleted: the deleted row is restored
     * and every field is replaced, so nothing of the old result (scores,
     * winner, approval or scorers) carries over.
     */
    private function recordOverDeleted(Result $deleted, array $data): Result
    {
        $deleted->scoringEvents()->delete();
        $deleted->restore();
        $deleted->fill(array_merge([
            'score_home' => null,
            'score_away' => null,
            'winner_participant_id' => null,
            'notes' => null,
            'approved_by' => null,
            'approved_at' => null,
            'locked_by' => null,
            'locked_at' => null,
        ], $data))->save();

        return $deleted;
    }

    public function update(Organization $organization, string $id, array $data): Result
    {
        $result = DB::transaction(function () use ($organization, $id, $data) {
            $result = $this->getById($organization, $id, true);
            $this->assertEditable($result);
            $correctionReason = trim((string) ($data['correction_reason'] ?? ''));
            unset($data['correction_reason']);
            if ($result->status === Result::STATUS_APPROVED && $correctionReason === '') {
                throw ValidationException::withMessages(['correction_reason' => 'A correction reason is required when updating an approved result.']);
            }
            // A correction by someone who cannot approve (e.g. admin-sport)
            // sends the result back for approval instead of staying official.
            $reopened = $result->status === Result::STATUS_APPROVED
                && auth()->check()
                && Gate::denies('approve', $result);
            if ($reopened) {
                $data['status'] = Result::STATUS_SUBMITTED;
                $data['approved_by'] = null;
                $data['approved_at'] = null;
            }
            $data['organization_id'] = $organization->id;
            // A result never moves to another match: authorization was done
            // against the current match's sport.
            if (array_key_exists('match_id', $data) && $data['match_id'] !== $result->match_id) {
                throw ValidationException::withMessages([
                    'match_id' => ['The match of an existing result cannot be changed.'],
                ]);
            }
            unset($data['match_id']);
            $this->ensureRelationsBelongToOrganization($data, $organization->id, $result);
            $this->validateScoringProfile($data, $result);
            $scoringEvents = $data['scoring_events'] ?? null;
            unset($data['scoring_events']);
            $result->update($data);
            if ($scoringEvents !== null) {
                $this->syncScoringEvents($organization, $result, $scoringEvents);
            }
            $this->markMatchCompleted($result->match_id);
            $this->advanceKnockoutStage($result->match_id);
            if ($correctionReason !== '') {
                activity()
                    ->performedOn($result)
                    ->causedBy(auth()->user())
                    ->event('corrected')
                    ->withProperties(['correction_reason' => $correctionReason, 'returned_for_approval' => $reopened])
                    ->log('Result corrected');
            }
            Log::info('Result updated', ['id' => $id, 'org_id' => $organization->id]);

            return $result->fresh();
        });

        app(PublicPortalService::class)->forgetForOrganization($organization->id);

        return $result;
    }

    /**
     * A recorded result marks the related match as completed so the
     * league table / rankings pick it up automatically.
     */
    protected function markMatchCompleted(string $matchId): void
    {
        $match = Fixture::query()->find($matchId);

        if ($match && $match->status !== 'completed') {
            $match->update(['status' => 'completed']);
        }
    }

    /**
     * Progress the tournament flow after a result is recorded:
     *  - A completed knockout match resolves Bronze/Final participants.
     *  - A completed league generates the knockout stage automatically, or fills
     *    the semi-finals of a knockout stage that was scheduled early.
     */
    protected function advanceKnockoutStage(string $matchId): void
    {
        $match = Fixture::query()->with('event.pools')->find($matchId);

        if (! $match || ! $match->event) {
            return;
        }

        $event = $match->event;
        $knockout = app(KnockoutStageService::class);

        if (in_array($match->stage, KnockoutStageService::KNOCKOUT_STAGES, true)) {
            $knockout->syncBracket($event);

            return;
        }

        $doubleElimination = app(DoubleEliminationService::class);
        if ($doubleElimination->exists($event)) {
            if ($knockout->leagueComplete($event)) {
                try {
                    $doubleElimination->seed($event);
                } catch (\InvalidArgumentException) {
                    // Not a single group of 4+; organisers fill the playoff by hand.
                }
            }

            return;
        }

        if ($knockout->leagueComplete($event) && ! $knockout->semiFinalsResolved($event)) {
            try {
                $knockout->generate($event);
            } catch (\InvalidArgumentException) {
                // League size may not support a knockout stage (e.g. single group).
            }
        }

        // A Plate added after the Cup semi-finals were filled still gets its teams.
        $plate = app(PlateBracketService::class);
        if ($knockout->leagueComplete($event) && $plate->exists($event)) {
            try {
                $plate->seed($event);
            } catch (\InvalidArgumentException) {
                // Fewer than 2 groups: organisers fill the Plate by hand.
            }
        }
    }

    public function delete(Organization $organization, string $id): void
    {
        DB::transaction(function () use ($organization, $id) {
            $result = $this->getById($organization, $id, true);
            $this->assertEditable($result);
            $result->delete();
            Log::info('Result deleted', ['id' => $id, 'org_id' => $organization->id]);
        });

        app(PublicPortalService::class)->forgetForOrganization($organization->id);
    }

    public function countByOrganization(Organization $organization): int
    {
        return $this->baseQuery($organization)->count();
    }

    protected function baseQuery(Organization $organization)
    {
        return Result::where('organization_id', $organization->id);
    }

    private function ensureRelationsBelongToOrganization(array $data, string $organizationId, ?Result $result = null): void
    {
        $matchId = $data['match_id'] ?? $result?->match_id;
        $match = Fixture::forOrganization($organizationId)->whereKey($matchId)->first();
        if (! $match || $match->organization_id !== $organizationId) {
            throw ValidationException::withMessages([
                'match_id' => ['The selected match must belong to the result organization.'],
            ]);
        }

        if (array_key_exists('winner_participant_id', $data) && $data['winner_participant_id'] !== null) {
            $winnerBelongsToOrganization = Participant::forOrganization($organizationId)
                ->whereKey($data['winner_participant_id'])
                ->where('organization_id', $organizationId)
                ->exists();

            if (! $winnerBelongsToOrganization) {
                throw ValidationException::withMessages([
                    'winner_participant_id' => ['The winner must belong to the result organization.'],
                ]);
            }
        }
    }

    public function submit(Organization $organization, string $id, User $actor): Result
    {
        return $this->transition($organization, $id, $actor, Result::STATUS_SUBMITTED, [
            'submitted_by' => $actor->uuid,
            'submitted_at' => now(),
            'approved_by' => null,
            'approved_at' => null,
            'locked_by' => null,
            'locked_at' => null,
        ], 'submitted');
    }

    public function approve(Organization $organization, string $id, User $actor): Result
    {
        return $this->transition($organization, $id, $actor, Result::STATUS_APPROVED, [
            'approved_by' => $actor->uuid,
            'approved_at' => now(),
        ], 'approved');
    }

    public function lock(Organization $organization, string $id, User $actor): Result
    {
        return $this->transition($organization, $id, $actor, Result::STATUS_LOCKED, [
            'approved_by' => $actor->uuid,
            'approved_at' => now(),
            'locked_by' => $actor->uuid,
            'locked_at' => now(),
        ], 'locked');
    }

    public function unlock(Organization $organization, string $id, User $actor, ?string $reason = null): Result
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['correction_reason' => 'A correction reason is required when unlocking a result.']);
        }

        return $this->transition($organization, $id, $actor, Result::STATUS_APPROVED, [
            'locked_by' => null,
            'locked_at' => null,
        ], 'unlocked', ['correction_reason' => $reason]);
    }

    /** @param array<string, mixed> $attributes */
    protected function transition(Organization $organization, string $id, User $actor, string $status, array $attributes, string $event, array $properties = []): Result
    {
        $result = DB::transaction(function () use ($organization, $id, $actor, $status, $attributes, $event, $properties) {
            $result = $this->getById($organization, $id, true);

            if ($result->isLocked() && $status !== Result::STATUS_APPROVED) {
                throw ValidationException::withMessages(['status' => 'A locked result must be unlocked before another status change.']);
            }

            if ($status === Result::STATUS_APPROVED && $result->status === Result::STATUS_APPROVED && $event === 'approved') {
                throw ValidationException::withMessages(['status' => 'Only submitted results can be approved.']);
            }

            if ($status === Result::STATUS_LOCKED && $result->status !== Result::STATUS_APPROVED) {
                throw ValidationException::withMessages(['status' => 'Only approved results can be locked.']);
            }

            $result->update(array_merge($attributes, ['status' => $status]));
            activity()->performedOn($result)->causedBy($actor)->event($event)->withProperties($properties)->log('Result '.$event);

            return $result->fresh();
        });

        app(PublicPortalService::class)->forgetForOrganization($organization->id);

        return $result;
    }

    protected function assertEditable(Result $result): void
    {
        if ($result->isLocked()) {
            throw ValidationException::withMessages(['status' => 'Locked results cannot be edited or deleted.']);
        }
    }

    protected function validateScoringProfile(array $data, ?Result $result = null): void
    {
        $matchId = $data['match_id'] ?? $result?->match_id;
        if (! $matchId) {
            return;
        }

        $match = Fixture::query()->with('event.sport')->find($matchId);
        $profile = $match?->event?->sport?->scoring_profile ?? [];
        $scoreHome = array_key_exists('score_home', $data) ? $data['score_home'] : $result?->score_home;
        $scoreAway = array_key_exists('score_away', $data) ? $data['score_away'] : $result?->score_away;

        $rules = LeagueRules::fromProfile($profile);
        foreach (['score_home' => $scoreHome, 'score_away' => $scoreAway] as $field => $score) {
            if ($score !== null && ! $rules->acceptsScore($score)) {
                throw ValidationException::withMessages([$field => $rules->allowsFractionalScores()
                    ? "Scores must be in steps of {$rules->scoreStep} for this sport."
                    : 'Scores must be whole numbers for this sport.']);
            }
        }

        // 0 means "no limit": the sport form used to save an empty Max Score field as 0.
        $maxScore = (float) ($profile['max_score'] ?? 0);
        if ($maxScore > 0) {
            if (($scoreHome !== null && (float) $scoreHome > $maxScore) || ($scoreAway !== null && (float) $scoreAway > $maxScore)) {
                throw ValidationException::withMessages(['score_home' => 'Scores cannot exceed '.Score::normalize($maxScore).' for this sport.']);
            }
        }

        if (($profile['allow_draw'] ?? true) === false && $scoreHome !== null && $scoreAway !== null && (float) $scoreHome === (float) $scoreAway) {
            throw ValidationException::withMessages(['score_away' => 'Draw results are not allowed for this sport.']);
        }
    }

    /** @param array<int, array<string, mixed>> $events */
    protected function syncScoringEvents(Organization $organization, Result $result, array $events): void
    {
        $match = Fixture::query()->with(['event.sport'])->findOrFail($result->match_id);
        if (($match->event?->sport?->scoring_mode ?? 'none') !== 'individual') {
            if ($events !== []) {
                throw ValidationException::withMessages(['scoring_events' => 'Scoring events are not enabled for this sport.']);
            }

            return;
        }

        $allowedEventTypes = $match->event?->sport?->scoring_profile['scoring_event_types'] ?? ['goal'];
        $allowedEventTypes = collect($allowedEventTypes)->filter()->values()->all() ?: ['goal'];
        $homeId = $match->home_participant_id;
        $awayId = $match->away_participant_id;
        $allowedParticipantIds = collect([$homeId, $awayId])->filter()->values();
        $memberIds = collect($events)->pluck('squad_member_id')->filter()->values();
        $members = SquadMember::query()
            ->whereIn('id', $memberIds)
            ->where('organization_id', $organization->id)
            ->where('is_active', true)
            ->whereIn('role', SquadMember::ATHLETE_ROLES)
            ->whereHas('eventParticipant', fn ($query) => $query
                ->where('event_id', $match->event_id)
                ->where('status', 'confirmed')
                ->whereIn('participant_id', $allowedParticipantIds))
            ->with('eventParticipant:id,participant_id')
            ->get()
            ->keyBy('id');

        $totals = [$homeId => 0, $awayId => 0];
        $rows = [];
        foreach ($events as $event) {
            $member = $members->get($event['squad_member_id'] ?? null);
            $participantId = $event['participant_id'] ?? null;
            if (! $member || ! $participantId || $member->eventParticipant?->participant_id !== $participantId) {
                throw ValidationException::withMessages(['scoring_events' => 'Every scorer must be an active athlete from the confirmed match roster.']);
            }

            $points = 1;
            $eventType = $event['event_type'] ?? $allowedEventTypes[0];
            if (! in_array($eventType, $allowedEventTypes, true)) {
                throw ValidationException::withMessages(['scoring_events' => 'Scoring event type is not enabled for this sport.']);
            }

            $totals[$participantId] = ($totals[$participantId] ?? 0) + $points;
            $rows[] = [
                'organization_id' => $organization->id,
                'result_id' => $result->id,
                'match_id' => $match->id,
                'participant_id' => $participantId,
                'squad_member_id' => $member->id,
                'event_type' => $eventType,
                'period' => $event['period'] ?? null,
                'minute' => $event['minute'] ?? null,
                'second' => $event['second'] ?? null,
                'points' => $points,
                'notes' => $event['notes'] ?? null,
            ];
        }

        $expected = [$homeId => $result->score_home ?? 0, $awayId => $result->score_away ?? 0];
        foreach ($expected as $participantId => $score) {
            if (($totals[$participantId] ?? 0) !== $score) {
                throw ValidationException::withMessages(['scoring_events' => 'Scorer total must match both team scores.']);
            }
        }

        $result->scoringEvents()->delete();
        foreach ($rows as $row) {
            MatchScoringEvent::create($row);
        }
    }
}
