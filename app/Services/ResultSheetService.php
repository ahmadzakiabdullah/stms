<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Result;
use App\Models\Sport;
use App\Models\SquadMember;
use App\Models\User;
use App\Support\LeagueRules;
use App\Support\VenueLabel;
use Illuminate\Support\Collection;

/**
 * The court-side result sheet: one sport, one day, its matches in playing
 * order with the score boxes ready. Built for admin-sport and
 * technical-sport recording results on a phone as matches end.
 */
class ResultSheetService
{
    /** Day key for "every match still without a result". */
    public const PENDING = 'pending';

    public function __construct(private readonly SportDeskService $sportDesk) {}

    public function dataFor(User $user, ?string $sportId, ?string $day): array
    {
        $timezone = config('app.timezone');
        $today = now($timezone)->toDateString();

        $sports = $this->sportDesk->sportsOf($user);
        $eventsBySport = Event::query()
            ->whereIn('id', $this->sportDesk->activeEventIdsFor($user, $sports->pluck('id')))
            ->get(['id', 'sport_id', 'name', 'format', 'slug', 'sport_category_id', 'venues', 'performances_approved_at'])
            ->groupBy('sport_id');
        $sports = $sports->filter(fn (Sport $sport) => $eventsBySport->has($sport->id))->values();

        $fixtures = Fixture::query()
            ->whereIn('event_id', $eventsBySport->flatten()->pluck('id'))
            ->where('status', '!=', 'cancelled')
            ->with(['result:id,match_id', 'event:id,sport_id'])
            ->get(['id', 'event_id', 'scheduled_at', 'status']);
        $dayOf = fn (Fixture $fixture) => $fixture->scheduled_at?->timezone($timezone)->toDateString();
        $fixturesBySport = $fixtures->groupBy(fn (Fixture $fixture) => $fixture->event?->sport_id);

        $sportRows = $sports->map(function (Sport $sport) use ($fixturesBySport, $eventsBySport, $dayOf, $today) {
            $list = $fixturesBySport->get($sport->id, collect());

            return [
                'id' => $sport->id,
                'name' => $sport->name,
                'today' => $list->filter(fn (Fixture $fixture) => $dayOf($fixture) === $today)->count(),
                'pending' => $list->filter(fn (Fixture $fixture) => $this->isPending($fixture, $dayOf, $today))->count(),
                'timed' => $eventsBySport->get($sport->id, collect())->contains(fn (Event $event) => $event->recordsPerformances()),
            ];
        })->values();

        // The sport asked for, else the first with matches today, else the first with work left.
        $selected = $sports->firstWhere('id', $sportId)
            ?? $sports->first(fn (Sport $sport) => ($sportRows->firstWhere('id', $sport->id)['today'] ?? 0) > 0)
            ?? $sports->first(fn (Sport $sport) => ($sportRows->firstWhere('id', $sport->id)['pending'] ?? 0) > 0)
            ?? $sports->first();

        if (! $selected) {
            return ['sports' => [], 'sport' => null, 'day' => self::PENDING, 'days' => [], 'pendingCount' => 0,
                'matches' => [], 'timedEvents' => [], 'canRecord' => false, 'today' => $today];
        }

        $sportFixtures = $fixturesBySport->get($selected->id, collect());
        $days = $sportFixtures->map($dayOf)->filter()->countBy()->sortKeys();
        $pending = $sportFixtures->filter(fn (Fixture $fixture) => $this->isPending($fixture, $dayOf, $today));

        $day = match (true) {
            $day === self::PENDING, $day !== null && $days->has($day) => $day,
            $days->has($today) => $today,
            $pending->isNotEmpty() => self::PENDING,
            default => $days->keys()->first(fn (string $key) => $key >= $today) ?? $days->keys()->last() ?? self::PENDING,
        };

        $ids = $day === self::PENDING
            ? $pending->pluck('id')
            : $sportFixtures->filter(fn (Fixture $fixture) => $dayOf($fixture) === $day)->pluck('id');

        $selected->refresh();
        $profile = $selected->scoring_profile ?? [];

        return [
            'sports' => $sportRows,
            'sport' => [
                'id' => $selected->id,
                'name' => $selected->name,
                'scoring_mode' => $selected->scoring_mode ?? 'none',
                'allow_draw' => ($profile['allow_draw'] ?? true) !== false,
                'max_score' => (int) ($profile['max_score'] ?? 0) ?: null,
                'score_step' => LeagueRules::fromProfile($profile)->scoreStep,
            ],
            'day' => $day,
            'days' => $days->map(fn (int $count, string $key) => ['key' => $key, 'count' => $count])->values(),
            'pendingCount' => $pending->count(),
            'today' => $today,
            'matches' => $this->matchRows($ids, ($selected->scoring_mode ?? 'none') === 'individual'),
            'timedEvents' => $this->timedOf($eventsBySport->get($selected->id, collect())),
            'canRecord' => $user->can('create', [Result::class, $selected->id]),
        ];
    }

    /**
     * No result yet, not cancelled, and due by the end of today.
     */
    private function isPending(Fixture $fixture, \Closure $dayOf, string $today): bool
    {
        return $fixture->result === null
            && $fixture->status !== 'completed'
            && $fixture->scheduled_at !== null
            && $dayOf($fixture) <= $today;
    }

    private function timedOf(Collection $events): Collection
    {
        return $events->filter(fn (Event $event) => $event->recordsPerformances())
            ->map(fn (Event $event) => [
                'slug' => $event->slug,
                'name' => $event->name,
                'approved' => $event->performancesApproved(),
            ])->values();
    }

    /**
     * @param  Collection<int, string>  $ids
     */
    private function matchRows(Collection $ids, bool $withScorers = false): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }

        $knockout = app(KnockoutStageService::class);

        $fixtures = Fixture::query()
            ->whereIn('id', $ids)
            ->with([
                'event:id,name,format,sport_id,sport_category_id,venues',
                'event.sportCategory:id,name',
                'pool:id,name',
                'homeParticipant:id,name,team_name',
                'awayParticipant:id,name,team_name',
                'result:id,match_id,status,score_home,score_away,winner_participant_id',
            ])
            ->orderByRaw('scheduled_at IS NULL')
            ->orderBy('scheduled_at')
            ->orderBy('match_number')
            ->get();

        $rosters = $withScorers ? $this->rosters($fixtures) : collect();
        if ($withScorers) {
            $fixtures->load('result.scoringEvents:id,result_id,participant_id,squad_member_id,period,minute,second,created_at');
        }

        return $fixtures
            ->map(function (Fixture $fixture) use ($knockout, $rosters, $withScorers) {
                $placeholders = $knockout->placeholders($fixture);
                $side = fn ($participant) => $participant ? [
                    'id' => $participant->id,
                    'name' => $participant->team_name ?: $participant->name,
                ] : null;

                return [
                    'id' => $fixture->id,
                    'code' => $fixture->match_code ?: ($fixture->match_number ? '#'.$fixture->match_number : null),
                    'event' => $fixture->event?->name,
                    'category' => $fixture->event?->sportCategory?->name,
                    'group' => $fixture->pool?->name,
                    'stage' => $fixture->stage,
                    // A knockout match needs a winner even when the score is level (e.g. penalties).
                    'knockout' => in_array($fixture->stage, KnockoutStageService::KNOCKOUT_STAGES, true)
                        || $fixture->event?->format === 'knockout',
                    'scheduled_at' => $fixture->scheduled_at?->toIso8601String(),
                    'venue' => VenueLabel::format($fixture->venue ?: ($fixture->event?->venues[0] ?? null), $fixture->venue_unit),
                    'status' => $fixture->status,
                    'home' => $side($fixture->homeParticipant),
                    'away' => $side($fixture->awayParticipant),
                    'home_placeholder' => $placeholders['home'],
                    'away_placeholder' => $placeholders['away'],
                    'result' => $fixture->result ? [
                        'id' => $fixture->result->id,
                        'status' => $fixture->result->status,
                        'score_home' => $fixture->result->score_home,
                        'score_away' => $fixture->result->score_away,
                        'winner_participant_id' => $fixture->result->winner_participant_id,
                        'scorers' => $withScorers ? $fixture->result->scoringEvents->map(fn ($event) => [
                            'participant_id' => $event->participant_id,
                            'squad_member_id' => $event->squad_member_id,
                        ])->values() : [],
                    ] : null,
                    // Athletes who can be picked as scorers, per side.
                    'members' => $withScorers ? collect([$fixture->home_participant_id, $fixture->away_participant_id])
                        ->filter()
                        ->flatMap(fn (string $participantId) => $rosters->get($fixture->event_id.'|'.$participantId, collect()))
                        ->values() : [],
                ];
            })
            ->values();
    }

    /**
     * Active athletes on the confirmed rosters of these matches, keyed "event|participant".
     *
     * @param  Collection<int, Fixture>  $fixtures
     */
    private function rosters(Collection $fixtures): Collection
    {
        if ($fixtures->isEmpty()) {
            return collect();
        }

        return SquadMember::query()
            ->where('is_active', true)
            ->whereIn('role', SquadMember::ATHLETE_ROLES)
            ->whereHas('eventParticipant', fn ($query) => $query
                ->where('status', 'confirmed')
                ->whereIn('event_id', $fixtures->pluck('event_id')->unique())
                ->whereIn('participant_id', $fixtures->flatMap(fn (Fixture $fixture) => [$fixture->home_participant_id, $fixture->away_participant_id])->filter()->unique()))
            ->with('eventParticipant:id,event_id,participant_id')
            ->orderBy('name')
            ->get(['id', 'name', 'event_participant_id'])
            ->map(fn (SquadMember $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'participant_id' => $member->eventParticipant?->participant_id,
                'key' => $member->eventParticipant?->event_id.'|'.$member->eventParticipant?->participant_id,
            ])
            ->groupBy('key')
            ->map(fn (Collection $members) => $members->map(fn (array $member) => collect($member)->except('key')->all())->values());
    }
}
