<?php

namespace App\Http\Controllers;

use App\Actions\Sports\CreateSport;
use App\Actions\Sports\DeleteSport;
use App\Actions\Sports\UpdateSport;
use App\Http\Requests\Sport\StoreSportRequest;
use App\Http\Requests\Sport\UpdateSportRequest;
use App\Models\Session;
use App\Models\Sport;
use App\Services\PublicPortalService;
use App\Services\SportIconService;
use App\Support\LeagueRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SportController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Sport::class);

        // Defensive query (prevent 500 on unmigrated prod DB)
        $sports = $this->safePaginatedQuery(function () use ($request) {
            return Sport::with('organization', 'categories', 'documents')
                ->when($request->filled('search'), fn ($query) => $query->where(function ($q) use ($request) {
                    $search = trim($request->string('search')->toString());
                    $q->where('name', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%");
                }))
                ->orderBy('name')
                ->paginate(15)
                ->withQueryString();
        });

        return Inertia::render('Sports/Index', [
            'sports' => $sports,
            'sessions' => Session::query()->orderByDesc('start_date')->get(['id', 'name']),
        ]);
    }

    public function store(StoreSportRequest $request, CreateSport $action, SportIconService $iconService, PublicPortalService $publicPortal): RedirectResponse
    {
        Gate::authorize('create', Sport::class);

        $data = $request->validated();
        unset($data['icon_file']);
        if (is_array($data['scoring_profile'] ?? null)) {
            $data['scoring_profile'] = LeagueRules::normalizeProfile($data['scoring_profile']);
        }

        if ($request->hasFile('icon_file')) {
            $data['icon'] = $iconService->store($request->file('icon_file'));
        }

        $sport = $action->handle($data);
        $publicPortal->forgetForOrganization($sport->organization_id);

        return redirect()->route('sports.index')
            ->with('success', 'Sport created successfully.');
    }

    public function update(UpdateSportRequest $request, Sport $sport, UpdateSport $action, SportIconService $iconService, PublicPortalService $publicPortal): RedirectResponse
    {
        Gate::authorize('update', $sport);

        $data = $request->validated();
        unset($data['icon_file']);
        if (is_array($data['scoring_profile'] ?? null)) {
            $data['scoring_profile'] = LeagueRules::normalizeProfile($data['scoring_profile']);
        }

        $previousIcon = null;

        if ($request->hasFile('icon_file')) {
            $previousIcon = $sport->icon;
            $data['icon'] = $iconService->store($request->file('icon_file'));
        }

        $action->handle($sport, $data);
        $publicPortal->forgetForOrganization($sport->organization_id);

        if ($previousIcon !== null) {
            $iconService->delete($previousIcon);
        }

        return redirect()->route('sports.index')
            ->with('success', 'Sport updated successfully.');
    }

    public function destroy(Sport $sport, DeleteSport $action, PublicPortalService $publicPortal): RedirectResponse
    {
        Gate::authorize('delete', $sport);

        $organizationId = $sport->organization_id;
        $action->handle($sport);
        $publicPortal->forgetForOrganization($organizationId);

        return redirect()->route('sports.index')
            ->with('success', 'Sport deleted successfully.');
    }
}
