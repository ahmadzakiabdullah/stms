<?php

namespace App\Http\Controllers;

use App\Actions\Results\DeleteResult;
use App\Actions\Results\StoreResult;
use App\Actions\Results\TransitionResult;
use App\Actions\Results\UpdateResult;
use App\Http\Requests\Result\StoreResultRequest;
use App\Http\Requests\Result\UpdateResultRequest;
use App\Models\Event;
use App\Models\Fixture;
use App\Models\Participant;
use App\Models\Result;
use App\Models\SquadMember;
use App\Notifications\MatchResultNotification;
use App\Services\PublicPortalService;
use App\Services\ResultSheetService;
use App\Services\SportStaffNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ResultController extends Controller
{
    public function __construct(
        private readonly SportStaffNotifier $staffNotifier,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Result::class);

        $dataLoadFailed = false;

        $user = auth()->user();
        $canApproveResults = $user->hasRole(['super-admin', 'org-admin', 'technical-sport']);
        $scopeToAdminSports = $user->hasRole('admin-sport') && ! $user->hasRole(['super-admin', 'org-admin', 'technical-sport']);
        $sportIds = $scopeToAdminSports ? $user->sports()->pluck('sports.id') : null;

        // Not paginated: the page filters by event, counts and totals on the
        // client, so it needs every result. A page of 25 hid whole events.
        $results = $this->safeCollectionQuery(function () use ($sportIds, $request) {
            $query = Result::query()
                ->join('matches', fn ($join) => $join->on('matches.id', '=', 'results.match_id')
                    ->whereNull('matches.deleted_at'))
                ->join('events', fn ($join) => $join->on('events.id', '=', 'matches.event_id')
                    ->whereNull('events.deleted_at'))
                ->with([
                    'match.event',
                    'match.event.sport:id,name,scoring_mode,scoring_profile',
                    'match.event.sportCategory:id,name',
                    'match.pool:id,name',
                    'match.homeParticipant:id,name,team_name,logo_path,inverse_logo_path',
                    'match.awayParticipant:id,name,team_name,logo_path,inverse_logo_path',
                    'winner:id,name,team_name',
                    'scoringEvents.squadMember:id,name',
                ])
                ->select('results.*')
                ->orderBy('events.name')
                ->orderBy('matches.match_number');

            if ($sportIds !== null) {
                $query->whereIn('events.sport_id', $sportIds);
            }

            if ($request->filled('event_id')) {
                $query->where('events.id', $request->string('event_id')->toString());
            }

            if ($request->filled('search')) {
                $search = trim($request->string('search')->toString());
                $query->where(function ($query) use ($search) {
                    $query->where('results.notes', 'like', "%{$search}%")
                        ->orWhere('matches.match_number', 'like', "%{$search}%")
                        ->orWhere('matches.match_code', 'like', "%{$search}%")
                        ->orWhere('events.name', 'like', "%{$search}%")
                        ->orWhereHas('match.pool', fn ($pool) => $pool->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('match.homeParticipant', fn ($participant) => $participant->where('name', 'like', "%{$search}%")->orWhere('team_name', 'like', "%{$search}%"))
                        ->orWhereHas('match.awayParticipant', fn ($participant) => $participant->where('name', 'like', "%{$search}%")->orWhere('team_name', 'like', "%{$search}%"));
                });
            }

            return $query->get();
        }, function () use (&$dataLoadFailed) {
            $dataLoadFailed = true;

            return collect();
        });

        $matches = Fixture::query()
            ->with([
                'event:id,name,sport_id,sport_category_id',
                'event.sportCategory:id,name',
                'pool:id,name',
                'homeParticipant:id,name,team_name,logo_path,inverse_logo_path',
                'awayParticipant:id,name,team_name,logo_path,inverse_logo_path',
                'event.sport:id,name,scoring_mode,scoring_profile',
            ])
            ->whereDoesntHave('result')
            ->whereNotNull('home_participant_id')
            ->whereNotNull('away_participant_id')
            ->whereHas('event', function ($q) use ($sportIds) {
                $q->whereNull('deleted_at');

                if ($sportIds !== null) {
                    $q->whereIn('sport_id', $sportIds);
                }
            })
            ->orderBy(Event::select('name')->whereColumn('id', 'matches.event_id'))
            ->orderBy('match_number')
            ->get(['id', 'match_number', 'match_code', 'event_id', 'pool_id', 'round', 'stage', 'home_participant_id', 'away_participant_id', 'status', 'scheduled_at']);

        $scoringMembers = SquadMember::query()
            ->with('eventParticipant:id,event_id,participant_id')
            ->where('is_active', true)
            ->whereIn('role', SquadMember::ATHLETE_ROLES)
            ->whereHas('eventParticipant', fn ($query) => $query->where('status', 'confirmed'))
            ->get(['id', 'name', 'event_participant_id'])
            ->groupBy(fn ($member) => $member->eventParticipant?->event_id.'|'.$member->eventParticipant?->participant_id);

        $attachScoringMembers = function ($match) use ($scoringMembers) {
            if (($match->event?->sport?->scoring_mode ?? 'none') !== 'individual') {
                return $match;
            }

            $match->setAttribute('scoring_members', collect([$match->home_participant_id, $match->away_participant_id])
                ->filter()
                ->flatMap(fn ($participantId) => $scoringMembers->get($match->event_id.'|'.$participantId, collect()))
                ->map(fn ($member) => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'participant_id' => $member->eventParticipant?->participant_id,
                ])
                ->values());

            return $match;
        };

        $matches = $matches->map($attachScoringMembers)->values();
        $results->each(fn ($result) => $result->match && $attachScoringMembers($result->match));

        $events = Event::query()
            ->with('sport:id,name')
            ->when($sportIds !== null, fn ($q) => $q->whereIn('sport_id', $sportIds))
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'sport_id']);

        $response = Inertia::render('Results/Index', [
            'results' => $results,
            'matches' => $matches,
            'participants' => Participant::query()->active()->orderBy('name')->get(['id', 'name', 'slug']),
            'events' => $events,
            'canManage' => $user->hasAnyRole(['super-admin', 'org-admin', 'admin-sport', 'technical-sport']),
            'canApproveResults' => $canApproveResults,
            'canUnlockResults' => $canApproveResults,
        ]);

        if ($dataLoadFailed) {
            $response->with('error', 'Failed to load some data. Please run "php artisan migrate" on the server (database may be out of date).');
        }

        return $response;
    }

    public function store(StoreResultRequest $request, StoreResult $action): RedirectResponse
    {
        $match = Fixture::query()->with('event')
            ->findOrFail($request->validated('match_id'));
        $organization = $match->organization;
        abort_unless($organization, 404);
        $sportId = $match->event->sport_id;

        Gate::authorize('create', [Result::class, $sportId]);

        $result = $action->handle(
            $organization,
            $request->validated()
        );

        $this->notifyMatchParticipants($result, 'recorded');
        $this->staffNotifier->resultAwaitingApproval($result, $request->user(), 'recorded');

        return $this->afterSave($request)
            ->with('success', 'Result recorded successfully.');
    }

    /**
     * The court-side result sheet: pick a sport and a day, then type each
     * score as the match ends.
     */
    public function record(Request $request, ResultSheetService $sheet): Response
    {
        Gate::authorize('viewAny', Result::class);

        return Inertia::render('Results/Record', $sheet->dataFor(
            $request->user(),
            $request->string('sport')->toString() ?: null,
            $request->string('day')->toString() ?: null,
        ));
    }

    /**
     * Mark a match as being played now (live on the public schedule), or undo it.
     * Only before a result exists: saving a result completes the match.
     */
    public function setLive(Request $request, Fixture $match, PublicPortalService $portal): RedirectResponse
    {
        $match->loadMissing('event:id,sport_id');
        Gate::authorize('create', [Result::class, $match->event?->sport_id]);
        $live = $request->validate(['live' => ['required', 'boolean']])['live'];

        if ($match->result()->exists() || in_array($match->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['live' => 'This match already has a result or was cancelled.']);
        }
        if ($live && (! $match->home_participant_id || ! $match->away_participant_id)) {
            throw ValidationException::withMessages(['live' => 'Both teams must be known before the match starts.']);
        }

        $match->update(['status' => $live ? 'in_progress' : 'scheduled']);
        $portal->forgetForOrganization($match->organization_id);

        return redirect()->back(fallback: route('results.record'));
    }

    /** Saves from the result sheet return to it; the rest go to the results list. */
    private function afterSave(Request $request): RedirectResponse
    {
        return $request->input('return_to') === 'record'
            ? redirect()->back(fallback: route('results.record'))
            : redirect()->route('results.index');
    }

    public function update(UpdateResultRequest $request, Result $result, UpdateResult $action): RedirectResponse
    {
        Gate::authorize('update', $result);
        $organization = $result->organization;
        abort_unless($organization, 404);
        $wasApproved = $result->status === Result::STATUS_APPROVED;

        $result = $action->handle(
            $organization,
            $result->id,
            $request->validated()
        );

        $this->notifyMatchParticipants($result, 'updated');
        $this->staffNotifier->resultAwaitingApproval($result, $request->user(), 'updated');

        return $this->afterSave($request)
            ->with('success', $wasApproved && $result->status === Result::STATUS_SUBMITTED
                ? 'Result updated. It was sent back for approval.'
                : 'Result updated successfully.');
    }

    public function destroy(Result $result, DeleteResult $action): RedirectResponse
    {
        Gate::authorize('delete', $result);
        $organization = $result->organization;
        abort_unless($organization, 404);

        $action->handle(
            $organization,
            $result->id
        );

        $this->notifyMatchParticipants($result, 'removed');

        return redirect()->route('results.index')
            ->with('success', 'Result deleted successfully.');
    }

    public function submit(Result $result, TransitionResult $action): RedirectResponse
    {
        Gate::authorize('submit', $result);
        $organization = $result->organization;
        abort_unless($organization, 404);
        $action->handle($organization, $result, auth()->user(), 'submit');

        return redirect()->route('results.index')->with('success', 'Result submitted for approval.');
    }

    public function approve(Result $result, TransitionResult $action): RedirectResponse
    {
        Gate::authorize('approve', $result);
        $organization = $result->organization;
        abort_unless($organization, 404);
        $result = $action->handle($organization, $result, auth()->user(), 'approve');
        $this->staffNotifier->resultsSignedOff($result, auth()->user(), 'approve');

        return redirect()->route('results.index')->with('success', 'Result approved successfully.');
    }

    /**
     * Approve several submitted results at once (the technical-sport desk).
     * Results the user may not approve, or that are no longer submitted, are
     * skipped and counted, so one stale row does not block the rest.
     */
    public function approveBatch(Request $request, TransitionResult $action): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['uuid'],
        ]);
        $ids = array_values(array_unique($validated['ids']));

        $approved = collect();
        foreach (Result::query()->whereIn('id', $ids)->get() as $result) {
            $organization = $result->organization;

            if (! $organization || $result->status !== Result::STATUS_SUBMITTED || Gate::denies('approve', $result)) {
                continue;
            }

            try {
                $approved->push($action->handle($organization, $result, $request->user(), 'approve'));
            } catch (ValidationException) {
                // Changed by someone else meanwhile: counted as skipped below.
            }
        }

        if ($approved->isEmpty()) {
            return redirect()->back()->with('error', 'No results were approved. They may have been approved or changed already.');
        }

        $this->staffNotifier->resultsSignedOff($approved, $request->user(), 'approve');
        $skipped = count($ids) - $approved->count();

        return redirect()->back()->with('success', ($approved->count() === 1 ? '1 result approved.' : "{$approved->count()} results approved.")
            .($skipped > 0 ? " {$skipped} skipped." : ''));
    }

    public function lock(Result $result, TransitionResult $action): RedirectResponse
    {
        Gate::authorize('lock', $result);
        $organization = $result->organization;
        abort_unless($organization, 404);
        $result = $action->handle($organization, $result, auth()->user(), 'lock');
        $this->staffNotifier->resultsSignedOff($result, auth()->user(), 'lock');

        return redirect()->route('results.index')->with('success', 'Result locked successfully.');
    }

    public function unlock(Request $request, Result $result, TransitionResult $action): RedirectResponse
    {
        Gate::authorize('unlock', $result);
        $validated = $request->validate([
            'correction_reason' => ['required', 'string', 'max:500'],
        ]);
        $organization = $result->organization;
        abort_unless($organization, 404);
        $result = $action->handle($organization, $result, auth()->user(), 'unlock', $validated['correction_reason']);
        $this->staffNotifier->resultsSignedOff($result, auth()->user(), 'unlock', $validated['correction_reason']);

        return redirect()->route('results.index')->with('success', 'Result unlocked successfully.');
    }

    private function notifyMatchParticipants(Result $result, string $action): void
    {
        $match = $result->match()->with(['event', 'homeParticipant', 'awayParticipant'])->first();
        $result->loadMissing('winner');

        if (! $match) {
            return;
        }

        $users = collect([$match->home_participant_id, $match->away_participant_id])
            ->filter()
            ->unique()
            ->flatMap(fn ($participantId) => Participant::find($participantId)?->users ?? collect())
            ->unique(fn ($user) => $user->getKey());

        foreach ($users as $user) {
            $user->notify(new MatchResultNotification($result, $action));
        }
    }
}
