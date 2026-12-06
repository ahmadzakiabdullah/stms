<?php

namespace App\Http\Controllers;

use App\Actions\Matches\DeleteMatch;
use App\Actions\Matches\StoreMatch;
use App\Actions\Matches\UpdateMatch;
use App\Http\Requests\Match\StoreMatchRequest;
use App\Http\Requests\Match\UpdateMatchRequest;
use App\Models\Event;
use App\Models\Fixture;
use App\Models\Participant;
use App\Services\KnockoutStageService;
use App\Services\LeagueTableService;
use App\Services\MatchScheduleConflictValidator;
use App\Services\SportStaffNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MatchController extends Controller
{
    public function __construct(
        private readonly LeagueTableService $leagueTableService,
        private readonly KnockoutStageService $knockoutStageService,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        Gate::authorize('viewAny', Fixture::class);

        $user = $request->user();
        $scopeToAdminSports = $user->hasRole('admin-sport') && ! $user->hasRole(['super-admin', 'org-admin', 'technical-sport']);
        $sportIds = $scopeToAdminSports ? $user->sports()->pluck('sports.id') : null;

        $events = Event::query()
            ->with(['tournament:id,name', 'sport:id,name', 'sportCategory:id,name'])
            ->withCount('pools')
            ->when($sportIds !== null, fn ($q) => $q->whereIn('sport_id', $sportIds))
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'format', 'tournament_id', 'sport_id', 'sport_category_id', 'start_date', 'end_date', 'venues', 'venue_units', 'match_duration_minutes', 'performances_approved_at']);

        // A seeded knockout has no draw: it is managed here once its qualification round is set up.
        $drawnEventIds = $events->filter(fn ($e) => $e->pools_count > 0 || $e->format === Event::FORMAT_SEEDED_KNOCKOUT)->pluck('id')->values()->toArray();
        $selectedEvent = $events->firstWhere('slug', $request->string('event')->toString());

        // Continue accepting bookmarked URLs that used the UUID query parameter.
        if (! $selectedEvent && $request->filled('event_id')) {
            $selectedEvent = $events->firstWhere('id', $request->string('event_id')->toString());

            if ($selectedEvent) {
                return redirect()->route('matches.index', ['event' => $selectedEvent->slug]);
            }
        }

        if ($selectedEvent && ! in_array($selectedEvent->id, $drawnEventIds, true)) {
            $selectedEvent = null;
        }

        $pools = collect();
        if ($selectedEvent) {
            $pools = $selectedEvent->pools()
                ->with([
                    'eventParticipants.participant',
                    'fixtures' => function ($q) {
                        $q->with(['homeParticipant', 'awayParticipant', 'result'])
                            ->orderBy('round')
                            ->orderBy('match_number');
                    },
                ])
                ->orderBy('sort_order')
                ->get()
                ->map(function ($pool) {
                    $standings = $this->leagueTableService->standings($pool);

                    $participants = $pool->eventParticipants->pluck('participant');

                    return [
                        ...$pool->toArray(),
                        'standings' => $standings->map(function ($row) use ($participants) {
                            $participant = $participants->firstWhere('id', $row['participant_id']);

                            return [
                                ...$row,
                                'participant' => $participant
                                    ? ['id' => $participant->id, 'name' => $participant->name, 'team_name' => $participant->team_name, 'short_name' => $participant->publicShortName(), 'logo_url' => $participant->logo_url, 'inverse_logo_url' => $participant->inverse_logo_url]
                                    : null,
                            ];
                        })->values(),
                        'has_standings' => $standings->isNotEmpty(),
                    ];
                });
        }

        $allFixtures = Fixture::query()
            ->join('events', fn ($join) => $join->on('events.id', '=', 'matches.event_id')
                ->whereNull('events.deleted_at'))
            ->with([
                'event:id,name,slug,sport_id,sport_category_id',
                'event.sport:id,name',
                'event.sportCategory:id,name',
                'pool:id,name',
                'homeParticipant:id,name,team_name,logo_path,inverse_logo_path',
                'awayParticipant:id,name,team_name,logo_path,inverse_logo_path',
                'result',
            ])
            ->when($sportIds !== null, fn ($q) => $q->whereIn('events.sport_id', $sportIds))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = trim($request->string('search')->toString());
                $q->where(function ($q) use ($search) {
                    $q->where('matches.venue', 'like', "%{$search}%")
                        ->orWhere('matches.venue_unit', 'like', "%{$search}%")
                        ->orWhere('matches.match_code', 'like', "%{$search}%")
                        ->orWhere('matches.notes', 'like', "%{$search}%")
                        ->orWhere('matches.match_number', 'like', "%{$search}%")
                        ->orWhereHas('event', fn ($event) => $event->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('pool', fn ($pool) => $pool->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('homeParticipant', fn ($participant) => $participant->where('name', 'like', "%{$search}%")->orWhere('team_name', 'like', "%{$search}%"))
                        ->orWhereHas('awayParticipant', fn ($participant) => $participant->where('name', 'like', "%{$search}%")->orWhere('team_name', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('status'), fn ($q) => $q->where('matches.status', $request->string('status')->toString()))
            ->select('matches.*')
            ->orderBy('events.name')
            ->orderBy('matches.match_number')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Fixture $fixture) => $this->withPlaceholders($fixture));

        $hasGroupFixtures = $selectedEvent
            && Fixture::query()->where('event_id', $selectedEvent->id)->where('stage', KnockoutStageService::STAGE_GROUP)->exists();

        $hasKnockoutStage = $selectedEvent ? $this->knockoutStageService->hasKnockoutStage($selectedEvent) : false;
        $knockout = [
            'has_stage' => $hasKnockoutStage,
            // A league (round robin) event ends with its table: no knockout to offer.
            'enabled' => $hasKnockoutStage || ($selectedEvent && $selectedEvent->format !== KnockoutStageService::FORMAT_LEAGUE),
            'seeded' => (bool) $selectedEvent?->isSeededKnockout(),
            'can_seed' => $selectedEvent ? $this->knockoutStageService->canSeed($selectedEvent) : false,
            'qualification_approved' => (bool) $selectedEvent?->performancesApproved(),
            'league_complete' => $selectedEvent ? $this->knockoutStageService->leagueComplete($selectedEvent) : false,
            'semis_resolved' => $selectedEvent ? $this->knockoutStageService->semiFinalsResolved($selectedEvent) : false,
            'can_schedule' => $hasGroupFixtures && $selectedEvent->pools_count >= 2,
            'event_slug' => $selectedEvent?->slug,
            'fixtures' => $selectedEvent
                ? $this->knockoutStageService->fixtures($selectedEvent)->map(fn (Fixture $fixture) => $this->withPlaceholders($fixture))->values()
                : [],
        ];

        $response = Inertia::render('Matches/Index', [
            'events' => $events,
            'drawnEventIds' => $drawnEventIds,
            'selectedEventId' => $selectedEvent?->id,
            'pools' => $pools,
            'allFixtures' => $allFixtures,
            'knockout' => $knockout,
            // allFixtures is paginated across every event, so the selected event's totals come from here.
            'selectedSummary' => $selectedEvent ? [
                'total' => Fixture::query()->where('event_id', $selectedEvent->id)->count(),
                'completed' => Fixture::query()->where('event_id', $selectedEvent->id)->where('status', 'completed')->count(),
            ] : null,
            'participants' => Participant::query()->active()->orderBy('name')->get(['id', 'name', 'slug']),
            'canManage' => $user->hasAnyRole(['super-admin', 'org-admin', 'admin-sport', 'technical-sport']),
        ]);

        return $response;
    }

    public function store(StoreMatchRequest $request, StoreMatch $action): RedirectResponse
    {
        $event = Event::query()->findOrFail($request->validated('event_id'));
        $organization = $event->organization;
        abort_unless($organization, 404);

        Gate::authorize('create', [Fixture::class, $event->sport_id]);

        $conflicts = app(MatchScheduleConflictValidator::class)
            ->conflictsFor($organization, $request->validated());

        if ($blocking = MatchScheduleConflictValidator::blocking($conflicts)) {
            return redirect()->back()
                ->with('error', $this->conflictMessage($blocking))
                ->withErrors(['scheduled_at' => 'The schedule clashes with an existing match.']);
        }

        $match = $action->handle(
            $organization,
            $request->validated()
        );
        app(SportStaffNotifier::class)->matchScheduled($match, $request->user(), true);

        return $this->savedWithWarnings(redirect()->back()->with('success', 'Match created successfully.'), $conflicts);
    }

    public function update(UpdateMatchRequest $request, Fixture $match, UpdateMatch $action): RedirectResponse
    {
        Gate::authorize('update', $match);
        $targetEventId = $request->validated('event_id');
        if ($targetEventId !== null && $targetEventId !== $match->event_id) {
            Gate::authorize('moveToEvent', [$match, Event::query()->findOrFail($targetEventId)]);
        }
        $organization = $match->organization;
        abort_unless($organization, 404);

        $conflicts = app(MatchScheduleConflictValidator::class)
            ->conflictsFor($organization, $request->validated(), $match->id);

        if ($blocking = MatchScheduleConflictValidator::blocking($conflicts)) {
            return redirect()->back()
                ->with('error', $this->conflictMessage($blocking))
                ->withErrors(['scheduled_at' => 'The schedule clashes with an existing match.']);
        }

        $before = [$match->scheduled_at?->toIso8601String(), $match->venue, $match->venue_unit];
        $updated = $action->handle(
            $organization,
            $match->id,
            $request->validated()
        );

        // Only a new time or place is news for the people running the sport.
        if ($before !== [$updated->scheduled_at?->toIso8601String(), $updated->venue, $updated->venue_unit]) {
            app(SportStaffNotifier::class)->matchScheduled($updated, $request->user(), false);
        }

        return $this->savedWithWarnings(redirect()->back()->with('success', 'Match updated successfully.'), $conflicts);
    }

    public function destroy(Fixture $match, DeleteMatch $action): RedirectResponse
    {
        Gate::authorize('delete', $match);
        $organization = $match->organization;
        abort_unless($organization, 404);

        $action->handle(
            $organization,
            $match->id
        );

        return redirect()->back()->with('success', 'Match deleted successfully.');
    }

    public function generateKnockout(Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);

        try {
            if ($event->isSeededKnockout()) {
                $count = $this->knockoutStageService->generateSeeded($event);

                activity()
                    ->performedOn($event)
                    ->causedBy(auth()->user())
                    ->event('generate_knockout')
                    ->withProperties(['fixtures' => $count, 'seeded' => true])
                    ->log("Seeded knockout generated for '{$event->name}': {$count} fixtures");
                app(SportStaffNotifier::class)->fixturesGenerated($event, auth()->user(), $count);

                return redirect()->back()->with('success', "Bracket generated from the qualification ranking: {$count} fixtures. Set their code, time and venue.");
            }

            if (! $this->knockoutStageService->leagueComplete($event)) {
                $count = $this->knockoutStageService->scheduleBracket($event);

                activity()
                    ->performedOn($event)
                    ->causedBy(auth()->user())
                    ->event('schedule_knockout')
                    ->withProperties(['fixtures' => $count])
                    ->log("Knockout schedule created for '{$event->name}': {$count} fixtures");
                app(SportStaffNotifier::class)->fixturesGenerated($event, auth()->user(), $count);

                return redirect()->back()->with('success', "Knockout schedule created: {$count} fixtures. Set their code, time and venue; the semi-finals are filled automatically when the group stage is complete.");
            }

            $count = $this->knockoutStageService->generate($event);

            activity()
                ->performedOn($event)
                ->causedBy(auth()->user())
                ->event('generate_knockout')
                ->withProperties(['fixtures' => $count])
                ->log("Knockout stage generated for '{$event->name}': {$count} fixtures");
            app(SportStaffNotifier::class)->fixturesGenerated($event, auth()->user(), $count);

            return redirect()->back()->with('success', $count === 2
                ? 'Semi-finals filled from the group standings.'
                : "Knockout stage generated: {$count} fixtures created.");
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /** Adds home_placeholder / away_placeholder labels for knockout sides not known yet. */
    private function withPlaceholders(Fixture $fixture): Fixture
    {
        $labels = $this->knockoutStageService->placeholders($fixture);
        $fixture->setAttribute('home_placeholder', $labels['home']);
        $fixture->setAttribute('away_placeholder', $labels['away']);

        return $fixture;
    }

    /** Adds a warning naming athletes who also play another match at the same time. */
    private function savedWithWarnings(RedirectResponse $response, array $conflicts): RedirectResponse
    {
        $warnings = MatchScheduleConflictValidator::warnings($conflicts);
        if ($warnings === []) {
            return $response;
        }

        $count = count($warnings);
        $details = MatchScheduleConflictValidator::describe($warnings, 3);

        return $response->with('warning', "Saved, but athletes also play {$count} other match(es) at that time: {$details}. "
            .'They must choose one sport; let the team managers know.');
    }

    private function conflictMessage(array $conflicts): string
    {
        $count = count($conflicts);
        $details = MatchScheduleConflictValidator::describe($conflicts);

        return "Schedule clash detected: the match conflicts with {$count} existing fixture(s): {$details}. "
            .'Reschedule, change the venue or court / table, or adjust the squads to continue.';
    }
}
