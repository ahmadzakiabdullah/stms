<?php

namespace App\Http\Controllers;

use App\Services\PublicPortalService;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class PublicPortalController extends Controller
{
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

    public function sport(string $sport, PublicPortalService $service): Response
    {
        $data = $service->sportPage($sport);
        abort_if($data === null, 404);

        return Inertia::render('Public/Sport', $data);
    }

    public function schedule(PublicPortalService $service): Response
    {
        $data = $service->data(null);
        $data['completed'] = $data['results'];

        return Inertia::render('Public/Schedule', $data);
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
