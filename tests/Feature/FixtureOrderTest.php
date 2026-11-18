<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Pool;
use App\Services\DrawService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FixtureOrderTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: Event, 1: array<string, string>}
     */
    private function eventWithTwoGroupsOfFour(): array
    {
        $org = Organization::factory()->create();
        $event = Event::factory()->create(['organization_id' => $org->id]);

        $poolNames = [];
        foreach (['Group A', 'Group B'] as $sortOrder => $name) {
            $pool = Pool::factory()->create([
                'organization_id' => $org->id,
                'event_id' => $event->id,
                'name' => $name,
                'sort_order' => $sortOrder,
            ]);
            $poolNames[$pool->id] = $name;

            foreach (range(1, 4) as $seed) {
                EventParticipant::factory()->create([
                    'organization_id' => $org->id,
                    'event_id' => $event->id,
                    'pool_id' => $pool->id,
                    'status' => 'confirmed',
                    'seed_number' => $seed,
                ]);
            }
        }

        return [$event, $poolNames];
    }

    /**
     * @param  array<string, string>  $poolNames
     * @return array<int, string>
     */
    private function matchOrder(Event $event, array $poolNames): array
    {
        return Fixture::where('event_id', $event->id)
            ->orderBy('match_number')
            ->get()
            ->map(fn (Fixture $fixture) => $poolNames[$fixture->pool_id].' R'.$fixture->round)
            ->all();
    }

    private const INTERLEAVED = [
        'Group A R1', 'Group A R1', 'Group B R1', 'Group B R1',
        'Group A R2', 'Group A R2', 'Group B R2', 'Group B R2',
        'Group A R3', 'Group A R3', 'Group B R3', 'Group B R3',
    ];

    public function test_group_fixtures_are_numbered_round_by_round_across_groups(): void
    {
        [$event, $poolNames] = $this->eventWithTwoGroupsOfFour();

        app(DrawService::class)->generateFixtures($event);

        $this->assertSame(self::INTERLEAVED, $this->matchOrder($event, $poolNames));
        $this->assertSame(
            range(1, 12),
            Fixture::where('event_id', $event->id)->orderBy('match_number')->pluck('match_number')->all(),
        );
    }

    public function test_renumber_command_reorders_existing_fixtures_without_changing_pairings(): void
    {
        [$event, $poolNames] = $this->eventWithTwoGroupsOfFour();
        app(DrawService::class)->generateFixtures($event);

        // Simulate fixtures numbered with the old group-by-group order.
        $oldOrder = Fixture::where('matches.event_id', $event->id)
            ->join('pools', 'pools.id', '=', 'matches.pool_id')
            ->orderBy('pools.sort_order')->orderBy('matches.round')->orderBy('matches.match_number')
            ->pluck('matches.id');
        Fixture::whereIn('id', $oldOrder)->update(['match_number' => DB::raw('match_number + 1000')]);
        foreach ($oldOrder as $index => $id) {
            Fixture::whereKey($id)->update(['match_number' => $index + 1]);
        }
        $pairingsBefore = Fixture::where('event_id', $event->id)->get()
            ->map(fn ($f) => $f->home_participant_id.'|'.$f->away_participant_id)->sort()->values()->all();

        $this->artisan('fixtures:renumber', ['event' => $event->slug])->assertSuccessful();

        $this->assertSame(self::INTERLEAVED, $this->matchOrder($event, $poolNames));
        $pairingsAfter = Fixture::where('event_id', $event->id)->get()
            ->map(fn ($f) => $f->home_participant_id.'|'.$f->away_participant_id)->sort()->values()->all();
        $this->assertSame($pairingsBefore, $pairingsAfter);
        $this->assertDatabaseHas('draw_versions', ['event_id' => $event->id, 'action' => 'fixtures_renumbered']);
    }

    public function test_renumber_command_refuses_once_a_match_has_started(): void
    {
        [$event] = $this->eventWithTwoGroupsOfFour();
        app(DrawService::class)->generateFixtures($event);
        Fixture::where('event_id', $event->id)->where('match_number', 1)->update(['status' => 'completed']);

        $before = Fixture::where('event_id', $event->id)->orderBy('id')->pluck('match_number', 'id')->all();

        $this->artisan('fixtures:renumber', ['event' => $event->slug])->assertFailed();

        $this->assertSame($before, Fixture::where('event_id', $event->id)->orderBy('id')->pluck('match_number', 'id')->all());
    }
}
