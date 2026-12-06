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
use App\Models\Tournament;
use App\Models\User;
use App\Notifications\SportDeskNotification;
use App\Services\SportDeskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

/**
 * The sport desk (dashboard of admin-sport and technical-sport) and the work
 * notifications between the two roles.
 */
class SportDeskTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private Organization $org;

    private Tournament $tournament;

    private Sport $sport;

    private Sport $otherSport;

    private Event $event;

    private Fixture $match;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $this->org->id, 'is_active' => true]);
        $this->tournament = Tournament::factory()->forSession($session)->create();
        $this->sport = Sport::factory()->create(['organization_id' => $this->org->id, 'name' => 'Futsal']);
        $this->otherSport = Sport::factory()->create(['organization_id' => $this->org->id, 'name' => 'Hoki']);
        $this->event = Event::factory()->forTournament($this->tournament)->create(['sport_id' => $this->sport->id, 'name' => 'Futsal Lelaki']);
        // Yesterday, so it is overdue but never one of today's matches.
        $this->match = $this->fixture($this->event, ['scheduled_at' => now()->subDay(), 'match_number' => 1]);
    }

    private function fixture(Event $event, array $attributes = []): Fixture
    {
        $home = Participant::factory()->create(['organization_id' => $this->org->id, 'name' => 'FTMK '.uniqid()]);
        $away = Participant::factory()->create(['organization_id' => $this->org->id, 'name' => 'FKE '.uniqid()]);

        return Fixture::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'event_id' => $event->id,
            'home_participant_id' => $home->id,
            'away_participant_id' => $away->id,
            'status' => 'scheduled',
        ], $attributes));
    }

    private function technicalSport(): User
    {
        $user = $this->createUserInOrganization($this->org, ['is_active' => true]);
        $user->assignRole(Role::findOrCreate('technical-sport', 'web'));

        return $user;
    }

    private function adminSportFor(Sport $sport): User
    {
        $user = $this->createAdminSport($this->org, ['is_active' => true]);
        $user->sports()->attach($sport->id, ['organization_id' => $this->org->id]);

        return $user;
    }

    private function submittedResult(Fixture $fixture, ?User $by = null): Result
    {
        return Result::factory()->create([
            'organization_id' => $this->org->id,
            'match_id' => $fixture->id,
            'status' => Result::STATUS_SUBMITTED,
            'score_home' => 3,
            'score_away' => 1,
            'submitted_by' => $by?->uuid,
            'submitted_at' => now(),
        ]);
    }

    private function sentTypes(User $user): array
    {
        return Notification::sent($user, SportDeskNotification::class)
            ->map(fn (SportDeskNotification $notification) => $notification->payload['type'])
            ->all();
    }

    public function test_technical_sport_dashboard_lists_results_to_approve_and_overdue_matches(): void
    {
        $technical = $this->technicalSport();
        $hockeyEvent = Event::factory()->forTournament($this->tournament)->create(['sport_id' => $this->otherSport->id]);
        $hockeyMatch = $this->fixture($hockeyEvent, ['scheduled_at' => now()->subDay()]);
        $result = $this->submittedResult($hockeyMatch);

        $this->actingAs($technical)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SportDesk/Index')
                ->where('isTechnical', true)
                ->has('sports', 2)
                ->has('pendingResults', 1)
                ->where('pendingResults.0.id', $result->id)
                ->where('pendingResults.0.can_approve', true)
                ->has('overdue', 1)
                ->where('overdue.0.id', $this->match->id)
                ->where('totals.awaiting_approval', 1));
    }

    public function test_admin_sport_dashboard_shows_only_assigned_sports_and_cannot_approve(): void
    {
        Notification::fake();
        $adminSport = $this->adminSportFor($this->sport);
        $hockeyEvent = Event::factory()->forTournament($this->tournament)->create(['sport_id' => $this->otherSport->id]);
        $this->submittedResult($this->fixture($hockeyEvent));
        $todayMatch = $this->fixture($this->event, ['scheduled_at' => now()->setTime(23, 0), 'match_number' => 2]);
        $own = $this->submittedResult($todayMatch, $adminSport);

        $this->actingAs($adminSport)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SportDesk/Index')
                ->where('isTechnical', false)
                ->has('sports', 1)
                ->where('sports.0.name', 'Futsal')
                ->has('pendingResults', 1)
                ->where('pendingResults.0.id', $own->id)
                ->where('pendingResults.0.can_approve', false)
                ->has('today', 1)
                ->has('overdue', 1));
    }

    public function test_org_admin_keeps_the_administrators_dashboard(): void
    {
        $this->actingAs($this->createOrgAdmin($this->org))->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
    }

    public function test_recording_a_result_notifies_technical_sport_but_not_the_recorder(): void
    {
        Notification::fake();
        $technical = $this->technicalSport();
        $adminSport = $this->adminSportFor($this->sport);

        $this->actingAs($adminSport)->post(route('results.store'), [
            'match_id' => $this->match->id,
            'score_home' => 2,
            'score_away' => 0,
        ])->assertSessionHasNoErrors();

        $this->assertSame(['result_awaiting_approval'], $this->sentTypes($technical));
        $this->assertSame([], $this->sentTypes($adminSport));
    }

    public function test_approving_notifies_the_admin_sport_of_that_sport_only(): void
    {
        Notification::fake();
        $technical = $this->technicalSport();
        $futsalAdmin = $this->adminSportFor($this->sport);
        $hockeyAdmin = $this->adminSportFor($this->otherSport);
        $result = $this->submittedResult($this->match, $futsalAdmin);

        $this->actingAs($technical)->post(route('results.approve', $result))->assertSessionHasNoErrors();

        $this->assertSame(['result_approved'], $this->sentTypes($futsalAdmin));
        $this->assertSame([], $this->sentTypes($hockeyAdmin));

        $this->actingAs($technical)->post(route('results.unlock', $result), ['correction_reason' => 'Wrong score.']);
        $this->assertSame(['result_approved', 'result_reopened'], $this->sentTypes($futsalAdmin));
    }

    public function test_technical_sport_approves_several_results_at_once_with_one_notice_per_sport(): void
    {
        Notification::fake();
        $technical = $this->technicalSport();
        $futsalAdmin = $this->adminSportFor($this->sport);
        $first = $this->submittedResult($this->match);
        $second = $this->submittedResult($this->fixture($this->event, ['match_number' => 2]));
        $approved = Result::factory()->create(['organization_id' => $this->org->id, 'match_id' => $this->fixture($this->event, ['match_number' => 3])->id, 'status' => Result::STATUS_APPROVED]);

        $this->actingAs($technical)
            ->from(route('dashboard'))
            ->post(route('results.approve-batch'), ['ids' => [$first->id, $second->id, $approved->id]])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success', '2 results approved. 1 skipped.');

        $this->assertSame(Result::STATUS_APPROVED, $first->fresh()->status);
        $this->assertSame(Result::STATUS_APPROVED, $second->fresh()->status);
        $this->assertCount(1, Notification::sent($futsalAdmin, SportDeskNotification::class));
    }

    public function test_admin_sport_cannot_approve_through_the_batch_route(): void
    {
        $adminSport = $this->adminSportFor($this->sport);
        $result = $this->submittedResult($this->match);

        $this->actingAs($adminSport)
            ->post(route('results.approve-batch'), ['ids' => [$result->id]])
            ->assertSessionHas('error');

        $this->assertSame(Result::STATUS_SUBMITTED, $result->fresh()->status);
    }

    public function test_a_new_time_or_venue_notifies_the_admin_sport(): void
    {
        Notification::fake();
        $technical = $this->technicalSport();
        $futsalAdmin = $this->adminSportFor($this->sport);

        $this->actingAs($technical)->put(route('matches.update', $this->match), ['notes' => 'Bring white kit'])
            ->assertSessionHasNoErrors();
        $this->assertSame([], $this->sentTypes($futsalAdmin));

        $this->actingAs($technical)->put(route('matches.update', $this->match), ['scheduled_at' => now()->addDay()->setTime(15, 0)->toDateTimeString(), 'venue' => 'Dewan Besar'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['schedule_changed'], $this->sentTypes($futsalAdmin));
    }

    public function test_technical_sport_approves_timed_results_and_admin_sport_is_told(): void
    {
        Notification::fake();
        $technical = $this->technicalSport();
        $adminSport = $this->adminSportFor($this->sport);
        $timed = Event::factory()->forTournament($this->tournament)->create(['sport_id' => $this->sport->id, 'format' => Event::FORMAT_TIMED]);
        $rider = Participant::factory()->create(['organization_id' => $this->org->id, 'is_active' => true]);
        EventParticipant::query()->create([
            'organization_id' => $this->org->id, 'event_id' => $timed->id, 'participant_id' => $rider->id,
            'registration_date' => now(), 'status' => 'confirmed',
        ]);

        $this->actingAs($adminSport)->put(route('events.performances.update', $timed), ['rows' => [
            ['participant_id' => $rider->id, 'value' => 3_600_000, 'status' => 'ok', 'notes' => null],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(['timed_awaiting_approval'], $this->sentTypes($technical));

        $this->assertTrue($technical->can('approvePerformances', $timed));
        $this->actingAs($technical)->post(route('events.performances.approve', $timed))->assertSessionHasNoErrors();
        $this->assertNotNull($timed->fresh()->performances_approved_at);
        $this->assertSame(['timed_approved'], $this->sentTypes($adminSport));
    }

    public function test_overdue_reminder_is_sent_once_a_day(): void
    {
        Notification::fake();
        $adminSport = $this->adminSportFor($this->sport);

        $this->actingAs($adminSport)->getJson(route('notifications.unread-count'))->assertOk();
        $this->actingAs($adminSport)->getJson(route('notifications.unread-count'))->assertOk();
        $this->artisan('stms:remind-overdue-results')->assertSuccessful();

        $this->assertSame(['results_overdue'], $this->sentTypes($adminSport));
        $this->assertSame(1, app(SportDeskService::class)->overdueCount($adminSport));
    }

    public function test_no_reminder_when_every_match_has_a_result(): void
    {
        Notification::fake();
        $adminSport = $this->adminSportFor($this->sport);
        $this->submittedResult($this->match);

        $this->artisan('stms:remind-overdue-results')->assertSuccessful();

        $this->assertSame([], $this->sentTypes($adminSport));
    }
}
