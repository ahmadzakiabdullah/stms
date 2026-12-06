<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Result;
use App\Models\Session;
use App\Models\Sport;
use App\Models\SquadMember;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

/**
 * The court-side result sheet (/results/record): one sport, one day, scores
 * entered match by match.
 */
class ResultSheetTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private Organization $org;

    private Tournament $tournament;

    private Sport $futsal;

    private Sport $hockey;

    private Event $futsalEvent;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->org = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $this->org->id, 'is_active' => true]);
        $this->tournament = Tournament::factory()->forSession($session)->create();
        $this->futsal = Sport::factory()->create(['organization_id' => $this->org->id, 'name' => 'Futsal']);
        $this->hockey = Sport::factory()->create(['organization_id' => $this->org->id, 'name' => 'Hoki']);
        $this->futsalEvent = Event::factory()->forTournament($this->tournament)->create(['sport_id' => $this->futsal->id]);
        Event::factory()->forTournament($this->tournament)->create(['sport_id' => $this->hockey->id]);
    }

    private function fixture(Event $event, array $attributes = []): Fixture
    {
        return Fixture::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'event_id' => $event->id,
            'home_participant_id' => Participant::factory()->create(['organization_id' => $this->org->id])->id,
            'away_participant_id' => Participant::factory()->create(['organization_id' => $this->org->id])->id,
            'status' => 'scheduled',
            'stage' => 'group',
        ], $attributes));
    }

    private function futsalAdmin(): User
    {
        $user = $this->createAdminSport($this->org, ['is_active' => true]);
        $user->sports()->attach($this->futsal->id, ['organization_id' => $this->org->id]);

        return $user;
    }

    public function test_admin_sport_opens_on_todays_matches_of_their_sport(): void
    {
        $late = $this->fixture($this->futsalEvent, ['scheduled_at' => now()->setTime(18, 0), 'match_number' => 2]);
        $early = $this->fixture($this->futsalEvent, ['scheduled_at' => now()->setTime(8, 0), 'match_number' => 1]);
        $this->fixture($this->futsalEvent, ['scheduled_at' => now()->addDays(2), 'match_number' => 3]);

        $this->actingAs($this->futsalAdmin())->get(route('results.record'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Results/Record')
                ->has('sports', 1)
                ->where('sport.name', 'Futsal')
                ->where('day', now()->toDateString())
                ->has('days', 2)
                ->has('matches', 2)
                ->where('matches.0.id', $early->id)
                ->where('matches.1.id', $late->id)
                ->where('canRecord', true));
    }

    public function test_pending_lists_past_matches_without_a_result(): void
    {
        $missed = $this->fixture($this->futsalEvent, ['scheduled_at' => now()->subDays(2), 'match_number' => 1]);
        $done = $this->fixture($this->futsalEvent, ['scheduled_at' => now()->subDay(), 'match_number' => 2, 'status' => 'completed']);
        Result::factory()->create(['organization_id' => $this->org->id, 'match_id' => $done->id, 'status' => Result::STATUS_SUBMITTED]);
        $this->fixture($this->futsalEvent, ['scheduled_at' => now()->addDay(), 'match_number' => 3]);

        $this->actingAs($this->futsalAdmin())->get(route('results.record', ['day' => 'pending']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('day', 'pending')
                ->where('pendingCount', 1)
                ->has('matches', 1)
                ->where('matches.0.id', $missed->id));
    }

    public function test_saving_from_the_sheet_returns_to_it(): void
    {
        $match = $this->fixture($this->futsalEvent, ['scheduled_at' => now()->setTime(9, 0)]);
        $sheet = route('results.record', ['sport' => $this->futsal->id, 'day' => now()->toDateString()]);
        $admin = $this->futsalAdmin();

        $this->actingAs($admin)->from($sheet)->post(route('results.store'), [
            'match_id' => $match->id,
            'score_home' => 2,
            'score_away' => 1,
            'winner_participant_id' => $match->home_participant_id,
            'return_to' => 'record',
        ])->assertRedirect($sheet)->assertSessionHasNoErrors();

        $result = $match->result()->firstOrFail();
        $this->assertSame(Result::STATUS_SUBMITTED, $result->status);

        $this->actingAs($admin)->from($sheet)->put(route('results.update', $result), [
            'match_id' => $match->id,
            'score_home' => 2,
            'score_away' => 2,
            'winner_participant_id' => null,
            'return_to' => 'record',
        ])->assertRedirect($sheet)->assertSessionHasNoErrors();

        $this->assertSame(2, $result->fresh()->score_away);
    }

    public function test_the_results_list_still_receives_its_own_saves(): void
    {
        $match = $this->fixture($this->futsalEvent, ['scheduled_at' => now()]);

        $this->actingAs($this->futsalAdmin())->post(route('results.store'), [
            'match_id' => $match->id,
            'score_home' => 1,
            'score_away' => 0,
        ])->assertRedirect(route('results.index'));
    }

    public function test_technical_sport_picks_any_sport_and_sees_knockout_matches_flagged(): void
    {
        $technical = $this->createUserInOrganization($this->org, ['is_active' => true]);
        $technical->assignRole(Role::findOrCreate('technical-sport', 'web'));
        $hockeyEvent = Event::query()->where('sport_id', $this->hockey->id)->firstOrFail();
        $final = $this->fixture($hockeyEvent, ['scheduled_at' => now()->setTime(20, 0), 'stage' => 'final']);

        $this->actingAs($technical)->get(route('results.record', ['sport' => $this->hockey->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sports', 2)
                ->where('sport.name', 'Hoki')
                ->where('matches.0.id', $final->id)
                ->where('matches.0.knockout', true));
    }

    public function test_admin_sport_cannot_open_a_sport_they_do_not_run(): void
    {
        $this->fixture(Event::query()->where('sport_id', $this->hockey->id)->firstOrFail(), ['scheduled_at' => now()]);

        $this->actingAs($this->futsalAdmin())->get(route('results.record', ['sport' => $this->hockey->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('sport.name', 'Futsal')->has('sports', 1));
    }

    public function test_scorers_are_picked_and_saved_from_the_sheet(): void
    {
        $this->futsal->update(['scoring_mode' => 'individual']);
        $match = $this->fixture($this->futsalEvent, ['scheduled_at' => now()->setTime(10, 0)]);
        $homeEntry = EventParticipant::factory()->create(['organization_id' => $this->org->id, 'event_id' => $this->futsalEvent->id, 'participant_id' => $match->home_participant_id, 'status' => 'confirmed']);
        $striker = SquadMember::factory()->create(['organization_id' => $this->org->id, 'event_participant_id' => $homeEntry->id, 'role' => 'athlete_male', 'name' => 'Ali']);
        $admin = $this->futsalAdmin();

        $this->actingAs($admin)->get(route('results.record'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sport.scoring_mode', 'individual')
                ->has('matches.0.members', 1)
                ->where('matches.0.members.0.id', $striker->id)
                ->where('matches.0.members.0.participant_id', $match->home_participant_id));

        $this->actingAs($admin)->from(route('results.record'))->post(route('results.store'), [
            'match_id' => $match->id,
            'score_home' => 2,
            'score_away' => 0,
            'winner_participant_id' => $match->home_participant_id,
            'scoring_events' => [
                ['participant_id' => $match->home_participant_id, 'squad_member_id' => $striker->id, 'event_type' => 'goal'],
                ['participant_id' => $match->home_participant_id, 'squad_member_id' => $striker->id, 'event_type' => 'goal'],
            ],
            'return_to' => 'record',
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->get(route('results.record'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('matches.0.result.scorers', 2)
                ->where('matches.0.result.scorers.0.squad_member_id', $striker->id));
    }

    public function test_admin_sport_marks_a_match_live_and_back(): void
    {
        $match = $this->fixture($this->futsalEvent, ['scheduled_at' => now()]);
        $admin = $this->futsalAdmin();

        $this->actingAs($admin)->from(route('results.record'))
            ->post(route('results.live', $match), ['live' => true])
            ->assertRedirect(route('results.record'))->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $match->fresh()->status);

        $this->actingAs($admin)->post(route('results.live', $match), ['live' => false])->assertSessionHasNoErrors();
        $this->assertSame('scheduled', $match->fresh()->status);
    }

    public function test_live_status_needs_the_sport_and_no_result_yet(): void
    {
        $hockeyMatch = $this->fixture(Event::query()->where('sport_id', $this->hockey->id)->firstOrFail(), ['scheduled_at' => now()]);
        $admin = $this->futsalAdmin();

        $this->actingAs($admin)->post(route('results.live', $hockeyMatch), ['live' => true])->assertForbidden();
        $this->assertSame('scheduled', $hockeyMatch->fresh()->status);

        $done = $this->fixture($this->futsalEvent, ['scheduled_at' => now(), 'status' => 'completed']);
        Result::factory()->create(['organization_id' => $this->org->id, 'match_id' => $done->id, 'status' => Result::STATUS_SUBMITTED]);
        $this->actingAs($admin)->post(route('results.live', $done), ['live' => true])->assertSessionHasErrors('live');
        $this->assertSame('completed', $done->fresh()->status);
    }
}
