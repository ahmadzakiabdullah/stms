<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\EventPerformance;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Pool;
use App\Models\Result;
use App\Models\Session;
use App\Models\Sport;
use App\Models\Tournament;
use App\Services\EventPodiumService;
use App\Services\PerformanceService;
use App\Services\PublicPortalService;
use App\Services\RankingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

/**
 * Timed events (e.g. cycling) are ranked by recorded times, and their
 * approved results award medals like a final does.
 */
class TimedEventResultsTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private Organization $org;

    private Session $session;

    private Tournament $tournament;

    private Sport $sport;

    private Event $event;

    /** @var array<string, Participant> */
    private array $faculties = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['api.open-meteo.com/*' => Http::response(['current' => ['temperature_2m' => 30.2]])]);

        $this->org = Organization::factory()->create(['is_active' => true]);
        $this->session = Session::factory()->create(['organization_id' => $this->org->id, 'is_active' => true]);
        config(['app.public_org_slug' => $this->org->slug, 'app.public_session_slug' => $this->session->slug]);
        $this->tournament = Tournament::factory()->forSession($this->session)->create();
        $this->sport = Sport::factory()->create(['organization_id' => $this->org->id, 'name' => 'Berbasikal', 'slug' => 'berbasikal']);
        $this->event = Event::factory()->forTournament($this->tournament)->create([
            'sport_id' => $this->sport->id,
            'name' => 'Berbasikal Lelaki',
            'format' => Event::FORMAT_TIMED,
        ]);

        foreach (['FTKE', 'FTKEK', 'FTKM', 'FTMK', 'OUT'] as $code) {
            $this->faculties[$code] = Participant::factory()->create([
                'organization_id' => $this->org->id,
                'session_id' => $this->session->id,
                'name' => $code,
                'is_active' => true,
            ]);
            EventParticipant::query()->create([
                'organization_id' => $this->org->id,
                'event_id' => $this->event->id,
                'participant_id' => $this->faculties[$code]->id,
                'registration_date' => now(),
                'status' => $code === 'OUT' ? 'withdrawn' : 'confirmed',
            ]);
        }
    }

    private function rows(array $times): array
    {
        return collect($times)->map(fn ($value, $code) => [
            'participant_id' => $this->faculties[$code]->id,
            'value' => is_int($value) ? $value : null,
            'status' => is_int($value) ? 'ok' : ($value ?? 'ok'),
            'notes' => null,
        ])->values()->all();
    }

    private function recordTimes(): void
    {
        $this->actingAs($this->createOrgAdmin($this->org))
            ->put(route('events.performances.update', $this->event), ['rows' => $this->rows([
                'FTKE' => 3_725_400,   // 1:02:05.4
                'FTKEK' => 3_600_000,  // 1:00:00
                'FTKM' => 'dnf',
                'FTMK' => 3_650_250,
            ])])
            ->assertRedirect(route('events.performances', $this->event))
            ->assertSessionHasNoErrors();
    }

    public function test_admin_records_times_and_sees_the_live_ranking(): void
    {
        $this->recordTimes();

        $this->actingAs($this->createOrgAdmin($this->org))
            ->get(route('events.performances', $this->event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Performances/Index')
                ->has('rows', 4) // withdrawn faculty is not listed
                ->where('rows.0.participant.name', 'FTKEK')->where('rows.0.rank', 1)
                ->where('rows.1.participant.name', 'FTMK')->where('rows.1.rank', 2)
                ->where('rows.2.participant.name', 'FTKE')->where('rows.2.value', 3_725_400)
                ->where('rows.3.participant.name', 'FTKM')->where('rows.3.status', 'dnf')->where('rows.3.rank', null)
                ->where('canApprove', true));

        // A DNF never keeps a stray time.
        $this->assertNull(EventPerformance::query()->where('participant_id', $this->faculties['FTKM']->id)->value('value'));
    }

    public function test_times_cannot_be_recorded_for_a_participant_not_confirmed_in_the_event(): void
    {
        $this->actingAs($this->createOrgAdmin($this->org))
            ->put(route('events.performances.update', $this->event), ['rows' => $this->rows(['OUT' => 1000])])
            ->assertSessionHasErrors('rows.0.participant_id');

        $this->assertSame(0, EventPerformance::query()->count());
    }

    public function test_clearing_a_time_removes_the_entry(): void
    {
        $this->recordTimes();

        $this->actingAs($this->createOrgAdmin($this->org))
            ->put(route('events.performances.update', $this->event), ['rows' => [[
                'participant_id' => $this->faculties['FTKE']->id, 'value' => null, 'status' => 'ok', 'notes' => '',
            ]]])
            ->assertSessionHasNoErrors();

        $this->assertFalse(EventPerformance::query()->where('participant_id', $this->faculties['FTKE']->id)->exists());
        $this->assertSame(3, EventPerformance::query()->count());
    }

    public function test_staff_without_result_rights_cannot_record_or_approve(): void
    {
        $staff = $this->createStaffUser($this->org);

        $this->actingAs($staff)
            ->put(route('events.performances.update', $this->event), ['rows' => $this->rows(['FTKE' => 1000])])
            ->assertForbidden();

        $this->actingAs($staff)->post(route('events.performances.approve', $this->event))->assertForbidden();
    }

    public function test_admin_sport_records_times_for_their_sport_but_cannot_approve(): void
    {
        $adminSport = $this->createAdminSport($this->org);
        $adminSport->sports()->attach($this->sport->id, ['organization_id' => $this->org->id]);

        $this->actingAs($adminSport)
            ->put(route('events.performances.update', $this->event), ['rows' => $this->rows(['FTKE' => 1000])])
            ->assertSessionHasNoErrors();

        $this->actingAs($adminSport)->post(route('events.performances.approve', $this->event))->assertForbidden();
    }

    public function test_technical_sport_records_times_for_any_sport_of_their_organization_and_approves_them(): void
    {
        $technical = $this->createUserInOrganization($this->org);
        $technical->assignRole(Role::findOrCreate('technical-sport', 'web'));

        $this->actingAs($technical)
            ->get(route('events.performances', $this->event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canRecord', true)->where('canApprove', true));

        $this->actingAs($technical)
            ->put(route('events.performances.update', $this->event), ['rows' => $this->rows(['FTKE' => 1000])])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, EventPerformance::query()->count());

        $this->actingAs($technical)->post(route('events.performances.approve', $this->event))->assertSessionHasNoErrors();
        $this->assertNotNull($this->event->fresh()->performances_approved_at);
    }

    public function test_timed_results_page_lists_the_timed_events_each_role_records(): void
    {
        $otherSport = Sport::factory()->create(['organization_id' => $this->org->id, 'name' => 'Kayak', 'slug' => 'kayak']);
        $kayak = Event::factory()->forTournament($this->tournament)->create([
            'sport_id' => $otherSport->id,
            'name' => 'Kayak Campuran',
            'format' => Event::FORMAT_TIMED,
        ]);
        Event::factory()->forTournament($this->tournament)->create([
            'sport_id' => $this->sport->id,
            'name' => 'Berbasikal Liga',
            'format' => 'league',
        ]);

        $technical = $this->createUserInOrganization($this->org);
        $technical->assignRole(Role::findOrCreate('technical-sport', 'web'));
        $this->actingAs($technical)
            ->get(route('performances.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Performances/List')
                ->has('events', 2)
                ->where('events.0.can_record', true)
                ->where('events.1.can_record', true));

        $adminSport = $this->createAdminSport($this->org);
        $adminSport->sports()->attach($otherSport->id, ['organization_id' => $this->org->id]);
        $this->actingAs($adminSport)
            ->get(route('performances.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('events', 1)
                ->where('events.0.id', $kayak->id)
                ->where('events.0.can_record', true));

        $this->actingAs($this->createStaffUser($this->org))
            ->get(route('performances.index'))
            ->assertForbidden();
    }

    public function test_public_schedule_lists_timed_events_on_the_days_they_run(): void
    {
        $this->event->update(['start_date' => '2026-12-12', 'end_date' => '2026-12-13', 'venues' => ['Tasik UTeM']]);

        $this->get(route('public.schedule', ['day' => 'all']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Schedule')
                ->has('timed_events', 1)
                ->where('timed_events.0.name', 'Berbasikal Lelaki')
                ->where('timed_events.0.sport', 'Berbasikal')
                ->where('timed_events.0.sport_slug', 'berbasikal')
                ->where('timed_events.0.venues', ['Tasik UTeM'])
                ->where('timed_events.0.entries', 4)
                ->where('timed_events.0.official', false)
                ->where('total_timed_events', 1)
                ->where('days', [['key' => '2026-12-12', 'count' => 1], ['key' => '2026-12-13', 'count' => 1]]));

        $this->get(route('public.schedule', ['day' => '2026-12-13']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('day', '2026-12-13')->has('timed_events', 1));
    }

    public function test_other_organizations_cannot_see_the_event(): void
    {
        $other = Organization::factory()->create();

        $this->actingAs($this->createOrgAdmin($other))
            ->put(route('events.performances.update', $this->event), ['rows' => $this->rows(['FTKE' => 1000])])
            ->assertNotFound();

        $this->assertSame(0, EventPerformance::query()->count());
    }

    public function test_approved_times_award_medals_and_appear_publicly(): void
    {
        $this->recordTimes();

        // Not official yet: no medals, no public times.
        $this->assertSame(['gold' => [], 'silver' => [], 'bronze' => []], app(EventPodiumService::class)->medals($this->event->fresh()));
        $this->get(route('public.sports.show', 'berbasikal'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('events.0.performance.official', false)
                // Every confirmed faculty is listed, but no unapproved time or rank leaks out.
                ->has('events.0.performance.rows', 4)
                ->where('events.0.performance.rows', fn ($rows) => collect($rows)->every(fn ($row) => $row['value'] === null && $row['rank'] === null && $row['status'] === 'ok'))
                ->where('events.0.performance.rows.0.team.name', 'FTKE'));

        $this->actingAs($this->createOrgAdmin($this->org))
            ->post(route('events.performances.approve', $this->event))
            ->assertSessionHas('success');

        $this->assertNotNull($this->event->fresh()->performances_approved_at);

        $medals = app(EventPodiumService::class)->medals($this->event->fresh());
        $this->assertSame([$this->faculties['FTKEK']->id], $medals['gold']);
        $this->assertSame([$this->faculties['FTMK']->id], $medals['silver']);
        $this->assertSame([$this->faculties['FTKE']->id], $medals['bronze']);

        // The tally includes faculties that have no match results at all.
        $tally = app(RankingService::class)->calculateMedalTallyForSession($this->session)->keyBy('participant_id');
        $this->assertSame(1, $tally[$this->faculties['FTKEK']->id]['gold']);
        $this->assertSame(1, $tally[$this->faculties['FTMK']->id]['silver']);
        $this->assertSame(1, $tally[$this->faculties['FTKE']->id]['bronze']);

        auth()->logout();
        $this->get(route('public.sports.show', 'berbasikal'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('events.0.format', 'timed')
                ->where('events.0.performance.official', true)
                ->has('events.0.performance.rows', 4)
                ->where('events.0.performance.rows.0.team.name', 'FTKEK')
                ->where('events.0.performance.rows.0.gap', 0)
                ->where('events.0.performance.rows.1.gap', 50_250)
                ->where('events.0.performance.rows.3.status', 'dnf'));

        $this->get(route('public.medals'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('events.0.gold.name', 'FTKEK')
                ->where('events.0.silver.name', 'FTMK')
                ->where('events.0.bronze.name', 'FTKE'));
    }

    public function test_official_times_are_frozen_until_the_approval_is_withdrawn_with_a_reason(): void
    {
        $this->recordTimes();
        $admin = $this->createOrgAdmin($this->org);
        $this->actingAs($admin)->post(route('events.performances.approve', $this->event));

        $this->actingAs($admin)
            ->put(route('events.performances.update', $this->event), ['rows' => $this->rows(['FTKE' => 1])])
            ->assertSessionHasErrors('rows');
        $this->assertSame(3_725_400, EventPerformance::query()->where('participant_id', $this->faculties['FTKE']->id)->value('value'));

        $this->actingAs($admin)->post(route('events.performances.unapprove', $this->event), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin)->post(route('events.performances.unapprove', $this->event), ['reason' => 'Masa FTKE salah catat'])
            ->assertSessionHas('success');

        $this->assertNull($this->event->fresh()->performances_approved_at);
        $this->assertSame([], app(EventPodiumService::class)->medals($this->event->fresh())['gold']);

        $this->actingAs($admin)
            ->put(route('events.performances.update', $this->event), ['rows' => $this->rows(['FTKE' => 1])])
            ->assertSessionHasNoErrors();
    }

    public function test_approval_needs_at_least_one_finishing_time(): void
    {
        $this->actingAs($this->createOrgAdmin($this->org))
            ->post(route('events.performances.approve', $this->event))
            ->assertSessionHasErrors('rows');

        $this->assertNull($this->event->fresh()->performances_approved_at);
    }

    public function test_sport_catalogs_mark_a_timed_sport_ready_once_entries_are_confirmed(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sports_catalog', fn ($sports) => collect($sports)->firstWhere('slug', 'berbasikal')['has_entries'] === true
                && collect($sports)->firstWhere('slug', 'berbasikal')['has_groups'] === false));

        $this->get(route('public.sports'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sports', fn ($sports) => collect($sports)->firstWhere('slug', 'berbasikal')['has_entries'] === true));

        EventParticipant::query()->where('event_id', $this->event->id)->update(['status' => 'withdrawn']);
        app(PublicPortalService::class)->forgetForOrganization($this->org->id);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sports_catalog', fn ($sports) => collect($sports)->firstWhere('slug', 'berbasikal')['has_entries'] === false));
    }

    public function test_timed_events_have_no_draw(): void
    {
        $admin = $this->createOrgAdmin($this->org);

        $this->actingAs($admin)->get(route('events.draw-result', $this->event))
            ->assertRedirect(route('events.performances', $this->event));

        $this->actingAs($admin)->post(route('events.draw', $this->event), ['format' => 'group_knockout'])
            ->assertRedirect(route('events.performances', $this->event));

        $this->assertSame('timed', $this->event->fresh()->format);
        $this->assertSame(0, Pool::query()->where('event_id', $this->event->id)->count());
    }

    public function test_non_timed_events_have_no_times_page(): void
    {
        $this->event->update(['format' => 'group_knockout']);

        $this->actingAs($this->createOrgAdmin($this->org))
            ->get(route('events.performances', $this->event))
            ->assertRedirect(route('events.draw-result', $this->event));
    }

    public function test_a_completed_league_awards_medals_from_its_official_table(): void
    {
        $league = Event::factory()->forTournament($this->tournament)->create(['format' => 'league']);
        $pool = Pool::query()->create(['organization_id' => $this->org->id, 'event_id' => $league->id, 'name' => 'Group A', 'sort_order' => 0]);
        [$a, $b, $c] = [$this->faculties['FTKE'], $this->faculties['FTKEK'], $this->faculties['FTKM']];
        foreach ([$a, $b, $c] as $team) {
            EventParticipant::query()->create([
                'organization_id' => $this->org->id, 'event_id' => $league->id, 'participant_id' => $team->id,
                'pool_id' => $pool->id, 'registration_date' => now(), 'status' => 'confirmed',
            ]);
        }

        $fixture = fn (Participant $home, Participant $away) => Fixture::factory()->create([
            'organization_id' => $this->org->id, 'event_id' => $league->id, 'pool_id' => $pool->id, 'stage' => 'group',
            'home_participant_id' => $home->id, 'away_participant_id' => $away->id, 'status' => 'scheduled',
        ]);
        $play = function (Fixture $fixture, int $homeScore, int $awayScore, string $status = Result::STATUS_APPROVED): void {
            $fixture->update(['status' => 'completed']);
            Result::factory()->forOrganization($this->org)->create([
                'match_id' => $fixture->id, 'score_home' => $homeScore, 'score_away' => $awayScore,
                'winner_participant_id' => $homeScore > $awayScore ? $fixture->home_participant_id : $fixture->away_participant_id,
                'status' => $status,
            ]);
        };
        [$ab, $bc, $ac] = [$fixture($a, $b), $fixture($b, $c), $fixture($a, $c)];

        $play($ab, 2, 0);
        $play($bc, 3, 1);
        $podium = app(EventPodiumService::class);
        $this->assertSame([], $podium->medals($league)['gold'], 'An unfinished league awards nothing.');

        $play($ac, 1, 0, Result::STATUS_SUBMITTED);
        $this->assertSame([], $podium->medals($league)['gold'], 'Results awaiting approval do not count.');

        Result::query()->where('status', Result::STATUS_SUBMITTED)->update(['status' => Result::STATUS_APPROVED]);
        $this->assertSame(
            ['gold' => [$a->id], 'silver' => [$b->id], 'bronze' => [$c->id]],
            $podium->medals($league),
        );
    }

    public function test_scored_events_rank_the_highest_score_first_and_award_medals(): void
    {
        // Tenpin bowling: total pinfall over three games, highest wins.
        $this->event->update(['format' => Event::FORMAT_SCORED, 'performance_order' => 'asc']);
        $admin = $this->createOrgAdmin($this->org);

        $this->actingAs($admin)
            ->put(route('events.performances.update', $this->event), ['rows' => $this->rows([
                'FTKE' => 1580,
                'FTKEK' => 1702,
                'FTKM' => 'dns',
                'FTMK' => 1655,
            ])])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->get(route('events.performances', $this->event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('event.kind', 'points')
                ->where('event.order', 'desc')
                ->where('event.seeded', false)
                ->where('rows.0.participant.name', 'FTKEK')->where('rows.0.rank', 1)
                ->where('rows.1.participant.name', 'FTMK')->where('rows.1.rank', 2)
                ->where('rows.2.participant.name', 'FTKE')->where('rows.2.rank', 3));

        $this->actingAs($admin)->post(route('events.performances.approve', $this->event))->assertSessionHas('success');

        $this->assertSame(
            ['gold' => [$this->faculties['FTKEK']->id], 'silver' => [$this->faculties['FTMK']->id], 'bronze' => [$this->faculties['FTKE']->id]],
            app(EventPodiumService::class)->medals($this->event->fresh()),
        );

        auth()->logout();
        $this->get(route('public.sports.show', 'berbasikal'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('events.0.format', 'scored')
                ->where('events.0.performance.kind', 'points')
                ->where('events.0.performance.seeded', false)
                ->where('events.0.performance.rows.0.value', 1702)
                ->where('events.0.performance.rows.1.gap', 47)
                ->where('events.0.performance.rows.3.status', 'dns'));
    }

    public function test_scored_events_have_no_draw(): void
    {
        $this->event->update(['format' => Event::FORMAT_SCORED]);
        $admin = $this->createOrgAdmin($this->org);

        $this->actingAs($admin)->get(route('events.draw-result', $this->event))
            ->assertRedirect(route('events.performances', $this->event));

        $this->actingAs($admin)->post(route('events.draw', $this->event), ['format' => 'group_knockout'])
            ->assertRedirect(route('events.performances', $this->event));

        $this->assertSame(0, Pool::query()->where('event_id', $this->event->id)->count());
    }

    public function test_placings_events_rank_by_first_then_second_then_third_places(): void
    {
        // Indoor rowing: counts of 1st, 2nd and 3rd places over three race finals.
        $this->event->update(['format' => Event::FORMAT_PLACINGS]);
        $admin = $this->createOrgAdmin($this->org);

        $this->actingAs($admin)
            ->put(route('events.performances.update', $this->event), ['rows' => $this->rows([
                'FTKE' => Event::encodePlacings(1, 2, 0),
                'FTKEK' => Event::encodePlacings(1, 1, 1),
                'FTKM' => Event::encodePlacings(0, 0, 2),
                'FTMK' => Event::encodePlacings(2, 0, 0),
            ])])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->get(route('events.performances', $this->event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('event.kind', 'placings')
                ->where('event.order', 'desc')
                ->where('rows.0.participant.name', 'FTMK')->where('rows.0.rank', 1)
                ->where('rows.1.participant.name', 'FTKE')->where('rows.1.rank', 2)
                ->where('rows.2.participant.name', 'FTKEK')->where('rows.2.rank', 3)
                ->where('rows.3.participant.name', 'FTKM')->where('rows.3.rank', 4));

        $this->actingAs($admin)->post(route('events.performances.approve', $this->event))->assertSessionHas('success');

        $this->assertSame(
            ['gold' => [$this->faculties['FTMK']->id], 'silver' => [$this->faculties['FTKE']->id], 'bronze' => [$this->faculties['FTKEK']->id]],
            app(EventPodiumService::class)->medals($this->event->fresh()),
        );

        auth()->logout();
        $this->get(route('public.sports.show', 'berbasikal'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('events.0.format', 'placings')
                ->where('events.0.performance.kind', 'placings')
                ->where('events.0.performance.rows.0.value', Event::encodePlacings(2, 0, 0))
                ->where('events.0.performance.rows.1.gap', null));
    }

    public function test_placings_values_must_encode_counts_below_one_hundred(): void
    {
        $this->assertSame(2000100, Event::encodePlacings(2, 0, 1));
        $this->assertSame(2000101, Event::encodePlacings(2, 0, 1, 1));
        $this->assertSame([2, 0, 1, 1], Event::decodePlacings(2000101));

        $this->event->update(['format' => Event::FORMAT_PLACINGS]);
        $this->actingAs($this->createOrgAdmin($this->org))
            ->put(route('events.performances.update', $this->event), ['rows' => $this->rows(['FTKE' => 100_000_000])])
            ->assertSessionHasErrors('rows.0.value');

        // Timed events keep their own upper bound.
        $this->event->update(['format' => Event::FORMAT_TIMED]);
        $this->actingAs($this->createOrgAdmin($this->org))
            ->put(route('events.performances.update', $this->event), ['rows' => $this->rows(['FTKE' => 3_725_400])])
            ->assertSessionHasNoErrors();
    }

    /** @param  array<string, array<int, ?string>>  $races  race name => faculty codes in places 1 to 4 */
    private function races(array $races): array
    {
        return collect($races)->map(fn (array $places, string $name) => [
            'name' => $name,
            'places' => array_map(fn (?string $code) => $code ? $this->faculties[$code]->id : null, $places),
        ])->values()->all();
    }

    public function test_placings_counts_come_from_the_top_four_of_each_race_with_4th_places_breaking_ties(): void
    {
        // Indoor rowing: the top four of each final; the counts follow from them.
        $this->event->update(['format' => Event::FORMAT_PLACINGS]);
        $admin = $this->createOrgAdmin($this->org);

        // FTKE and FTKEK both have 1-1-0; FTKEK's extra 4th place breaks the tie.
        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => $this->races([
                '2000m' => ['FTKE', 'FTKEK', 'FTMK', 'FTKM'],
                '1000m' => ['FTKEK', 'FTKE', 'FTKM', null],
                'Relay 4x500m' => ['FTMK', 'FTKM', null, 'FTKEK'],
            ])])
            ->assertSessionHasNoErrors();

        $value = fn (string $code) => EventPerformance::query()->where('event_id', $this->event->id)->where('participant_id', $this->faculties[$code]->id)->value('value');
        $this->assertSame(Event::encodePlacings(1, 1, 0, 0), $value('FTKE'));
        $this->assertSame(Event::encodePlacings(1, 1, 0, 1), $value('FTKEK'));
        $this->assertSame(Event::encodePlacings(1, 0, 1, 0), $value('FTMK'));
        $this->assertSame(Event::encodePlacings(0, 1, 1, 1), $value('FTKM'));
        $this->assertNull($value('OUT'));

        $this->actingAs($admin)
            ->get(route('events.performances', $this->event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('event.races.0.name', '2000m')
                ->where('event.races.1.places.3', null)
                ->where('rows.0.participant.name', 'FTKEK')->where('rows.0.rank', 1)
                ->where('rows.1.participant.name', 'FTKE')->where('rows.1.rank', 2)
                ->where('rows.2.participant.name', 'FTMK')->where('rows.2.rank', 3)
                ->where('rows.3.participant.name', 'FTKM')->where('rows.3.rank', 4));

        // Heats are shown from the event's groups.
        $heat = Pool::query()->create(['organization_id' => $this->org->id, 'event_id' => $this->event->id, 'name' => 'Group A', 'sort_order' => 0]);
        EventParticipant::query()->where('event_id', $this->event->id)->where('participant_id', $this->faculties['FTKM']->id)->update(['pool_id' => $heat->id, 'seed_number' => 1]);

        // Not official yet: no race results or counts in public.
        $this->get(route('public.sports.show', 'berbasikal'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('events.0.groups.0.teams.0.slot', 'A1')
                ->where('events.0.performance.official', false)
                ->missing('events.0.performance.races'));

        $this->actingAs($admin)->post(route('events.performances.approve', $this->event))->assertSessionHas('success');
        $this->assertSame(
            ['gold' => [$this->faculties['FTKEK']->id], 'silver' => [$this->faculties['FTKE']->id], 'bronze' => [$this->faculties['FTMK']->id]],
            app(EventPodiumService::class)->medals($this->event->fresh()),
        );

        auth()->logout();
        $this->get(route('public.sports.show', 'berbasikal'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('events.0.performance.races.0.name', '2000m')
                ->where('events.0.performance.races.0.places.0.name', 'FTKE')
                ->where('events.0.performance.races.1.places.3', null)
                ->where('events.0.performance.rows.0.team.name', 'FTKEK'));
    }

    public function test_race_results_reject_repeated_unconfirmed_and_official_entries(): void
    {
        $admin = $this->createOrgAdmin($this->org);

        // Only place-count events keep results by race.
        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => $this->races(['2000m' => ['FTKE', null, null, null]])])
            ->assertSessionHasErrors('races');

        $this->event->update(['format' => Event::FORMAT_PLACINGS]);

        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => $this->races(['2000m' => ['FTKE', 'FTKE', null, null]])])
            ->assertSessionHasErrors('races.0.places');

        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => $this->races(['2000m' => ['OUT', null, null, null]])])
            ->assertSessionHasErrors('races.0.places');

        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => [['name' => '2000m', 'places' => [null, null]]]])
            ->assertSessionHasErrors('races.0.places');

        // Race names only: saved, and no counts are made up.
        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => $this->races(['2000m' => [null, null, null, null]])])
            ->assertSessionHasNoErrors();
        $this->assertSame([['name' => '2000m', 'places' => [null, null, null, null]]], $this->event->fresh()->race_results);
        $this->assertSame(0, EventPerformance::query()->where('event_id', $this->event->id)->count());

        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => $this->races(['2000m' => ['FTKE', null, null, null]])])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('events.performances.approve', $this->event))->assertSessionHas('success');

        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => $this->races(['2000m' => ['FTKM', null, null, null]])])
            ->assertSessionHasErrors('races');
        $this->assertSame($this->faculties['FTKE']->id, $this->event->fresh()->race_results[0]['places'][0]);
    }

    public function test_race_points_events_total_the_points_of_each_race_and_break_a_tie_on_the_tie_break_race(): void
    {
        // Kayak: TK1 races give 7-5-3 points, TK2 races 10-8-6; Men TK1 breaks a tie on points.
        $this->event->update(['format' => Event::FORMAT_RACE_POINTS]);
        $admin = $this->createOrgAdmin($this->org);
        $race = fn (string $name, array $codes, array $points, bool $tiebreak = false) => [
            'name' => $name,
            'places' => array_map(fn (?string $code) => $code ? $this->faculties[$code]->id : null, $codes),
            'points' => $points,
            'tiebreak' => $tiebreak,
        ];

        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => [
                $race('Men TK1', ['FTKE', 'FTMK', 'FTKM', 'FTKEK'], [7, 5, 3, 0], true),
                $race('Women TK1', ['FTKEK', 'FTMK', null, null], [7, 5, 3, 0]),
                $race('Men TK2', ['FTKM', 'FTKEK', null, null], [10, 8, 6, 0]),
                $race('Women TK2', ['FTMK', null, 'FTKE', null], [10, 8, 6, 0]),
            ]])
            ->assertSessionHasNoErrors();

        // FTKE and FTKM both have 13 points; FTKE won Men TK1, FTKM was 3rd.
        $value = fn (string $code) => EventPerformance::query()->where('event_id', $this->event->id)->where('participant_id', $this->faculties[$code]->id)->value('value');
        $this->assertSame(Event::encodeRacePoints(20, 3), $value('FTMK'));
        $this->assertSame(Event::encodeRacePoints(15, 1), $value('FTKEK'));
        $this->assertSame(Event::encodeRacePoints(13, 4), $value('FTKE'));
        $this->assertSame(Event::encodeRacePoints(13, 2), $value('FTKM'));
        $this->assertSame(13, Event::racePointsTotal(134));

        $this->actingAs($admin)
            ->get(route('events.performances', $this->event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('event.kind', 'race_points')
                ->where('event.order', 'desc')
                ->where('event.races.0.points', [7, 5, 3, 0])
                ->where('event.races.0.tiebreak', true)
                ->where('rows.0.participant.name', 'FTMK')
                ->where('rows.1.participant.name', 'FTKEK')
                ->where('rows.2.participant.name', 'FTKE')->where('rows.2.rank', 3)
                ->where('rows.3.participant.name', 'FTKM')->where('rows.3.rank', 4));

        $this->actingAs($admin)->post(route('events.performances.approve', $this->event))->assertSessionHas('success');
        $this->assertSame(
            ['gold' => [$this->faculties['FTMK']->id], 'silver' => [$this->faculties['FTKEK']->id], 'bronze' => [$this->faculties['FTKE']->id]],
            app(EventPodiumService::class)->medals($this->event->fresh()),
        );

        auth()->logout();
        $this->get(route('public.sports.show', 'berbasikal'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('events.0.format', 'race_points')
                ->where('events.0.performance.kind', 'race_points')
                ->where('events.0.performance.rows.0.value', 203)
                ->where('events.0.performance.rows.1.gap', null)
                ->where('events.0.performance.races.3.points', [10, 8, 6, 0])
                ->where('events.0.performance.races.0.tiebreak', true)
                ->where('events.0.performance.races.0.places.0.name', 'FTKE'));
    }

    public function test_organisers_decide_a_tie_left_after_the_tie_break_race(): void
    {
        // Kayak 2026: FTKE and FTMK both have 23 points and neither placed in the tie-break race;
        // the organisers gave gold to FTKE and silver to FTMK.
        $this->event->update(['format' => Event::FORMAT_RACE_POINTS]);
        $admin = $this->createOrgAdmin($this->org);
        $id = fn (string $code) => $this->faculties[$code]->id;
        $race = fn (string $name, array $codes, array $points, bool $tiebreak = false) => [
            'name' => $name,
            'places' => array_map(fn (?string $code) => $code ? $id($code) : null, $codes),
            'points' => $points,
            'tiebreak' => $tiebreak,
        ];

        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => [
                $race('Men Single TK1', ['FTKM', 'FTKEK', null, null], [7, 5, 3, 0], true),
                $race('Women Single TK1', ['FTMK', 'FTKE', null, null], [7, 5, 3, 0]),
                $race('Men TK2', ['FTKE', 'FTKM', 'FTMK', null], [10, 8, 6, 0]),
                $race('Women TK2', ['FTMK', 'FTKE', null, null], [10, 8, 6, 0]),
            ]])
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)->get(route('events.performances', $this->event))
            ->assertInertia(fn (Assert $page) => $page
                ->where('event.tie_order', [])
                ->where('rows.0.rank', 1)->where('rows.1.rank', 1)
                ->where('rows.0.tie_decided', false));

        // Only teams level with each other can be placed.
        $this->actingAs($admin)
            ->put(route('events.performances.tie-order', $this->event), ['tie_order' => [$id('FTKE'), $id('FTKM')]])
            ->assertSessionHasErrors('tie_order');
        $this->actingAs($admin)
            ->put(route('events.performances.tie-order', $this->event), ['tie_order' => [$id('FTKE')]])
            ->assertSessionHasErrors('tie_order');

        $this->actingAs($admin)
            ->put(route('events.performances.tie-order', $this->event), ['tie_order' => [$id('FTKE'), $id('FTMK')]])
            ->assertSessionHasNoErrors();
        $this->assertSame([$id('FTKE'), $id('FTMK')], $this->event->fresh()->performance_tie_order);

        $this->actingAs($admin)->get(route('events.performances', $this->event))
            ->assertInertia(fn (Assert $page) => $page
                ->where('event.tie_order', [$id('FTKE'), $id('FTMK')])
                ->where('rows.0.participant.name', 'FTKE')->where('rows.0.rank', 1)->where('rows.0.tie_decided', true)
                ->where('rows.1.participant.name', 'FTMK')->where('rows.1.rank', 2)->where('rows.1.tie_decided', true)
                ->where('rows.2.participant.name', 'FTKM')->where('rows.2.rank', 3)->where('rows.2.tie_decided', false));

        $this->actingAs($admin)->post(route('events.performances.approve', $this->event))->assertSessionHas('success');
        $this->assertSame(
            ['gold' => [$id('FTKE')], 'silver' => [$id('FTMK')], 'bronze' => [$id('FTKM')]],
            app(EventPodiumService::class)->medals($this->event->fresh()),
        );

        // An official result cannot have its tie changed.
        $this->actingAs($admin)
            ->put(route('events.performances.tie-order', $this->event), ['tie_order' => []])
            ->assertSessionHasErrors('tie_order');

        auth()->logout();
        $this->get(route('public.sports.show', 'berbasikal'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('events.0.performance.rows.0.team.name', 'FTKE')
                ->where('events.0.performance.rows.0.rank', 1)
                ->where('events.0.performance.rows.0.tie_decided', true)
                ->where('events.0.performance.rows.1.rank', 2)
                ->where('events.0.performance.rows.2.tie_decided', false));
    }

    public function test_withdrawing_a_tie_decision_lets_the_teams_share_the_place_again(): void
    {
        $this->event->update(['format' => Event::FORMAT_RACE_POINTS]);
        $admin = $this->createOrgAdmin($this->org);
        $id = fn (string $code) => $this->faculties[$code]->id;

        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => [
                ['name' => 'Men TK2', 'places' => [$id('FTKE'), $id('FTMK'), null, null], 'points' => [10, 8, 6, 0], 'tiebreak' => false],
                ['name' => 'Women TK2', 'places' => [$id('FTMK'), $id('FTKE'), null, null], 'points' => [10, 8, 6, 0], 'tiebreak' => false],
            ]])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)
            ->put(route('events.performances.tie-order', $this->event), ['tie_order' => [$id('FTMK'), $id('FTKE')]])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)
            ->put(route('events.performances.tie-order', $this->event), ['tie_order' => []])
            ->assertSessionHasNoErrors();

        $this->assertNull($this->event->fresh()->performance_tie_order);
        $this->actingAs($admin)->get(route('events.performances', $this->event))
            ->assertInertia(fn (Assert $page) => $page->where('rows.0.rank', 1)->where('rows.1.rank', 1));
    }

    public function test_a_decided_tie_ranks_the_listed_teams_in_order_ahead_of_those_left_out(): void
    {
        $rows = collect([
            ['participant_id' => 'a', 'value' => 50, 'status' => 'ok'],
            ['participant_id' => 'b', 'value' => 50, 'status' => 'ok'],
            ['participant_id' => 'c', 'value' => 50, 'status' => 'ok'],
            ['participant_id' => 'd', 'value' => 50, 'status' => 'ok'],
            ['participant_id' => 'e', 'value' => 70, 'status' => 'ok'],
        ]);

        $ranked = PerformanceService::rank($rows, 'desc', ['c', 'a', 'e'])->pluck('rank', 'participant_id')->all();

        // e is listed but not level with anyone: its value alone places it.
        $this->assertSame(['e' => 1, 'c' => 2, 'a' => 3, 'b' => 4, 'd' => 4], $ranked);
        $this->assertSame(
            ['e' => false, 'c' => true, 'a' => true, 'b' => false, 'd' => false],
            PerformanceService::rank($rows, 'desc', ['c', 'a', 'e'])->pluck('tie_decided', 'participant_id')->all(),
        );
    }

    public function test_race_points_events_allow_only_one_tie_break_race(): void
    {
        $this->event->update(['format' => Event::FORMAT_RACE_POINTS]);

        $this->actingAs($this->createOrgAdmin($this->org))
            ->put(route('events.performances.races', $this->event), ['races' => [
                ['name' => 'Men TK1', 'places' => [null, null, null, null], 'points' => [7, 5, 3, 0], 'tiebreak' => true],
                ['name' => 'Women TK1', 'places' => [null, null, null, null], 'points' => [7, 5, 3, 0], 'tiebreak' => true],
            ]])
            ->assertSessionHasErrors('races');

        $this->assertNull($this->event->fresh()->race_results);
    }

    public function test_race_lanes_are_kept_per_race_and_shown_before_the_results_are_official(): void
    {
        // Kayak: each race has its own lane draw (lanes 1-4 heat A, 5-8 heat B).
        $this->event->update(['format' => Event::FORMAT_RACE_POINTS]);
        $admin = $this->createOrgAdmin($this->org);
        $ids = fn (array $codes) => array_map(fn (?string $code) => $code ? $this->faculties[$code]->id : null, $codes);

        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => [
                ['name' => 'Men TK1', 'places' => [null, null, null, null], 'points' => [7, 5, 3, 0], 'tiebreak' => true, 'lanes' => $ids(['FTKM', 'FTKE', null, null, 'FTMK', 'FTKEK', null, null])],
                ['name' => 'Women TK1', 'places' => [null, null, null, null], 'points' => [7, 5, 3, 0]],
            ]])
            ->assertSessionHasNoErrors();

        $races = $this->event->fresh()->race_results;
        $this->assertSame($ids(['FTKM', 'FTKE', null, null, 'FTMK', 'FTKEK', null, null]), $races[0]['lanes']);
        $this->assertArrayNotHasKey('lanes', $races[1]);

        $this->actingAs($admin)
            ->get(route('events.performances', $this->event))
            ->assertInertia(fn (Assert $page) => $page->where('event.races.0.lanes.4', $this->faculties['FTMK']->id));

        auth()->logout();
        $this->get(route('public.sports.show', 'berbasikal'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('events.0.performance.official', false)
                ->has('events.0.performance.lanes', 1)
                ->where('events.0.performance.lanes.0.name', 'Men TK1')
                ->where('events.0.performance.lanes.0.lanes.0.name', 'FTKM')
                ->where('events.0.performance.lanes.0.lanes.2', null)
                ->where('events.0.performance.lanes.0.lanes.5.name', 'FTKEK'));

        // A faculty draws one lane per race, and only confirmed faculties draw lanes.
        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => [
                ['name' => 'Men TK1', 'places' => [null, null, null, null], 'lanes' => $ids(['FTKM', 'FTKM'])],
            ]])
            ->assertSessionHasErrors('races.0.lanes');
        $this->actingAs($admin)
            ->put(route('events.performances.races', $this->event), ['races' => [
                ['name' => 'Men TK1', 'places' => [null, null, null, null], 'lanes' => $ids(['OUT'])],
            ]])
            ->assertSessionHasErrors('races.0.lanes');
    }
}
