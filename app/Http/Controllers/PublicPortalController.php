<?php

namespace App\Http\Controllers;

use App\Services\PublicPortalService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class PublicPortalController extends Controller
{
    private const SCHEDULE_TIMEZONE = 'Asia/Kuala_Lumpur';

    private const SCHEDULE_ALL_DAYS = 'all';

    private const SCHEDULE_TBC_DAY = 'tbc';

    public function __invoke(PublicPortalService $service): Response
    {
        return Inertia::render('Public/Index', $service->data());
    }

    public function contact(PublicPortalService $service): Response
    {
        return Inertia::render('Public/Contact', $service->data());
    }

    public function committee(PublicPortalService $service): Response
    {
        return Inertia::render('Public/Committee', $service->data());
    }

    public function studentCommittee(PublicPortalService $service): Response
    {
        return Inertia::render('Public/StudentCommittee', $service->data());
    }

    public function gameChairpersons(PublicPortalService $service): Response
    {
        return Inertia::render('Public/GameChairpersons', $service->data());
    }

    public function importantDates(PublicPortalService $service): Response
    {
        return Inertia::render('Public/ImportantDates', $service->data());
    }

    public function medals(PublicPortalService $service): Response
    {
        return Inertia::render('Public/Medals', [
            ...$service->publicContext(),
            ...$service->medalsDirectory(),
        ]);
    }

    public function sports(PublicPortalService $service): Response
    {
        return Inertia::render('Public/Sports', [
            ...$service->publicContext(),
            ...$service->sportsDirectory(),
        ]);
    }

    public function faculties(PublicPortalService $service): Response
    {
        return Inertia::render('Public/Faculties', [
            ...$service->publicContext(),
            ...$service->facultyDirectory(),
        ]);
    }

    public function venues(PublicPortalService $service): Response
    {
        return Inertia::render('Public/Venues', [
            ...$service->publicContext(),
            ...$service->venueDirectory(),
        ]);
    }

    public function sport(Request $request, string $sport, PublicPortalService $service, ?string $event = null): Response|RedirectResponse
    {
        $data = $service->sportPage($sport);
        abort_if($data === null, 404);

        // Old links carried the event as ?event=<uuid or key>; send them to its path.
        $requested = $event ?? ($request->filled('event') ? $request->string('event')->toString() : null);
        $selected = null;
        if ($requested !== null) {
            $selected = collect($data['events'])->first(fn (array $row) => $row['key'] === $requested || $row['id'] === $requested);
            abort_if($selected === null, 404);

            if ($event !== $selected['key']) {
                return redirect()->route('public.sports.show', ['sport' => $sport, 'event' => $selected['key']], 301);
            }
        }

        return Inertia::render('Public/Sport', [...$data, 'selected_event' => $selected['id'] ?? null]);
    }

    public function schedule(Request $request, PublicPortalService $service): Response
    {
        $data = $service->data(null);
        $matches = collect($data['upcoming'])->concat($data['results']);
        $dayOf = fn (array $match): string => $match['scheduled_at']
            ? CarbonImmutable::parse($match['scheduled_at'])->setTimezone(self::SCHEDULE_TIMEZONE)->toDateString()
            : self::SCHEDULE_TBC_DAY;
        $counts = $matches->countBy($dayOf);

        // Timed events (e.g. cycling) have no matches: they appear on every day they run.
        $timedEvents = $data['timed_events'] ?? [];
        foreach ($timedEvents as $event) {
            foreach ($this->timedEventDays($event) as $key) {
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }

        // A link to one match (?match=<id>, e.g. from the homepage) opens that match's day.
        $target = $matches->firstWhere('id', (string) $request->query('match', ''));
        $requested = $target ? $dayOf($target) : (string) $request->query('day', '');
        $today = now(self::SCHEDULE_TIMEZONE)->toDateString();
        $day = $requested === self::SCHEDULE_ALL_DAYS || $counts->has($requested)
            ? $requested
            : ($counts->has($today) ? $today : self::SCHEDULE_ALL_DAYS);

        // Only the chosen day's matches are sent: the whole schedule is several hundred KB,
        // too much for a phone on mobile data, and the page reloads it every minute on match days.
        $onDay = fn (array $list): array => $day === self::SCHEDULE_ALL_DAYS
            ? array_values($list)
            : array_values(array_filter($list, fn (array $match) => $dayOf($match) === $day));

        $days = $counts->keys()
            ->sort(fn (string $a, string $b) => ($a === self::SCHEDULE_TBC_DAY) <=> ($b === self::SCHEDULE_TBC_DAY) ?: strcmp($a, $b))
            ->map(fn (string $key) => ['key' => $key, 'count' => $counts[$key]])
            ->values()
            ->all();

        $upcoming = $onDay($data['upcoming']);
        $completed = $onDay($data['results']);
        // Homepage-only data the schedule never shows.
        unset($data['results'], $data['stats'], $data['medals']);

        return Inertia::render('Public/Schedule', [
            ...$data,
            'upcoming' => $upcoming,
            'completed' => $completed,
            'day' => $day,
            'days' => $days,
            'total_matches' => $matches->count(),
            'timed_events' => $day === self::SCHEDULE_ALL_DAYS
                ? $timedEvents
                : array_values(array_filter($timedEvents, fn (array $event) => in_array($day, $this->timedEventDays($event), true))),
            'total_timed_events' => count($timedEvents),
        ]);
    }

    /**
     * The schedule days (Y-m-d) a timed event runs on, or the "date to be
     * confirmed" day when it has no start date. Capped so a mistyped end
     * date cannot flood the day picker.
     *
     * @param  array{start_date: ?string, end_date: ?string}  $event
     * @return list<string>
     */
    private function timedEventDays(array $event): array
    {
        if (! $event['start_date']) {
            return [self::SCHEDULE_TBC_DAY];
        }

        $start = CarbonImmutable::parse($event['start_date']);
        $end = $event['end_date'] ? CarbonImmutable::parse($event['end_date']) : $start;
        $days = [];
        for ($day = $start; $day->lte($end) && count($days) < 31; $day = $day->addDay()) {
            $days[] = $day->toDateString();
        }

        return $days ?: [$start->toDateString()];
    }

    public function athletes(Request $request, PublicPortalService $service): Response
    {
        return Inertia::render('Public/Athletes', [
            ...$service->publicContext(),
            ...$service->athleteDirectory($request->only(['view', 'q', 'sport', 'category', 'faculty', 'letter', 'sort', 'page'])),
        ]);
    }

    public function athlete(string $squadMember, PublicPortalService $service): Response
    {
        $profile = $service->athleteProfile($squadMember);
        abort_unless($profile, 404);

        return Inertia::render('Public/Athlete', [
            ...$service->publicContext(),
            ...$profile,
        ]);
    }

    public function info(string $section, PublicPortalService $service): Response
    {
        abort_unless(in_array($section, ['news', 'downloads', 'faq', 'about', 'general'], true), 404);

        return Inertia::render('Public/Info', [...$service->data(), 'section' => $section]);
    }

    public function sitemap(PublicPortalService $service): HttpResponse
    {
        $urls = [
            ['location' => route('public.index'), 'priority' => '1.0'],
            ['location' => route('public.medals'), 'priority' => '0.8'],
            ['location' => route('public.sports'), 'priority' => '0.7'],
            ['location' => route('public.schedule'), 'priority' => '0.7'],
            ['location' => route('public.athletes'), 'priority' => '0.6'],
            ['location' => route('public.faculties'), 'priority' => '0.6'],
            ['location' => route('public.venues'), 'priority' => '0.5'],
            ['location' => route('public.news'), 'priority' => '0.4'],
            ['location' => route('public.downloads'), 'priority' => '0.4'],
            ['location' => route('public.faq'), 'priority' => '0.4'],
            ['location' => route('public.about'), 'priority' => '0.4'],
            ['location' => route('public.general-information'), 'priority' => '0.4'],
            ['location' => route('public.committee'), 'priority' => '0.4'],
            ['location' => route('public.student-committee'), 'priority' => '0.4'],
            ['location' => route('public.game-chairpersons'), 'priority' => '0.4'],
            ['location' => route('public.important-dates'), 'priority' => '0.4'],
            ['location' => route('public.contact'), 'priority' => '0.6'],
            ...array_map(
                fn (string $slug) => ['location' => route('public.sports.show', $slug), 'priority' => '0.6'],
                $service->publicSportSlugs(),
            ),
        ];

        $xml = view('sitemap', ['urls' => $urls])->render();

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): HttpResponse
    {
        $body = implode("\n", [
            'User-agent: *',
            'Allow: /',
            'Disallow: /dashboard',
            'Disallow: /manage/',
            'Disallow: /profile',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /forgot-password',
            'Disallow: /reset-password',
            'Disallow: /health',
            'Disallow: /storage/',
            'Disallow: /portal/',
            '',
            'Sitemap: '.route('public.sitemap'),
            '',
        ]);

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
