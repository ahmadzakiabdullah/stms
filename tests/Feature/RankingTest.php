<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Result;
use App\Models\Session;
use App\Models\Tournament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

class RankingTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    public function test_rankings_page_requires_auth(): void
    {
        $response = $this->get(route('rankings.index'));
        $response->assertRedirect();
    }

    public function test_authenticated_user_can_view_rankings_page(): void
    {
        $org = Organization::factory()->create();
        $user = $this->createOrgAdmin($org);

        $response = $this->actingAs($user)->get(route('rankings.index'));
        $response->assertOk();
    }

    public function test_org_admin_can_update_ranking_strategy(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        $tournament = Tournament::factory()->create(['organization_id' => $org->id]);

        $response = $this->actingAs($admin)->put(route('rankings.updateStrategy', $tournament), [
            'ranking_strategy' => 'win_rate',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('tournaments', [
            'id' => $tournament->id,
            'ranking_strategy' => 'win_rate',
        ]);
    }

    public function test_invalid_strategy_rejected(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        $tournament = Tournament::factory()->create(['organization_id' => $org->id]);

        $response = $this->actingAs($admin)->put(route('rankings.updateStrategy', $tournament), [
            'ranking_strategy' => 'invalid_strategy',
        ]);

        $response->assertSessionHasErrors('ranking_strategy');
    }

    public function test_org_admin_can_store_validated_ranking_rules(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        $tournament = Tournament::factory()->create(['organization_id' => $org->id]);

        $response = $this->actingAs($admin)->put(route('rankings.updateStrategy', $tournament), [
            'ranking_strategy' => 'points',
            'ranking_rules' => [
                'points' => [
                    'win_points' => 5,
                    'draw_points' => 2,
                    'loss_points' => 0,
                    'tiebreakers' => ['points', 'wins'],
                ],
            ],
        ]);

        $response->assertRedirect();
        $this->assertSame(5, $tournament->fresh()->ranking_rules['points']['win_points']);
    }

    public function test_invalid_ranking_rule_is_rejected(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        $tournament = Tournament::factory()->create(['organization_id' => $org->id]);

        $this->actingAs($admin)->put(route('rankings.updateStrategy', $tournament), [
            'ranking_strategy' => 'points',
            'ranking_rules' => [
                'points' => [
                    'win_points' => 500,
                    'draw_points' => 1,
                    'loss_points' => 0,
                    'tiebreakers' => ['password'],
                ],
            ],
        ])->assertSessionHasErrors([
            'ranking_rules.points.win_points',
            'ranking_rules.points.tiebreakers.0',
        ]);
    }

    public function test_duplicate_ranking_tiebreaker_is_rejected(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        $tournament = Tournament::factory()->create(['organization_id' => $org->id]);

        $this->actingAs($admin)->put(route('rankings.updateStrategy', $tournament), [
            'ranking_strategy' => 'points',
            'ranking_rules' => [
                'points' => [
                    'win_points' => 3,
                    'draw_points' => 1,
                    'loss_points' => 0,
                    'tiebreakers' => ['points', 'points'],
                ],
            ],
        ])->assertSessionHasErrors('ranking_rules.points.tiebreakers.1');
    }

    public function test_ranking_calculation_with_completed_matches(): void
    {
        $org = Organization::factory()->create();
        $tournament = Tournament::factory()->create(['organization_id' => $org->id, 'ranking_strategy' => 'points']);
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $alice = Participant::factory()->create(['organization_id' => $org->id, 'name' => 'Alice']);
        $bob = Participant::factory()->create(['organization_id' => $org->id, 'name' => 'Bob']);

        $match1 = Fixture::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'home_participant_id' => $alice->id,
            'away_participant_id' => $bob->id,
            'status' => 'completed',
        ]);
        Fixture::factory()->completed()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'home_participant_id' => $bob->id,
            'away_participant_id' => $alice->id,
            'status' => 'completed',
        ]);
        Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match1->id,
            'score_home' => 3,
            'score_away' => 1,
            'winner_participant_id' => $alice->id,
        ]);

        $super = $this->createSuperAdmin();
        $response = $this->actingAs($super)->put(route('rankings.updateStrategy', $tournament), [
            'ranking_strategy' => 'points',
        ]);
        $response->assertRedirect();

        $this->assertDatabaseHas('tournaments', [
            'id' => $tournament->id,
            'ranking_strategy' => 'points',
        ]);
    }

    public function test_rankings_page_ranks_a_single_tournament(): void
    {
        $org = Organization::factory()->create();
        $session = Session::factory()->create(['organization_id' => $org->id]);
        $tournament = Tournament::factory()->forSession($session)->create(['ranking_strategy' => 'points']);
        $event = Event::factory()->forTournament($tournament)->create();
        $home = Participant::factory()->create(['organization_id' => $org->id, 'name' => 'FTMK']);
        $away = Participant::factory()->create(['organization_id' => $org->id, 'name' => 'FKE']);
        $match = Fixture::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'home_participant_id' => $home->id,
            'away_participant_id' => $away->id,
            'status' => 'completed',
        ]);
        Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match->id,
            'score_home' => 2,
            'score_away' => 0,
            'winner_participant_id' => $home->id,
            'status' => Result::STATUS_APPROVED,
        ]);

        $this->actingAs($this->createOrgAdmin($org))
            ->get(route('rankings.index', ['session' => $session->slug, 'tournament' => $tournament->slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedTournament', $tournament->slug)
                ->has('rankings', 2));
    }
}
