<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Result;
use App\Models\Session;
use App\Models\Sport;
use App\Models\Tournament;
use App\Models\User;
use App\Notifications\SportDeskNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The "sport desk": what admin-sport and technical-sport users have to do
 * for their sports in the active session: today's matches, matches still
 * waiting for a result, and results or times waiting for approval.
 */
class SportDeskService
{
    /** A match counts as overdue once it should have finished this long ago. */
    public const OVERDUE_AFTER_MINUTES = 120;

    private const LIST_LIMIT = 50;

    /** Users who get the sport desk instead of the administrators' dashboard. */
    public static function usesDesk(User $user): bool
    {
        return $user->hasAnyRole(User::SPORT_MANAGER_ROLES)
            && ! $user->hasAnyRole(['super-admin', 'org-admin']);
    }

    public function dataFor(User $user): array
    {
        $sports = $this->sportsOf($user);
        $eventIds = $this->activeEventIds($user, $sports->pluck('id'));
        $now = now();

        // technical-sport covers every sport of the organization: list only those
        // running this session. admin-sport sees each assigned sport, even an idle one.
        if (! $user->hasRole('admin-sport') || $user->hasRole('technical-sport')) {
            $activeSportIds = Event::query()->whereIn('id', $eventIds)->distinct()->pluck('sport_id');
            $sports = $sports->whereIn('id', $activeSportIds)->values();
        }

        $fixtureRows = Fixture::query()
            ->whereIn('event_id', $eventIds)
            ->with(['result:id,match_id,status', 'event:id,sport_id'])
            ->get(['id', 'event_id', 'status', 'scheduled_at']);

        $overdueCutoff = $now->copy()->subMinutes(self::OVERDUE_AFTER_MINUTES);
        $isOverdue = fn (Fixture $fixture) => ! $fixture->result
            && $fixture->scheduled_at !== null
            && $fixture->scheduled_at->lt($overdueCutoff)
            && ! in_array($fixture->status, ['completed', 'cancelled'], true);
        $isToday = fn (Fixture $fixture) => $fixture->scheduled_at !== null && $fixture->scheduled_at->isSameDay($now);

        $timedEvents = Event::query()
            ->whereIn('id', $eventIds)
            ->whereIn('format', Event::PERFORMANCE_FORMATS)
            ->withCount([
                'performances as recorded_count',
                'eventParticipants as confirmed_count' => fn ($query) => $query->where('status', 'confirmed'),
            ])
            ->with(['sport:id,name', 'sportCategory:id,name'])
            ->orderBy('start_date')
            ->orderBy('name')
            ->get();

        $bySport = $fixtureRows->groupBy(fn (Fixture $fixture) => $fixture->event?->sport_id);
        $sportCards = $sports->map(function (Sport $sport) use ($bySport, $isOverdue, $isToday, $timedEvents) {
            $fixtures = $bySport->get($sport->id, collect());
            $timed = $timedEvents->where('sport_id', $sport->id);

            return [
                'id' => $sport->id,
                'name' => $sport->name,
                'matches' => $fixtures->count(),
                'with_result' => $fixtures->filter(fn (Fixture $fixture) => $fixture->result !== null)->count(),
                'official' => $fixtures->filter(fn (Fixture $fixture) => in_array($fixture->result?->status, [Result::STATUS_APPROVED, Result::STATUS_LOCKED], true))->count(),
                'awaiting_approval' => $fixtures->filter(fn (Fixture $fixture) => $fixture->result?->status === Result::STATUS_SUBMITTED)->count()
                    + $timed->filter(fn (Event $event) => $event->recorded_count > 0 && ! $event->performancesApproved())->count(),
                'overdue' => $fixtures->filter($isOverdue)->count(),
                'today' => $fixtures->filter($isToday)->count(),
                'timed_events' => $timed->count(),
            ];
        })->values();

        $todayIds = $fixtureRows->filter($isToday)->pluck('id');
        $overdueIds = $fixtureRows->filter($isOverdue)->pluck('id');

        $pendingResults = Result::query()
            ->where('status', Result::STATUS_SUBMITTED)
            ->whereHas('match', fn (Builder $query) => $query->whereIn('event_id', $eventIds))
            ->with([
                'match.event.sport:id,name', 'match.event.sportCategory:id,name',
                'match.homeParticipant:id,name,team_name', 'match.awayParticipant:id,name,team_name',
                'winner:id,name,team_name', 'submittedBy:uuid,name',
            ])
            ->orderBy('submitted_at')
            ->limit(200)
            ->get();

        return [
            'isTechnical' => $user->hasRole('technical-sport'),
            'sports' => $sportCards,
            'totals' => [
                'today' => $todayIds->count(),
                'overdue' => $overdueIds->count(),
                'awaiting_approval' => $sportCards->sum('awaiting_approval'),
                'official' => $sportCards->sum('official'),
                'matches' => $sportCards->sum('matches'),
            ],
            'today' => $this->matchRows($todayIds, 'asc'),
            'overdue' => $this->matchRows($overdueIds, 'asc'),
            'pendingResults' => $pendingResults->map(fn (Result $result) => [
                'id' => $result->id,
                'match_id' => $result->match_id,
                'code' => $this->code($result->match),
                'event' => $result->match?->event?->name,
                'sport' => $result->match?->event?->sport?->name,
                'category' => $result->match?->event?->sportCategory?->name,
                'home' => $this->teamName($result->match?->homeParticipant),
                'away' => $this->teamName($result->match?->awayParticipant),
                'score_home' => $result->score_home,
                'score_away' => $result->score_away,
                'winner' => $this->teamName($result->winner),
                'notes' => $result->notes,
                'submitted_by' => $result->submittedBy?->name,
                'submitted_at' => $result->submitted_at?->toIso8601String(),
                'can_approve' => $user->can('approve', $result),
            ])->values(),
            'timedEvents' => $timedEvents->map(fn (Event $event) => [
                'id' => $event->id,
                'slug' => $event->slug,
                'name' => $event->name,
                'sport' => $event->sport?->name,
                'category' => $event->sportCategory?->name,
                'start_date' => $event->start_date?->toDateString(),
                'recorded_count' => $event->recorded_count,
                'confirmed_count' => $event->confirmed_count,
                'approved' => $event->performancesApproved(),
                'can_approve' => $user->can('approvePerformances', $event),
            ])->values(),
        ];
    }

    /**
     * Matches of the user's sports that should have finished but have no result.
     */
    public function overdueCount(User $user): int
    {
        $eventIds = $this->activeEventIds($user, $this->sportsOf($user)->pluck('id'));

        return Fixture::query()
            ->whereIn('event_id', $eventIds)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<', now()->subMinutes(self::OVERDUE_AFTER_MINUTES))
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereDoesntHave('result')
            ->count();
    }

    /**
     * Once a day, remind an admin-sport user of matches still waiting for a
     * result. Called from the daily schedule and, because production may not
     * run the scheduler, when the user next opens the system.
     */
    public function remindOverdueIfDue(User $user): bool
    {
        if (! $user->hasRole('admin-sport') || ! $user->is_active) {
            return false;
        }

        $today = now()->toDateString();
        if (! Cache::add("sport-desk:overdue-reminder:{$user->uuid}:{$today}", true, now()->endOfDay())) {
            return false;
        }

        try {
            $count = $this->overdueCount($user);
            if ($count === 0) {
                return false;
            }

            $user->notify(new SportDeskNotification([
                'type' => 'results_overdue',
                'severity' => 'warning',
                'message' => "{$count} ".($count === 1 ? 'match is' : 'matches are').' still waiting for a result.',
                'message_ms' => "{$count} perlawanan masih belum ada keputusan.",
                'action_url' => route('dashboard', [], false).'#overdue',
                'count' => $count,
                'organization_id' => $user->organization_id,
            ]));

            return true;
        } catch (\Throwable $exception) {
            Log::warning('Overdue result reminder failed.', ['exception' => $exception, 'user_id' => $user->uuid]);

            return false;
        }
    }

    /**
     * @return Collection<int, Sport>
     */
    public function sportsOf(User $user): Collection
    {
        if ($user->hasAnyRole(['super-admin', 'org-admin', 'technical-sport'])) {
            return Sport::query()
                ->when($user->organization_id, fn (Builder $query) => $query->where('organization_id', $user->organization_id))
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        return $user->sports()->orderBy('name')->get(['sports.id', 'sports.name']);
    }

    /**
     * @param  Collection<int, string>  $sportIds
     * @return Collection<int, string>
     */
    public function activeEventIdsFor(User $user, Collection $sportIds): Collection
    {
        return $this->activeEventIds($user, $sportIds);
    }

    /**
     * Events of the given sports in the organization's active sessions.
     *
     * @param  Collection<int, string>  $sportIds
     * @return Collection<int, string>
     */
    private function activeEventIds(User $user, Collection $sportIds): Collection
    {
        if ($sportIds->isEmpty()) {
            return collect();
        }

        $sessionIds = Session::query()->active()
            ->when($user->organization_id, fn (Builder $query) => $query->where('organization_id', $user->organization_id))
            ->pluck('id');
        $tournamentIds = Tournament::query()->whereIn('session_id', $sessionIds)->pluck('id');

        return Event::query()
            ->whereIn('tournament_id', $tournamentIds)
            ->whereIn('sport_id', $sportIds)
            ->pluck('id');
    }

    /**
     * @param  Collection<int, string>  $ids
     */
    private function matchRows(Collection $ids, string $direction): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }

        return Fixture::query()
            ->whereIn('id', $ids)
            ->with([
                'event:id,name,sport_id,sport_category_id,venues',
                'event.sport:id,name', 'event.sportCategory:id,name',
                'homeParticipant:id,name,team_name', 'awayParticipant:id,name,team_name',
                'result:id,match_id,status,score_home,score_away',
            ])
            ->orderBy('scheduled_at', $direction)
            ->orderBy('match_number')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (Fixture $fixture) => [
                'id' => $fixture->id,
                'event_id' => $fixture->event_id,
                'sport_id' => $fixture->event?->sport_id,
                'code' => $this->code($fixture),
                'event' => $fixture->event?->name,
                'sport' => $fixture->event?->sport?->name,
                'category' => $fixture->event?->sportCategory?->name,
                'home' => $this->teamName($fixture->homeParticipant),
                'away' => $this->teamName($fixture->awayParticipant),
                'scheduled_at' => $fixture->scheduled_at?->toIso8601String(),
                'venue' => $fixture->venue ?: ($fixture->event?->venues[0] ?? null),
                'status' => $fixture->status,
                'result_status' => $fixture->result?->status,
                'score_home' => $fixture->result?->score_home,
                'score_away' => $fixture->result?->score_away,
            ])
            ->values();
    }

    private function code(?Fixture $fixture): ?string
    {
        if (! $fixture) {
            return null;
        }

        return $fixture->match_code ?: ($fixture->match_number ? '#'.$fixture->match_number : null);
    }

    private function teamName($participant): ?string
    {
        return $participant ? ($participant->team_name ?: $participant->name) : null;
    }
}
