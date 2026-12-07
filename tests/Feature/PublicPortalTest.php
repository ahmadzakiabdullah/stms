<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Fixture;
use App\Models\MatchScoringEvent;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Pool;
use App\Models\Result;
use App\Models\Session;
use App\Models\Setting;
use App\Models\Sport;
use App\Models\SportCategory;
use App\Models\SportDocument;
use App\Models\SquadMember;
use App\Models\Tournament;
use App\Services\DoubleEliminationService;
use App\Services\PublicPortalService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

class PublicPortalTest extends TestCase
{
    use CreatesTenantUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'api.open-meteo.com/*' => Http::response(['current' => ['temperature_2m' => 30.2]]),
        ]);
    }

    public function test_public_portal_displays_only_active_session_data_without_contact_details(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'name' => 'Sukan Antara Fakulti 2026', 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $event = Event::factory()->forTournament($tournament)->create();
        $home = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti Teknologi Maklumat', 'email' => 'rahsia@example.test', 'inverse_logo_path' => 'logos/ftmk-inverse.svg', 'is_active' => true]);
        $away = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti Kejuruteraan', 'is_active' => true]);
        Fixture::factory()->scheduled()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id, 'scheduled_at' => now()->addDay()]);

        $this->get('/')->assertOk()->assertDontSee('rahsia@example.test')->assertInertia(fn (Assert $page) => $page
            ->component('Public/Index')->where('competition.name', 'Sukan Antara Fakulti 2026')
            ->where('stats.faculties', 2)->has('upcoming', 1)
            ->where('upcoming.0.home.name', 'Fakulti Teknologi Maklumat')
            ->where('upcoming.0.home.inverse_logo_url', $home->inverse_logo_url)
            ->where('weather.location', 'Durian Tunggal')
            ->where('weather.temperature', 30));
    }

    public function test_authenticated_user_is_shared_with_public_pages_for_dashboard_navigation(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug]);
        $admin = $this->createOrgAdmin($organization);

        $this->actingAs($admin)->get(route('public.sports'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.uuid', $admin->uuid));
    }

    public function test_index_php_redirects_to_the_canonical_public_url(): void
    {
        $this->get('/index.php')->assertRedirect('/')->assertStatus(301);
    }

    public function test_public_schedule_page_displays_configured_session_fixtures(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $event = Event::factory()->forTournament($tournament)->create();
        $home = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti A']);
        $away = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti B']);
        Fixture::factory()->scheduled()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id]);

        $this->get(route('public.schedule'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Schedule')->has('upcoming', 1)->where('upcoming.0.home.name', 'Fakulti A')->where('upcoming.0.away.name', 'Fakulti B'));
    }

    public function test_public_schedule_exposes_scorers_grouped_by_match_participant(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'scoring_mode' => 'individual', 'name' => 'Hockey']);
        $event = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id]);
        $home = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'FTKM']);
        $away = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'STEP']);
        $homeEntry = EventParticipant::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'participant_id' => $home->id, 'status' => 'confirmed']);
        $homeAthlete = SquadMember::factory()->create(['organization_id' => $organization->id, 'event_participant_id' => $homeEntry->id, 'name' => 'Ali Penjaring', 'role' => 'athlete_male']);
        $fixture = Fixture::factory()->completed()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id]);
        $result = Result::factory()->forOrganization($organization)->create(['match_id' => $fixture->id, 'score_home' => 1, 'score_away' => 0]);
        MatchScoringEvent::create(['organization_id' => $organization->id, 'result_id' => $result->id, 'match_id' => $fixture->id, 'participant_id' => $home->id, 'squad_member_id' => $homeAthlete->id, 'event_type' => 'goal', 'minute' => 18, 'points' => 1]);

        $this->get(route('public.schedule'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Schedule')
            ->where('completed.0.scoring_events.0.participant_id', $home->id)
            ->where('completed.0.scoring_events.0.name', 'Ali Penjaring')
            ->where('completed.0.scoring_events.0.minute', 18));
    }

    public function test_public_athletes_page_exposes_only_confirmed_active_rosters_without_sensitive_fields(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $event = Event::factory()->forTournament($tournament)->create();
        $faculty = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti Sukan', 'name_ms' => 'Fakulti Sukan Kejuruteraan', 'is_active' => true]);
        $registration = EventParticipant::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'participant_id' => $faculty->id, 'status' => 'confirmed']);
        SquadMember::factory()->create(['organization_id' => $organization->id, 'event_participant_id' => $registration->id, 'name' => 'Atlet Awam', 'role' => 'athlete_male', 'identification_no' => 'RAHSIA-123', 'phone' => '0129999999', 'is_active' => true]);
        SquadMember::factory()->create(['organization_id' => $organization->id, 'event_participant_id' => $registration->id, 'name' => 'Atlet Tidak Aktif', 'role' => 'athlete_female', 'is_active' => false]);
        $opponent = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti Lawan', 'is_active' => true]);
        $fixture = Fixture::factory()->completed()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'home_participant_id' => $faculty->id, 'away_participant_id' => $opponent->id]);
        Result::factory()->forOrganization($organization)->create(['match_id' => $fixture->id, 'score_home' => 3, 'score_away' => 1, 'winner_participant_id' => $faculty->id]);

        $this->get(route('public.athletes'))->assertOk()->assertDontSee('RAHSIA-123')->assertDontSee('0129999999')->assertInertia(fn (Assert $page) => $page
            ->component('Public/Athletes')
            ->where('view', 'teams')
            ->where('stats.teams', 1)
            ->where('stats.athletes', 1)
            ->where('rosters.data.0.name', 'Fakulti Sukan')
            ->where('rosters.data.0.members.0.name', 'Atlet Awam')
            ->where('athletes', null)
            ->missing('upcoming')
            ->missing('medals'));

        $this->get(route('public.athletes', ['view' => 'athletes']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Athletes')
            ->where('view', 'athletes')
            ->where('athletes.data.0.name', 'Atlet Awam')
            ->where('athletes.data.0.faculty', 'Fakulti Sukan')
            ->where('rosters', null)
            ->missing('upcoming')
            ->missing('medals'));

        $this->get(route('public.athletes.show', $registration->squadMembers()->where('name', 'Atlet Awam')->value('id')))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Athlete')
                ->where('athlete.name', 'Atlet Awam')
                ->where('stats.matches', 1)
                ->where('stats.wins', 1)
                ->where('matches.0.opponent', 'Fakulti Lawan'));
    }

    public function test_public_athletes_directory_filters_by_search_letter_and_sport(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Badminton']);
        $event = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id]);
        $faculty = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti Sukan', 'name_ms' => 'Fakulti Sukan Kejuruteraan', 'is_active' => true]);
        $registration = EventParticipant::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'participant_id' => $faculty->id, 'status' => 'confirmed']);

        foreach (['Ahmad Zaki', 'Bakar Ali', 'Chong Wei'] as $name) {
            SquadMember::factory()->create(['organization_id' => $organization->id, 'event_participant_id' => $registration->id, 'name' => $name, 'role' => 'athlete_male', 'is_active' => true]);
        }

        $this->get(route('public.athletes', ['view' => 'athletes', 'q' => 'Bakar']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('athletes.total', 1)
                ->where('athletes.data.0.name', 'Bakar Ali'));

        $this->get(route('public.athletes', ['view' => 'athletes', 'letter' => 'C']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('athletes.total', 1)
                ->where('athletes.data.0.name', 'Chong Wei'));

        $this->get(route('public.athletes', ['view' => 'athletes', 'sport' => 'Badminton']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('athletes.total', 3));

        $this->get(route('public.athletes', ['view' => 'athletes', 'sport' => 'Football']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('athletes.total', 0));

        $this->get(route('public.athletes', ['view' => 'athletes', 'faculty' => 'Fakulti Sukan']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('athletes.total', 3)
                ->where('faculties.0.name', 'Fakulti Sukan')
                ->where('faculties.0.name_ms', 'Fakulti Sukan Kejuruteraan'));

        $this->get(route('public.athletes', ['view' => 'athletes', 'q' => 'Kejuruteraan']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('athletes.total', 3));

        $this->get(route('public.athletes', ['view' => 'athletes', 'faculty' => 'Fakulti Lain']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('athletes.total', 0));

        $this->get(route('public.athletes', ['view' => 'athletes', 'sort' => 'name_desc']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('athletes.data.0.name', 'Chong Wei'));
    }

    public function test_public_athletes_directory_paginates_large_rosters(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $event = Event::factory()->forTournament($tournament)->create();
        $faculty = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti Sukan', 'is_active' => true]);
        $registration = EventParticipant::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'participant_id' => $faculty->id, 'status' => 'confirmed']);

        foreach (range(1, 25) as $index) {
            SquadMember::factory()->create(['organization_id' => $organization->id, 'event_participant_id' => $registration->id, 'name' => sprintf('Atlet %02d', $index), 'role' => 'athlete_male', 'is_active' => true]);
        }

        $this->get(route('public.athletes', ['view' => 'athletes']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('athletes.total', 25)
                ->where('athletes.per_page', 24)
                ->where('athletes.last_page', 2)
                ->has('athletes.data', 24));

        $this->get(route('public.athletes', ['view' => 'athletes', 'page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('athletes.current_page', 2)
                ->has('athletes.data', 1));
    }

    public function test_public_sports_directory_lists_only_published_sport_documents(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Badminton']);
        $category = SportCategory::factory()->forSport($sport)->create(['name' => 'Campuran']);
        Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'sport_category_id' => $category->id]);

        $base = [
            'organization_id' => $organization->id,
            'sport_id' => $sport->id,
            'session_id' => $session->id,
            'file_path' => 'documents/'.$organization->id.'/'.$session->id.'/sports/badminton/peraturan.pdf',
            'file_name' => 'peraturan.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
        ];

        SportDocument::create([...$base, 'title' => 'Peraturan Badminton', 'is_published' => true]);
        SportDocument::create([...$base, 'title' => 'Draf Dalaman', 'is_published' => false]);

        $this->get(route('public.sports'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Sports')
            ->has('sports', 1)
            ->where('sports.0.documents', 1));

        $this->get(route('public.sports.show', $sport->slug))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Sport')
            ->has('documents', 1)
            ->where('documents.0.title', 'Peraturan Badminton'));
    }

    public function test_public_sports_directory_exposes_event_quotas_and_venues(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Badminton']);
        $category = SportCategory::factory()->forSport($sport)->create([
            'name' => 'Campuran',
            'quota_mode' => 'gender_based',
            'max_athletes_total' => 0,
            'max_male_athletes' => 6,
            'max_female_athletes' => 6,
            'max_officials' => 1,
        ]);
        Event::factory()->forTournament($tournament)->create([
            'sport_id' => $sport->id,
            'sport_category_id' => $category->id,
            'start_date' => '2026-10-22',
            'end_date' => '2026-10-24',
            'venues' => ['Dewan Sukan'],
        ]);

        $this->get(route('public.sports'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Sports')
            ->where('sports.0.venues.0', 'Dewan Sukan')
            ->where('sports.0.start_date', '2026-10-22')
            ->where('sports.0.end_date', '2026-10-24')
            ->where('sports.0.events', 1)
            ->where('stats.days', 3)
            ->where('stats.venues', 1)
            ->missing('sports.0.quota')
            // The directory no longer ships the homepage fixture/medal payload.
            ->missing('upcoming')
            ->missing('results')
            ->missing('medals'));

        $this->get(route('public.sports.show', $sport->slug))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('events.0.venues.0', 'Dewan Sukan')
            ->where('events.0.quota.male', 6)
            ->where('events.0.quota.female', 6)
            ->where('events.0.quota.mode', 'gender_based')
            ->where('events.0.quota.total', 0)
            ->where('events.0.quota.officials', 1));
    }

    public function test_sport_category_quota_changes_refresh_the_public_sports_directory(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Badminton']);
        $category = SportCategory::factory()->forSport($sport)->create([
            'name' => 'Campuran',
            'quota_mode' => 'open_total',
            'max_athletes_total' => 6,
        ]);
        Event::factory()->forTournament($tournament)->create([
            'sport_id' => $sport->id,
            'sport_category_id' => $category->id,
        ]);
        $admin = $this->createOrgAdmin($organization);

        $this->get(route('public.sports.show', $sport->slug))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('events.0.quota.total', 6));

        $this->actingAs($admin)->put(route('sport-categories.update', $category), [
            'sport_id' => $sport->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'quota_mode' => 'open_total',
            'max_athletes_total' => 8,
        ])->assertRedirect(route('sport-categories.index'));

        $this->get(route('public.sports.show', $sport->slug))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('events.0.quota.total', 8));
    }

    public function test_public_schedule_includes_sport_categories_for_filtering(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id]);
        $category = SportCategory::factory()->forSport($sport)->create(['name' => 'Lelaki']);
        $event = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'sport_category_id' => $category->id]);
        $home = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti A']);
        $away = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti B']);
        Fixture::factory()->scheduled()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id]);

        $this->get(route('public.schedule'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Schedule')
            ->where('upcoming.0.sport', $sport->name)
            ->where('upcoming.0.category', 'Lelaki')
            ->has('sports_catalog', 1)
            ->where('sports_catalog.0.name', $sport->name)
            ->where('sports_catalog.0.categories.0', 'Lelaki'));
    }

    public function test_knockout_fixtures_on_the_same_date_appear_in_play_order(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $event = Event::factory()->forTournament($tournament)->create();
        $home = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti A']);
        $away = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti B']);
        $third = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti C']);
        $fourth = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti D']);
        $scheduledAt = now()->addDay()->startOfDay();

        foreach ([
            ['stage' => 'semi_final', 'round' => 1, 'match_number' => 5, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id],
            ['stage' => 'semi_final', 'round' => 2, 'match_number' => 6, 'home_participant_id' => $third->id, 'away_participant_id' => $fourth->id],
            ['stage' => 'bronze', 'round' => 3, 'match_number' => 7],
            ['stage' => 'final', 'round' => 4, 'match_number' => 8],
        ] as $fixture) {
            Fixture::factory()->scheduled()->create(array_merge([
                'organization_id' => $organization->id,
                'event_id' => $event->id,
                'scheduled_at' => $scheduledAt,
            ], $fixture));
        }

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Index')
            ->has('upcoming', 4)
            ->where('upcoming.0.stage', 'semi_final')->where('upcoming.0.round', 1)
            ->where('upcoming.1.stage', 'semi_final')->where('upcoming.1.round', 2)
            ->where('upcoming.2.stage', 'bronze')
            ->where('upcoming.3.stage', 'final'));
    }

    public function test_homepage_lists_todays_matches_in_malaysian_time_and_each_facultys_next_and_last_match(): void
    {
        // 10:00 on 5 Dec in Melaka is 02:00 UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00', 'Asia/Kuala_Lumpur'));
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $event = Event::factory()->forTournament($tournament)->create();
        $faculty = fn (string $slug) => Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'slug' => $slug, 'is_active' => true]);
        [$ftmk, $fkm, $fptt] = [$faculty('ftmk'), $faculty('fkm'), $faculty('fptt')];
        $match = fn (string $state, string $at, Participant $home, Participant $away) => Fixture::factory()->{$state}()->create([
            'organization_id' => $organization->id, 'event_id' => $event->id,
            'home_participant_id' => $home->id, 'away_participant_id' => $away->id,
            // Stored like the app stores it: in the app timezone (UTC here, Melaka in production).
            'scheduled_at' => CarbonImmutable::parse($at, 'Asia/Kuala_Lumpur')->setTimezone(config('app.timezone')),
        ]);

        $match('completed', '2026-12-04 15:00', $ftmk, $fkm);
        $morning = $match('completed', '2026-12-05 08:00', $ftmk, $fkm);
        $evening = $match('scheduled', '2026-12-05 20:00', $ftmk, $fkm);
        $lateNight = $match('scheduled', '2026-12-05 23:30', $fptt, $ftmk);
        // Still 5 Dec in UTC, but already 6 Dec in Melaka.
        $match('scheduled', '2026-12-06 00:30', $fptt, $fkm);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Index')
            ->has('today', 3)
            ->where('today.0.id', $morning->id)
            ->where('today.1.id', $evening->id)
            ->where('today.2.id', $lateNight->id)
            ->where("faculty_fixtures.{$ftmk->id}.next.id", $evening->id)
            ->where("faculty_fixtures.{$ftmk->id}.last.id", $morning->id)
            ->where("faculty_fixtures.{$fptt->id}.next.id", $lateNight->id)
            ->where("faculty_fixtures.{$fptt->id}.last", null)
            ->has('faculties', 3, fn (Assert $row) => $row->whereType('id', 'string')->whereType('short_name', 'string')->etc()));

        $this->get('/schedule')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Schedule')
            ->missing('today')
            ->missing('faculty_fixtures'));
    }

    public function test_schedule_sends_one_day_of_matches_and_counts_every_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00', 'Asia/Kuala_Lumpur'));
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $event = Event::factory()->forTournament($tournament)->create();
        $home = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'is_active' => true]);
        $away = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'is_active' => true]);
        $match = fn (string $state, ?string $at) => Fixture::factory()->{$state}()->create([
            'organization_id' => $organization->id, 'event_id' => $event->id,
            'home_participant_id' => $home->id, 'away_participant_id' => $away->id,
            'scheduled_at' => $at ? CarbonImmutable::parse($at, 'Asia/Kuala_Lumpur')->setTimezone(config('app.timezone')) : null,
        ]);

        $yesterday = $match('completed', '2026-12-04 15:00');
        $todayResult = $match('completed', '2026-12-05 08:00');
        $todayFixture = $match('scheduled', '2026-12-05 20:00');
        // 6 Dec in Melaka although still 5 Dec in UTC.
        $tomorrow = $match('scheduled', '2026-12-06 00:30');
        $undated = $match('scheduled', null);

        $days = [
            ['key' => '2026-12-04', 'count' => 1],
            ['key' => '2026-12-05', 'count' => 2],
            ['key' => '2026-12-06', 'count' => 1],
            ['key' => 'tbc', 'count' => 1],
        ];

        // Opens on today while today has matches, and sends only today's.
        $this->get('/schedule')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Schedule')
            ->where('day', '2026-12-05')
            ->where('days', $days)
            ->where('total_matches', 5)
            ->has('upcoming', 1)->where('upcoming.0.id', $todayFixture->id)
            ->has('completed', 1)->where('completed.0.id', $todayResult->id)
            ->missing('results'));

        $this->get('/schedule?day=2026-12-06')->assertInertia(fn (Assert $page) => $page
            ->where('day', '2026-12-06')->has('upcoming', 1)->where('upcoming.0.id', $tomorrow->id)->has('completed', 0));

        $this->get('/schedule?day=tbc')->assertInertia(fn (Assert $page) => $page
            ->where('day', 'tbc')->has('upcoming', 1)->where('upcoming.0.id', $undated->id));

        $this->get('/schedule?day=all')->assertInertia(fn (Assert $page) => $page
            ->where('day', 'all')->has('upcoming', 3)->has('completed', 2));

        // A link to one match opens its day, whatever ?day says.
        $this->get('/schedule?day=2026-12-06&match='.$yesterday->id)->assertInertia(fn (Assert $page) => $page
            ->where('day', '2026-12-04')->has('completed', 1)->where('completed.0.id', $yesterday->id));

        // An unknown day falls back to the default.
        $this->get('/schedule?day=2027-01-01')->assertInertia(fn (Assert $page) => $page->where('day', '2026-12-05'));
    }

    public function test_schedule_shows_every_day_when_today_has_no_matches(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00', 'Asia/Kuala_Lumpur'));
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $event = Event::factory()->forTournament($tournament)->create();
        Fixture::factory()->count(2)->scheduled()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'scheduled_at' => now()->addDays(15)]);

        $this->get('/schedule')->assertOk()->assertInertia(fn (Assert $page) => $page->where('day', 'all')->has('upcoming', 2));
    }

    public function test_public_matches_inherit_the_event_venue_and_venues_list_combines_sources(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $event = Event::factory()->forTournament($tournament)->create(['venues' => ['Stadium Mini UTeM', 'Padang B']]);
        $home = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'is_active' => true]);
        $away = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'is_active' => true]);
        Fixture::factory()->scheduled()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id, 'venue' => null]);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Index')
            ->has('upcoming', 1)
            ->where('upcoming.0.venue', 'Stadium Mini UTeM')
            ->has('venues', 2)
            ->where('venues.0', 'Padang B')
            ->where('venues.1', 'Stadium Mini UTeM'));
    }

    public function test_public_directory_pages_render_without_authentication(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);

        $this->get(route('public.sports'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Sports')->has('sports', 0)->where('stats.sports', 0));

        $this->get(route('public.venues'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Venues')
            ->has('venues', 0)
            ->where('stats.venues', 0));

        $this->get(route('public.faculties'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Faculties')
            ->has('faculties', 0)
            ->where('stats.faculties', 0));
    }

    public function test_public_venue_directory_summarises_sports_and_fixtures_per_venue(): void
    {
        $this->travelTo(now()->startOfMinute());
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Badminton', 'name_ms' => 'Badminton MS']);
        $event = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'venues' => ['Stadium Mini UTeM', 'Padang B']]);
        $home = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'is_active' => true]);
        $away = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'is_active' => true]);
        $base = ['organization_id' => $organization->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id];
        $soon = now()->addDay();

        // No venue on the fixture: it inherits the event's first venue, like the schedule page.
        Fixture::factory()->scheduled()->create([...$base, 'venue' => null, 'scheduled_at' => now()->addDays(3)]);
        Fixture::factory()->scheduled()->create([...$base, 'venue' => 'Stadium Mini UTeM', 'scheduled_at' => $soon]);
        Fixture::factory()->create([...$base, 'venue' => 'Dewan Besar', 'status' => 'in_progress', 'scheduled_at' => now()]);
        Fixture::factory()->completed()->create([...$base, 'venue' => 'Dewan Besar', 'scheduled_at' => now()->subDay()]);
        $hidden = Fixture::factory()->completed()->create([...$base, 'venue' => 'Dewan Besar', 'scheduled_at' => now()->subDays(2)]);
        Result::factory()->forOrganization($organization)->create(['match_id' => $hidden->id, 'status' => Result::STATUS_DRAFT]);

        $this->get(route('public.venues'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Venues')
            ->has('venues', 3)
            ->where('venues.0.name', 'Dewan Besar')
            ->where('venues.0.events', 0)
            ->where('venues.0.fixtures', ['total' => 2, 'upcoming' => 0, 'live' => 1, 'completed' => 1])
            ->where('venues.0.next_match_at', null)
            ->where('venues.0.sports.0.name', 'Badminton')
            ->where('venues.1.name', 'Padang B')
            ->where('venues.1.events', 1)
            ->where('venues.1.fixtures.total', 0)
            ->where('venues.2.name', 'Stadium Mini UTeM')
            ->where('venues.2.fixtures', ['total' => 2, 'upcoming' => 2, 'live' => 0, 'completed' => 0])
            ->where('venues.2.next_match_at', $soon->toIso8601String())
            ->where('venues.2.sports.0.name_ms', 'Badminton MS')
            ->where('stats.venues', 3)
            ->where('stats.sports', 1)
            ->where('stats.fixtures', 4)
            ->where('stats.live', 1)
            ->missing('upcoming')
            ->missing('medals'));
    }

    public function test_public_faculty_directory_summarises_contingents_without_sensitive_fields(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Badminton', 'name_ms' => 'Badminton MS']);
        $event = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id]);
        $faculty = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti Sukan', 'name_ms' => 'Fakulti Sukan MS', 'email' => 'rahsia@example.test', 'is_active' => true]);
        $idle = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti Akhir', 'is_active' => true]);
        Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti Tidak Aktif', 'is_active' => false]);
        $registration = EventParticipant::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'participant_id' => $faculty->id, 'status' => 'confirmed']);
        SquadMember::factory()->create(['organization_id' => $organization->id, 'event_participant_id' => $registration->id, 'name' => 'Atlet Satu', 'role' => 'athlete_male', 'identification_no' => 'RAHSIA-123', 'is_active' => true]);
        SquadMember::factory()->create(['organization_id' => $organization->id, 'event_participant_id' => $registration->id, 'name' => 'Atlet Dua', 'role' => 'athlete_female', 'is_active' => true]);
        SquadMember::factory()->create(['organization_id' => $organization->id, 'event_participant_id' => $registration->id, 'name' => 'Jurulatih', 'role' => 'coach', 'is_active' => true]);
        SquadMember::factory()->create(['organization_id' => $organization->id, 'event_participant_id' => $registration->id, 'name' => 'Atlet Tidak Aktif', 'role' => 'athlete_male', 'is_active' => false]);
        $pending = EventParticipant::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'participant_id' => $idle->id, 'status' => 'pending']);
        SquadMember::factory()->create(['organization_id' => $organization->id, 'event_participant_id' => $pending->id, 'name' => 'Belum Sah', 'role' => 'athlete_male', 'is_active' => true]);

        $this->get(route('public.faculties'))
            ->assertOk()
            ->assertDontSee('rahsia@example.test')
            ->assertDontSee('RAHSIA-123')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Faculties')
                ->has('faculties', 2)
                ->where('faculties.0.name', 'Fakulti Akhir')
                ->where('faculties.0.athletes', 0)
                ->where('faculties.0.events', 0)
                ->where('faculties.0.sports', [])
                ->where('faculties.1.name', 'Fakulti Sukan')
                ->where('faculties.1.name_ms', 'Fakulti Sukan MS')
                ->where('faculties.1.athletes', 2)
                ->where('faculties.1.officials', 1)
                ->where('faculties.1.events', 1)
                ->where('faculties.1.sports.0.name', 'Badminton')
                ->where('faculties.1.sports.0.name_ms', 'Badminton MS')
                ->where('faculties.1.medals', null)
                ->missing('faculties.1.email')
                ->where('stats.faculties', 2)
                ->where('stats.athletes', 2)
                ->where('stats.entries', 1)
                ->where('stats.sports', 1)
                ->missing('upcoming'));
    }

    public function test_legacy_match_pages_redirect_to_the_consolidated_schedule(): void
    {
        foreach (['public.matches', 'public.results', 'public.live'] as $routeName) {
            $this->get(route($routeName))->assertRedirect('/schedule')->assertStatus(301);
        }
    }

    public function test_legacy_portal_mount_path_redirects_to_root(): void
    {
        $this->get('/portal')->assertRedirect('/')->assertStatus(301);
        $this->get('/portal/')->assertRedirect('/')->assertStatus(301);
    }

    public function test_completed_fixtures_without_scheduled_at_still_appear_in_results(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'name' => 'Sukan Antara Fakulti 2026', 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $event = Event::factory()->forTournament($tournament)->create();
        $home = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti A', 'is_active' => true]);
        $away = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => 'Fakulti B', 'is_active' => true]);
        Fixture::factory()->completed()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id, 'scheduled_at' => null]);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Index')
            ->where('stats.completed_matches', 1)
            ->where('stats.total_matches', 1)
            ->has('results', 1)
            ->where('results.0.home.name', 'Fakulti A')
            ->has('upcoming', 0));
    }

    public function test_scheduled_fixtures_without_a_date_still_appear_in_the_public_schedule(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $event = Event::factory()->forTournament($tournament)->create();
        $home = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'is_active' => true]);
        $away = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'is_active' => true]);
        Fixture::factory()->scheduled()->create([
            'organization_id' => $organization->id,
            'event_id' => $event->id,
            'home_participant_id' => $home->id,
            'away_participant_id' => $away->id,
            'scheduled_at' => null,
        ]);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Index')
            ->has('upcoming', 1)
            ->where('upcoming.0.scheduled_at', null));
    }

    public function test_public_portal_has_a_safe_empty_state(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Index')->where('competition', null)->has('upcoming', 0)->has('results', 0));
    }

    public function test_public_general_information_page_uses_the_information_page_with_the_expected_section(): void
    {
        $this->get(route('public.general-information'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Info')->where('section', 'general'));
    }

    public function test_public_committee_page_renders_the_committee_page(): void
    {
        $this->get(route('public.committee'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Committee'));
    }

    public function test_public_student_committee_page_renders_the_student_committee_page(): void
    {
        $this->get(route('public.student-committee'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/StudentCommittee'));
    }

    public function test_public_game_chairpersons_page_renders_the_game_chairpersons_page(): void
    {
        $this->get(route('public.game-chairpersons'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/GameChairpersons'));
    }

    public function test_public_important_dates_page_renders_the_important_dates_page(): void
    {
        $this->get(route('public.important-dates'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/ImportantDates'));
    }

    public function test_public_contact_exposes_only_valid_channels_for_the_configured_organization(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $otherOrganization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);

        foreach ([
            'secretariat_address' => "Pusat Sukan\nUniversiti Teknikal Malaysia Melaka",
            'secretariat_email' => 'pusatsukan@utem.edu.my',
            'secretariat_phone' => '+606-2292326',
            'secretariat_facebook_url' => 'https://www.facebook.com/pusatsukanutem',
            'secretariat_instagram_url' => 'https://www.instagram.com/pusatsukanutem',
            'secretariat_tiktok_url' => 'https://www.tiktok.com/pusatsukanutem',
            'secretariat_youtube_url' => 'https://www.youtube.com/pusatsukanutem',
        ] as $key => $value) {
            Setting::create(['organization_id' => $organization->id, 'key' => $key, 'value' => $value]);
        }

        Setting::create([
            'organization_id' => $otherOrganization->id,
            'key' => 'secretariat_email',
            'value' => 'private-other@example.test',
        ]);

        $this->get(route('public.contact'))
            ->assertOk()
            ->assertDontSee('private-other@example.test')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Contact')
                ->where('contact.address', "Pusat Sukan\nUniversiti Teknikal Malaysia Melaka")
                ->where('contact.email', 'pusatsukan@utem.edu.my')
                ->where('contact.phone', '+606-2292326')
                ->where('contact.social.facebook', 'https://www.facebook.com/pusatsukanutem')
                ->where('contact.social.instagram', 'https://www.instagram.com/pusatsukanutem')
                ->where('contact.social.tiktok', 'https://www.tiktok.com/pusatsukanutem')
                ->where('contact.social.youtube', 'https://www.youtube.com/pusatsukanutem'));
    }

    public function test_public_contact_filters_unsafe_channels_inserted_outside_the_settings_form(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);

        Setting::create(['organization_id' => $organization->id, 'key' => 'secretariat_email', 'value' => 'invalid-email']);
        Setting::create(['organization_id' => $organization->id, 'key' => 'secretariat_phone', 'value' => 'invalid-phone']);
        Setting::create(['organization_id' => $organization->id, 'key' => 'secretariat_facebook_url', 'value' => 'javascript:alert(1)']);

        $this->get(route('public.contact'))->assertInertia(fn (Assert $page) => $page
            ->where('contact.email', null)
            ->where('contact.phone', null)
            ->where('contact.social.facebook', null));
    }

    public function test_same_session_slug_in_two_organizations_never_mixes_public_data(): void
    {
        $orgA = Organization::factory()->create(['slug' => 'org-a']);
        $orgB = Organization::factory()->create(['slug' => 'org-b']);
        $sessionA = Session::factory()->create(['organization_id' => $orgA->id, 'slug' => 'games-2026', 'name' => 'Organization A Games']);
        Session::factory()->create(['organization_id' => $orgB->id, 'slug' => 'games-2026', 'name' => 'Organization B Games']);

        config(['app.public_org_slug' => 'org-a', 'app.public_session_slug' => 'games-2026']);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('competition.name', $sessionA->name)
            ->where('competition.organization', $orgA->name));
    }

    public function test_public_portal_uses_the_latest_active_session_when_multiple_sessions_are_active(): void
    {
        $organization = Organization::factory()->create(['slug' => 'selector-org', 'is_active' => true]);
        Session::factory()->create([
            'organization_id' => $organization->id,
            'slug' => 'newer-session',
            'name' => 'Newer Active Session',
            'start_date' => '2026-11-01',
            'is_active' => true,
        ]);
        Session::factory()->create([
            'organization_id' => $organization->id,
            'slug' => 'older-session',
            'name' => 'Older Active Session',
            'start_date' => '2026-01-01',
            'is_active' => true,
        ]);

        config(['app.public_org_slug' => $organization->slug]);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('competition.name', 'Newer Active Session')
            ->where('competition.organization', $organization->name));
    }

    public function test_public_portal_ignores_inactive_sessions_when_selecting_the_public_session(): void
    {
        $organization = Organization::factory()->create(['slug' => 'active-selector-org', 'is_active' => true]);
        Session::factory()->create([
            'organization_id' => $organization->id,
            'slug' => 'inactive-newer-session',
            'name' => 'Inactive Newer Session',
            'start_date' => '2027-01-01',
            'is_active' => false,
        ]);
        Session::factory()->create([
            'organization_id' => $organization->id,
            'slug' => 'active-older-session',
            'name' => 'Active Public Session',
            'start_date' => '2026-01-01',
            'is_active' => true,
        ]);

        config(['app.public_org_slug' => $organization->slug]);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('competition.name', 'Active Public Session')
            ->where('competition.organization', $organization->name));
    }

    public function test_invalid_or_inactive_public_organization_returns_safe_empty_state(): void
    {
        Organization::factory()->inactive()->create(['slug' => 'inactive-org']);
        config(['app.public_org_slug' => 'inactive-org', 'app.public_session_slug' => 'games-2026']);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('competition', null)->has('upcoming', 0)->has('results', 0));
    }

    public function test_public_portal_cache_is_invalidated_only_for_the_changed_organization(): void
    {
        $orgA = Organization::factory()->create(['slug' => 'cache-org-a']);
        $orgB = Organization::factory()->create(['slug' => 'cache-org-b']);
        $sessionA = Session::factory()->create(['organization_id' => $orgA->id, 'slug' => 'cache-session-a']);
        $sessionB = Session::factory()->create(['organization_id' => $orgB->id, 'slug' => 'cache-session-b']);

        Cache::put('public-portal:v4:'.$sessionA->id.':12', ['stale' => true], 60);
        Cache::put('public-portal:v4:'.$sessionA->id.':all', ['stale' => true], 60);
        Cache::put('public-portal:v6:'.$sessionA->id.':12', ['stale' => true], 60);
        Cache::put('public-portal:v6:'.$sessionA->id.':all', ['stale' => true], 60);
        Cache::put('public-portal:v4:'.$sessionB->id.':12', ['keep' => true], 60);

        config(['app.public_org_slug' => $orgA->slug, 'app.public_session_slug' => $sessionA->slug]);
        app(PublicPortalService::class)->forgetForOrganization($orgA->id);

        $this->assertNull(Cache::get('public-portal:v4:'.$sessionA->id.':12'));
        $this->assertNull(Cache::get('public-portal:v4:'.$sessionA->id.':all'));
        $this->assertNull(Cache::get('public-portal:v6:'.$sessionA->id.':12'));
        $this->assertNull(Cache::get('public-portal:v6:'.$sessionA->id.':all'));
        $this->assertSame(['keep' => true], Cache::get('public-portal:v4:'.$sessionB->id.':12'));
    }

    public function test_public_sport_page_shows_groups_in_draw_order_with_official_standings_only(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Badminton', 'slug' => 'badminton']);
        $category = SportCategory::factory()->forSport($sport)->create(['name' => 'Campuran']);
        $event = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'sport_category_id' => $category->id, 'name' => 'Badminton Campuran']);
        $pool = Pool::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'name' => 'Group A', 'sort_order' => 1]);

        $faculties = collect(['FTKE' => 1, 'FTKM' => 2, 'FTKIP' => 3, 'FAIX' => 4])->map(function (int $seed, string $name) use ($organization, $session, $event, $pool) {
            $participant = Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'name' => $name, 'slug' => strtolower($name), 'is_active' => true]);
            EventParticipant::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'pool_id' => $pool->id, 'participant_id' => $participant->id, 'status' => 'confirmed', 'seed_number' => $seed]);

            return $participant;
        });
        // A withdrawn entry left in the pool must not be listed.
        EventParticipant::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'pool_id' => $pool->id, 'status' => 'withdrawn', 'seed_number' => 5]);

        $official = Fixture::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'pool_id' => $pool->id, 'round' => 1, 'match_number' => 1, 'status' => 'completed',
            'home_participant_id' => $faculties['FAIX']->id, 'away_participant_id' => $faculties['FTKE']->id]);
        Result::factory()->forOrganization($organization)->create(['match_id' => $official->id, 'score_home' => 2, 'score_away' => 0, 'status' => Result::STATUS_APPROVED]);
        $pending = Fixture::factory()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'pool_id' => $pool->id, 'round' => 1, 'match_number' => 2, 'status' => 'completed',
            'home_participant_id' => $faculties['FTKM']->id, 'away_participant_id' => $faculties['FTKIP']->id]);
        Result::factory()->forOrganization($organization)->create(['match_id' => $pending->id, 'score_home' => 2, 'score_away' => 1, 'status' => Result::STATUS_SUBMITTED]);

        $response = $this->get(route('public.sports.show', 'badminton'));
        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Sport')
            ->where('sport.name', 'Badminton')
            ->has('events', 1)
            ->where('events.0.category', 'Campuran')
            ->has('events.0.groups', 1)
            ->has('events.0.groups.0.teams', 4)
            ->where('events.0.groups.0.teams.0.slot', 'A1')
            ->where('events.0.groups.0.teams.0.team.name', 'FTKE')
            // A slug that is a plain code doubles as the short public label.
            ->where('events.0.groups.0.teams.0.team.short_name', 'FTKE')
            ->where('events.0.groups.0.teams.3.slot', 'A4')
            ->where('events.0.groups.0.teams.3.team.name', 'FAIX')
            // Only the approved result counts: FAIX leads with 3 points.
            ->where('events.0.groups.0.standings.0.team.name', 'FAIX')
            ->where('events.0.groups.0.standings.0.points', 3)
            ->where('events.0.groups.0.standings.0.played', 1)
            ->has('events.0.groups.0.fixtures', 2)
            ->where('events.0.groups.0.fixtures.0.score_home', 2)
            ->where('events.0.groups.0.fixtures.0.home.short_name', 'FAIX')
            ->where('events.0.groups.0.fixtures.0.result_pending', false)
            ->where('events.0.groups.0.fixtures.1.score_home', null)
            // The card says the result awaits approval instead of "Final — – —".
            ->where('events.0.groups.0.fixtures.1.result_pending', true)
            // A single-group league with no playoff ends at the table.
            ->where('events.0.qualifiers', null)
            ->has('events.0.knockout', 0));

        // The unverified FTKM v FTKIP result must not count.
        $standings = collect($response->viewData('page')['props']['events'][0]['groups'][0]['standings']);
        $this->assertSame(0, $standings->firstWhere('team.name', 'FTKM')['played']);
        $this->assertSame(0, $standings->firstWhere('team.name', 'FTKIP')['played']);
    }

    public function test_public_sport_page_reports_how_many_teams_per_group_qualify(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Bola Sepak', 'slug' => 'bola-sepak']);
        $men = SportCategory::factory()->forSport($sport)->create(['name' => 'Lelaki']);
        $women = SportCategory::factory()->forSport($sport)->create(['name' => 'Wanita']);

        // Two groups feeding a cross-group bracket: the event's own setting.
        $bracket = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'sport_category_id' => $men->id, 'name' => 'A Bola Sepak Lelaki', 'qualifiers_per_pool' => 3]);
        foreach (['Group A' => 1, 'Group B' => 2] as $name => $order) {
            Pool::factory()->create(['organization_id' => $organization->id, 'event_id' => $bracket->id, 'name' => $name, 'sort_order' => $order]);
        }

        // One group followed by a double-elimination playoff: always the top four.
        $playoff = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'sport_category_id' => $women->id, 'name' => 'B Bola Sepak Wanita', 'qualifiers_per_pool' => 2]);
        Pool::factory()->create(['organization_id' => $organization->id, 'event_id' => $playoff->id, 'name' => 'Group A', 'sort_order' => 1]);
        Fixture::factory()->create(['organization_id' => $organization->id, 'event_id' => $playoff->id, 'pool_id' => null, 'stage' => DoubleEliminationService::STAGE_UPPER_R1, 'match_number' => 1, 'status' => 'scheduled']);

        $this->get(route('public.sports.show', 'bola-sepak'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Sport')
            ->has('events', 2)
            ->where('events.0.name', 'A Bola Sepak Lelaki')
            ->where('events.0.qualifiers', 3)
            ->where('events.1.name', 'B Bola Sepak Wanita')
            ->where('events.1.qualifiers', DoubleEliminationService::QUALIFIERS));
    }

    public function test_public_sport_page_opens_an_event_by_its_short_path(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Bola Tampar', 'slug' => 'bola-tampar']);
        $men = SportCategory::factory()->forSport($sport)->create(['name' => 'Lelaki']);
        $women = SportCategory::factory()->forSport($sport)->create(['name' => 'Wanita']);
        $menEvent = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'sport_category_id' => $men->id, 'name' => 'SAF20 2026 - Bola Tampar - Lelaki']);
        $womenEvent = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'sport_category_id' => $women->id, 'name' => 'SAF20 2026 - Bola Tampar - Wanita']);

        // The parts every event shares are dropped from the switcher label and the URL key.
        $this->get(route('public.sports.show', 'bola-tampar'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('events.0.short_label', 'Lelaki')
            ->where('events.0.key', 'lelaki')
            ->where('events.1.key', 'wanita')
            ->where('selected_event', null));

        $this->get('/sports/bola-tampar/wanita')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Sport')
            ->where('selected_event', $womenEvent->id));

        // Old links (?event=<uuid> or a UUID segment) move to the short path.
        $this->get('/sports/bola-tampar?event='.$menEvent->id)->assertRedirect('/sports/bola-tampar/lelaki')->assertStatus(301);
        $this->get('/sports/bola-tampar?event=wanita')->assertRedirect('/sports/bola-tampar/wanita');
        $this->get('/sports/bola-tampar/'.$womenEvent->id)->assertRedirect('/sports/bola-tampar/wanita');

        $this->get('/sports/bola-tampar/campuran')->assertNotFound();
    }

    public function test_public_sport_page_returns_404_for_unknown_or_unscheduled_sport(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        Sport::factory()->create(['organization_id' => $organization->id, 'slug' => 'catur']);

        $this->get(route('public.sports.show', 'tiada-sukan'))->assertNotFound();
        $this->get(route('public.sports.show', 'catur'))->assertNotFound();
    }

    public function test_sports_directory_links_to_sport_page_and_sitemap_lists_it(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'slug' => 'badminton']);
        Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id]);

        $this->get(route('public.sports'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sports.0.slug', 'badminton'));

        $this->get(route('public.sitemap'))->assertOk()->assertSee(route('public.sports.show', 'badminton'), false);
    }

    public function test_homepage_sport_catalog_flags_sports_whose_groups_are_drawn(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $badminton = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Badminton', 'slug' => 'badminton']);
        $chess = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Catur', 'slug' => 'catur']);
        $drawn = Event::factory()->forTournament($tournament)->create(['sport_id' => $badminton->id]);
        Event::factory()->forTournament($tournament)->create(['sport_id' => $chess->id]);
        Pool::factory()->create(['organization_id' => $organization->id, 'event_id' => $drawn->id, 'name' => 'Group A']);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Index')
            ->where('sports_catalog.0.name', 'Badminton')
            ->where('sports_catalog.0.has_groups', true)
            ->where('sports_catalog.1.name', 'Catur')
            ->where('sports_catalog.1.has_groups', false));
    }

    public function test_homepage_sport_catalog_marks_finished_events_and_their_champions(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Badminton', 'slug' => 'badminton']);
        $finished = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'name' => 'Badminton Campuran']);
        Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'name' => 'Badminton Lelaki']);
        $faculty = fn (string $name) => Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'is_active' => true, 'name' => $name]);
        [$alpha, $beta] = [$faculty('Fakulti A'), $faculty('Fakulti B')];

        $final = Fixture::factory()->completed()->create(['organization_id' => $organization->id, 'event_id' => $finished->id, 'stage' => 'final', 'home_participant_id' => $alpha->id, 'away_participant_id' => $beta->id]);
        Result::factory()->forOrganization($organization)->create(['match_id' => $final->id, 'score_home' => 2, 'score_away' => 1, 'winner_participant_id' => $alpha->id, 'status' => Result::STATUS_APPROVED]);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Index')
            ->where('sports_catalog.0.events_total', 2)
            ->where('sports_catalog.0.events_decided', 1)
            ->has('sports_catalog.0.champions', 1)
            ->where('sports_catalog.0.champions.0.event', 'Badminton Campuran')
            ->where('sports_catalog.0.champions.0.name', 'Fakulti A'));
    }

    public function test_homepage_progress_counts_every_completed_match_not_just_the_listed_ones(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $event = Event::factory()->forTournament($tournament)->create();
        $fixture = ['organization_id' => $organization->id, 'event_id' => $event->id];

        Fixture::factory()->count(14)->completed()->create($fixture);
        Fixture::factory()->scheduled()->create($fixture);

        // The homepage lists only the latest 12 results, but progress must use the full count.
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Index')
            ->has('results', 12)
            ->where('stats.completed_matches', 14)
            ->where('stats.total_matches', 15));
    }

    public function test_medals_page_lists_every_faculty_and_only_counts_official_medal_results(): void
    {
        $organization = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $organization->id, 'is_active' => true]);
        config(['app.public_org_slug' => $organization->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $sport = Sport::factory()->create(['organization_id' => $organization->id, 'name' => 'Badminton', 'slug' => 'badminton']);
        $event = Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'name' => 'Badminton Campuran']);
        Event::factory()->forTournament($tournament)->create(['sport_id' => $sport->id, 'name' => 'Badminton Lelaki']);
        $faculty = fn (string $name) => Participant::factory()->create(['organization_id' => $organization->id, 'session_id' => $session->id, 'is_active' => true, 'name' => $name]);
        [$alpha, $beta, $gamma, $delta, $idle] = [$faculty('Fakulti A'), $faculty('Fakulti B'), $faculty('Fakulti C'), $faculty('Fakulti D'), $faculty('Fakulti E')];

        $final = Fixture::factory()->completed()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'stage' => 'final', 'home_participant_id' => $alpha->id, 'away_participant_id' => $beta->id]);
        Result::factory()->forOrganization($organization)->create(['match_id' => $final->id, 'score_home' => 2, 'score_away' => 1, 'winner_participant_id' => $alpha->id, 'status' => Result::STATUS_APPROVED]);
        // C and D also have an official group match, so both appear in the tally rows.
        $group = Fixture::factory()->completed()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'stage' => 'group', 'home_participant_id' => $gamma->id, 'away_participant_id' => $delta->id]);
        Result::factory()->forOrganization($organization)->create(['match_id' => $group->id, 'score_home' => 1, 'score_away' => 0, 'winner_participant_id' => $gamma->id, 'status' => Result::STATUS_APPROVED]);
        // A bronze result still awaiting approval must not award a medal publicly.
        $bronze = Fixture::factory()->completed()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'stage' => 'bronze', 'home_participant_id' => $gamma->id, 'away_participant_id' => $delta->id]);
        Result::factory()->forOrganization($organization)->create(['match_id' => $bronze->id, 'score_home' => 3, 'score_away' => 0, 'winner_participant_id' => $gamma->id, 'status' => Result::STATUS_SUBMITTED]);

        $this->get(route('public.medals'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Medals')
            ->has('standings', 5)
            ->where('standings.0.name', 'Fakulti A')->where('standings.0.rank', 1)->where('standings.0.gold', 1)
            ->where('standings.1.name', 'Fakulti B')->where('standings.1.rank', 2)->where('standings.1.silver', 1)
            ->where('standings.2.name', 'Fakulti C')->where('standings.2.rank', null)->where('standings.2.bronze', 0)
            ->where('standings.4.name', $idle->name)->where('standings.4.total', 0)
            ->has('events', 2)
            ->where('events.0.name', 'Badminton Campuran')
            ->where('events.0.gold.name', 'Fakulti A')
            ->where('events.0.silver.name', 'Fakulti B')
            ->where('events.0.bronze', null)
            ->where('events.1.gold', null)
            ->where('stats', ['events' => 2, 'decided' => 1, 'gold' => 1, 'silver' => 1, 'bronze' => 0]));

        $this->get(route('public.sitemap'))->assertOk()->assertSee(route('public.medals'), false);
    }
}
