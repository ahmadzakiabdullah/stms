<?php

namespace Tests\Unit;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Pool;
use App\Models\Result;
use App\Services\LeagueTableService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeagueTableServiceTest extends TestCase
{
    use RefreshDatabase;

    protected LeagueTableService $service;

    protected Organization $organization;

    protected Pool $pool;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new LeagueTableService;
        $this->organization = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $this->organization->id]);
        $this->pool = Pool::query()->create([
            'organization_id' => $this->organization->id,
            'event_id' => $event->id,
            'name' => 'Group A',
            'sort_order' => 0,
        ]);
    }

    private function createTeam(string $slug): Participant
    {
        return Participant::factory()->create([
            'organization_id' => $this->organization->id,
            'slug' => $slug,
        ]);
    }

    private function addToPool(Participant $participant, ?int $seed = null): void
    {
        EventParticipant::query()->create([
            'organization_id' => $this->organization->id,
            'event_id' => $this->pool->event_id,
            'participant_id' => $participant->id,
            'pool_id' => $this->pool->id,
            'seed_number' => $seed,
            'registration_date' => now(),
            'status' => 'confirmed',
        ]);
    }

    private function createFixture(int $matchNumber, Participant $home, Participant $away, int|float $homeScore, int|float $awayScore, ?int $round = null): void
    {
        $fixture = Fixture::query()->create([
            'organization_id' => $this->organization->id,
            'event_id' => $this->pool->event_id,
            'pool_id' => $this->pool->id,
            'match_number' => $matchNumber,
            'round' => $round,
            'home_participant_id' => $home->id,
            'away_participant_id' => $away->id,
            'status' => 'completed',
        ]);

        Result::query()->create([
            'organization_id' => $this->organization->id,
            'match_id' => $fixture->id,
            'score_home' => $homeScore,
            'score_away' => $awayScore,
        ]);
    }

    private function findRow($standings, string $participantId): array
    {
        $row = $standings->firstWhere('participant_id', $participantId);

        return $row ?? [];
    }

    public function test_standings_are_empty_for_pool_without_participants_and_completed_matches(): void
    {
        $standings = $this->service->standings($this->pool);

        $this->assertTrue($standings->isEmpty());
    }

    public function test_pool_participants_appear_with_zeroed_stats_before_first_match(): void
    {
        $teamA = $this->createTeam('team-a');
        $teamB = $this->createTeam('team-b');
        $this->addToPool($teamA);
        $this->addToPool($teamB);

        $standings = $this->service->standings($this->pool);

        $this->assertCount(2, $standings);

        $a = $this->findRow($standings, $teamA->id);
        $b = $this->findRow($standings, $teamB->id);

        foreach ([$a, $b] as $row) {
            $this->assertSame(0, $row['played']);
            $this->assertSame(0, $row['won']);
            $this->assertSame(0, $row['drawn']);
            $this->assertSame(0, $row['lost']);
            $this->assertSame(0, $row['goals_for']);
            $this->assertSame(0, $row['goals_against']);
            $this->assertSame(0, $row['goal_difference']);
            $this->assertSame(0, $row['points']);
        }
    }

    public function test_standings_calculate_win_draw_loss_and_points(): void
    {
        $teamA = $this->createTeam('team-a');
        $teamB = $this->createTeam('team-b');
        $this->addToPool($teamA);
        $this->addToPool($teamB);

        // A beats B 3-1
        $this->createFixture(1, $teamA, $teamB, 3, 1);

        $standings = $this->service->standings($this->pool);
        $this->assertCount(2, $standings);

        $a = $this->findRow($standings, $teamA->id);
        $b = $this->findRow($standings, $teamB->id);

        $this->assertSame(1, $a['played']);
        $this->assertSame(1, $a['won']);
        $this->assertSame(0, $a['drawn']);
        $this->assertSame(0, $a['lost']);
        $this->assertSame(3, $a['goals_for']);
        $this->assertSame(1, $a['goals_against']);
        $this->assertSame(2, $a['goal_difference']);
        $this->assertSame(3, $a['points']);

        $this->assertSame(0, $b['won']);
        $this->assertSame(1, $b['lost']);
        $this->assertSame(0, $b['points']);
    }

    public function test_draw_awards_one_point_to_each_team(): void
    {
        $teamA = $this->createTeam('team-a');
        $teamB = $this->createTeam('team-b');
        $this->addToPool($teamA);
        $this->addToPool($teamB);

        $this->createFixture(1, $teamA, $teamB, 2, 2);

        $standings = $this->service->standings($this->pool);

        $this->assertSame(1, $this->findRow($standings, $teamA->id)['drawn']);
        $this->assertSame(1, $this->findRow($standings, $teamA->id)['points']);
        $this->assertSame(1, $this->findRow($standings, $teamB->id)['drawn']);
        $this->assertSame(1, $this->findRow($standings, $teamB->id)['points']);
    }

    public function test_standings_are_sorted_by_points_then_goal_difference(): void
    {
        $teamA = $this->createTeam('team-a');
        $teamB = $this->createTeam('team-b');
        $teamC = $this->createTeam('team-c');
        foreach ([$teamA, $teamB, $teamC] as $team) {
            $this->addToPool($team);
        }

        // A: 1W (5-0), B: 1W (1-0), C: 0W 1L
        $this->createFixture(1, $teamA, $teamC, 5, 0);
        $this->createFixture(2, $teamB, $teamC, 1, 0);

        $standings = $this->service->standings($this->pool);

        $this->assertSame($teamA->id, $standings[0]['participant_id']);
        $this->assertSame($teamB->id, $standings[1]['participant_id']);
        $this->assertSame($teamC->id, $standings[2]['participant_id']);

        $this->assertSame(5, $standings[0]['goal_difference']);
        $this->assertSame(1, $standings[1]['goal_difference']);
    }

    public function test_scheduled_matches_do_not_contribute_to_standings(): void
    {
        $teamA = $this->createTeam('team-a');
        $teamB = $this->createTeam('team-b');
        $this->addToPool($teamA);
        $this->addToPool($teamB);

        Fixture::query()->create([
            'organization_id' => $this->organization->id,
            'event_id' => $this->pool->event_id,
            'pool_id' => $this->pool->id,
            'match_number' => 1,
            'home_participant_id' => $teamA->id,
            'away_participant_id' => $teamB->id,
            'status' => 'scheduled',
        ]);

        $standings = $this->service->standings($this->pool);

        $this->assertCount(2, $standings);
        $this->assertSame(0, $standings->first()['played']);
        $this->assertSame(0, $standings->first()['points']);
    }

    public function test_team_not_in_pool_is_excluded(): void
    {
        $teamA = $this->createTeam('team-a');
        $teamB = $this->createTeam('team-b');
        $teamC = $this->createTeam('team-c');
        $this->addToPool($teamA);
        $this->addToPool($teamB);

        $this->createFixture(1, $teamA, $teamB, 1, 0);

        $standings = $this->service->standings($this->pool);

        $this->assertCount(2, $standings);
        $this->assertNull($this->findRow($standings, $teamC->id)['participant_id'] ?? null);
    }

    private function useLeagueRules(array $profile): void
    {
        $this->pool->event->sport->update(['scoring_profile' => $profile]);
        $this->pool->unsetRelation('event');
    }

    public function test_chess_saf_2026_round_robin_uses_half_points_and_board_tiebreakers(): void
    {
        // SAF 2026 Catur Campuran: 8 faculties, 8 boards a match, match points 1 / 0.5 / 0.
        $this->useLeagueRules([
            'score_step' => 0.5,
            'league' => ['win_points' => 1, 'draw_points' => 0.5, 'loss_points' => 0, 'tiebreakers' => ['goals_for', 'head_to_head', 'sonneborn_berger']],
        ]);
        $teams = [];
        foreach (['FTMK', 'FTKE', 'FTKIP', 'STEP', 'FPTT', 'FAIX', 'FTKEK', 'FTKM'] as $code) {
            $teams[$code] = $this->createTeam(strtolower($code));
            $this->addToPool($teams[$code]);
        }
        $matches = [
            ['FTMK', 'FTKE', 1, 7], ['FTKM', 'FTKIP', 5.5, 2.5], ['FTKEK', 'STEP', 2.5, 5.5], ['FAIX', 'FPTT', 6, 2],
            ['FTMK', 'FTKM', 3, 5], ['FTKEK', 'FTKE', 2.5, 5.5], ['FAIX', 'FTKIP', 5, 3], ['FPTT', 'STEP', 2, 6],
            ['FTMK', 'FTKEK', 3.5, 4.5], ['FAIX', 'FTKM', 5.5, 2.5], ['FPTT', 'FTKE', 1, 7], ['STEP', 'FTKIP', 5, 3],
            ['FTMK', 'FAIX', 2.5, 5.5], ['FPTT', 'FTKEK', 4, 4], ['STEP', 'FTKM', 6.5, 1.5], ['FTKIP', 'FTKE', 2, 6],
            ['FTMK', 'FPTT', 3.5, 4.5], ['STEP', 'FAIX', 4, 4], ['FTKIP', 'FTKEK', 4, 4], ['FTKE', 'FTKM', 7, 1],
            ['FTMK', 'STEP', 2, 6], ['FTKIP', 'FPTT', 5, 3], ['FTKE', 'FAIX', 7, 1], ['FTKM', 'FTKEK', 3, 5],
            ['FTMK', 'FTKIP', 6, 2], ['FTKE', 'STEP', 4, 4], ['FTKM', 'FPTT', 3, 5], ['FTKEK', 'FAIX', 3, 5],
        ];
        foreach ($matches as $index => [$home, $away, $homeScore, $awayScore]) {
            // Four matches a round: CT01-CT04 are round 1, CT05-CT08 round 2, ...
            $this->createFixture($index + 1, $teams[$home], $teams[$away], $homeScore, $awayScore, intdiv($index, 4) + 1);
        }

        $standings = $this->service->standings($this->pool);
        $codes = array_flip(array_map(fn (Participant $team) => $team->id, $teams));
        $table = $standings->map(fn (array $row) => [$codes[$row['participant_id']], $row['points'], $row['goals_for'], $row['rank']])->all();

        $this->assertSame([
            ['FTKE', 6.5, 43.5, 1],
            ['STEP', 6, 37, 2],
            ['FAIX', 5.5, 32, 3],
            ['FTKEK', 3, 25.5, 4],
            ['FPTT', 2.5, 21.5, 5],
            ['FTKM', 2, 21.5, 6],
            ['FTKIP', 1.5, 21.5, 7],
            ['FTMK', 1, 21.5, 8],
        ], $table);
        // Beat FTMK 1 + FTKEK 3 + FPTT 2.5 + FTKIP 1.5 + FTKM 2 + FAIX 5.5, drew STEP 6 / 2.
        $this->assertSame(18.5, $standings->first()['sonneborn_berger']);

        // The organiser's round-by-round sheet (Pusingan 1-7).
        $byRound = $standings->mapWithKeys(fn (array $row) => [$codes[$row['participant_id']] => array_column($row['round_points'], 'points', 'round')])->all();
        $this->assertSame([1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 1, 6 => 1, 7 => 0.5], $byRound['FTKE']);
        $this->assertSame([1 => 0, 2 => 0, 3 => 0, 4 => 0.5, 5 => 1, 6 => 0, 7 => 1], $byRound['FPTT']);
        $this->assertSame([1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 1], $byRound['FTMK']);
    }

    public function test_head_to_head_breaks_a_points_tie_before_score_difference(): void
    {
        [$a, $b, $c, $d] = array_map(fn (string $slug) => $this->createTeam($slug), ['team-a', 'team-b', 'team-c', 'team-d']);
        foreach ([$a, $b, $c, $d] as $team) {
            $this->addToPool($team);
        }
        // A and B both finish on 4 points; A won their match, B has the better difference.
        $this->createFixture(1, $a, $b, 1, 0);
        $this->createFixture(2, $a, $c, 0, 0);
        $this->createFixture(3, $b, $c, 0, 0);
        $this->createFixture(4, $b, $d, 9, 0);

        $this->assertSame($b->id, $this->service->standings($this->pool)->first()['participant_id']);

        $this->useLeagueRules(['league' => ['win_points' => 3, 'draw_points' => 1, 'loss_points' => 0, 'tiebreakers' => ['head_to_head', 'goal_difference']]]);

        $standings = $this->service->standings($this->pool);
        $this->assertSame([$a->id, $b->id], [$standings[0]['participant_id'], $standings[1]['participant_id']]);
        $this->assertSame([1, 2], [$standings[0]['rank'], $standings[1]['rank']]);
    }

    public function test_teams_level_on_points_and_every_tiebreaker_share_a_rank(): void
    {
        $teamA = $this->createTeam('team-a');
        $teamB = $this->createTeam('team-b');
        $this->addToPool($teamA);
        $this->addToPool($teamB);

        $this->createFixture(1, $teamA, $teamB, 1, 1);

        $standings = $this->service->standings($this->pool);

        $this->assertSame([1, 1], $standings->pluck('rank')->all());
        $this->assertSame([$teamA->id, $teamB->id], $standings->pluck('participant_id')->all());
    }

    public function test_sport_league_points_replace_three_one_zero(): void
    {
        $this->useLeagueRules(['league' => ['win_points' => 2, 'draw_points' => 1, 'loss_points' => 0, 'tiebreakers' => []]]);
        $teamA = $this->createTeam('team-a');
        $teamB = $this->createTeam('team-b');
        $this->addToPool($teamA);
        $this->addToPool($teamB);

        $this->createFixture(1, $teamA, $teamB, 3, 1);

        $standings = $this->service->standings($this->pool);

        $this->assertSame(2, $this->findRow($standings, $teamA->id)['points']);
        $this->assertSame(0, $this->findRow($standings, $teamB->id)['points']);
    }

    public function test_round_points_list_a_fixture_without_round_as_null(): void
    {
        $teamA = $this->createTeam('team-a');
        $teamB = $this->createTeam('team-b');
        $this->addToPool($teamA);
        $this->addToPool($teamB);

        $this->createFixture(1, $teamA, $teamB, 2, 0);

        $this->assertSame([['round' => null, 'points' => 3]], $this->findRow($this->service->standings($this->pool), $teamA->id)['round_points']);
    }

    /**
     * SAF20 2026 ping pong, Group B: FTKEK, FTKE and FTMK all won two. Among
     * the three, each won once, so head-to-head cannot split them; score
     * difference drops FTMK to third, then FTKEK's win over FTKE decides
     * first place, as the organisers ruled.
     */
    public function test_head_to_head_is_applied_again_once_a_three_way_tie_narrows(): void
    {
        [$ftkip, $ftkek, $ftke, $ftmk] = array_map(fn (string $slug) => $this->createTeam($slug), ['ftkip', 'ftkek', 'ftke', 'ftmk']);
        foreach ([$ftkip, $ftkek, $ftke, $ftmk] as $seed => $team) {
            $this->addToPool($team, $seed + 1);
        }
        $this->createFixture(3, $ftkip, $ftkek, 1, 4);
        $this->createFixture(4, $ftke, $ftmk, 3, 2);
        $this->createFixture(7, $ftke, $ftkip, 4, 1);
        $this->createFixture(8, $ftmk, $ftkek, 3, 2);
        $this->createFixture(11, $ftkip, $ftmk, 2, 3);
        $this->createFixture(12, $ftkek, $ftke, 3, 2);

        $this->useLeagueRules(['league' => ['win_points' => 3, 'draw_points' => 1, 'loss_points' => 0, 'tiebreakers' => ['head_to_head', 'goal_difference', 'goals_for']]]);

        $standings = $this->service->standings($this->pool);

        $this->assertSame([$ftkek->id, $ftke->id, $ftmk->id, $ftkip->id], $standings->pluck('participant_id')->all());
        $this->assertSame([1, 2, 3, 4], $standings->pluck('rank')->all());
    }

    public function test_without_head_to_head_a_narrowed_tie_is_not_restarted(): void
    {
        [$ftkip, $ftkek, $ftke, $ftmk] = array_map(fn (string $slug) => $this->createTeam($slug), ['ftkip', 'ftkek', 'ftke', 'ftmk']);
        foreach ([$ftkip, $ftkek, $ftke, $ftmk] as $seed => $team) {
            $this->addToPool($team, $seed + 1);
        }
        $this->createFixture(3, $ftkip, $ftkek, 1, 4);
        $this->createFixture(4, $ftke, $ftmk, 3, 2);
        $this->createFixture(7, $ftke, $ftkip, 4, 1);
        $this->createFixture(8, $ftmk, $ftkek, 3, 2);
        $this->createFixture(11, $ftkip, $ftmk, 2, 3);
        $this->createFixture(12, $ftkek, $ftke, 3, 2);

        // Default rules: score difference, then score for. FTKEK and FTKE stay level.
        $standings = $this->service->standings($this->pool);

        $this->assertSame([$ftkek->id, $ftke->id, $ftmk->id, $ftkip->id], $standings->pluck('participant_id')->all());
        $this->assertSame([1, 1, 3, 4], $standings->pluck('rank')->all());
    }

    public function test_teams_sharing_a_rank_keep_their_seed_order(): void
    {
        $teamA = $this->createTeam('team-a');
        $teamB = $this->createTeam('team-b');
        $this->addToPool($teamA, 2);
        $this->addToPool($teamB, 1);

        $this->createFixture(1, $teamA, $teamB, 1, 1);

        $standings = $this->service->standings($this->pool);

        $this->assertSame([1, 1], $standings->pluck('rank')->all());
        $this->assertSame([$teamB->id, $teamA->id], $standings->pluck('participant_id')->all());
    }
}
