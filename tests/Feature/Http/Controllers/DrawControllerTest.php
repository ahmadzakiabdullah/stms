<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\DrawVersion;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Pool;
use App\Models\Result;
use App\Services\DrawService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

class DrawControllerTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    public function test_unauthorized_user_cannot_perform_draw(): void
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id]);

        $response = $this->post(route('events.draw', $event));

        $response->assertRedirect(route('login'));

        $staff = $this->createStaffUser($org);

        $response = $this->actingAs($staff)->post(route('events.draw', $event));

        $response->assertForbidden();
    }

    public function test_authorized_user_can_perform_draw_successfully(): void
    {
        $org = Organization::factory()->create();
        $manager = $this->createOrgAdmin($org);

        $event = Event::factory()->create(['organization_id' => $org->id, 'pool_size' => 2]);

        // Need at least 2 confirmed participants
        EventParticipant::factory()->count(4)->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'status' => 'confirmed',
        ]);

        $response = $this->actingAs($manager)->post(route('events.draw', $event));

        $response->assertRedirect(route('events.draw-result', $event));
        $response->assertSessionHas('success');

        $this->assertDatabaseCount('pools', 2);
        $this->assertDatabaseHas('pools', ['event_id' => $event->id, 'name' => 'Group A']);
        $this->assertDatabaseHas('pools', ['event_id' => $event->id, 'name' => 'Group B']);

        // Grouping only — fixtures are not generated until the second phase.
        $this->assertDatabaseCount('matches', 0);

        $response = $this->actingAs($manager)->post(route('events.generate-fixtures', $event));

        $response->assertRedirect(route('events.draw-result', $event));
        $response->assertSessionHas('success');

        $this->assertDatabaseCount('matches', 2); // 4 participants in 2 pools of 2 -> 1 match per pool -> 2 matches
    }

    public function test_draw_fails_when_less_than_two_confirmed_participants(): void
    {
        $org = Organization::factory()->create();
        $manager = $this->createOrgAdmin($org);

        $event = Event::factory()->create(['organization_id' => $org->id]);

        EventParticipant::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'status' => 'confirmed',
        ]);

        $response = $this->actingAs($manager)->post(route('events.draw', $event));

        $response->assertRedirect(route('events.draw-result', $event));
        $response->assertSessionHas('error', 'Need at least 2 confirmed participants to draw.');
    }

    public function test_generate_fixtures_fails_when_no_draw_exists(): void
    {
        $org = Organization::factory()->create();
        $manager = $this->createOrgAdmin($org);

        $event = Event::factory()->create(['organization_id' => $org->id]);

        EventParticipant::factory()->count(2)->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'status' => 'confirmed',
        ]);

        $response = $this->actingAs($manager)->post(route('events.generate-fixtures', $event));

        $response->assertRedirect(route('events.draw-result', $event));
        $response->assertSessionHas('error', 'Cannot generate fixtures: no draw has been performed yet.');

        $this->assertDatabaseCount('matches', 0);
    }

    public function test_reset_draw_removes_pools_and_fixtures(): void
    {
        $org = Organization::factory()->create();
        $manager = $this->createOrgAdmin($org);

        $event = Event::factory()->create(['organization_id' => $org->id]);

        $poolA = Pool::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);
        $poolB = Pool::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);

        EventParticipant::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'pool_id' => $poolA->id,
        ]);

        Fixture::factory()->scheduled()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'pool_id' => $poolA->id]);

        $response = $this->actingAs($manager)->post(route('events.reset-draw', $event));

        $response->assertRedirect(route('events.draw-result', $event));
        $response->assertSessionHas('success', 'Draw reset. All groups and fixtures were removed.');

        $this->assertSame(0, Pool::query()->count());
        $this->assertSame(2, Pool::withTrashed()->whereNotNull('deleted_at')->count());
        $this->assertDatabaseCount('matches', 0);
        $this->assertDatabaseHas('event_participants', ['event_id' => $event->id, 'pool_id' => null]);
    }

    public function test_cannot_reset_draw_when_matches_have_started(): void
    {
        $org = Organization::factory()->create();
        $manager = $this->createOrgAdmin($org);

        $event = Event::factory()->create(['organization_id' => $org->id]);

        $poolA = Pool::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);

        Fixture::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'pool_id' => $poolA->id,
            'status' => 'in_progress',
        ]);

        $response = $this->actingAs($manager)->post(route('events.reset-draw', $event));

        $response->assertRedirect(route('events.draw-result', $event));
        $response->assertSessionHas('error', 'Cannot reset the draw after a match has started.');

        $this->assertDatabaseCount('pools', 1);
        $this->assertDatabaseCount('matches', 1);
    }

    public function test_draw_history_can_restore_a_previous_version_before_matches_start(): void
    {
        $org = Organization::factory()->create();
        $manager = $this->createOrgAdmin($org);
        $event = Event::factory()->create(['organization_id' => $org->id, 'pool_size' => 2]);
        EventParticipant::factory()->count(4)->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'status' => 'confirmed',
        ]);

        $this->actingAs($manager)->post(route('events.draw', $event))->assertSessionHas('success');
        $version = DrawVersion::where('event_id', $event->id)->where('action', 'drawn')->firstOrFail();

        $this->actingAs($manager)->post(route('events.reset-draw', $event))->assertSessionHas('success');
        $this->assertDatabaseCount('pools', 2); // soft-deleted history is retained
        $this->assertSame(0, Pool::query()->count());

        $this->actingAs($manager)
            ->post(route('events.draw.rollback', [$event, $version]))
            ->assertSessionHas('success', "Draw restored from version {$version->version}.");

        $this->assertSame(2, Pool::query()->count());
        $this->assertSame(4, EventParticipant::whereNotNull('pool_id')->count());
        $this->assertDatabaseHas('draw_versions', ['event_id' => $event->id, 'action' => 'rollback']);
    }

    public function test_unauthorized_user_cannot_view_draw_result(): void
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id]);

        $response = $this->get(route('events.draw-result', $event));

        $response->assertRedirect(route('login'));

        $otherOrg = Organization::factory()->create();
        $staffOtherOrg = $this->createStaffUser($otherOrg);

        $response = $this->actingAs($staffOtherOrg)->get(route('events.draw-result', $event));

        $response->assertNotFound(); // Due to global tenant scope
    }

    public function test_authorized_user_can_view_draw_result(): void
    {
        $org = Organization::factory()->create();
        $staff = $this->createStaffUser($org);

        $event = Event::factory()->create(['organization_id' => $org->id]);

        $response = $this->actingAs($staff)->get(route('events.draw-result', $event));

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('DrawResult/Index')
            ->has('event')
            ->has('pools')
            ->has('canEdit')
        );
    }

    public function test_completed_fixtures_expose_their_result_scores_on_the_draw_result_page(): void
    {
        $org = Organization::factory()->create();
        $staff = $this->createStaffUser($org);

        $event = Event::factory()->create(['organization_id' => $org->id]);
        $pool = Pool::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);
        $home = Participant::factory()->create(['organization_id' => $org->id, 'name' => 'Fakulti A']);
        $away = Participant::factory()->create(['organization_id' => $org->id, 'name' => 'Fakulti B']);
        $fixture = Fixture::factory()->completed()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'pool_id' => $pool->id,
            'home_participant_id' => $home->id,
            'away_participant_id' => $away->id,
            'match_number' => 1,
        ]);
        Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $fixture->id,
            'score_home' => 3,
            'score_away' => 1,
            'winner_participant_id' => $home->id,
        ]);

        $response = $this->actingAs($staff)->get(route('events.draw-result', $event));

        $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('DrawResult/Index')
            ->has('pools.0.fixtures', 1)
            ->where('pools.0.fixtures.0.status', 'completed')
            ->where('pools.0.fixtures.0.result.score_home', 3)
            ->where('pools.0.fixtures.0.result.score_away', 1));
    }

    public function test_can_edit_is_true_when_no_matches_have_started(): void
    {
        $org = Organization::factory()->create();
        $staff = $this->createStaffUser($org);

        $event = Event::factory()->create(['organization_id' => $org->id]);

        Fixture::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($staff)->get(route('events.draw-result', $event));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canEdit', true)
        );
    }

    public function test_can_edit_is_false_when_matches_have_started(): void
    {
        $org = Organization::factory()->create();
        $staff = $this->createStaffUser($org);

        $event = Event::factory()->create(['organization_id' => $org->id]);

        Fixture::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'status' => 'in_progress',
        ]);

        $response = $this->actingAs($staff)->get(route('events.draw-result', $event));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canEdit', false)
        );
    }

    public function test_unauthorized_user_cannot_move_participant(): void
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id]);

        $response = $this->post(route('events.draw.move-participant', $event), []);

        $response->assertRedirect(route('login'));

        $otherOrg = Organization::factory()->create();
        $staffOtherOrg = $this->createStaffUser($otherOrg);

        $response = $this->actingAs($staffOtherOrg)->post(route('events.draw.move-participant', $event), []);

        $response->assertNotFound(); // Due to global tenant scope
    }

    public function test_authorized_user_can_move_participant(): void
    {
        $org = Organization::factory()->create();
        $manager = $this->createOrgAdmin($org);

        $event = Event::factory()->create(['organization_id' => $org->id]);
        $poolA = Pool::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);
        $poolB = Pool::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);

        $participant = EventParticipant::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'pool_id' => $poolA->id,
        ]);

        $response = $this->actingAs($manager)->post(route('events.draw.move-participant', $event), [
            'event_participant_id' => $participant->id,
            'target_pool_id' => $poolB->id,
        ]);

        $response->assertRedirect(route('events.draw-result', $event));
        $response->assertSessionHas('success', 'Participant moved and group assignment saved.');

        $this->assertDatabaseHas('event_participants', [
            'id' => $participant->id,
            'pool_id' => $poolB->id,
        ]);
    }

    public function test_moving_participant_regenerates_scheduled_group_fixtures_atomically(): void
    {
        $org = Organization::factory()->create();
        $manager = $this->createOrgAdmin($org);
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $poolA = Pool::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'sort_order' => 1]);
        $poolB = Pool::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'sort_order' => 2]);

        $registrations = collect();
        foreach ([$poolA, $poolA, $poolB, $poolB] as $pool) {
            $registrations->push(EventParticipant::factory()->create([
                'organization_id' => $org->id,
                'event_id' => $event->id,
                'pool_id' => $pool->id,
                'status' => 'confirmed',
            ]));
        }

        app(DrawService::class)->generateFixtures($event);
        $this->assertDatabaseCount('matches', 2);

        $response = $this->actingAs($manager)->post(route('events.draw.move-participant', $event), [
            'event_participant_id' => $registrations->first()->id,
            'target_pool_id' => $poolB->id,
        ]);

        $response->assertRedirect(route('events.draw-result', $event));
        $response->assertSessionHas('success', 'Participant moved and fixtures regenerated.');
        $this->assertDatabaseCount('matches', 3);
        $this->assertSame($poolB->id, $registrations->first()->fresh()->pool_id);
    }

    public function test_cannot_move_participant_if_matches_have_started(): void
    {
        $org = Organization::factory()->create();
        $manager = $this->createOrgAdmin($org);

        $event = Event::factory()->create(['organization_id' => $org->id]);
        $poolA = Pool::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);
        $poolB = Pool::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);

        $participant = EventParticipant::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'pool_id' => $poolA->id,
        ]);

        Fixture::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'status' => 'in_progress',
        ]);

        $response = $this->actingAs($manager)->post(route('events.draw.move-participant', $event), [
            'event_participant_id' => $participant->id,
            'target_pool_id' => $poolB->id,
        ]);

        $response->assertRedirect(route('events.draw-result', $event));
        $response->assertSessionHas('error', 'Cannot modify pools after a match has started.');

        $this->assertDatabaseHas('event_participants', [
            'id' => $participant->id,
            'pool_id' => $poolA->id, // Should not have moved
        ]);
    }

    /**
     * @return array{0: Organization, 1: Event, 2: Pool, 3: Collection<int, EventParticipant>}
     */
    private function poolWithSeeds(array $seeds): array
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $pool = Pool::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);

        $registrations = collect($seeds)->map(fn (int $seed) => EventParticipant::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'pool_id' => $pool->id,
            'status' => 'confirmed',
            'seed_number' => $seed,
        ]));

        return [$org, $event, $pool, $registrations];
    }

    public function test_reorder_pool_rewrites_positions_in_one_step_without_conflicts(): void
    {
        [$org, $event, $pool, $regs] = $this->poolWithSeeds([1, 2, 3, 4]);
        $manager = $this->createOrgAdmin($org);

        // Swap that previously failed with "Position #1 is already assigned".
        $order = [$regs[2]->id, $regs[0]->id, $regs[1]->id, $regs[3]->id];

        $response = $this->actingAs($manager)->post(route('events.draw.reorder-pool', $event), [
            'pool_id' => $pool->id,
            'ordered_ids' => $order,
        ]);

        $response->assertRedirect(route('events.draw-result', $event));
        $response->assertSessionHas('success', 'Group order saved.');
        foreach ($order as $index => $id) {
            $this->assertSame($index + 1, EventParticipant::find($id)->seed_number);
        }
        $this->assertDatabaseHas('draw_versions', ['event_id' => $event->id, 'action' => 'pool_reordered']);

        // Fixtures then follow the new order: round 1 is A1 v A4 and A2 v A3.
        app(DrawService::class)->generateFixtures($event);
        $roundOne = Fixture::where('event_id', $event->id)->where('round', 1)->orderBy('match_number')->get();
        $this->assertSame($regs[2]->participant_id, $roundOne[0]->home_participant_id);
        $this->assertSame($regs[3]->participant_id, $roundOne[0]->away_participant_id);
        $this->assertSame($regs[0]->participant_id, $roundOne[1]->home_participant_id);
        $this->assertSame($regs[1]->participant_id, $roundOne[1]->away_participant_id);

        // Match numbers run in round order (regression: renumbering used to scramble rounds).
        $this->assertSame(
            [1, 1, 2, 2, 3, 3],
            Fixture::where('event_id', $event->id)->orderBy('match_number')->pluck('round')->all(),
        );
    }

    public function test_reorder_pool_normalises_gapped_positions(): void
    {
        [$org, $event, $pool, $regs] = $this->poolWithSeeds([2, 5, 6, 7]);
        $manager = $this->createOrgAdmin($org);

        $this->actingAs($manager)->post(route('events.draw.reorder-pool', $event), [
            'pool_id' => $pool->id,
            'ordered_ids' => [$regs[1]->id, $regs[0]->id, $regs[2]->id, $regs[3]->id],
        ])->assertSessionHas('success');

        $this->assertSame([2, 1, 3, 4], $regs->map(fn ($reg) => $reg->fresh()->seed_number)->all());
    }

    public function test_reorder_pool_rejects_incomplete_or_foreign_lists(): void
    {
        [$org, $event, $pool, $regs] = $this->poolWithSeeds([1, 2, 3]);
        $manager = $this->createOrgAdmin($org);

        $this->actingAs($manager)->post(route('events.draw.reorder-pool', $event), [
            'pool_id' => $pool->id,
            'ordered_ids' => [$regs[1]->id, $regs[0]->id],
        ])->assertSessionHas('error');

        $this->assertSame([1, 2, 3], $regs->map(fn ($reg) => $reg->fresh()->seed_number)->all());
    }

    public function test_reorder_pool_is_blocked_once_fixtures_exist(): void
    {
        [$org, $event, $pool, $regs] = $this->poolWithSeeds([1, 2]);
        $manager = $this->createOrgAdmin($org);
        app(DrawService::class)->generateFixtures($event);

        $this->actingAs($manager)->post(route('events.draw.reorder-pool', $event), [
            'pool_id' => $pool->id,
            'ordered_ids' => [$regs[1]->id, $regs[0]->id],
        ])->assertSessionHas('error', 'Group order can only be changed before fixtures are created. Reset fixtures first.');

        $this->assertSame(1, $regs[0]->fresh()->seed_number);
    }

    public function test_reorder_pool_requires_event_update_permission(): void
    {
        [$org, $event, $pool, $regs] = $this->poolWithSeeds([1, 2]);
        $staff = $this->createStaffUser($org);

        $this->actingAs($staff)->post(route('events.draw.reorder-pool', $event), [
            'pool_id' => $pool->id,
            'ordered_ids' => [$regs[1]->id, $regs[0]->id],
        ])->assertForbidden();
    }

    public function test_reorder_pool_is_not_limited_by_the_strict_draw_throttle(): void
    {
        [$org, $event, $pool, $regs] = $this->poolWithSeeds([1, 2]);
        $manager = $this->createOrgAdmin($org);

        // The draw actions allow 10 requests a minute; reordering a few groups
        // used to exceed that and fail with 429 Too Many Requests.
        foreach (range(1, 15) as $attempt) {
            $order = $attempt % 2 === 0 ? [$regs[0]->id, $regs[1]->id] : [$regs[1]->id, $regs[0]->id];
            $this->actingAs($manager)->post(route('events.draw.reorder-pool', $event), [
                'pool_id' => $pool->id,
                'ordered_ids' => $order,
            ])->assertRedirect(route('events.draw-result', $event));
        }
    }

    public function test_group_edits_do_not_use_up_the_fixture_generation_limit(): void
    {
        [$org, $event, $pool, $regs] = $this->poolWithSeeds([1, 2]);
        $manager = $this->createOrgAdmin($org);

        // Plain throttle:N,M counts every throttled route against one per-user
        // key, so reorder/move requests used to push Create Fixtures into 429.
        foreach (range(1, 15) as $attempt) {
            $order = $attempt % 2 === 0 ? [$regs[0]->id, $regs[1]->id] : [$regs[1]->id, $regs[0]->id];
            $this->actingAs($manager)->post(route('events.draw.reorder-pool', $event), [
                'pool_id' => $pool->id,
                'ordered_ids' => $order,
            ]);
        }

        $response = $this->actingAs($manager)->post(route('events.generate-fixtures', $event));
        $this->assertNotSame(429, $response->getStatusCode());
    }
}
