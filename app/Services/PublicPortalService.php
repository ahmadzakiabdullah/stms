<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Pool;
use App\Models\Result;
use App\Models\Session;
use App\Models\Setting;
use App\Models\Sport;
use App\Models\SportDocument;
use App\Models\SquadMember;
use App\Support\MatchCode;
use App\Support\VenueLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class PublicPortalService
{
    private const ATHLETES_PER_PAGE = 24;

    private const TEAMS_PER_PAGE = 12;

    public function __construct(
        private readonly RankingService $rankingService,
        private readonly PublicWeatherService $weatherService,
        private readonly LeagueTableService $leagueTableService,
    ) {}

    private const LOCAL_TIMEZONE = 'Asia/Kuala_Lumpur';

    /** Upper bound for "today's matches" on the homepage; a full SAF day is about 70. */
    private const TODAY_LIMIT = 150;

    /** The homepage carries "today's matches", so its entry is per Malaysian calendar day. */
    private function portalCacheKey(string $sessionId, int|string $limit): string
    {
        $day = $limit === 'all' ? '' : ':'.now(self::LOCAL_TIMEZONE)->toDateString();

        return 'public-portal:v24:'.$sessionId.':'.$limit.$day;
    }

    public function data(?int $limit = 12): array
    {
        $session = $this->publicSession();
        if (! $session) {
            return $this->emptyData();
        }

        $cacheKey = $this->portalCacheKey($session->id, $limit ?? 'all');

        return Cache::flexible($cacheKey, [120, 600], function () use ($session, $limit): array {
            return $this->buildData($session, $limit);
        });
    }

    /**
     * Lightweight shared context for public sub-pages that do not need the
     * homepage dashboard payload (fixtures, medals, weather, contact data).
     */
    public function publicContext(): array
    {
        $session = $this->publicSession();
        if (! $session) {
            return ['app_name' => config('app.name'), 'session_branding' => ['logo_url' => null, 'inverse_logo_url' => null], 'competition' => null];
        }

        $appName = Setting::query()
            ->where('organization_id', $session->organization_id)
            ->where('key', 'app_name')
            ->value('value');

        return [
            'app_name' => filled($appName) ? $appName : config('app.name'),
            'session_branding' => [
                'logo_url' => $session->logo_url,
                'inverse_logo_url' => $session->inverse_logo_url,
            ],
            'competition' => [
                'name' => $session->name,
                'organization' => $session->organization?->name,
                'start_date' => $session->start_date?->toDateString(),
                'end_date' => $session->end_date?->toDateString(),
                'event_registration_start_date' => $session->event_registration_start_date?->toDateString(),
                'event_registration_deadline' => $session->event_registration_deadline?->toDateString(),
                'squad_registration_start_date' => $session->squad_registration_start_date?->toDateString(),
                'squad_registration_deadline' => $session->squad_registration_deadline?->toDateString(),
            ],
        ];
    }

    public function forget(?string $sessionId = null): void
    {
        if ($sessionId) {
            foreach ([12, 'all'] as $limit) {
                Cache::forget('public-portal:v2:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v3:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v4:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v5:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v6:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v7:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v8:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v9:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v10:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v11:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v12:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v13:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v14:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v15:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v16:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v17:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v18:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v19:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v20:'.$sessionId.':'.$limit);
                Cache::forget('public-portal:v21:'.$sessionId.':'.$limit);
                Cache::forget($this->portalCacheKey($sessionId, $limit));
            }
            Cache::forget('public-athletes:v1:'.$sessionId);
            Cache::forget('public-athletes:v2:'.$sessionId);
            Cache::forget('public-athletes:v3:'.$sessionId);
            Cache::forget('public-faculties:v1:'.$sessionId);
            Cache::forget('public-venues:v1:'.$sessionId);
            Cache::forget('public-sports:v1:'.$sessionId);
            Cache::forget('public-sports:v2:'.$sessionId);
            Cache::forget('public-medals:v1:'.$sessionId);
            $organizationId = Session::query()->whereKey($sessionId)->value('organization_id');
            if ($organizationId) {
                Sport::query()->where('organization_id', $organizationId)->pluck('slug')
                    ->filter()
                    ->each(function (string $slug) use ($sessionId): void {
                        Cache::forget('public-sport:v1:'.$sessionId.':'.$slug);
                        Cache::forget('public-sport:v2:'.$sessionId.':'.$slug);
                        Cache::forget('public-sport:v3:'.$sessionId.':'.$slug);
                        Cache::forget('public-sport:v4:'.$sessionId.':'.$slug);
                        Cache::forget('public-sport:v5:'.$sessionId.':'.$slug);
                        Cache::forget('public-sport:v6:'.$sessionId.':'.$slug);
                        Cache::forget('public-sport:v7:'.$sessionId.':'.$slug);
                        Cache::forget('public-sport:v8:'.$sessionId.':'.$slug);
                    });
            }

            return;
        }

        $session = $this->publicSession();
        if ($session) {
            $this->forget($session->id);
        }
    }

    public function forgetForOrganization(string $organizationId): void
    {
        $session = $this->publicSession();

        if ($session && $session->organization_id === $organizationId) {
            $this->forget($session->id);
        }
    }

    public function athleteDirectory(array $filters = []): array
    {
        $view = ($filters['view'] ?? 'teams') === 'athletes' ? 'athletes' : 'teams';
        $q = trim((string) ($filters['q'] ?? ''));
        $sport = trim((string) ($filters['sport'] ?? ''));
        $category = trim((string) ($filters['category'] ?? ''));
        $faculty = trim((string) ($filters['faculty'] ?? ''));
        $letter = mb_strtoupper(trim((string) ($filters['letter'] ?? '')));
        $sort = (string) ($filters['sort'] ?? 'name');
        $page = max(1, (int) ($filters['page'] ?? 1));

        $session = $this->publicSession();
        if (! $session) {
            return $this->emptyAthleteDirectory($view, $q, $sport, $category, $faculty, $letter, $sort);
        }

        try {
            $base = Cache::flexible('public-athletes:v3:'.$session->id, [120, 600], fn (): array => $this->buildAthleteDirectory($session));
        } catch (\Throwable $e) {
            report($e);

            return [
                ...$this->emptyAthleteDirectory($view, $q, $sport, $category, $faculty, $letter, $sort),
                'error' => 'athlete_directory_unavailable',
            ];
        }

        $athletes = $this->sortRows($this->filterAthleteRows($base['athletes'], $q, $sport, $category, $faculty, $letter), $sort);
        $rosters = $this->sortRows($this->filterRosterRows($base['rosters'], $q, $sport, $category, $faculty, $letter), $sort);

        $perPage = $view === 'athletes' ? self::ATHLETES_PER_PAGE : self::TEAMS_PER_PAGE;
        $total = $view === 'athletes' ? count($athletes) : count($rosters);

        $paginator = new LengthAwarePaginator(
            array_slice($view === 'athletes' ? $athletes : $rosters, ($page - 1) * $perPage, $perPage),
            $total,
            $perPage,
            $page,
            [
                'path' => route('public.athletes'),
                'query' => array_filter([
                    'view' => $view === 'athletes' ? 'athletes' : null,
                    'q' => $q !== '' ? $q : null,
                    'sport' => $sport !== '' ? $sport : null,
                    'category' => $category !== '' ? $category : null,
                    'faculty' => $faculty !== '' ? $faculty : null,
                    'letter' => $letter !== '' ? $letter : null,
                    'sort' => $sort !== 'name' ? $sort : null,
                ], fn ($value) => $value !== null),
            ],
        );

        return [
            'view' => $view,
            'filters' => ['q' => $q, 'sport' => $sport, 'category' => $category, 'faculty' => $faculty, 'letter' => $letter, 'sort' => $sort],
            'letters' => $this->availableLetters($base['athletes'], $q, $sport, $category, $faculty),
            'athletes' => $view === 'athletes' ? $paginator : null,
            'rosters' => $view === 'teams' ? $paginator : null,
            'counts' => ['teams' => count($rosters), 'athletes' => count($athletes)],
            'faculties' => $base['faculties'],
            'sports' => $base['sports'],
            'categories' => $base['categories'],
            'stats' => $base['stats'],
            'updated_at' => $base['updated_at'],
        ];
    }

    /**
     * Public medal standings: the full official tally (every active faculty,
     * including those without medals) plus the medallists of each event.
     */
    public function medalsDirectory(): array
    {
        $session = $this->publicSession();
        if (! $session) {
            return $this->emptyMedalsDirectory();
        }

        try {
            return Cache::flexible('public-medals:v1:'.$session->id, [60, 300], fn (): array => $this->buildMedalsDirectory($session));
        } catch (\Throwable $e) {
            report($e);

            return [...$this->emptyMedalsDirectory(), 'error' => 'medals_directory_unavailable'];
        }
    }

    private function buildMedalsDirectory(Session $session): array
    {
        $organizationId = $session->organization_id;
        $tally = $this->rankingService->calculateMedalTallyForSession($session)->keyBy('participant_id');

        $standings = Participant::query()
            ->where('organization_id', $organizationId)
            ->where('session_id', $session->id)
            ->active()
            ->get(['id', 'name', 'name_ms', 'logo_path', 'inverse_logo_path'])
            ->map(function (Participant $participant) use ($tally): array {
                $row = $tally->get($participant->id);
                $total = (int) ($row['total_medals'] ?? 0);

                return [
                    'id' => $participant->id,
                    'name' => $participant->name,
                    'name_ms' => $participant->name_ms,
                    'logo_url' => $participant->logo_url,
                    'inverse_logo_url' => $participant->inverse_logo_url,
                    // Faculties without a medal are listed unranked at the bottom.
                    'rank' => $total > 0 ? ($row['rank'] ?? null) : null,
                    'gold' => (int) ($row['gold'] ?? 0),
                    'silver' => (int) ($row['silver'] ?? 0),
                    'bronze' => (int) ($row['bronze'] ?? 0),
                    'total' => $total,
                ];
            })
            ->sort(fn (array $a, array $b): int => [$a['rank'] ?? PHP_INT_MAX, $a['name']] <=> [$b['rank'] ?? PHP_INT_MAX, $b['name']])
            ->values();

        $events = $session->events()
            ->where('events.organization_id', $organizationId)
            ->with(['sport:id,name,name_ms,slug', 'sportCategory:id,name'])
            ->get();

        // Same rule as the tally: official placings from EventPodiumService.
        $podium = app(EventPodiumService::class);
        $medalsByEvent = $events->mapWithKeys(fn (Event $event) => [$event->id => $podium->medals($event)]);
        $participants = Participant::query()
            ->whereIn('id', $medalsByEvent->flatten()->unique()->values())
            ->get(['id', 'name', 'name_ms', 'logo_path', 'inverse_logo_path'])
            ->keyBy('id');

        $medallist = function (array $participantIds) use ($participants): ?array {
            $participant = $participants->get($participantIds[0] ?? null);

            return $participant ? [
                'id' => $participant->id,
                'name' => $participant->name,
                'name_ms' => $participant->name_ms,
                'logo_url' => $participant->logo_url,
                'inverse_logo_url' => $participant->inverse_logo_url,
            ] : null;
        };

        $eventRows = $events
            ->filter(fn (Event $event) => filled($event->sport?->name))
            ->map(function (Event $event) use ($medalsByEvent, $medallist): array {
                $medals = $medalsByEvent->get($event->id);

                return [
                    'id' => $event->id,
                    'name' => $event->name,
                    'category' => $event->sportCategory?->name,
                    'sport' => $event->sport->name,
                    'sport_ms' => $event->sport->name_ms,
                    'sport_slug' => $event->sport->slug,
                    'end_date' => ($event->end_date ?? $event->start_date)?->toDateString(),
                    'gold' => $medallist($medals['gold']),
                    'silver' => $medallist($medals['silver']),
                    'bronze' => $medallist($medals['bronze']),
                ];
            })
            ->sortBy([['sport', 'asc'], ['name', 'asc']])
            ->values();

        return [
            'standings' => $standings->all(),
            'events' => $eventRows->all(),
            'stats' => [
                'events' => $eventRows->count(),
                'decided' => $eventRows->filter(fn (array $event) => $event['gold'] !== null)->count(),
                'gold' => $standings->sum('gold'),
                'silver' => $standings->sum('silver'),
                'bronze' => $standings->sum('bronze'),
            ],
            'updated_at' => now()->toIso8601String(),
        ];
    }

    private function emptyMedalsDirectory(): array
    {
        return [
            'standings' => [],
            'events' => [],
            'stats' => ['events' => 0, 'decided' => 0, 'gold' => 0, 'silver' => 0, 'bronze' => 0],
            'updated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Public sports directory: one compact summary per sport in the public
     * session. Per-event detail (quotas, groups, documents) lives on the
     * sport page so this payload stays small.
     */
    public function sportsDirectory(): array
    {
        $session = $this->publicSession();
        if (! $session) {
            return $this->emptySportsDirectory();
        }

        try {
            return Cache::flexible('public-sports:v2:'.$session->id, [120, 600], fn (): array => $this->buildSportsDirectory($session));
        } catch (\Throwable $e) {
            report($e);

            return [...$this->emptySportsDirectory(), 'error' => 'sports_directory_unavailable'];
        }
    }

    /** A timed event of the sport has confirmed entries (timed events have no group draw). */
    private function hasTimedEntries(Collection $events): bool
    {
        return $events->contains(fn (Event $event) => $event->recordsPerformances() && (int) $event->confirmed_entries_count > 0);
    }

    /**
     * Timed events (e.g. cycling) for the public schedule. They have no
     * matches, so the schedule lists them by their event dates instead.
     */
    private function timedScheduleEvents(Collection $events): array
    {
        return $events->filter(fn (Event $event) => $event->isRankedByPerformance())
            ->sortBy(fn (Event $event) => [$event->start_date?->toDateString() ?? '9999-12-31', $event->name])
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'name' => $event->name,
                'sport' => $event->sport?->name,
                'sport_slug' => $event->sport?->slug,
                'category' => $event->sportCategory?->name,
                'start_date' => $event->start_date?->toDateString(),
                'end_date' => $event->end_date?->toDateString(),
                'venues' => collect($event->venues ?? [])->filter()->values()->all(),
                'entries' => (int) $event->confirmed_entries_count,
                'official' => $event->performancesApproved(),
            ])
            ->values()
            ->all();
    }

    private function buildSportsDirectory(Session $session): array
    {
        $events = $session->events()
            ->where('events.organization_id', $session->organization_id)
            ->with(['sport:id,name,name_ms,slug,icon', 'sportCategory:id,name'])
            ->withCount(['pools', 'eventParticipants as confirmed_entries_count' => fn ($query) => $query->where('status', EventParticipant::STATUS_CONFIRMED)])
            ->get()
            ->filter(fn (Event $event) => filled($event->sport?->name));

        $documentCounts = SportDocument::query()
            ->where('organization_id', $session->organization_id)
            ->where('session_id', $session->id)
            ->where('is_published', true)
            ->whereIn('sport_id', $events->pluck('sport_id')->unique()->values())
            ->selectRaw('sport_id, COUNT(*) as aggregate')
            ->groupBy('sport_id')
            ->pluck('aggregate', 'sport_id');

        $sports = $events->groupBy('sport_id')->map(function ($sportEvents) use ($documentCounts): array {
            $sport = $sportEvents->first()->sport;
            $starts = $sportEvents->map(fn (Event $event) => $event->start_date ?? $event->end_date)->filter();
            $ends = $sportEvents->map(fn (Event $event) => $event->end_date ?? $event->start_date)->filter();

            return [
                'name' => $sport->name,
                'name_ms' => $sport->name_ms,
                'slug' => $sport->slug,
                'icon' => $sport->icon,
                'categories' => $sportEvents->map(fn (Event $event) => $event->sportCategory?->name)->filter()->unique()->sort()->values()->all(),
                'events' => $sportEvents->count(),
                'start_date' => $starts->min()?->toDateString(),
                'end_date' => $ends->max()?->toDateString(),
                'venues' => $sportEvents->pluck('venues')->flatten()->filter()->unique()->sort()->values()->all(),
                'has_groups' => $sportEvents->sum('pools_count') > 0,
                'has_entries' => $this->hasTimedEntries($sportEvents),
                'documents' => (int) ($documentCounts[$sport->id] ?? 0),
            ];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return [
            'sports' => $sports->all(),
            'stats' => [
                'sports' => $sports->count(),
                'events' => $events->count(),
                'venues' => $sports->pluck('venues')->flatten()->unique()->count(),
                'days' => $this->competitionDayCount($events),
            ],
            'updated_at' => ($events->max('updated_at') ?? now())->toIso8601String(),
        ];
    }

    /** Distinct calendar days covered by the events' date ranges. */
    private function competitionDayCount($events): int
    {
        $days = [];
        foreach ($events as $event) {
            $start = $event->start_date ?? $event->end_date;
            $end = $event->end_date ?? $event->start_date;
            if (! $start || $end->lt($start) || $start->diffInDays($end) > 366) {
                continue;
            }
            for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
                $days[$day->toDateString()] = true;
            }
        }

        return count($days);
    }

    private function emptySportsDirectory(): array
    {
        return [
            'sports' => [],
            'stats' => ['sports' => 0, 'events' => 0, 'venues' => 0, 'days' => 0],
            'updated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Public faculty directory: every active faculty in the public session with
     * its contingent size, entries, sports and medal standing.
     */
    public function facultyDirectory(): array
    {
        $session = $this->publicSession();
        if (! $session) {
            return $this->emptyFacultyDirectory();
        }

        try {
            return Cache::flexible('public-faculties:v1:'.$session->id, [120, 600], fn (): array => $this->buildFacultyDirectory($session));
        } catch (\Throwable $e) {
            report($e);

            return [...$this->emptyFacultyDirectory(), 'error' => 'faculty_directory_unavailable'];
        }
    }

    private function buildFacultyDirectory(Session $session): array
    {
        $rosters = collect(Cache::flexible('public-athletes:v3:'.$session->id, [120, 600], fn (): array => $this->buildAthleteDirectory($session))['rosters'])
            ->keyBy('id');
        $medals = $this->rankingService->calculateMedalTallyForSession($session)
            ->filter(fn (array $row) => ($row['total_medals'] ?? 0) > 0)
            ->keyBy('participant_id');

        $faculties = Participant::query()
            ->where('organization_id', $session->organization_id)
            ->where('session_id', $session->id)
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'name_ms', 'logo_path', 'inverse_logo_path', 'updated_at'])
            ->map(function (Participant $participant) use ($rosters, $medals): array {
                $roster = $rosters->get($participant->id);
                $members = collect($roster['members'] ?? []);
                $events = collect($roster['events'] ?? []);
                $medal = $medals->get($participant->id);

                return [
                    'id' => $participant->id,
                    'name' => $participant->name,
                    'name_ms' => $participant->name_ms,
                    'logo_url' => $participant->logo_url,
                    'inverse_logo_url' => $participant->inverse_logo_url,
                    'athletes' => $members->whereIn('role', SquadMember::ATHLETE_ROLES)->unique('name')->count(),
                    'officials' => $members->whereIn('role', SquadMember::OFFICIAL_ROLES)->unique('name')->count(),
                    'events' => $events->count(),
                    'sports' => $events->map(fn (array $event) => ['name' => $event['sport'], 'name_ms' => $event['sport_ms']])
                        ->filter(fn (array $sport) => filled($sport['name']))->unique('name')->sortBy('name')->values()->all(),
                    'medals' => $medal ? [
                        'rank' => $medal['rank'] ?? null,
                        'gold' => (int) ($medal['gold'] ?? 0),
                        'silver' => (int) ($medal['silver'] ?? 0),
                        'bronze' => (int) ($medal['bronze'] ?? 0),
                        'total' => (int) ($medal['total_medals'] ?? 0),
                    ] : null,
                ];
            })->values();

        return [
            'faculties' => $faculties->all(),
            'stats' => [
                'faculties' => $faculties->count(),
                'athletes' => $faculties->sum('athletes'),
                'entries' => $faculties->sum('events'),
                'sports' => $faculties->flatMap(fn (array $faculty) => array_column($faculty['sports'], 'name'))->unique()->count(),
            ],
            'updated_at' => now()->toIso8601String(),
        ];
    }

    private function emptyFacultyDirectory(): array
    {
        return [
            'faculties' => [],
            'stats' => ['faculties' => 0, 'athletes' => 0, 'entries' => 0, 'sports' => 0],
            'updated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Public venue directory: every venue named on an event or fixture in the
     * public session, with the sports it hosts and its fixture workload.
     */
    public function venueDirectory(): array
    {
        $session = $this->publicSession();
        if (! $session) {
            return $this->emptyVenueDirectory();
        }

        try {
            return Cache::flexible('public-venues:v1:'.$session->id, [120, 600], fn (): array => $this->buildVenueDirectory($session));
        } catch (\Throwable $e) {
            report($e);

            return [...$this->emptyVenueDirectory(), 'error' => 'venue_directory_unavailable'];
        }
    }

    private function buildVenueDirectory(Session $session): array
    {
        $organizationId = $session->organization_id;
        $events = $session->events()
            ->where('events.organization_id', $organizationId)
            ->with('sport:id,name,name_ms,slug')
            ->get(['events.id', 'events.sport_id', 'events.venues']);
        $fixtures = Fixture::query()
            ->where('organization_id', $organizationId)
            ->whereIn('event_id', $events->pluck('id'))
            ->whereIn('status', ['scheduled', 'in_progress', 'completed'])
            ->where(function ($query): void {
                $query->where('status', '!=', 'completed')
                    ->orWhereDoesntHave('result')
                    ->orWhereHas('result', fn ($result) => $result->publiclyVisible());
            })
            ->get(['id', 'event_id', 'venue', 'status', 'scheduled_at', 'updated_at']);

        $eventsById = $events->keyBy('id');
        $eventVenues = fn (Event $event): array => collect($event->venues ?? [])
            ->map(fn ($venue) => trim((string) $venue))->filter()->unique()->values()->all();
        $venues = [];
        $touch = function (string $name) use (&$venues): void {
            $venues[$name] ??= [
                'name' => $name,
                'sports' => [],
                'events' => [],
                'fixtures' => ['total' => 0, 'upcoming' => 0, 'live' => 0, 'completed' => 0],
                'next_match_at' => null,
            ];
        };
        $addSport = function (string $name, Event $event) use (&$venues): void {
            if ($event->sport && filled($event->sport->name)) {
                $venues[$name]['sports'][$event->sport->name] = [
                    'name' => $event->sport->name,
                    'name_ms' => $event->sport->name_ms,
                    'slug' => $event->sport->slug,
                ];
            }
        };

        foreach ($events as $event) {
            foreach ($eventVenues($event) as $name) {
                $touch($name);
                $venues[$name]['events'][$event->id] = true;
                $addSport($name, $event);
            }
        }

        $now = now();
        foreach ($fixtures as $fixture) {
            $event = $eventsById->get($fixture->event_id);
            // Mirror the schedule page: a fixture without its own venue plays at the event's first venue.
            $name = trim((string) $fixture->venue) ?: ($event ? ($eventVenues($event)[0] ?? '') : '');
            if ($name === '') {
                continue;
            }

            $touch($name);
            if ($event) {
                $addSport($name, $event);
            }
            $venues[$name]['fixtures']['total']++;
            match ($fixture->status) {
                'in_progress' => $venues[$name]['fixtures']['live']++,
                'completed' => $venues[$name]['fixtures']['completed']++,
                default => $venues[$name]['fixtures']['upcoming']++,
            };

            if ($fixture->status === 'scheduled' && $fixture->scheduled_at && $fixture->scheduled_at->gte($now)) {
                $current = $venues[$name]['next_match_at'];
                if ($current === null || $fixture->scheduled_at->lt($current)) {
                    $venues[$name]['next_match_at'] = $fixture->scheduled_at;
                }
            }
        }

        $rows = collect($venues)->map(fn (array $venue): array => [
            'name' => $venue['name'],
            'sports' => collect($venue['sports'])->sortBy('name')->values()->all(),
            'events' => count($venue['events']),
            'fixtures' => $venue['fixtures'],
            'next_match_at' => $venue['next_match_at']?->toIso8601String(),
        ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return [
            'venues' => $rows->all(),
            'stats' => [
                'venues' => $rows->count(),
                'sports' => $rows->flatMap(fn (array $venue) => array_column($venue['sports'], 'name'))->unique()->count(),
                'fixtures' => $rows->sum(fn (array $venue) => $venue['fixtures']['total']),
                'live' => $rows->sum(fn (array $venue) => $venue['fixtures']['live']),
            ],
            'updated_at' => (collect([$session->updated_at, $fixtures->max('updated_at')])->filter()->max() ?? now())->toIso8601String(),
        ];
    }

    private function emptyVenueDirectory(): array
    {
        return [
            'venues' => [],
            'stats' => ['venues' => 0, 'sports' => 0, 'fixtures' => 0, 'live' => 0],
            'updated_at' => now()->toIso8601String(),
        ];
    }

    private function buildAthleteDirectory(Session $session): array
    {
        $tournamentIds = $session->tournaments()
            ->where('organization_id', $session->organization_id)
            ->pluck('id');
        $registrations = EventParticipant::query()
            ->where('organization_id', $session->organization_id)
            ->where('status', 'confirmed')
            ->whereHas('participant', fn ($query) => $query->where('session_id', $session->id)->where('is_active', true))
            ->whereHas('event', fn ($query) => $query->whereIn('tournament_id', $tournamentIds)->where('organization_id', $session->organization_id))
            ->with([
                'participant:id,name,name_ms,logo_path,inverse_logo_path',
                'event:id,name,name_ms,sport_id,sport_category_id',
                'event.sport:id,name,name_ms',
                'event.sportCategory:id,name,name_ms',
                'squadMembers' => fn ($query) => $query->where('is_active', true)->ordered(),
            ])->get();

        $rosters = $registrations->groupBy('participant_id')->map(function ($entries) {
            $participant = $entries->first()->participant;
            $members = $entries->flatMap->squadMembers
                ->unique(fn (SquadMember $member) => $member->name.'|'.$member->role)
                ->sortBy(fn (SquadMember $member) => $member->role === 'athlete_male' || $member->role === 'athlete_female' ? '1'.$member->name : '0'.$member->name)
                ->values();

            return [
                'id' => $participant?->id,
                'name' => $participant?->name,
                'name_ms' => $participant?->name_ms,
                'logo_url' => $participant?->logo_url,
                'inverse_logo_url' => $participant?->inverse_logo_url,
                'events' => $entries->map(fn (EventParticipant $entry) => [
                    'name' => $entry->event?->name,
                    'name_ms' => $entry->event?->name_ms,
                    'sport' => $entry->event?->sport?->name,
                    'sport_ms' => $entry->event?->sport?->name_ms,
                    'category' => $entry->event?->sportCategory?->name,
                    'category_ms' => $entry->event?->sportCategory?->name_ms,
                ])->unique(fn (array $event) => implode('|', [$event['name'], $event['sport'], $event['category']]))->sortBy('name')->values()->all(),
                'members' => $members->map(fn (SquadMember $member) => [
                    'name' => $member->name,
                    'role' => $member->role,
                ])->values()->all(),
            ];
        })->filter(fn (array $roster) => filled($roster['name']))->sortBy('name')->values();

        $members = $rosters->flatMap(fn (array $roster) => $roster['members']);
        $athletes = $registrations->flatMap(function (EventParticipant $entry) {
            $participant = $entry->participant;

            return $entry->squadMembers->whereIn('role', SquadMember::ATHLETE_ROLES)->map(fn (SquadMember $member) => [
                'id' => $member->id,
                'key' => $participant?->id.'|'.$member->name,
                'name' => $member->name,
                'faculty' => $participant?->name,
                'faculty_ms' => $participant?->name_ms,
                'faculty_logo_url' => $participant?->logo_url,
                'faculty_inverse_logo_url' => $participant?->inverse_logo_url,
                'events' => [[
                    'name' => $entry->event?->name,
                    'name_ms' => $entry->event?->name_ms,
                    'sport' => $entry->event?->sport?->name,
                    'sport_ms' => $entry->event?->sport?->name_ms,
                    'category' => $entry->event?->sportCategory?->name,
                    'category_ms' => $entry->event?->sportCategory?->name_ms,
                ]],
            ]);
        })->groupBy('key')->map(function ($entries) {
            $athlete = $entries->first();

            return [
                'id' => $athlete['id'],
                'name' => $athlete['name'],
                'faculty' => $athlete['faculty'],
                'faculty_ms' => $athlete['faculty_ms'],
                'faculty_logo_url' => $athlete['faculty_logo_url'],
                'faculty_inverse_logo_url' => $athlete['faculty_inverse_logo_url'],
                'events' => $entries->flatMap(fn (array $entry) => $entry['events'])->unique(fn (array $event) => implode('|', [$event['name'], $event['sport'], $event['category']]))->sortBy('name')->values()->all(),
            ];
        })->sortBy('name')->values();

        return [
            'rosters' => $rosters->all(),
            'athletes' => $athletes->all(),
            'faculties' => $rosters->map(fn (array $roster) => [
                'name' => $roster['name'],
                'name_ms' => $roster['name_ms'],
            ])->filter(fn (array $faculty) => filled($faculty['name']))
                ->unique('name')->sortBy('name')->values()->all(),
            'sports' => $registrations->map(fn (EventParticipant $entry) => $entry->event?->sport?->name)
                ->filter()->unique()->sort()->values()->all(),
            'categories' => $registrations->map(fn (EventParticipant $entry) => $entry->event?->sportCategory?->name)
                ->filter()->unique()->sort()->values()->all(),
            'stats' => [
                'teams' => $rosters->count(),
                'athletes' => $athletes->count(),
                'officials' => $members->whereIn('role', SquadMember::OFFICIAL_ROLES)->unique('name')->count(),
            ],
            'updated_at' => ($registrations->max('updated_at') ?: $session->updated_at)->toIso8601String(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $athletes
     * @return array<int, array<string, mixed>>
     */
    private function filterAthleteRows(array $athletes, string $q, string $sport, string $category, string $faculty, string $letter): array
    {
        $needle = mb_strtolower($q);

        return array_values(array_filter($athletes, function (array $athlete) use ($needle, $sport, $category, $faculty, $letter): bool {
            if ($needle !== '') {
                $haystack = array_merge(
                    [$athlete['name'] ?? null, $athlete['faculty'] ?? null, $athlete['faculty_ms'] ?? null],
                    array_merge(...array_map(fn (array $event) => [
                        $event['name'] ?? null,
                        $event['name_ms'] ?? null,
                        $event['sport'] ?? null,
                        $event['sport_ms'] ?? null,
                        $event['category'] ?? null,
                        $event['category_ms'] ?? null,
                    ], $athlete['events'] ?? [])),
                );

                if (! $this->containsNeedle($haystack, $needle)) {
                    return false;
                }
            }

            if ($faculty !== '' && (string) ($athlete['faculty'] ?? '') !== $faculty) {
                return false;
            }

            return $this->matchesEventFilters($athlete['events'] ?? [], $sport, $category)
                && $this->matchesLetter((string) ($athlete['name'] ?? ''), $letter);
        }));
    }

    /**
     * @param  array<int, array<string, mixed>>  $rosters
     * @return array<int, array<string, mixed>>
     */
    private function filterRosterRows(array $rosters, string $q, string $sport, string $category, string $faculty, string $letter): array
    {
        $needle = mb_strtolower($q);

        return array_values(array_filter($rosters, function (array $roster) use ($needle, $sport, $category, $faculty, $letter): bool {
            if ($needle !== '') {
                $haystack = array_merge(
                    [$roster['name'] ?? null, $roster['name_ms'] ?? null],
                    array_map(fn (array $member) => $member['name'] ?? null, $roster['members'] ?? []),
                    array_merge(...array_map(fn (array $event) => [
                        $event['name'] ?? null,
                        $event['name_ms'] ?? null,
                        $event['sport'] ?? null,
                        $event['sport_ms'] ?? null,
                        $event['category'] ?? null,
                        $event['category_ms'] ?? null,
                    ], $roster['events'] ?? [])),
                );

                if (! $this->containsNeedle($haystack, $needle)) {
                    return false;
                }
            }

            if ($faculty !== '' && (string) ($roster['name'] ?? '') !== $faculty) {
                return false;
            }

            return $this->matchesEventFilters($roster['events'] ?? [], $sport, $category)
                && $this->matchesLetter((string) ($roster['name'] ?? ''), $letter);
        }));
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function sortRows(array $rows, string $sort): array
    {
        usort($rows, function (array $a, array $b) use ($sort): int {
            if ($sort === 'faculty') {
                $facultyCompare = strcasecmp((string) ($a['faculty'] ?? ''), (string) ($b['faculty'] ?? ''));
                if ($facultyCompare !== 0) {
                    return $facultyCompare;
                }
            }

            $compare = strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));

            return $sort === 'name_desc' ? -$compare : $compare;
        });

        return $rows;
    }

    private function containsNeedle(array $values, string $needle): bool
    {
        foreach ($values as $value) {
            if (filled($value) && mb_strpos(mb_strtolower((string) $value), $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    private function matchesEventFilters(array $events, string $sport, string $category): bool
    {
        if ($sport !== '' && ! collect($events)->contains(fn (array $event) => ($event['sport'] ?? null) === $sport)) {
            return false;
        }

        if ($category !== '' && ! collect($events)->contains(fn (array $event) => ($event['category'] ?? null) === $category)) {
            return false;
        }

        return true;
    }

    private function matchesLetter(string $name, string $letter): bool
    {
        if ($letter === '') {
            return true;
        }

        $initial = mb_strtoupper(mb_substr(trim($name), 0, 1));

        if ($letter === '#') {
            return preg_match('/[A-Z]/', $initial) !== 1;
        }

        return $initial === $letter;
    }

    /**
     * @param  array<int, array<string, mixed>>  $athletes
     * @return array<int, string>
     */
    private function availableLetters(array $athletes, string $q, string $sport, string $category, string $faculty): array
    {
        $letters = [];

        foreach ($this->filterAthleteRows($athletes, $q, $sport, $category, $faculty, '') as $athlete) {
            $initial = mb_strtoupper(mb_substr(trim((string) ($athlete['name'] ?? '')), 0, 1));
            $letters[preg_match('/[A-Z]/', $initial) === 1 ? $initial : '#'] = true;
        }

        $keys = array_keys($letters);
        sort($keys);

        return $keys;
    }

    private function emptyAthleteDirectory(string $view, string $q, string $sport, string $category, string $faculty, string $letter, string $sort): array
    {
        return [
            'view' => $view,
            'filters' => ['q' => $q, 'sport' => $sport, 'category' => $category, 'faculty' => $faculty, 'letter' => $letter, 'sort' => $sort],
            'letters' => [],
            'athletes' => null,
            'rosters' => null,
            'counts' => ['teams' => 0, 'athletes' => 0],
            'faculties' => [],
            'sports' => [],
            'categories' => [],
            'stats' => ['teams' => 0, 'athletes' => 0, 'officials' => 0],
            'updated_at' => now()->toIso8601String(),
        ];
    }

    public function athleteProfile(string $squadMemberId): ?array
    {
        $session = $this->publicSession();
        if (! $session) {
            return null;
        }

        $member = SquadMember::query()
            ->whereKey($squadMemberId)
            ->where('is_active', true)
            ->whereHas('eventParticipant', function ($query) use ($session) {
                $query->where('organization_id', $session->organization_id)
                    ->where('status', 'confirmed')
                    ->whereHas('participant', fn ($participant) => $participant->where('session_id', $session->id)->where('is_active', true))
                    ->whereHas('event', fn ($event) => $event->whereIn('tournament_id', $session->tournaments()->pluck('id'))->where('organization_id', $session->organization_id));
            })
            ->with([
                'eventParticipant.participant:id,name,name_ms,logo_path,inverse_logo_path',
                'eventParticipant.event:id,name,sport_id,sport_category_id',
                'eventParticipant.event.sport:id,name,name_ms',
                'eventParticipant.event.sportCategory:id,name,name_ms',
            ])->first();

        if (! $member) {
            return null;
        }

        $entry = $member->eventParticipant;
        $participant = $entry->participant;
        $fixtures = Fixture::query()
            ->where('organization_id', $session->organization_id)
            ->where('event_id', $entry->event_id)
            ->where(function ($query) use ($participant) {
                $query->where('home_participant_id', $participant->id)->orWhere('away_participant_id', $participant->id);
            })
            ->with(['event:id,name,venues', 'result', 'homeParticipant:id,name,name_ms', 'awayParticipant:id,name,name_ms'])
            ->orderByDesc('scheduled_at')->orderByDesc('match_number')->get();

        $matches = $fixtures->map(function (Fixture $fixture) use ($participant) {
            $isHome = $fixture->home_participant_id === $participant->id;
            $result = $fixture->result;
            $outcome = null;
            if ($fixture->status === 'completed' && $result) {
                $outcome = $result->winner_participant_id === null
                    ? 'draw'
                    : ($result->winner_participant_id === $participant->id ? 'win' : 'loss');
            }

            return [
                'id' => $fixture->id,
                'event' => $fixture->event?->name,
                'opponent' => $isHome ? $fixture->awayParticipant?->name : $fixture->homeParticipant?->name,
                'opponent_ms' => $isHome ? $fixture->awayParticipant?->name_ms : $fixture->homeParticipant?->name_ms,
                'score_for' => $isHome ? $result?->score_home : $result?->score_away,
                'score_against' => $isHome ? $result?->score_away : $result?->score_home,
                'scheduled_at' => $fixture->scheduled_at?->toIso8601String(),
                'venue' => $fixture->venue ?: ($fixture->event?->venues[0] ?? null),
                'venue_label' => VenueLabel::format($fixture->venue ?: ($fixture->event?->venues[0] ?? null), $fixture->venue_unit),
                'status' => $fixture->status,
                'outcome' => $outcome,
            ];
        })->values();

        return [
            'athlete' => [
                'id' => $member->id,
                'name' => $member->name,
                'role' => $member->role,
                'faculty' => $participant->name,
                'logo_url' => $participant->logo_url,
                'inverse_logo_url' => $participant->inverse_logo_url,
                'sport' => $entry->event?->sport?->name,
                'sport_ms' => $entry->event?->sport?->name_ms,
                'category' => $entry->event?->sportCategory?->name,
                'category_ms' => $entry->event?->sportCategory?->name_ms,
                'event' => $entry->event?->name,
                'event_ms' => $entry->event?->name_ms,
            ],
            'stats' => [
                'matches' => $matches->where('status', 'completed')->count(),
                'wins' => $matches->where('outcome', 'win')->count(),
                'draws' => $matches->where('outcome', 'draw')->count(),
                'losses' => $matches->where('outcome', 'loss')->count(),
            ],
            'matches' => $matches->all(),
            'updated_at' => (($fixtures->max('updated_at') ?: $session->updated_at))->toIso8601String(),
        ];
    }

    /**
     * Public page for one sport: every event of that sport in the public
     * session, with its groups (teams in draw position order A1, A2, ...),
     * official standings, group fixtures and knockout fixtures.
     * Returns null when the sport has no event in the public session.
     */
    public function sportPage(string $sportSlug): ?array
    {
        $session = $this->publicSession();
        if (! $session) {
            return null;
        }

        return Cache::flexible(
            'public-sport:v8:'.$session->id.':'.$sportSlug,
            [60, 300],
            fn (): ?array => $this->buildSportPage($session, $sportSlug),
        );
    }

    /**
     * Add a short label and URL key to each event on a sport page. Event names repeat the
     * competition and sport ("SAF20 2026 - Bola Tampar - Lelaki"), so the leading parts every
     * event shares are dropped ("Lelaki") and the label's slug ("lelaki") becomes the event's
     * path segment, /sports/bola-tampar/lelaki. A key two events share falls back to the event id.
     *
     * @param  array<int, array<string, mixed>>  $events
     * @return array<int, array<string, mixed>>
     */
    private function withEventShortcuts(array $events): array
    {
        $labelOf = fn (array $event): string => $event['category'] && ! str_contains($event['name'], $event['category'])
            ? $event['name'].' · '.$event['category']
            : $event['name'];
        $parts = array_map(
            fn (array $event): array => array_values(array_filter(array_map('trim', preg_split('/\s+[-–—·|]\s+/u', $labelOf($event)) ?: []), fn (string $part) => $part !== '')),
            $events,
        );

        $common = 0;
        if (count($events) > 1) {
            $shortest = min(array_map('count', $parts));
            while ($common < $shortest - 1 && collect($parts)->every(fn (array $list) => mb_strtolower($list[$common]) === mb_strtolower($parts[0][$common]))) {
                $common++;
            }
        }

        $labels = array_map(
            fn (array $list, array $event): string => count($events) > 1 && $list !== [] ? implode(' · ', array_slice($list, $common)) : $labelOf($event),
            $parts,
            $events,
        );
        $slugs = array_map(fn (string $label): string => Str::slug($label), $labels);
        $counts = array_count_values(array_filter($slugs));

        return array_map(fn (array $event, string $label, string $slug): array => [
            ...$event,
            'short_label' => $label,
            'key' => $slug !== '' && $counts[$slug] === 1 ? $slug : $event['id'],
        ], $events, $labels, $slugs);
    }

    /**
     * @return array<int, string>
     */
    public function publicSportSlugs(): array
    {
        $session = $this->publicSession();
        if (! $session) {
            return [];
        }

        return $session->events()
            ->where('events.organization_id', $session->organization_id)
            ->with('sport:id,slug')
            ->get()
            ->pluck('sport.slug')
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Ranked results of a timed event. Before approval the table lists the
     * confirmed participants with empty times: unapproved times stay hidden,
     * like unapproved match scores.
     */
    private function publicPerformance(Event $event, callable $team): array
    {
        if (! $event->performancesApproved()) {
            $participants = EventParticipant::query()
                ->where('event_id', $event->id)
                ->where('status', EventParticipant::STATUS_CONFIRMED)
                ->with('participant:id,name,name_ms,slug,logo_path,inverse_logo_path')
                ->get()
                ->pluck('participant')
                ->filter()
                ->sortBy('name')
                ->values();

            return [
                'official' => false,
                'order' => $event->performanceOrder(),
                'kind' => $event->performanceKind(),
                'seeded' => $event->isSeededKnockout(),
                'lanes' => $this->publicRaceLanes($event, $team),
                'rows' => $participants->map(fn (Participant $participant) => [
                    'rank' => null,
                    'team' => $team($participant),
                    'value' => null,
                    'gap' => null,
                    'status' => 'ok',
                ])->all(),
            ];
        }

        $rows = app(PerformanceService::class)->sheet($event)
            ->filter(fn (array $row) => $row['rank'] !== null || $row['status'] !== 'ok');
        $participants = Participant::query()->whereIn('id', $rows->pluck('participant_id'))->get()->keyBy('id');
        $leader = $rows->firstWhere('rank', 1)['value'] ?? null;

        return [
            'official' => true,
            'order' => $event->performanceOrder(),
            'kind' => $event->performanceKind(),
            'seeded' => $event->isSeededKnockout(),
            'rows' => $rows->map(fn (array $row) => [
                'rank' => $row['rank'],
                'team' => $team($participants->get($row['participant_id'])),
                'value' => $row['value'],
                // A difference of encoded place counts means nothing.
                'gap' => $row['rank'] !== null && $leader !== null && ! $event->usesRaceResults() ? abs($row['value'] - $leader) : null,
                'status' => $row['status'],
                'tie_decided' => $row['tie_decided'],
            ])->filter(fn (array $row) => $row['team'] !== null)->values()->all(),
            'races' => $this->publicRaceResults($event, $team),
            'lanes' => $this->publicRaceLanes($event, $team),
        ];
    }

    /**
     * The lane draw of each race of a place-count or race-points event (e.g.
     * kayak heats), shown before the races are run.
     *
     * @return list<array{name: string, lanes: list<?array>}>
     */
    private function publicRaceLanes(Event $event, callable $team): array
    {
        $races = collect($event->usesRaceResults() ? array_values($event->race_results ?? []) : [])
            ->filter(fn (array $race) => collect($race['lanes'] ?? [])->filter()->isNotEmpty())
            ->values();
        if ($races->isEmpty()) {
            return [];
        }

        $participants = Participant::query()
            ->whereIn('id', $races->pluck('lanes')->flatten()->filter()->unique()->values())
            ->get(['id', 'name', 'name_ms', 'slug', 'logo_path', 'inverse_logo_path'])
            ->keyBy('id');

        return $races->map(fn (array $race) => [
            'name' => (string) ($race['name'] ?? ''),
            'lanes' => array_map(fn ($id) => $id ? $team($participants->get($id)) : null, array_values($race['lanes'])),
        ])->all();
    }

    /**
     * The top four of each race of an official place-count event (e.g. indoor
     * rowing 2000m, 1000m, relay), in the order they were recorded.
     *
     * @return list<array{name: string, places: list<?array>}>
     */
    private function publicRaceResults(Event $event, callable $team): array
    {
        $races = $event->usesRaceResults() ? array_values($event->race_results ?? []) : [];
        if ($races === []) {
            return [];
        }

        $participants = Participant::query()
            ->whereIn('id', collect($races)->pluck('places')->flatten()->filter()->unique()->values())
            ->get(['id', 'name', 'name_ms', 'slug', 'logo_path', 'inverse_logo_path'])
            ->keyBy('id');

        return array_map(fn (array $race) => [
            'name' => (string) ($race['name'] ?? ''),
            'places' => array_map(fn ($id) => $id ? $team($participants->get($id)) : null, array_values($race['places'] ?? [])),
            ...($event->isRacePoints() ? [
                'points' => array_map('intval', array_values($race['points'] ?? [0, 0, 0, 0])),
                'tiebreak' => (bool) ($race['tiebreak'] ?? false),
            ] : []),
        ], $races);
    }

    private function buildSportPage(Session $session, string $sportSlug): ?array
    {
        $organizationId = $session->organization_id;
        $sport = Sport::query()
            ->where('organization_id', $organizationId)
            ->where('slug', $sportSlug)
            ->first(['id', 'name', 'name_ms', 'slug', 'icon']);

        if (! $sport) {
            return null;
        }

        $events = $session->events()
            ->where('events.organization_id', $organizationId)
            ->where('events.sport_id', $sport->id)
            ->with([
                'sportCategory:id,name,quota_mode,max_athletes_total,max_male_athletes,max_female_athletes,min_male_athletes,min_female_athletes,max_officials',
                'pools' => fn ($query) => $query->orderBy('sort_order')->orderBy('name'),
                'pools.eventParticipants' => fn ($query) => $query
                    ->where('status', EventParticipant::STATUS_CONFIRMED)
                    ->orderByRaw('CASE WHEN seed_number IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('seed_number')
                    ->orderBy('created_at'),
                'pools.eventParticipants.participant:id,name,name_ms,slug,logo_path,inverse_logo_path',
            ])
            ->get();

        if ($events->isEmpty()) {
            return null;
        }

        $fixturesByEvent = Fixture::query()
            ->where('organization_id', $organizationId)
            ->whereIn('event_id', $events->pluck('id'))
            ->with(['event.sport', 'event.sportCategory', 'pool:id,name', 'homeParticipant:id,name,name_ms,slug,team_name,logo_path,inverse_logo_path', 'awayParticipant:id,name,name_ms,slug,team_name,logo_path,inverse_logo_path', 'result.scoringEvents.squadMember'])
            ->orderBy('match_number')
            ->get()
            ->groupBy('event_id');

        $team = fn (?Participant $participant) => $participant ? [
            'id' => $participant->id,
            'name' => $participant->name,
            'name_ms' => $participant->name_ms,
            'short_name' => $participant->publicShortName(),
            'logo_url' => $participant->logo_url,
            'inverse_logo_url' => $participant->inverse_logo_url,
        ] : null;

        $eventRows = $events->map(function (Event $event) use ($fixturesByEvent, $team) {
            $fixtures = ($fixturesByEvent->get($event->id) ?? collect())
                ->map(fn (Fixture $fixture) => $this->publicFixtureData($fixture));
            $participantsById = $event->pools
                ->flatMap(fn (Pool $pool) => $pool->eventParticipants->pluck('participant'))
                ->filter()
                ->keyBy('id');

            $groups = $event->pools->map(function (Pool $pool) use ($fixtures, $participantsById, $team) {
                $standings = $this->leagueTableService->standings($pool, officialOnly: true);
                $hasResults = $standings->contains(fn (array $row) => $row['played'] > 0);

                return [
                    'id' => $pool->id,
                    'name' => $pool->name,
                    'teams' => $pool->eventParticipants->values()->map(fn (EventParticipant $entry, int $index) => [
                        'slot' => $this->slotLabel($pool->name, $index + 1),
                        'team' => $team($entry->participant),
                    ])->filter(fn (array $row) => $row['team'] !== null)->values()->all(),
                    'standings' => $hasResults ? $standings->values()->map(fn (array $row) => [
                        'rank' => $row['rank'],
                        'team' => $team($participantsById->get($row['participant_id'])),
                        ...collect($row)->only(['played', 'won', 'drawn', 'lost', 'goals_for', 'goals_against', 'goal_difference', 'points', 'round_points'])->all(),
                    ])->filter(fn (array $row) => $row['team'] !== null)->values()->all() : [],
                    'fixtures' => $fixtures->filter(fn (array $match) => $match['pool_id'] === $pool->id)->values()->all(),
                ];
            })->values()->all();

            return [
                'id' => $event->id,
                'name' => $event->name,
                'category' => $event->sportCategory?->name,
                'format' => $event->format,
                'start_date' => $event->start_date?->toDateString(),
                'end_date' => $event->end_date?->toDateString(),
                'venues' => collect($event->venues ?? [])->filter()->values()->all(),
                'quota' => [
                    'mode' => $event->sportCategory?->quota_mode,
                    'total' => $event->sportCategory?->max_athletes_total,
                    'male' => $event->sportCategory?->max_male_athletes,
                    'female' => $event->sportCategory?->max_female_athletes,
                    'officials' => $event->sportCategory?->max_officials,
                    'min_male' => $event->sportCategory?->min_male_athletes,
                    'min_female' => $event->sportCategory?->min_female_athletes,
                ],
                'groups' => $groups,
                'qualifiers' => $this->publicQualifiers($event),
                'knockout' => $fixtures->filter(fn (array $match) => $match['pool_id'] === null || ($match['stage'] ?? 'group') !== 'group')->values()->all(),
                'performance' => $event->recordsPerformances() ? $this->publicPerformance($event, $team) : null,
            ];
        })->sortBy([['category', 'asc'], ['name', 'asc']])->values()->all();
        $eventRows = $this->withEventShortcuts($eventRows);

        return [
            ...$this->publicContext(),
            'sport' => ['name' => $sport->name, 'name_ms' => $sport->name_ms, 'slug' => $sport->slug, 'icon' => $sport->icon],
            'events' => $eventRows,
            'documents' => $sport->documents()
                ->where('organization_id', $organizationId)
                ->where('session_id', $session->id)
                ->where('is_published', true)
                ->get()
                ->map(fn (SportDocument $document) => [
                    'title' => $document->title,
                    'url' => $document->url,
                    'file_name' => $document->file_name,
                    'mime_type' => $document->mime_type,
                    'file_size' => $document->file_size,
                ])->values()->all(),
            'updated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Fixture payload for public pages. Scores of results that are not yet
     * approved stay hidden, matching the public schedule; result_pending
     * tells the card to say so instead of showing an empty final score.
     */
    private function publicFixtureData(Fixture $fixture): array
    {
        $data = $this->matchData($fixture);
        $isOfficial = $fixture->result && in_array($fixture->result->status, [Result::STATUS_APPROVED, Result::STATUS_LOCKED], true);
        $resultPending = $fixture->status === 'completed' && ! $isOfficial;

        if ($resultPending) {
            $data['score_home'] = null;
            $data['score_away'] = null;
            $data['scoring_events'] = [];
        }

        return [...$data, 'pool_id' => $fixture->pool_id, 'result_pending' => $resultPending];
    }

    /**
     * How many teams per group go on to the knockout stage, so the public
     * table can mark them: four for a single-group league with a
     * double-elimination playoff, the event's setting for a cross-group
     * bracket, and none for a league that ends at the table.
     */
    private function publicQualifiers(Event $event): ?int
    {
        if ($event->recordsPerformances()) {
            return null;
        }

        if (app(DoubleEliminationService::class)->exists($event)) {
            return DoubleEliminationService::QUALIFIERS;
        }

        return $event->pools->count() > 1 ? $event->qualifiers_per_pool : null;
    }

    /** "Group A" + 2 → "A2"; other group names fall back to "#2". */
    private function slotLabel(string $poolName, int $position): string
    {
        return preg_match('/(?:^|\s)([A-Za-z])$/', trim($poolName), $match)
            ? mb_strtoupper($match[1]).$position
            : '#'.$position;
    }

    private function buildData(Session $session, ?int $limit): array
    {
        $organizationId = $session->organization_id;
        $portalSettings = Setting::query()
            ->where('organization_id', $organizationId)
            ->whereIn('key', [
                'app_name',
                'secretariat_address',
                'secretariat_email',
                'secretariat_phone',
                'secretariat_facebook_url',
                'secretariat_instagram_url',
                'secretariat_tiktok_url',
                'secretariat_youtube_url',
            ])
            ->pluck('value', 'key')
            ->all();
        $tournamentIds = $session->tournaments()->where('organization_id', $organizationId)->pluck('id');
        $eventQuery = $session->events()->where('events.organization_id', $organizationId);

        $fixtureQuery = fn () => Fixture::query()->where('organization_id', $organizationId)
            ->whereHas('event', fn ($query) => $query->whereIn('tournament_id', $tournamentIds))
            ->with(['event.sport', 'event.sportCategory', 'pool:id,name', 'homeParticipant:id,name,name_ms,slug,team_name,logo_path,inverse_logo_path', 'awayParticipant:id,name,name_ms,slug,team_name,logo_path,inverse_logo_path', 'result.scoringEvents.squadMember']);

        $publiclyVisible = function ($query): void {
            $query->whereDoesntHave('result')
                ->orWhereHas('result', fn ($result) => $result->publiclyVisible());
        };
        $faculties = Participant::query()->where('organization_id', $organizationId)->where('session_id', $session->id)->active()
            ->orderBy('name')->get(['id', 'name', 'name_ms', 'slug', 'logo_path', 'inverse_logo_path']);

        if ($limit !== null) {
            // Homepage: every list it shows comes from one light query and one full load.
            $matchDay = $this->homeMatchDay($fixtureQuery, $publiclyVisible, $faculties->pluck('id'), $limit);
            $upcoming = collect($matchDay['upcoming']);
            $completed = collect($matchDay['results']);
            $completedCount = $matchDay['completed_count'];
            $homeExtras = ['today' => $matchDay['today'], 'faculty_fixtures' => $matchDay['faculty_fixtures']];
        } else {
            $upcoming = $fixtureQuery()->whereIn('status', ['scheduled', 'in_progress'])
                ->orderByRaw('scheduled_at IS NULL')
                ->orderBy('scheduled_at')
                ->orderBy('match_number')
                ->get()->map(fn (Fixture $fixture) => $this->matchData($fixture))->values();
            $publicCompletedQuery = fn () => $fixtureQuery()->where('status', 'completed')->where($publiclyVisible);
            $completed = $publicCompletedQuery()
                ->orderByDesc('scheduled_at')
                ->orderBy('match_number')
                ->get()->map(fn (Fixture $fixture) => $this->matchData($fixture))->values();
            $completedCount = $completed->count();
            // The schedule page lists every match already.
            $homeExtras = [];
        }
        // Draw-generated fixtures may exist before the organizer assigns a date.
        // Keep them visible publicly as "to be determined" instead of hiding the
        // entire schedule; dated fixtures remain first.
        $playableCount = $fixtureQuery()->whereIn('status', ['scheduled', 'in_progress', 'completed'])->count();
        $lastUpdated = collect([$session->updated_at, $fixtureQuery()->max('updated_at')])->filter()->max();

        // Reuse the catalog for counts, names and venues instead of querying events repeatedly.
        $catalogEvents = (clone $eventQuery)->with([
            'sport:id,name,slug,icon',
            'sportCategory:id,name,quota_mode,max_athletes_total,max_male_athletes,max_female_athletes,min_male_athletes,min_female_athletes,max_officials',
            'sport.documents' => fn ($query) => $query
                ->where('organization_id', $organizationId)
                ->where('session_id', $session->id)
                ->where('is_published', true),
        ])->withCount(['pools', 'eventParticipants as confirmed_entries_count' => fn ($query) => $query->where('status', EventParticipant::STATUS_CONFIRMED)])
            ->withExists(['matches as has_completed_match' => fn ($query) => $query->where('status', 'completed')])
            ->get();

        // An event is finished once it has an official gold, the same rule as the medal table.
        $podium = app(EventPodiumService::class);
        // Only events with a completed match or approved performances can have one, so the
        // podium (a few queries per event) is not worked out for events that have not started.
        $goldByEvent = $catalogEvents
            ->filter(fn (Event $event) => $event->has_completed_match || $event->performancesApproved())
            ->mapWithKeys(fn (Event $event) => [$event->id => $podium->medals($event)['gold']]);
        $goldIds = $goldByEvent->flatten()->unique()->values();
        $champions = $goldIds->isEmpty() ? collect() : Participant::query()
            ->whereIn('id', $goldIds)
            ->get(['id', 'name', 'name_ms', 'logo_path', 'inverse_logo_path'])
            ->keyBy('id');
        $championOf = function (Event $event) use ($goldByEvent, $champions): ?array {
            $champion = $champions->get($goldByEvent->get($event->id)[0] ?? null);

            return $champion ? [
                'event' => $event->name,
                'name' => $champion->name,
                'name_ms' => $champion->name_ms,
                'logo_url' => $champion->logo_url,
                'inverse_logo_url' => $champion->inverse_logo_url,
            ] : null;
        };

        return [
            ...$homeExtras,
            'app_name' => filled($portalSettings['app_name'] ?? null) ? $portalSettings['app_name'] : config('app.name'),
            'session_branding' => [
                'logo_url' => $session->logo_url,
                'inverse_logo_url' => $session->inverse_logo_url,
            ],
            'competition' => ['name' => $session->name, 'description' => $session->description,
                'start_date' => $session->start_date?->toDateString(), 'end_date' => $session->end_date?->toDateString(),
                'event_registration_start_date' => $session->event_registration_start_date?->toDateString(),
                'event_registration_deadline' => $session->event_registration_deadline?->toDateString(),
                'squad_registration_start_date' => $session->squad_registration_start_date?->toDateString(),
                'squad_registration_deadline' => $session->squad_registration_deadline?->toDateString(),
                'organization' => $session->organization?->name],
            'stats' => ['sports' => $catalogEvents->pluck('sport_id')->filter()->unique()->count(), 'events' => $catalogEvents->count(),
                'faculties' => Participant::query()->where('organization_id', $organizationId)->where('session_id', $session->id)->active()->count(),
                'completed_matches' => $completedCount, 'total_matches' => $playableCount],
            'sports_catalog' => $catalogEvents
                ->groupBy('sport_id')->map(fn ($events) => [
                    'name' => $events->first()->sport?->name,
                    'slug' => $events->first()->sport?->slug,
                    // True once any event of this sport has had its group draw.
                    'has_groups' => $events->sum('pools_count') > 0,
                    // Timed events (e.g. cycling) have no draw: ready once entries are confirmed.
                    'has_entries' => $this->hasTimedEntries($events),
                    'icon' => $events->first()->sport?->icon,
                    'events_total' => $events->count(),
                    'events_decided' => $events->filter(fn ($event) => filled($goldByEvent->get($event->id)))->count(),
                    'champions' => $events->sortBy('name')->map($championOf)->filter()->values()->all(),
                    'categories' => $events->map(fn ($event) => $event->sportCategory?->name)->filter()->unique()->sort()->values()->all(),
                    'events' => $events->map(fn ($event) => [
                        'name' => $event->name,
                        'category' => $event->sportCategory?->name,
                        'start_date' => $event->start_date?->toDateString(),
                        'end_date' => $event->end_date?->toDateString(),
                        'venues' => collect($event->venues ?? [])->filter()->values()->all(),
                        'quota' => [
                            'mode' => $event->sportCategory?->quota_mode,
                            'total' => $event->sportCategory?->max_athletes_total,
                            'male' => $event->sportCategory?->max_male_athletes,
                            'female' => $event->sportCategory?->max_female_athletes,
                            'officials' => $event->sportCategory?->max_officials,
                            'min_male' => $event->sportCategory?->min_male_athletes,
                            'min_female' => $event->sportCategory?->min_female_athletes,
                        ],
                    ])->sortBy('name')->values()->all(),
                    'documents' => ($events->first()->sport?->documents ?? collect())->map(fn ($document) => [
                        'title' => $document->title,
                        'url' => $document->url,
                        'file_name' => $document->file_name,
                        'mime_type' => $document->mime_type,
                        'file_size' => $document->file_size,
                    ])->values()->all(),
                ])->filter(fn ($sport) => filled($sport['name']))->sortBy('name')->values()->all(),
            'sports' => $catalogEvents->pluck('sport.name')->filter()->unique()->sort()->values()->all(),
            'faculties' => $faculties->map(fn (Participant $participant) => [
                'id' => $participant->id, 'short_name' => $participant->publicShortName(),
                'name' => $participant->name, 'name_ms' => $participant->name_ms, 'logo_url' => $participant->logo_url, 'inverse_logo_url' => $participant->inverse_logo_url,
            ])->values()->all(),
            'venues' => collect([
                ...$catalogEvents->pluck('venues')->flatten()->filter()->all(),
                ...$fixtureQuery()->whereNotNull('venue')->where('venue', '!=', '')->get(['venue'])->pluck('venue')->all(),
            ])->unique()->sort()->values()->all(),
            'upcoming' => $upcoming->all(),
            'results' => $completed->all(),
            // Only the schedule page (no limit) lists timed events.
            ...($limit === null ? ['timed_events' => $this->timedScheduleEvents($catalogEvents)] : []),
            'medals' => ($limit === null
                ? $this->rankingService->calculateMedalTallyForSession($session)
                : $this->rankingService->calculateMedalTallyForSession($session)->take(20))->values()->all(),
            'contact' => $this->contactData($portalSettings),
            'updated_at' => ($lastUpdated instanceof \DateTimeInterface ? $lastUpdated : now())->toIso8601String(),
            'weather' => $this->weatherService->current(),
        ];
    }

    /**
     * The homepage's match lists: the next and latest matches, every public match
     * scheduled today (Malaysian time), and each faculty's next match and latest
     * result. Picked from id-only rows, then only the chosen fixtures are loaded.
     *
     * @param  \Closure(): Builder  $fixtureQuery
     * @param  \Closure(Builder): void  $publiclyVisible
     * @param  Collection<int, string>  $facultyIds
     * @return array{upcoming: list<array>, results: list<array>, completed_count: int, today: list<array>, faculty_fixtures: array<string, array{next: ?array, last: ?array}>}
     */
    private function homeMatchDay(\Closure $fixtureQuery, \Closure $publiclyVisible, Collection $facultyIds, int $limit): array
    {
        $rows = $fixtureQuery()->setEagerLoads([])
            ->where(fn ($query) => $query->whereIn('status', ['scheduled', 'in_progress'])
                ->orWhere(fn ($completed) => $completed->where('status', 'completed')->where($publiclyVisible)))
            ->get(['id', 'home_participant_id', 'away_participant_id', 'status', 'scheduled_at', 'match_number']);
        $at = fn (Fixture $row): ?int => $row->scheduled_at?->getTimestamp();

        // Same order as the schedule queries: undated last, then by time and match number.
        $open = $rows->whereIn('status', ['scheduled', 'in_progress'])
            ->sort(fn (Fixture $a, Fixture $b) => [$at($a) === null, $at($a), $a->match_number] <=> [$at($b) === null, $at($b), $b->match_number])->values();
        // Newest first; undated results go last.
        $done = $rows->where('status', 'completed')
            ->sort(fn (Fixture $a, Fixture $b) => [$at($b) ?? PHP_INT_MIN, $a->match_number] <=> [$at($a) ?? PHP_INT_MIN, $b->match_number])->values();

        $dayStart = now(self::LOCAL_TIMEZONE)->startOfDay();
        [$from, $to] = [$dayStart->getTimestamp(), $dayStart->copy()->endOfDay()->getTimestamp()];
        $today = $rows->filter(fn (Fixture $row) => $at($row) !== null && $at($row) >= $from && $at($row) <= $to)
            ->sort(fn (Fixture $a, Fixture $b) => [$at($a), $a->match_number] <=> [$at($b), $b->match_number])
            ->take(self::TODAY_LIMIT)->values();

        $involves = fn (string $facultyId) => fn (Fixture $row) => in_array($facultyId, [$row->home_participant_id, $row->away_participant_id], true);
        $dated = $open->filter(fn (Fixture $row) => $at($row) !== null);
        $picks = $facultyIds->mapWithKeys(fn (string $id) => [$id => [
            'next' => $dated->first($involves($id))?->id,
            'last' => $done->first($involves($id))?->id,
        ]]);

        $ids = collect([
            ...$open->take($limit)->pluck('id'),
            ...$done->take($limit)->pluck('id'),
            ...$today->pluck('id'),
            ...$picks->flatten()->filter(),
        ])->unique()->values();
        $payloads = $ids->isEmpty() ? collect() : $fixtureQuery()->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Fixture $fixture) => [$fixture->id => $this->matchData($fixture)]);
        $payload = fn (?string $id) => $id !== null ? $payloads->get($id) : null;
        $list = fn (Collection $chosen) => $chosen->map(fn (Fixture $row) => $payload($row->id))->filter()->values()->all();

        return [
            'upcoming' => $list($open->take($limit)),
            'results' => $list($done->take($limit)),
            'completed_count' => $done->count(),
            'today' => $list($today),
            'faculty_fixtures' => $picks->map(fn (array $pick) => ['next' => $payload($pick['next']), 'last' => $payload($pick['last'])])->all(),
        ];
    }

    private function publicSession(): ?Session
    {
        $organizationSlug = config('app.public_org_slug');

        if (! $organizationSlug) {
            return null;
        }

        $organization = Organization::query()->active()
            ->where('slug', $organizationSlug)->first();

        if (! $organization) {
            return null;
        }

        return Session::query()->with('organization:id,name')
            ->forOrganization($organization->id)
            ->active()
            ->orderByDesc('start_date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }

    private ?KnockoutStageService $knockoutStage = null;

    private function matchData(Fixture $fixture): array
    {
        $participant = fn ($value) => $value ? [
            'id' => $value->id,
            'name' => $value->name,
            'name_ms' => $value->name_ms,
            'short_name' => $value instanceof Participant ? $value->publicShortName() : null,
            'logo_url' => $value->logo_url,
            'inverse_logo_url' => $value->inverse_logo_url,
        ] : null;
        $eventVenues = $fixture->event?->venues ?? [];
        $placeholders = ($this->knockoutStage ??= app(KnockoutStageService::class))->placeholders($fixture);

        $scorers = $fixture->result?->scoringEvents?->map(fn ($event) => [
            'participant_id' => $event->participant_id,
            'name' => $event->squadMember?->name,
            'event_type' => $event->event_type,
            'period' => $event->period,
            'minute' => $event->minute,
            'second' => $event->second,
        ])->values()->all() ?? [];

        return ['id' => $fixture->id, 'sport' => $fixture->event?->sport?->name, 'event' => $fixture->event?->name,
            'category' => $fixture->event?->sportCategory?->name, 'stage' => $fixture->stage, 'round' => $fixture->round, 'group' => $fixture->pool?->name,
            'match_number' => $fixture->match_number, 'match_code' => $fixture->match_code,
            'display_code' => MatchCode::effective($fixture->match_code, $fixture->match_number, $fixture->event?->sport?->name, $fixture->event?->sportCategory?->name, $fixture->event?->name),
            'scheduled_at' => $fixture->scheduled_at?->toIso8601String(),
            'venue' => $fixture->venue ?: ($eventVenues[0] ?? null),
            'venue_label' => VenueLabel::format($fixture->venue ?: ($eventVenues[0] ?? null), $fixture->venue_unit), 'status' => $fixture->status, 'home' => $participant($fixture->homeParticipant),
            'away' => $participant($fixture->awayParticipant), 'score_home' => $fixture->result?->score_home, 'score_away' => $fixture->result?->score_away,
            'home_placeholder' => $placeholders['home'], 'away_placeholder' => $placeholders['away'],
            'scoring_events' => $scorers];
    }

    private function emptyData(): array
    {
        return ['app_name' => config('app.name'), 'session_branding' => ['logo_url' => null, 'inverse_logo_url' => null], 'competition' => null, 'stats' => ['sports' => 0, 'events' => 0, 'faculties' => 0, 'completed_matches' => 0, 'total_matches' => 0],
            'sports' => [], 'sports_catalog' => [], 'faculties' => [], 'venues' => [], 'upcoming' => [], 'results' => [], 'medals' => [],
            'today' => [], 'faculty_fixtures' => [],
            'contact' => $this->contactData([]), 'updated_at' => now()->toIso8601String(),
            'weather' => $this->weatherService->current()];
    }

    private function contactData(array $settings): array
    {
        $value = static function (string $key) use ($settings): ?string {
            $candidate = trim((string) ($settings[$key] ?? ''));

            return $candidate !== '' ? $candidate : null;
        };

        $email = $value('secretariat_email');
        $phone = $value('secretariat_phone');

        return [
            'address' => $value('secretariat_address'),
            'email' => $email && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            'phone' => $phone && preg_match('/^\+?[0-9\s().-]{7,50}$/', $phone) === 1 ? $phone : null,
            'social' => [
                'facebook' => $this->safeHttpUrl($value('secretariat_facebook_url')),
                'instagram' => $this->safeHttpUrl($value('secretariat_instagram_url')),
                'tiktok' => $this->safeHttpUrl($value('secretariat_tiktok_url')),
                'youtube' => $this->safeHttpUrl($value('secretariat_youtube_url')),
            ],
        ];
    }

    private function safeHttpUrl(?string $value): ?string
    {
        if (! $value || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        return in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true)
            ? $value
            : null;
    }
}
