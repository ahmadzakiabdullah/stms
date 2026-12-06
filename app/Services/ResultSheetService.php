<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Result;
use App\Models\Sport;
use App\Models\User;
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
                'timed' => $eventsBySport->get($sport->id, collect())->contains(fn (Event $event) => $event->isTimed()),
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
            ],
            'day' => $day,
            'days' => $days->map(fn (int $count, string $key) => ['key' => $key, 'count' => $count])->values(),
            'pendingCount' => $pending->count(),
            'today' => $today,
            'matches' => $this->matchRows($ids),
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
        return $events->filter(fn (Event $event) => $event->isTimed())
            ->map(fn (Event $event) => [
                'slug' => $event->slug,
                'name' => $event->name,
                'approved' => $event->performancesApproved(),
            ])->values();
    }

    /**
     * @param  Collection<int, string>  $ids
     */
    private function matchRows(Collection $ids): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }

        $knockout = app(KnockoutStageService::class);

        return Fixture::query()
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
            ->get()
            ->map(function (Fixture $fixture) use ($knockout) {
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
                    ] : null,
                ];
            })
            ->values();
    }
}
