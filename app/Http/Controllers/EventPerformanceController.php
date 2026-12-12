<?php

namespace App\Http\Controllers;

use App\Actions\EventPerformances\SaveEventPerformances;
use App\Actions\EventPerformances\TransitionEventPerformances;
use App\Http\Requests\EventPerformance\SavePerformancesRequest;
use App\Http\Requests\EventPerformance\SaveRaceResultsRequest;
use App\Http\Requests\EventPerformance\SaveTieOrderRequest;
use App\Http\Requests\EventPerformance\UnapprovePerformancesRequest;
use App\Models\Event;
use App\Models\User;
use App\Services\PerformanceService;
use App\Services\SportStaffNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Result entry for timed events (e.g. cycling): one time per participant.
 */
class EventPerformanceController extends Controller
{
    public function __construct(
        private readonly SportStaffNotifier $staffNotifier,
    ) {}

    /**
     * The timed events the user records results for, so admin-sport and
     * technical-sport users have their own way in (the events list only
     * shows its actions to super-admins).
     */
    public function index(): Response
    {
        $user = auth()->user();
        abort_unless(
            $user->hasAnyRole(['super-admin', 'org-admin', ...User::SPORT_MANAGER_ROLES])
                || $user->checkPermissionTo('manage_results'),
            403
        );

        $query = Event::query()
            ->whereIn('format', Event::PERFORMANCE_FORMATS)
            ->with(['tournament:id,name', 'sport:id,name', 'sportCategory:id,name'])
            ->withCount([
                'eventParticipants as confirmed_count' => fn ($q) => $q->where('status', 'confirmed'),
                'performances as recorded_count',
            ])
            ->orderBy('start_date')
            ->orderBy('name');

        if ($user->hasRole('admin-sport') && ! $user->hasAnyRole(['super-admin', 'org-admin', 'technical-sport'])) {
            $query->whereIn('sport_id', $user->sports()->pluck('sports.id'));
        }

        $events = $query->get()
            ->filter(fn (Event $event) => $user->can('view', $event))
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'slug' => $event->slug,
                'name' => $event->name,
                'tournament' => $event->tournament?->name,
                'sport' => $event->sport?->name,
                'category' => $event->sportCategory?->name,
                'start_date' => $event->start_date?->toDateString(),
                'end_date' => $event->end_date?->toDateString(),
                'confirmed_count' => $event->confirmed_count,
                'recorded_count' => $event->recorded_count,
                'approved_at' => $event->performances_approved_at?->toIso8601String(),
                'kind' => $event->performanceKind(),
                'can_record' => $user->can('recordPerformances', $event),
            ])
            ->values()
            ->all();

        return Inertia::render('Performances/List', ['events' => $events]);
    }

    public function show(Event $event, PerformanceService $performanceService): Response|RedirectResponse
    {
        Gate::authorize('view', $event);

        if (! $event->recordsPerformances()) {
            return redirect()->route('events.draw-result', $event)
                ->with('error', 'Times can only be recorded for timed events.');
        }

        $event->load(['tournament:id,name', 'sport:id,name', 'sportCategory:id,name']);
        $user = auth()->user();

        return Inertia::render('Performances/Index', [
            'event' => [
                'id' => $event->id,
                'slug' => $event->slug,
                'name' => $event->name,
                'tournament' => $event->tournament?->name,
                'sport' => $event->sport?->name,
                'category' => $event->sportCategory?->name,
                'order' => $event->performanceOrder(),
                'kind' => $event->performanceKind(),
                'seeded' => $event->isSeededKnockout(),
                'approved_at' => $event->performances_approved_at?->toIso8601String(),
                'races' => $event->usesRaceResults() ? array_values($event->race_results ?? []) : [],
                'tie_order' => array_values($event->performance_tie_order ?? []),
            ],
            'rows' => $performanceService->sheet($event)->values()->all(),
            'canRecord' => $user->can('recordPerformances', $event),
            'canApprove' => $user->can('approvePerformances', $event),
        ]);
    }

    public function update(SavePerformancesRequest $request, Event $event, SaveEventPerformances $action): RedirectResponse
    {
        $action->handle($event, $request->validated('rows'));
        $this->staffNotifier->performancesAwaitingApproval($event->fresh(), $request->user());

        return redirect()->route('events.performances', $event)->with('success', 'Times saved.');
    }

    /** The top four of each race of a place-count event; the place counts follow from them. */
    public function updateRaces(SaveRaceResultsRequest $request, Event $event, PerformanceService $performanceService): RedirectResponse
    {
        $performanceService->saveRaceResults($event, $request->validated('races'));
        $this->staffNotifier->performancesAwaitingApproval($event->fresh(), $request->user());

        return redirect()->route('events.performances', $event)->with('success', 'Results by race saved.');
    }

    /** The organisers' order for teams still level after every tie-break. */
    public function updateTieOrder(SaveTieOrderRequest $request, Event $event, PerformanceService $performanceService): RedirectResponse
    {
        $tieOrder = $request->validated('tie_order');
        $performanceService->saveTieOrder($event, $tieOrder, $request->user());

        return redirect()->route('events.performances', $event)
            ->with('success', $tieOrder === [] ? 'Tie decision withdrawn.' : 'Tie decision saved.');
    }

    public function approve(Event $event, TransitionEventPerformances $action): RedirectResponse
    {
        Gate::authorize('approvePerformances', $event);
        $action->handle($event, auth()->user(), 'approve');
        $this->staffNotifier->performancesSignedOff($event, auth()->user(), 'approve');

        return redirect()->route('events.performances', $event)->with('success', 'Results approved. They are now official and public.');
    }

    public function unapprove(UnapprovePerformancesRequest $request, Event $event, TransitionEventPerformances $action): RedirectResponse
    {
        $action->handle($event, $request->user(), 'unapprove', $request->validated('reason'));
        $this->staffNotifier->performancesSignedOff($event, $request->user(), 'unapprove', $request->validated('reason'));

        return redirect()->route('events.performances', $event)->with('success', 'Approval withdrawn. The times can be corrected.');
    }
}
