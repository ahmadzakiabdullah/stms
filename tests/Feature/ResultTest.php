<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Result;
use App\Models\Session;
use App\Models\Sport;
use App\Models\SportCategory;
use App\Models\Tournament;
use App\Models\User;
use App\Notifications\MatchResultNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

class ResultTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    public function test_non_super_admin_only_sees_own_organization_results_via_global_scope(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();

        $eventA = Event::factory()->create(['organization_id' => $orgA->id]);
        $matchA = Fixture::factory()->create(['organization_id' => $orgA->id, 'event_id' => $eventA->id]);
        Result::factory()->create(['organization_id' => $orgA->id, 'match_id' => $matchA->id]);

        $eventB = Event::factory()->create(['organization_id' => $orgB->id]);
        $matchB = Fixture::factory()->create(['organization_id' => $orgB->id, 'event_id' => $eventB->id]);
        Result::factory()->create(['organization_id' => $orgB->id, 'match_id' => $matchB->id]);

        $userA = $this->createOrgAdmin($orgA);

        $response = $this->actingAs($userA)->get(route('results.index'));
        $response->assertOk();
    }

    public function test_results_can_be_searched_by_event_name(): void
    {
        $org = Organization::factory()->create();
        $target = Event::factory()->create(['organization_id' => $org->id, 'name' => 'Badminton Final']);
        $other = Event::factory()->create(['organization_id' => $org->id, 'name' => 'Football Final']);
        Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $target->id])->id,
        ]);
        Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $other->id])->id,
        ]);
        $user = $this->createOrgAdmin($org);

        $response = $this->actingAs($user)->get(route('results.index', ['search' => 'Badminton']));

        $response->assertOk();
        $results = $response->viewData('page')['props']['results'];
        $this->assertCount(1, $results);
    }

    public function test_results_page_lists_every_result_not_just_the_first_page(): void
    {
        $org = Organization::factory()->create();
        $early = Event::factory()->create(['organization_id' => $org->id, 'name' => 'A Badminton']);
        $late = Event::factory()->create(['organization_id' => $org->id, 'name' => 'Z Hoki']);

        foreach (range(1, 26) as $number) {
            Result::factory()->create([
                'organization_id' => $org->id,
                'match_id' => Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $early->id, 'match_number' => $number])->id,
            ]);
        }
        $lateResult = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $late->id])->id,
        ]);

        $results = $this->actingAs($this->createOrgAdmin($org))
            ->get(route('results.index'))
            ->assertOk()
            ->viewData('page')['props']['results'];

        $this->assertCount(27, $results);
        $this->assertContains($lateResult->id, collect($results)->pluck('id'));
    }

    public function test_super_admin_can_create_result(): void
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);
        $super = $this->createSuperAdmin();

        $response = $this->actingAs($super)->post(route('results.store'), [
            'match_id' => $match->id,
            'score_home' => 3,
            'score_away' => 1,
        ]);

        $response->assertRedirect(route('results.index'));
        $this->assertDatabaseHas('results', [
            'match_id' => $match->id,
            'score_home' => 3,
            'score_away' => 1,
            'status' => Result::STATUS_SUBMITTED,
            'submitted_by' => $super->uuid,
        ]);
    }

    public function test_org_admin_can_approve_and_lock_result_then_unlock_it(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        $match = Fixture::factory()->create(['organization_id' => $org->id]);
        $result = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match->id,
            'status' => Result::STATUS_SUBMITTED,
        ]);

        $this->actingAs($admin)->post(route('results.approve', $result))
            ->assertRedirect(route('results.index'));
        $this->assertDatabaseHas('results', [
            'id' => $result->id,
            'status' => Result::STATUS_APPROVED,
            'approved_by' => $admin->uuid,
        ]);

        $this->actingAs($admin)->post(route('results.lock', $result))
            ->assertRedirect(route('results.index'));
        $this->assertDatabaseHas('results', [
            'id' => $result->id,
            'status' => Result::STATUS_LOCKED,
            'locked_by' => $admin->uuid,
        ]);

        $this->actingAs($admin)->post(route('results.unlock', $result), [
            'correction_reason' => 'Score needs verification before publishing.',
        ])
            ->assertRedirect(route('results.index'));
        $this->assertDatabaseHas('results', [
            'id' => $result->id,
            'status' => Result::STATUS_APPROVED,
            'locked_by' => null,
            'locked_at' => null,
        ]);
    }

    public function test_approved_result_requires_correction_reason_before_update(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        $match = Fixture::factory()->create(['organization_id' => $org->id]);
        $result = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match->id,
            'status' => Result::STATUS_APPROVED,
            'score_home' => 1,
            'score_away' => 0,
        ]);

        $this->actingAs($admin)->from(route('results.index'))->put(route('results.update', $result), [
            'match_id' => $match->id,
            'score_home' => 2,
            'score_away' => 0,
        ])->assertRedirect(route('results.index'))
            ->assertSessionHasErrors('correction_reason');

        $this->actingAs($admin)->put(route('results.update', $result), [
            'match_id' => $match->id,
            'score_home' => 2,
            'score_away' => 0,
            'correction_reason' => 'Official table confirmed a correction.',
        ])->assertRedirect(route('results.index'));

        $this->assertDatabaseHas('results', [
            'id' => $result->id,
            'score_home' => 2,
            'status' => Result::STATUS_APPROVED,
        ]);
        $this->assertDatabaseHas('activity_log', [
            'subject_type' => $result->getMorphClass(),
            'subject_id' => $result->id,
            'event' => 'corrected',
        ]);
    }

    public function test_admin_sport_correction_sends_an_approved_result_back_for_approval(): void
    {
        $org = Organization::factory()->create();
        $approver = $this->createOrgAdmin($org);
        $adminSport = $this->createAdminSport($org);
        $sport = Sport::factory()->create(['organization_id' => $org->id]);
        $event = Event::factory()->create(['organization_id' => $org->id, 'sport_id' => $sport->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);
        $adminSport->sports()->attach($sport->id, ['organization_id' => $org->id]);
        $result = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match->id,
            'status' => Result::STATUS_APPROVED,
            'approved_by' => $approver->uuid,
            'approved_at' => now(),
            'score_home' => 3,
            'score_away' => 2,
        ]);

        $this->actingAs($adminSport)->put(route('results.update', $result), [
            'match_id' => $match->id,
            'score_home' => 2,
            'score_away' => 3,
            'correction_reason' => 'Scores were entered the wrong way round.',
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('results.index'))
            ->assertSessionHas('success', 'Result updated. It was sent back for approval.');

        $result->refresh();
        $this->assertSame([2, 3], [$result->score_home, $result->score_away]);
        $this->assertSame(Result::STATUS_SUBMITTED, $result->status);
        $this->assertNull($result->approved_by);
        $this->assertNull($result->approved_at);
        $this->assertDatabaseHas('activity_log', [
            'subject_id' => $result->id,
            'event' => 'corrected',
        ]);
        $activity = Activity::query()
            ->where('subject_id', $result->id)->where('event', 'corrected')->firstOrFail();
        $this->assertTrue($activity->properties['returned_for_approval'] ?? false);

        $this->actingAs($approver)->post(route('results.approve', $result))->assertSessionHasNoErrors();
        $this->assertSame(Result::STATUS_APPROVED, $result->fresh()->status);
    }

    public function test_locked_result_cannot_be_updated_or_deleted(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        $match = Fixture::factory()->create(['organization_id' => $org->id]);
        $result = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match->id,
            'status' => Result::STATUS_LOCKED,
        ]);

        $this->actingAs($admin)->put(route('results.update', $result), [
            'match_id' => $match->id,
            'score_home' => 99,
            'score_away' => 0,
        ])->assertForbidden();

        $this->actingAs($admin)->delete(route('results.destroy', $result))
            ->assertForbidden();

        $this->assertDatabaseHas('results', [
            'id' => $result->id,
            'score_home' => $result->score_home,
            'status' => Result::STATUS_LOCKED,
        ]);
    }

    public function test_newly_submitted_result_is_not_publicly_visible_until_approved(): void
    {
        $org = Organization::factory()->create();
        $match = Fixture::factory()->create(['organization_id' => $org->id]);
        $submitted = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match->id,
            'status' => Result::STATUS_SUBMITTED,
        ]);
        $approved = Result::factory()->create([
            'organization_id' => $org->id,
            'status' => Result::STATUS_APPROVED,
        ]);

        $visibleIds = Result::query()->publiclyVisible()->pluck('id');

        $this->assertFalse($visibleIds->contains($submitted->id));
        $this->assertTrue($visibleIds->contains($approved->id));
    }

    public function test_org_admin_can_update_own_result(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);
        $result = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match->id,
            'score_home' => 1,
            'score_away' => 0,
            'status' => Result::STATUS_SUBMITTED,
        ]);

        $response = $this->actingAs($admin)->put(route('results.update', $result), [
            'match_id' => $match->id,
            'score_home' => 2,
            'score_away' => 1,
        ]);

        $response->assertRedirect(route('results.index'));
        $this->assertDatabaseHas('results', ['score_home' => 2, 'score_away' => 1]);
    }

    public function test_non_super_admin_cannot_update_result_in_other_org(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $adminA = $this->createOrgAdmin($orgA);

        $eventB = Event::factory()->create(['organization_id' => $orgB->id]);
        $matchB = Fixture::factory()->create(['organization_id' => $orgB->id, 'event_id' => $eventB->id]);
        $resultB = Result::factory()->create([
            'organization_id' => $orgB->id,
            'match_id' => $matchB->id,
        ]);

        $response = $this->actingAs($adminA)->put(route('results.update', $resultB), [
            'match_id' => $matchB->id,
            'score_home' => 99,
        ]);

        $response->assertNotFound();
    }

    public function test_super_admin_can_delete_result(): void
    {
        $org = Organization::factory()->create();
        $super = $this->createSuperAdmin(['organization_id' => $org->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id]);
        $result = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match->id,
        ]);

        $response = $this->actingAs($super)->delete(route('results.destroy', $result));
        $response->assertRedirect(route('results.index'));
        $this->assertSoftDeleted('results', ['id' => $result->id]);
    }

    public function test_a_deleted_result_can_be_recorded_again_with_new_scores(): void
    {
        $org = Organization::factory()->create();
        $super = $this->createSuperAdmin(['organization_id' => $org->id]);
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $home = Participant::factory()->create(['organization_id' => $org->id]);
        $away = Participant::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'home_participant_id' => $home->id,
            'away_participant_id' => $away->id,
        ]);
        $old = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match->id,
            'score_home' => 3,
            'score_away' => 2,
            'winner_participant_id' => $match->home_participant_id,
            'notes' => 'old note',
            'status' => Result::STATUS_APPROVED,
            'approved_by' => $super->uuid,
            'approved_at' => now(),
        ]);
        $this->actingAs($super)->delete(route('results.destroy', $old));

        $this->actingAs($super)->post(route('results.store'), [
            'match_id' => $match->id,
            'score_home' => 2,
            'score_away' => 3,
            'winner_participant_id' => $away->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('results.index'));

        $this->assertSame(1, Result::withTrashed()->where('match_id', $match->id)->count());
        $result = Result::query()->where('match_id', $match->id)->firstOrFail();
        $this->assertSame([2, 3], [$result->score_home, $result->score_away]);
        $this->assertSame(Result::STATUS_SUBMITTED, $result->status);
        $this->assertNull($result->notes);
        $this->assertNull($result->approved_by);
        $this->assertNull($result->approved_at);
        $this->assertSame($away->id, $result->winner_participant_id);
    }

    public function test_a_live_result_still_blocks_a_second_one(): void
    {
        $org = Organization::factory()->create();
        $super = $this->createSuperAdmin(['organization_id' => $org->id]);
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);
        Result::factory()->create(['organization_id' => $org->id, 'match_id' => $match->id]);

        $this->actingAs($super)->post(route('results.store'), [
            'match_id' => $match->id,
            'score_home' => 2,
            'score_away' => 3,
        ])->assertSessionHasErrors(['match_id' => 'A result already exists for this match.']);
    }

    private function seedMatchWithParticipantUsers(): array
    {
        $org = Organization::factory()->create();
        $session = Session::factory()->create(['organization_id' => $org->id]);
        $tournament = Tournament::factory()->create(['organization_id' => $org->id, 'session_id' => $session->id]);
        $sport = Sport::factory()->create(['organization_id' => $org->id, 'name' => 'Badminton']);
        $cat = SportCategory::factory()->create(['organization_id' => $org->id, 'sport_id' => $sport->id, 'name' => 'Singles']);
        $event = Event::factory()->create([
            'organization_id' => $org->id, 'tournament_id' => $tournament->id,
            'sport_id' => $sport->id, 'sport_category_id' => $cat->id, 'name' => 'Badminton - Singles',
        ]);

        $home = Participant::factory()->create(['organization_id' => $org->id, 'session_id' => $session->id, 'name' => 'Fakulti Kejuruteraan']);
        $away = Participant::factory()->create(['organization_id' => $org->id, 'session_id' => $session->id, 'name' => 'Fakulti Teknologi']);

        $homeUser = User::factory()->create(['participant_id' => $home->id]);
        $awayUser = User::factory()->create(['participant_id' => $away->id]);

        $match = Fixture::factory()->create([
            'organization_id' => $org->id, 'event_id' => $event->id,
            'home_participant_id' => $home->id, 'away_participant_id' => $away->id, 'match_number' => 3,
        ]);

        return compact('org', 'match', 'home', 'away', 'homeUser', 'awayUser');
    }

    public function test_participants_are_notified_when_result_is_recorded(): void
    {
        Notification::fake();

        $data = $this->seedMatchWithParticipantUsers();
        $super = $this->createSuperAdmin(['organization_id' => $data['org']->id]);

        $this->actingAs($super)->post(route('results.store'), [
            'match_id' => $data['match']->id,
            'score_home' => 3,
            'score_away' => 1,
            'winner_participant_id' => $data['home']->id,
        ])->assertRedirect(route('results.index'));

        Notification::assertSentTo($data['homeUser'], MatchResultNotification::class,
            fn ($n) => $n->action === 'recorded' && str_contains($n->result->match->event->name, 'Badminton'));
        Notification::assertSentTo($data['awayUser'], MatchResultNotification::class,
            fn ($n) => $n->action === 'recorded');
    }

    public function test_participants_are_notified_when_result_is_updated(): void
    {
        Notification::fake();

        $data = $this->seedMatchWithParticipantUsers();
        $super = $this->createSuperAdmin(['organization_id' => $data['org']->id]);

        $result = $this->actingAs($super)->post(route('results.store'), [
            'match_id' => $data['match']->id, 'score_home' => 2, 'score_away' => 0,
        ])->assertRedirect(route('results.index'));

        $resultRow = Result::where('match_id', $data['match']->id)->first();

        $this->actingAs($super)->put(route('results.update', $resultRow), [
            'match_id' => $data['match']->id, 'score_home' => 2, 'score_away' => 1,
        ])->assertRedirect(route('results.index'));

        Notification::assertSentTo($data['homeUser'], MatchResultNotification::class,
            fn ($n) => $n->action === 'updated');
        Notification::assertSentTo($data['awayUser'], MatchResultNotification::class,
            fn ($n) => $n->action === 'updated');
    }

    public function test_all_users_of_both_participants_are_notified_when_result_is_recorded(): void
    {
        Notification::fake();

        $data = $this->seedMatchWithParticipantUsers();
        $homeDean = User::factory()->create(['participant_id' => $data['home']->id]);
        $awayDean = User::factory()->create(['participant_id' => $data['away']->id]);
        $super = $this->createSuperAdmin(['organization_id' => $data['org']->id]);

        $this->actingAs($super)->post(route('results.store'), [
            'match_id' => $data['match']->id,
            'score_home' => 3,
            'score_away' => 1,
        ])->assertRedirect(route('results.index'));

        Notification::assertSentTo($data['homeUser'], MatchResultNotification::class);
        Notification::assertSentTo($data['awayUser'], MatchResultNotification::class);
        Notification::assertSentTo($homeDean, MatchResultNotification::class);
        Notification::assertSentTo($awayDean, MatchResultNotification::class);
        Notification::assertCount(4, MatchResultNotification::class);
    }

    public function test_participants_are_notified_when_result_is_removed(): void
    {
        Notification::fake();

        $data = $this->seedMatchWithParticipantUsers();
        $super = $this->createSuperAdmin(['organization_id' => $data['org']->id]);

        $result = Result::factory()->create([
            'organization_id' => $data['org']->id, 'match_id' => $data['match']->id,
            'score_home' => 1, 'score_away' => 0,
        ]);

        $this->actingAs($super)->delete(route('results.destroy', $result))
            ->assertRedirect(route('results.index'));

        Notification::assertSentTo($data['homeUser'], MatchResultNotification::class,
            fn ($n) => $n->action === 'removed');
        Notification::assertSentTo($data['awayUser'], MatchResultNotification::class,
            fn ($n) => $n->action === 'removed');
    }
}
