<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Pool;
use App\Models\Result;
use App\Models\Session;
use App\Models\Tournament;
use App\Services\DrawService;
use App\Services\EventPodiumService;
use App\Services\KnockoutStageService;
use App\Services\PlateBracketService;
use App\Services\PublicPortalService;
use App\Services\ResultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

/**
 * Organisers publish the semi-finals, 3rd place and final (code, time, venue)
 * before the group stage ends; unknown teams show how they qualify.
 */
class KnockoutScheduleTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private Organization $org;

    private Event $event;

    /** @var array<string, EventParticipant> */
    private array $entries = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['api.open-meteo.com/*' => Http::response(['current' => ['temperature_2m' => 30.2]])]);

        $this->org = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $this->org->id, 'is_active' => true]);
        config(['app.public_org_slug' => $this->org->slug, 'app.public_session_slug' => $session->slug]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $this->event = Event::factory()->forTournament($tournament)->create(['pool_size' => 3, 'qualifiers_per_pool' => 2]);

        $pools = [
            'A' => Pool::query()->create(['organization_id' => $this->org->id, 'event_id' => $this->event->id, 'name' => 'Group A', 'sort_order' => 0]),
            'B' => Pool::query()->create(['organization_id' => $this->org->id, 'event_id' => $this->event->id, 'name' => 'Group B', 'sort_order' => 1]),
        ];

        foreach (['a1' => 'A', 'a2' => 'A', 'a3' => 'A', 'b1' => 'B', 'b2' => 'B', 'b3' => 'B'] as $slug => $pool) {
            $team = Participant::factory()->create(['organization_id' => $this->org->id, 'session_id' => $session->id, 'slug' => $slug, 'name' => strtoupper($slug), 'is_active' => true]);
            $this->entries[$slug] = EventParticipant::query()->create([
                'organization_id' => $this->org->id,
                'event_id' => $this->event->id,
                'participant_id' => $team->id,
                'pool_id' => $pools[$pool]->id,
                'registration_date' => now(),
                'status' => 'confirmed',
            ]);
        }

        app(DrawService::class)->generateFixtures($this->event);
    }

    public function test_admin_schedules_the_knockout_stage_before_the_league_ends(): void
    {
        $admin = $this->createOrgAdmin($this->org);

        $this->actingAs($admin)
            ->post(route('matches.generate-knockout', $this->event))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Knockout schedule created: 4 fixtures'));

        $this->assertSame(4, Fixture::query()->where('event_id', $this->event->id)->whereIn('stage', KnockoutStageService::KNOCKOUT_STAGES)->count());

        $this->actingAs($admin)
            ->get(route('matches.index', ['event' => $this->event->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('knockout.has_stage', true)
                ->where('knockout.league_complete', false)
                ->where('knockout.semis_resolved', false)
                ->has('knockout.fixtures', 4)
                ->where('knockout.fixtures.0.home_placeholder.name', 'Group A winner')
                ->where('knockout.fixtures.0.away_placeholder.name_ms', 'Naib Johan Kumpulan B')
                ->where('knockout.fixtures.3.home_placeholder.name', fn (string $name) => str_starts_with($name, 'Winner ')));
    }

    public function test_index_offers_scheduling_only_after_group_fixtures_exist(): void
    {
        $admin = $this->createOrgAdmin($this->org);

        $this->actingAs($admin)
            ->get(route('matches.index', ['event' => $this->event->slug]))
            ->assertInertia(fn (Assert $page) => $page->where('knockout.can_schedule', true)->where('knockout.has_stage', false));

        Fixture::query()->where('event_id', $this->event->id)->forceDelete();

        $this->actingAs($admin)
            ->get(route('matches.index', ['event' => $this->event->slug]))
            ->assertInertia(fn (Assert $page) => $page->where('knockout.can_schedule', false));
    }

    public function test_league_event_offers_no_knockout_stage(): void
    {
        $admin = $this->createOrgAdmin($this->org);
        $this->event->update(['format' => KnockoutStageService::FORMAT_LEAGUE]);

        $this->actingAs($admin)
            ->get(route('matches.index', ['event' => $this->event->slug]))
            ->assertInertia(fn (Assert $page) => $page->where('knockout.enabled', false));

        $this->actingAs($admin)
            ->post(route('matches.generate-knockout', $this->event))
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'league (round robin)'));

        $this->assertSame(0, Fixture::query()->where('event_id', $this->event->id)->whereIn('stage', KnockoutStageService::KNOCKOUT_STAGES)->count());
    }

    public function test_index_sends_the_selected_event_fixture_totals(): void
    {
        $admin = $this->createOrgAdmin($this->org);
        $total = Fixture::query()->where('event_id', $this->event->id)->count();
        Fixture::query()->where('event_id', $this->event->id)->limit(2)->get()->each->update(['status' => 'completed']);

        $this->actingAs($admin)
            ->get(route('matches.index', ['event' => $this->event->slug]))
            ->assertInertia(fn (Assert $page) => $page->where('selectedSummary.total', $total)->where('selectedSummary.completed', 2));
    }

    public function test_public_schedule_shows_how_unknown_teams_qualify(): void
    {
        app(KnockoutStageService::class)->scheduleBracket($this->event);
        Fixture::query()->where('event_id', $this->event->id)->update(['scheduled_at' => null]);
        Fixture::query()->where('event_id', $this->event->id)->where('stage', 'semi_final')->where('round', 1)
            ->update(['scheduled_at' => now()->addDay()->setTime(21, 30), 'venue' => 'Dewan Sukan']);
        app(PublicPortalService::class)->forgetForOrganization($this->org->id);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Index')
            ->where('upcoming.0.stage', 'semi_final')
            ->where('upcoming.0.home', null)
            ->where('upcoming.0.home_placeholder.name', 'Group A winner')
            ->where('upcoming.0.home_placeholder.name_ms', 'Johan Kumpulan A')
            ->where('upcoming.0.away_placeholder.name_ms', 'Naib Johan Kumpulan B'));
    }

    public function test_moving_a_team_between_groups_keeps_the_scheduled_knockout_stage(): void
    {
        $knockout = app(KnockoutStageService::class);
        $knockout->scheduleBracket($this->event);
        $final = Fixture::query()->where('event_id', $this->event->id)->where('stage', 'final')->firstOrFail();
        $final->update(['match_code' => 'BKW16', 'venue' => 'Dewan Sukan', 'scheduled_at' => '2026-12-06 09:00:00']);

        app(DrawService::class)->moveParticipantToPool(
            $this->event,
            $this->entries['a3']->id,
            Pool::query()->where('event_id', $this->event->id)->where('name', 'Group B')->value('id'),
        );

        $final->refresh();
        $this->assertSame('BKW16', $final->match_code);
        $this->assertSame('Dewan Sukan', $final->venue);
        $this->assertSame(4, Fixture::query()->where('event_id', $this->event->id)->whereIn('stage', KnockoutStageService::KNOCKOUT_STAGES)->count());

        $groupNumbers = Fixture::query()->where('event_id', $this->event->id)->where('stage', 'group')->pluck('match_number');
        $knockoutNumbers = Fixture::query()->where('event_id', $this->event->id)->whereIn('stage', KnockoutStageService::KNOCKOUT_STAGES)->pluck('match_number');
        $this->assertLessThan($knockoutNumbers->min(), $groupNumbers->max(), 'Knockout fixtures stay numbered after the group fixtures.');
    }

    /** Four teams per group: the 3rd and 4th of each group play the Plate (e.g. rugby). */
    private function withFourTeamsPerGroup(): void
    {
        $session = $this->event->tournament->session_id;
        foreach (['a4' => 'Group A', 'b4' => 'Group B'] as $slug => $pool) {
            $team = Participant::factory()->create(['organization_id' => $this->org->id, 'session_id' => $session, 'slug' => $slug, 'name' => strtoupper($slug), 'is_active' => true]);
            $this->entries[$slug] = EventParticipant::query()->create([
                'organization_id' => $this->org->id,
                'event_id' => $this->event->id,
                'participant_id' => $team->id,
                'pool_id' => Pool::query()->where('event_id', $this->event->id)->where('name', $pool)->value('id'),
                'registration_date' => now(),
                'status' => 'confirmed',
            ]);
        }
        $this->event->update(['pool_size' => 4]);
        Fixture::query()->where('event_id', $this->event->id)->forceDelete();
        app(DrawService::class)->generateFixtures($this->event);
    }

    /** @return array<string, Fixture> plate fixtures keyed by their code */
    private function schedulePlate(): array
    {
        $fixtures = [];
        foreach (['RB13' => ['plate_semi_final', 1], 'RB14' => ['plate_semi_final', 2], 'RB18' => ['plate_bronze', 3], 'RB19' => ['plate_final', 4]] as $code => [$stage, $round]) {
            $fixtures[$code] = Fixture::query()->create([
                'organization_id' => $this->org->id, 'event_id' => $this->event->id, 'stage' => $stage, 'round' => $round,
                'match_number' => 100 + $round, 'match_code' => $code, 'status' => 'scheduled',
            ]);
        }

        return $fixtures;
    }

    private function team(string $slug): string
    {
        return $this->entries[$slug]->participant_id;
    }

    private function play(Fixture $fixture, string $winner): void
    {
        $fixture->refresh();
        $homeWins = $fixture->home_participant_id === $this->team($winner);
        app(ResultService::class)->create($this->org, [
            'match_id' => $fixture->id,
            'score_home' => $homeWins ? 14 : 7,
            'score_away' => $homeWins ? 7 : 14,
            'winner_participant_id' => $this->team($winner),
        ]);
    }

    /** Group tables: a1 > a2 > a3 > a4 and b1 > b2 > b3 > b4. */
    private function finishGroups(): void
    {
        $slugs = collect($this->entries)->mapWithKeys(fn (EventParticipant $entry, string $slug) => [$entry->participant_id => $slug]);
        Fixture::query()->where('event_id', $this->event->id)->where('stage', 'group')->get()->each(function (Fixture $fixture) use ($slugs) {
            $home = $slugs[$fixture->home_participant_id];
            $away = $slugs[$fixture->away_participant_id];
            $this->play($fixture, $home[1] < $away[1] ? $home : $away);
        });
    }

    /** @return array{0: ?string, 1: ?string} */
    private function sides(Fixture $fixture): array
    {
        $fixture->refresh();

        return [$fixture->home_participant_id, $fixture->away_participant_id];
    }

    public function test_the_plate_is_played_by_the_teams_that_miss_the_cup(): void
    {
        $this->withFourTeamsPerGroup();
        $this->actingAs($this->createOrgAdmin($this->org));
        $knockout = app(KnockoutStageService::class);
        $knockout->scheduleBracket($this->event);
        $plate = $this->schedulePlate();

        $this->assertSame(['name' => 'Group A 3rd', 'name_ms' => 'Ketiga Kumpulan A'], $knockout->placeholders($plate['RB13'])['home']);
        $this->assertSame(['name' => 'Group B 4th', 'name_ms' => 'Keempat Kumpulan B'], $knockout->placeholders($plate['RB13'])['away']);
        $this->assertSame(['name' => 'Group B 3rd', 'name_ms' => 'Ketiga Kumpulan B'], $knockout->placeholders($plate['RB14'])['home']);
        $this->assertSame(['name' => 'Loser RB13', 'name_ms' => 'Kalah RB13'], $knockout->placeholders($plate['RB18'])['home']);
        $this->assertSame(['name' => 'Winner RB14', 'name_ms' => 'Pemenang RB14'], $knockout->placeholders($plate['RB19'])['away']);

        $this->finishGroups();

        $cup = Fixture::query()->where('event_id', $this->event->id)->where('stage', 'semi_final')->orderBy('round')->get();
        $this->assertSame([$this->team('a1'), $this->team('b2')], $this->sides($cup[0]), 'Cup: Group A winner vs Group B runner-up');
        $this->assertSame([$this->team('b1'), $this->team('a2')], $this->sides($cup[1]));
        $this->assertSame([$this->team('a3'), $this->team('b4')], $this->sides($plate['RB13']), 'Plate: Group A 3rd vs Group B 4th');
        $this->assertSame([$this->team('b3'), $this->team('a4')], $this->sides($plate['RB14']));

        $this->play($plate['RB13'], 'a3');
        $this->play($plate['RB14'], 'a4'); // upset
        $this->assertSame([$this->team('a3'), $this->team('a4')], $this->sides($plate['RB19']), 'Plate final: semi-final winners');
        $this->assertSame([$this->team('b4'), $this->team('b3')], $this->sides($plate['RB18']), 'Plate 3rd place: semi-final losers');
        $this->play($plate['RB19'], 'a4');

        // The Cup alone decides the medals.
        $this->play($cup[0], 'a1');
        $this->play($cup[1], 'b1');
        $this->play(Fixture::query()->where('event_id', $this->event->id)->where('stage', 'bronze')->firstOrFail(), 'a2');
        $this->play(Fixture::query()->where('event_id', $this->event->id)->where('stage', 'final')->firstOrFail(), 'b1');
        Result::query()->update(['status' => Result::STATUS_APPROVED]);

        $this->assertSame(
            ['gold' => [$this->team('b1')], 'silver' => [$this->team('a1')], 'bronze' => [$this->team('a2')]],
            app(EventPodiumService::class)->medals($this->event),
        );
    }

    public function test_events_without_plate_fixtures_keep_the_standard_knockout(): void
    {
        $this->withFourTeamsPerGroup();
        $this->actingAs($this->createOrgAdmin($this->org));
        $knockout = app(KnockoutStageService::class);

        $this->finishGroups();

        $this->assertFalse(app(PlateBracketService::class)->exists($this->event));
        $this->assertSame(['semi_final', 'semi_final', 'bronze', 'final'], $knockout->fixtures($this->event)->pluck('stage')->all());
    }

    public function test_plate_fixtures_alone_do_not_count_as_the_knockout_stage(): void
    {
        $this->withFourTeamsPerGroup();
        $knockout = app(KnockoutStageService::class);
        $this->schedulePlate();

        $this->assertFalse($knockout->hasKnockoutStage($this->event));
        $this->assertSame(4, $knockout->scheduleBracket($this->event));
        $this->assertSame(
            ['semi_final', 'semi_final', 'bronze', 'final', 'plate_semi_final', 'plate_semi_final', 'plate_bronze', 'plate_final'],
            $knockout->fixtures($this->event)->pluck('stage')->all(),
            'The Plate is listed after the Cup.',
        );
    }
}
