<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Pool;
use App\Support\MatchCode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MatchService
{
    public function getAllByOrganization(Organization $organization, array $filters = []): LengthAwarePaginator
    {
        return $this->baseQuery($organization)
            ->when($filters['event_id'] ?? null, fn ($q, $eventId) => $q->where('event_id', $eventId))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($query) => $query
                ->where('venue', 'like', "%{$search}%")
                ->orWhere('venue_unit', 'like', "%{$search}%")
                ->orWhere('match_code', 'like', "%{$search}%")))
            ->orderByDesc('scheduled_at')
            ->paginate($filters['per_page'] ?? 15);
    }

    public function getAllByOrganizationForSelect(Organization $organization): Collection
    {
        return $this->baseQuery($organization)
            ->orderBy('match_number')
            ->get(['id', 'match_number', 'status', 'scheduled_at', 'event_id']);
    }

    public function getById(Organization $organization, string $id): Fixture
    {
        return $this->baseQuery($organization)
            ->with(['event', 'homeParticipant', 'awayParticipant', 'result'])
            ->where('matches.id', $id)
            ->firstOrFail();
    }

    public function create(Organization $organization, array $data): Fixture
    {
        $match = $this->translateUniqueViolation(fn () => DB::transaction(function () use ($organization, $data) {
            $this->lockOrganization($organization);
            $data['organization_id'] = $organization->id;
            $data = $this->normalizeMatchCode($data);
            $event = $this->ensureRelationsBelongToOrganization($data, $organization->id);
            $this->assertNoScheduleConflict($organization, $data);
            Fixture::parkTrashed($event->id);
            $this->assertCodeAvailable($event, isset($data['match_number']) ? (int) $data['match_number'] : null, $data['match_code'] ?? null);
            if (empty($data['slug'])) {
                $data['slug'] = Str::slug($data['match_number'] ?? Str::random(8));
            }
            if (empty($data['status'])) {
                $data['status'] = 'scheduled';
            }
            $match = Fixture::create($data);
            Log::info('Match created', ['id' => $match->id, 'org_id' => $organization->id]);

            return $match;
        }));

        app(PublicPortalService::class)->forgetForOrganization($organization->id);

        return $match;
    }

    public function update(Organization $organization, string $id, array $data): Fixture
    {
        $match = $this->translateUniqueViolation(fn () => DB::transaction(function () use ($organization, $id, $data) {
            $this->lockOrganization($organization);
            $match = $this->getById($organization, $id);
            $data['organization_id'] = $organization->id;
            $data = $this->normalizeMatchCode($data);
            $event = $this->ensureRelationsBelongToOrganization($data, $organization->id, $match);
            if ($event->id !== $match->event_id && auth()->check() && Gate::denies('moveToEvent', [$match, $event])) {
                throw new AuthorizationException('You may not move this match into that event.');
            }
            $this->assertNoScheduleConflict($organization, array_merge([
                'scheduled_at' => $match->scheduled_at,
                'venue' => $match->venue,
                'venue_unit' => $match->venue_unit,
                'home_participant_id' => $match->home_participant_id,
                'away_participant_id' => $match->away_participant_id,
            ], $data), $match->id);
            if (isset($data['slug']) && empty($data['slug'])) {
                $data['slug'] = Str::slug($data['match_number'] ?? Str::random(8));
            }
            $number = array_key_exists('match_number', $data) ? (int) $data['match_number'] : $match->match_number;
            $code = array_key_exists('match_code', $data) ? $data['match_code'] : $match->match_code;
            if ($event->id !== $match->event_id || $number !== $match->match_number || $code !== $match->match_code) {
                Fixture::parkTrashed($event->id);
                $this->assertCodeAvailable($event, $number, $code, $match->id);
            }
            $match->update($data);
            Log::info('Match updated', ['id' => $id, 'org_id' => $organization->id]);

            return $match->fresh();
        }));

        app(PublicPortalService::class)->forgetForOrganization($organization->id);

        return $match;
    }

    public function delete(Organization $organization, string $id): void
    {
        DB::transaction(function () use ($organization, $id) {
            $match = $this->getById($organization, $id);
            $match->delete();
            Log::info('Match deleted', ['id' => $id, 'org_id' => $organization->id]);
        });

        app(PublicPortalService::class)->forgetForOrganization($organization->id);
    }

    public function countByOrganization(Organization $organization): int
    {
        return $this->baseQuery($organization)->count();
    }

    public function getStatusCounts(Organization $organization): array
    {
        return $this->baseQuery($organization)
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();
    }

    protected function baseQuery(Organization $organization)
    {
        return Fixture::where('organization_id', $organization->id);
    }

    /**
     * Blank custom codes mean "use the generated code".
     */
    private function normalizeMatchCode(array $data): array
    {
        if (array_key_exists('match_code', $data)) {
            $code = trim((string) $data['match_code']);
            $data['match_code'] = $code === '' ? null : $code;
        }

        return $data;
    }

    /**
     * A match's printed code (custom, or generated from sport + category +
     * number) must not equal any other live match's printed code in the
     * event, case-insensitively.
     */
    private function assertCodeAvailable(Event $event, ?int $matchNumber, ?string $matchCode, ?string $exceptId = null): void
    {
        if ($matchNumber === null && $matchCode === null) {
            return;
        }

        $code = MatchCode::candidate($event, $matchNumber, $matchCode);
        if (MatchCode::isTaken($event, $code, $exceptId)) {
            $field = $matchCode !== null ? 'match_code' : 'match_number';

            throw ValidationException::withMessages([
                $field => ["Match code {$code} is already used by another match in this event."],
            ]);
        }
    }

    /**
     * Concurrent writes can still race past validation; turn the unique
     * index failure into a form error instead of a 500.
     *
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function translateUniqueViolation(callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException $exception) {
            // The driver message names the violated index/columns; the full
            // exception message also contains the SQL, which lists every column.
            $field = str_contains((string) ($exception->errorInfo[2] ?? ''), 'match_code') ? 'match_code' : 'match_number';

            throw ValidationException::withMessages([
                $field => [$field === 'match_code'
                    ? 'This match code is already used by another match in this event.'
                    : 'This order number is already used by another match in this event.'],
            ]);
        }
    }

    private function ensureRelationsBelongToOrganization(array $data, string $organizationId, ?Fixture $match = null): Event
    {
        $eventId = $data['event_id'] ?? $match?->event_id;
        $event = Event::forOrganization($organizationId)->whereKey($eventId)->first();
        if (! $event || $event->organization_id !== $organizationId) {
            throw ValidationException::withMessages([
                'event_id' => ['The selected event must belong to the match organization.'],
            ]);
        }

        $poolId = array_key_exists('pool_id', $data) ? $data['pool_id'] : $match?->pool_id;
        if ($poolId !== null && ! Pool::forOrganization($organizationId)
            ->whereKey($poolId)
            ->where('organization_id', $organizationId)
            ->where('event_id', $eventId)
            ->exists()) {
            throw ValidationException::withMessages([
                'pool_id' => ['The selected pool must belong to the event and organization.'],
            ]);
        }

        foreach (['home_participant_id', 'away_participant_id'] as $field) {
            $participantId = array_key_exists($field, $data) ? $data[$field] : $match?->{$field};
            if ($participantId !== null && ! Participant::forOrganization($organizationId)
                ->whereKey($participantId)
                ->where('organization_id', $organizationId)
                ->exists()) {
                throw ValidationException::withMessages([
                    $field => ['The selected participant must belong to the match organization.'],
                ]);
            }
        }

        return $event;
    }

    private function lockOrganization(Organization $organization): void
    {
        Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
    }

    private function assertNoScheduleConflict(Organization $organization, array $data, ?string $exceptId = null): void
    {
        $conflicts = MatchScheduleConflictValidator::blocking(
            app(MatchScheduleConflictValidator::class)->conflictsFor($organization, $data, $exceptId)
        );

        if ($conflicts !== []) {
            throw ValidationException::withMessages([
                'scheduled_at' => ['The schedule clashes with an existing match.'],
            ]);
        }
    }
}
