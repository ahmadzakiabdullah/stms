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
use App\Services\ResultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

/**
 * A single-group league followed by a double-elimination playoff of the top 4
 * (e-sports): teams move through the bracket automatically and the podium
 * comes from the final, the lower final and lower round 1.
 */
class DoubleEliminationPlayoffTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private Organization $org;

    private Event $event;

    /** @var array<string, Participant> */
    private array $teams = [];

    /** @var array<int, Fixture> */
    private array $playoff = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['api.open-meteo.com/*' => Http::response(['current' => ['temperature_2m' => 30.2]])]);

        $this->org = Organization::factory()->create(['is_active' => true]);
        $session = Session::factory()->create(['organization_id' => $this->org->id, 'is_active' => true]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $this->event = Event::factory()->forTournament($tournament)->create(['format' => 'group_knockout', 'pool_size' => 4]);
        $pool = Pool::query()->create(['organization_id' => $this->org->id, 'event_id' => $this->event->id, 'name' => 'Group A', 'sort_order' => 0]);

        foreach (['a', 'b', 'c', 'd'] as $index => $slug) {
            $this->teams[$slug] = Participant::factory()->create(['organization_id' => $this->org->id, 'session_id' => $session->id, 'name' => strtoupper($slug), 'is_active' => true]);
            EventParticipant::query()->create([
                'organization_id' => $this->org->id, 'event_id' => $this->event->id, 'participant_id' => $this->teams[$slug]->id,
                'pool_id' => $pool->id, 'seed_number' => $index + 1, 'registration_date' => now(), 'status' => 'confirmed',
            ]);
        }

        app(DrawService::class)->generateFixtures($this->event);

        foreach ([
            7 => ['upper_r1', 1], 8 => ['upper_r1', 2], 9 => ['lower_r1', 3],
            10 => ['upper_final', 4], 11 => ['lower_final', 5], 12 => ['final', 6],
        ] as $number => [$stage, $round]) {
            $this->playoff[$number] = Fixture::query()->create([
                'organization_id' => $this->org->id, 'event_id' => $this->event->id, 'stage' => $stage, 'round' => $round,
                'match_number' => $number, 'match_code' => sprintf('ML%02d', $number), 'status' => 'scheduled',
            ]);
        }

        $this->actingAs($this->createOrgAdmin($this->org));
    }

    private function play(Fixture $fixture, Participant $winner): void
    {
        $fixture->refresh();
        $homeWins = $fixture->home_participant_id === $winner->id;
        app(ResultService::class)->create($this->org, [
            'match_id' => $fixture->id,
            'score_home' => $homeWins ? 2 : 0,
            'score_away' => $homeWins ? 0 : 2,
            'winner_participant_id' => $winner->id,
        ]);
    }

    private function sides(int $number): array
    {
        $fixture = $this->playoff[$number]->fresh();

        return [$fixture->home_participant_id, $fixture->away_participant_id];
    }

    private function finishLeague(): void
    {
        // Table: A 9 pts, B 6, C 3, D 0.
        $ranking = ['a' => 0, 'b' => 1, 'c' => 2, 'd' => 3];
        Fixture::query()->where('event_id', $this->event->id)->where('stage', 'group')->get()->each(function (Fixture $fixture) use ($ranking) {
            $home = collect($this->teams)->first(fn ($team) => $team->id === $fixture->home_participant_id);
            $away = collect($this->teams)->first(fn ($team) => $team->id === $fixture->away_participant_id);
            $this->play($fixture, $ranking[strtolower($home->name)] < $ranking[strtolower($away->name)] ? $home : $away);
        });
    }

    public function test_unknown_sides_are_labelled_by_how_they_qualify(): void
    {
        $knockout = app(KnockoutStageService::class);

        $this->assertSame(['name' => 'Rank 1', 'name_ms' => 'Kedudukan 1'], $knockout->placeholders($this->playoff[7])['home']);
        $this->assertSame(['name' => 'Rank 4', 'name_ms' => 'Kedudukan 4'], $knockout->placeholders($this->playoff[7])['away']);
        $this->assertSame(['name' => 'Loser ML07', 'name_ms' => 'Kalah ML07'], $knockout->placeholders($this->playoff[9])['home']);
        $this->assertSame(['name' => 'Winner ML08', 'name_ms' => 'Pemenang ML08'], $knockout->placeholders($this->playoff[10])['away']);
        $this->assertSame(['name' => 'Winner ML09', 'name_ms' => 'Pemenang ML09'], $knockout->placeholders($this->playoff[11])['home']);
        $this->assertSame(['name' => 'Loser ML10', 'name_ms' => 'Kalah ML10'], $knockout->placeholders($this->playoff[11])['away']);
        $this->assertSame(['name' => 'Winner ML11', 'name_ms' => 'Pemenang ML11'], $knockout->placeholders($this->playoff[12])['away']);
    }

    public function test_the_bracket_fills_itself_and_awards_the_podium(): void
    {
        [$a, $b, $c, $d] = [$this->teams['a'], $this->teams['b'], $this->teams['c'], $this->teams['d']];

        $this->finishLeague();
        $this->assertSame([$a->id, $d->id], $this->sides(7), 'Rank 1 vs Rank 4');
        $this->assertSame([$b->id, $c->id], $this->sides(8), 'Rank 2 vs Rank 3');

        $this->play($this->playoff[7], $a);
        $this->play($this->playoff[8], $c); // upset
        $this->assertSame([$d->id, $b->id], $this->sides(9), 'Losers drop to the lower bracket');
        $this->assertSame([$a->id, $c->id], $this->sides(10), 'Winners meet in the upper bracket');

        $this->play($this->playoff[9], $b);  // D is 4th
        $this->play($this->playoff[10], $a); // C drops down
        $this->assertSame([$b->id, $c->id], $this->sides(11));
        $this->assertSame($a->id, $this->sides(12)[0]);

        $this->play($this->playoff[11], $c); // B is 3rd
        $this->assertSame([$a->id, $c->id], $this->sides(12));
        $this->play($this->playoff[12], $c);

        $podium = app(EventPodiumService::class);
        $this->assertSame([], $podium->placings($this->event)->all(), 'Results awaiting approval award nothing.');

        Result::query()->update(['status' => Result::STATUS_APPROVED]);
        $this->assertSame([
            ['participant_id' => $c->id, 'rank' => 1],
            ['participant_id' => $a->id, 'rank' => 2],
            ['participant_id' => $b->id, 'rank' => 3],
            ['participant_id' => $d->id, 'rank' => 4],
        ], $podium->placings($this->event)->all());
        $this->assertSame(['gold' => [$c->id], 'silver' => [$a->id], 'bronze' => [$b->id]], $podium->medals($this->event));
    }

    public function test_renumbering_keeps_the_playoff_after_the_league(): void
    {
        app(DrawService::class)->resequenceFixtures($this->event);

        $order = Fixture::query()->where('event_id', $this->event->id)->orderBy('match_number')->pluck('stage')->all();
        $this->assertSame(array_merge(array_fill(0, 6, 'group'), ['upper_r1', 'upper_r1', 'lower_r1', 'upper_final', 'lower_final', 'final']), $order);
    }
}
