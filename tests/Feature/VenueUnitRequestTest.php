<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Sport;
use App\Models\SportCategory;
use App\Models\Tournament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

class VenueUnitRequestTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    /** @return array{0: Organization, 1: array<string, string>} */
    private function eventPayload(): array
    {
        $org = Organization::factory()->create();
        $tournament = Tournament::factory()->create(['organization_id' => $org->id]);
        $sport = Sport::factory()->create(['organization_id' => $org->id]);
        $category = SportCategory::factory()->forSport($sport)->create();

        return [$org, [
            'tournament_id' => $tournament->id,
            'sport_id' => $sport->id,
            'sport_category_id' => $category->id,
            'name' => 'Badminton Campuran',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-10',
        ]];
    }

    public function test_store_event_persists_trimmed_units_and_duration(): void
    {
        [$org, $payload] = $this->eventPayload();

        $this->actingAs($this->createOrgAdmin($org))->post(route('events.store'), [
            ...$payload,
            'venues' => ['Dewan Sukan'],
            'venue_units' => [' Gelanggang 1 ', '', 'Gelanggang 2'],
            'match_duration_minutes' => 45,
        ])->assertSessionHasNoErrors();

        $event = Event::query()->where('organization_id', $org->id)->firstOrFail();
        $this->assertSame(['Gelanggang 1', 'Gelanggang 2'], $event->venue_units);
        $this->assertSame(45, $event->match_duration_minutes);
    }

    public function test_store_event_rejects_invalid_units_and_duration(): void
    {
        [$org, $payload] = $this->eventPayload();
        $user = $this->createOrgAdmin($org);

        $this->actingAs($user)->post(route('events.store'), [
            ...$payload,
            'venue_units' => ['Meja 1', 'meja 1', str_repeat('x', 101)],
            'match_duration_minutes' => 4,
        ])->assertSessionHasErrors(['venue_units.0', 'venue_units.2', 'match_duration_minutes']);

        $this->actingAs($user)->post(route('events.store'), [
            ...$payload,
            'venue_units' => array_map(fn (int $i) => "Meja {$i}", range(1, 51)),
            'match_duration_minutes' => 601,
        ])->assertSessionHasErrors(['venue_units', 'match_duration_minutes']);

        $this->assertSame(0, Event::query()->where('organization_id', $org->id)->count());
    }

    public function test_update_event_can_clear_units_and_duration(): void
    {
        [$org, $payload] = $this->eventPayload();
        $event = Event::factory()->create([
            'organization_id' => $org->id,
            'tournament_id' => $payload['tournament_id'],
            'sport_id' => $payload['sport_id'],
            'sport_category_id' => $payload['sport_category_id'],
            'venue_units' => ['Meja 1'],
            'match_duration_minutes' => 30,
        ]);

        $this->actingAs($this->createOrgAdmin($org))->put(route('events.update', $event->slug), [
            ...$payload,
            'venue_units' => [],
            'match_duration_minutes' => '',
        ])->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertSame([], $event->venue_units ?? []);
        $this->assertNull($event->match_duration_minutes);
    }

    public function test_update_match_persists_venue_unit_and_validates_length(): void
    {
        $org = Organization::factory()->create();
        $user = $this->createOrgAdmin($org);
        $event = Event::factory()->create(['organization_id' => $org->id, 'venues' => ['Dewan Sukan'], 'venue_units' => ['Meja 3']]);
        $match = Fixture::factory()->create([
            'organization_id' => $org->id,
            'event_id' => $event->id,
            'match_number' => 1,
            'venue' => 'Dewan Sukan',
            'scheduled_at' => null,
            'status' => 'scheduled',
        ]);

        $this->actingAs($user)->put(route('matches.update', $match), [
            'venue' => 'Dewan Sukan',
            'venue_unit' => str_repeat('x', 101),
        ])->assertSessionHasErrors('venue_unit');

        $this->actingAs($user)->put(route('matches.update', $match), [
            'venue' => 'Dewan Sukan',
            'venue_unit' => 'Meja 3',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Meja 3', $match->fresh()->venue_unit);
        $this->assertSame('Dewan Sukan · Meja 3', $match->fresh()->venue_label);
    }
}
