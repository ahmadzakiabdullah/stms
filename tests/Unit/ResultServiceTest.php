<?php

namespace Tests\Unit;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Fixture;
use App\Models\MatchScoringEvent;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Pool;
use App\Models\Result;
use App\Models\Sport;
use App\Models\SquadMember;
use App\Services\KnockoutStageService;
use App\Services\ResultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ResultServiceTest extends TestCase
{
    use RefreshDatabase;

    private ResultService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ResultService;
    }

    public function test_create_result(): void
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);

        $result = $this->service->create($org, [
            'match_id' => $match->id,
            'score_home' => 3,
            'score_away' => 1,
            'organization_id' => $org->id,
        ]);

        $this->assertNotNull($result);
        $this->assertEquals(3, $result->score_home);
        $this->assertEquals(1, $result->score_away);
    }

    public function test_update_result(): void
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);
        $result = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match->id,
            'status' => Result::STATUS_SUBMITTED,
        ]);

        $updated = $this->service->update($org, $result->id, [
            'score_home' => 5,
            'score_away' => 2,
        ]);

        $this->assertEquals(5, $updated->score_home);
        $this->assertEquals(2, $updated->score_away);
    }

    public function test_delete_result(): void
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id]);
        $result = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match->id,
            'status' => Result::STATUS_SUBMITTED,
        ]);

        $this->service->delete($org, $result->id);

        $this->assertSoftDeleted('results', ['id' => $result->id]);
    }

    public function test_create_result_marks_match_as_completed(): void
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'status' => 'scheduled',
        ]);

        $this->service->create($org, [
            'match_id' => $match->id,
            'score_home' => 2,
            'score_away' => 1,
            'organization_id' => $org->id,
        ]);

        $this->assertSame('completed', $match->fresh()->status);
    }

    public function test_update_result_marks_match_as_completed(): void
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'status' => 'in_progress',
        ]);
        $result = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $match->id,
            'status' => Result::STATUS_SUBMITTED,
        ]);

        $this->service->update($org, $result->id, [
            'score_home' => 5,
            'score_away' => 2,
        ]);

        $this->assertSame('completed', $match->fresh()->status);
    }

    public function test_individual_scoring_events_are_saved_for_confirmed_roster_athletes(): void
    {
        $org = Organization::factory()->create();
        $sport = Sport::factory()->create(['organization_id' => $org->id, 'scoring_mode' => 'individual']);
        $event = Event::factory()->create(['organization_id' => $org->id, 'sport_id' => $sport->id]);
        $home = Participant::factory()->create(['organization_id' => $org->id]);
        $away = Participant::factory()->create(['organization_id' => $org->id]);
        $homeEntry = EventParticipant::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'participant_id' => $home->id, 'status' => 'confirmed']);
        $awayEntry = EventParticipant::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'participant_id' => $away->id, 'status' => 'confirmed']);
        $homeAthlete = SquadMember::factory()->create(['organization_id' => $org->id, 'event_participant_id' => $homeEntry->id, 'role' => 'athlete_male']);
        $awayAthlete = SquadMember::factory()->create(['organization_id' => $org->id, 'event_participant_id' => $awayEntry->id, 'role' => 'athlete_male']);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id]);

        $result = $this->service->create($org, [
            'match_id' => $match->id, 'score_home' => 2, 'score_away' => 1,
            'scoring_events' => [
                ['participant_id' => $home->id, 'squad_member_id' => $homeAthlete->id, 'minute' => 12],
                ['participant_id' => $home->id, 'squad_member_id' => $homeAthlete->id, 'minute' => 44],
                ['participant_id' => $away->id, 'squad_member_id' => $awayAthlete->id, 'minute' => 60],
            ],
        ]);

        $this->assertCount(3, MatchScoringEvent::where('result_id', $result->id)->get());
    }

    public function test_individual_scoring_events_must_match_the_recorded_score(): void
    {
        $this->expectException(ValidationException::class);
        $org = Organization::factory()->create();
        $sport = Sport::factory()->create(['organization_id' => $org->id, 'scoring_mode' => 'individual']);
        $event = Event::factory()->create(['organization_id' => $org->id, 'sport_id' => $sport->id]);
        $home = Participant::factory()->create(['organization_id' => $org->id]);
        $away = Participant::factory()->create(['organization_id' => $org->id]);
        $entry = EventParticipant::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'participant_id' => $home->id, 'status' => 'confirmed']);
        $athlete = SquadMember::factory()->create(['organization_id' => $org->id, 'event_participant_id' => $entry->id, 'role' => 'athlete_male']);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id]);

        $this->service->create($org, [
            'match_id' => $match->id, 'score_home' => 2, 'score_away' => 0,
            'scoring_events' => [['participant_id' => $home->id, 'squad_member_id' => $athlete->id]],
        ]);
    }

    public function test_scoring_profile_rejects_scores_above_the_configured_max(): void
    {
        $this->expectException(ValidationException::class);

        $org = Organization::factory()->create();
        $sport = Sport::factory()->create([
            'organization_id' => $org->id,
            'scoring_profile' => ['max_score' => 5, 'allow_draw' => true],
        ]);
        $event = Event::factory()->create(['organization_id' => $org->id, 'sport_id' => $sport->id]);
        $home = Participant::factory()->create(['organization_id' => $org->id]);
        $away = Participant::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id]);

        $this->service->create($org, [
            'match_id' => $match->id,
            'score_home' => 6,
            'score_away' => 1,
        ]);
    }

    public function test_scoring_profile_max_score_of_zero_means_no_limit(): void
    {
        // Sports saved with an empty "Max Score" field were stored as 0.
        $org = Organization::factory()->create();
        $sport = Sport::factory()->create([
            'organization_id' => $org->id,
            'scoring_profile' => ['max_score' => 0, 'allow_draw' => false],
        ]);
        $event = Event::factory()->create(['organization_id' => $org->id, 'sport_id' => $sport->id]);
        $home = Participant::factory()->create(['organization_id' => $org->id]);
        $away = Participant::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id]);

        $result = $this->service->create($org, [
            'match_id' => $match->id,
            'score_home' => 2,
            'score_away' => 1,
        ]);

        $this->assertSame(2, $result->score_home);
    }

    private function matchForSportProfile(array $profile): array
    {
        $org = Organization::factory()->create();
        $sport = Sport::factory()->create(['organization_id' => $org->id, 'scoring_profile' => $profile]);
        $event = Event::factory()->create(['organization_id' => $org->id, 'sport_id' => $sport->id]);
        $home = Participant::factory()->create(['organization_id' => $org->id]);
        $away = Participant::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id]);

        return [$org, $match];
    }

    public function test_half_point_sport_stores_fractional_scores(): void
    {
        [$org, $match] = $this->matchForSportProfile(['score_step' => 0.5, 'max_score' => 8]);

        $result = $this->service->create($org, ['match_id' => $match->id, 'score_home' => '5.5', 'score_away' => 2.5]);

        $this->assertSame(5.5, $result->fresh()->score_home);
        $this->assertSame(2.5, $result->fresh()->score_away);
    }

    public function test_whole_scores_stay_integers_after_the_decimal_column_change(): void
    {
        [$org, $match] = $this->matchForSportProfile(['score_step' => 0.5]);

        $result = $this->service->create($org, ['match_id' => $match->id, 'score_home' => 4, 'score_away' => '4.0']);

        $this->assertSame(4, $result->fresh()->score_home);
        $this->assertSame(4, $result->fresh()->score_away);
    }

    public function test_whole_number_sport_rejects_fractional_scores(): void
    {
        [$org, $match] = $this->matchForSportProfile([]);

        $this->expectException(ValidationException::class);
        $this->service->create($org, ['match_id' => $match->id, 'score_home' => 2.5, 'score_away' => 1]);
    }

    public function test_half_point_sport_rejects_scores_off_the_step(): void
    {
        [$org, $match] = $this->matchForSportProfile(['score_step' => 0.5]);

        $this->expectException(ValidationException::class);
        $this->service->create($org, ['match_id' => $match->id, 'score_home' => 5.25, 'score_away' => 2.75]);
    }

    public function test_scoring_profile_rejects_draw_when_not_allowed(): void
    {
        $this->expectException(ValidationException::class);

        $org = Organization::factory()->create();
        $sport = Sport::factory()->create([
            'organization_id' => $org->id,
            'scoring_profile' => ['allow_draw' => false],
        ]);
        $event = Event::factory()->create(['organization_id' => $org->id, 'sport_id' => $sport->id]);
        $home = Participant::factory()->create(['organization_id' => $org->id]);
        $away = Participant::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id]);

        $this->service->create($org, [
            'match_id' => $match->id,
            'score_home' => 1,
            'score_away' => 1,
        ]);
    }

    public function test_individual_scoring_profile_allows_configured_event_types(): void
    {
        $org = Organization::factory()->create();
        $sport = Sport::factory()->create([
            'organization_id' => $org->id,
            'scoring_mode' => 'individual',
            'scoring_profile' => ['scoring_event_types' => ['goal', 'penalty']],
        ]);
        $event = Event::factory()->create(['organization_id' => $org->id, 'sport_id' => $sport->id]);
        $home = Participant::factory()->create(['organization_id' => $org->id]);
        $away = Participant::factory()->create(['organization_id' => $org->id]);
        $homeEntry = EventParticipant::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'participant_id' => $home->id, 'status' => 'confirmed']);
        $athlete = SquadMember::factory()->create(['organization_id' => $org->id, 'event_participant_id' => $homeEntry->id, 'role' => 'athlete_male']);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'home_participant_id' => $home->id, 'away_participant_id' => $away->id]);

        $result = $this->service->create($org, [
            'match_id' => $match->id,
            'score_home' => 1,
            'score_away' => 0,
            'scoring_events' => [[
                'participant_id' => $home->id,
                'squad_member_id' => $athlete->id,
                'event_type' => 'penalty',
            ]],
        ]);

        $this->assertDatabaseHas('match_scoring_events', [
            'result_id' => $result->id,
            'event_type' => 'penalty',
        ]);
    }

    public function test_recording_last_league_result_auto_generates_knockout_stage(): void
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id, 'pool_size' => 4, 'qualifiers_per_pool' => 2]);

        $poolA = Pool::query()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'name' => 'Group A', 'sort_order' => 0]);
        $poolB = Pool::query()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'name' => 'Group B', 'sort_order' => 1]);

        $teams = [];
        foreach ([['a1', $poolA], ['a2', $poolA], ['b1', $poolB], ['b2', $poolB]] as [$slug, $pool]) {
            $team = Participant::factory()->create(['organization_id' => $org->id, 'slug' => $slug]);
            EventParticipant::query()->create([
                'organization_id' => $org->id,
                'event_id' => $event->id,
                'participant_id' => $team->id,
                'pool_id' => $pool->id,
                'registration_date' => now(),
                'status' => 'confirmed',
            ]);
            $teams[$slug] = $team;
        }

        $fixtures = [];
        $matchNumber = 1;
        foreach ([[$poolA, 'a1', 'a2'], [$poolB, 'b1', 'b2']] as [$pool, $home, $away]) {
            $fixtures[] = Fixture::query()->create([
                'organization_id' => $org->id,
                'event_id' => $event->id,
                'pool_id' => $pool->id,
                'stage' => 'group',
                'round' => 1,
                'match_number' => $matchNumber++,
                'home_participant_id' => $teams[$home]->id,
                'away_participant_id' => $teams[$away]->id,
                'status' => 'scheduled',
            ]);
        }

        // Record the first result — league not complete, no knockout yet.
        $this->service->create($org, [
            'match_id' => $fixtures[0]->id,
            'score_home' => 2,
            'score_away' => 0,
            'organization_id' => $org->id,
        ]);

        $knockoutCount = Fixture::query()->where('event_id', $event->id)->where('stage', '!=', 'group')->count();
        $this->assertSame(0, $knockoutCount);

        // Last league result triggers knockout generation.
        $this->service->create($org, [
            'match_id' => $fixtures[1]->id,
            'score_home' => 1,
            'score_away' => 0,
            'organization_id' => $org->id,
        ]);

        $knockout = Fixture::query()->where('event_id', $event->id)->where('stage', '!=', 'group')->orderBy('round')->get();
        $this->assertCount(4, $knockout);

        $this->assertSame('semi_final', $knockout[0]->stage);
        $this->assertSame('semi_final', $knockout[1]->stage);
        $this->assertSame('bronze', $knockout[2]->stage);
        $this->assertSame('final', $knockout[3]->stage);

        // Cross-pool pairing: A1 vs B2, B1 vs A2.
        $this->assertSame($teams['a1']->id, $knockout[0]->home_participant_id);
        $this->assertSame($teams['b2']->id, $knockout[0]->away_participant_id);
        $this->assertSame($teams['b1']->id, $knockout[1]->home_participant_id);
        $this->assertSame($teams['a2']->id, $knockout[1]->away_participant_id);
    }

    public function test_last_league_result_fills_an_early_scheduled_knockout_stage(): void
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id, 'pool_size' => 4, 'qualifiers_per_pool' => 2]);

        $poolA = Pool::query()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'name' => 'Group A', 'sort_order' => 0]);
        $poolB = Pool::query()->create(['organization_id' => $org->id, 'event_id' => $event->id, 'name' => 'Group B', 'sort_order' => 1]);

        $teams = [];
        foreach ([['a1', $poolA], ['a2', $poolA], ['b1', $poolB], ['b2', $poolB]] as [$slug, $pool]) {
            $team = Participant::factory()->create(['organization_id' => $org->id, 'slug' => $slug]);
            EventParticipant::query()->create([
                'organization_id' => $org->id,
                'event_id' => $event->id,
                'participant_id' => $team->id,
                'pool_id' => $pool->id,
                'registration_date' => now(),
                'status' => 'confirmed',
            ]);
            $teams[$slug] = $team;
        }

        $fixtures = [];
        $matchNumber = 1;
        foreach ([[$poolA, 'a1', 'a2'], [$poolB, 'b1', 'b2']] as [$pool, $home, $away]) {
            $fixtures[] = Fixture::query()->create([
                'organization_id' => $org->id,
                'event_id' => $event->id,
                'pool_id' => $pool->id,
                'stage' => 'group',
                'round' => 1,
                'match_number' => $matchNumber++,
                'home_participant_id' => $teams[$home]->id,
                'away_participant_id' => $teams[$away]->id,
                'status' => 'scheduled',
            ]);
        }

        app(KnockoutStageService::class)->scheduleBracket($event);
        $semi = Fixture::query()->where('event_id', $event->id)->where('stage', 'semi_final')->orderBy('round')->first();
        $semi->update(['venue' => 'Dewan Sukan', 'scheduled_at' => '2026-12-05 21:30:00']);

        foreach ($fixtures as $fixture) {
            $this->service->create($org, [
                'match_id' => $fixture->id,
                'score_home' => 2,
                'score_away' => 0,
                'organization_id' => $org->id,
            ]);
        }

        $knockout = Fixture::query()->where('event_id', $event->id)->where('stage', '!=', 'group')->orderBy('round')->get();
        $this->assertCount(4, $knockout);
        $this->assertSame($semi->id, $knockout[0]->id);
        $this->assertSame('Dewan Sukan', $knockout[0]->venue);
        $this->assertSame($teams['a1']->id, $knockout[0]->home_participant_id);
        $this->assertSame($teams['b2']->id, $knockout[0]->away_participant_id);
        $this->assertSame($teams['b1']->id, $knockout[1]->home_participant_id);
        $this->assertSame($teams['a2']->id, $knockout[1]->away_participant_id);
    }
}
