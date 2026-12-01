<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Services\MatchScheduleConflictValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

class VenueUnitScheduleClashTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
    }

    private function event(?int $duration = null): Event
    {
        $event = Event::factory()->create(['organization_id' => $this->org->id, 'match_duration_minutes' => $duration]);
        $event->sport->update(['name' => 'Badminton', 'organization_id' => $this->org->id]);
        $event->sportCategory->update(['name' => 'Campuran', 'organization_id' => $this->org->id]);
        $event->update(['name' => 'Badminton — Campuran']);

        return $event->fresh(['sport', 'sportCategory']);
    }

    private function fixture(Event $event, string $at, ?string $unit, array $extra = []): Fixture
    {
        return Fixture::factory()->create([
            'organization_id' => $this->org->id,
            'event_id' => $event->id,
            'venue' => 'Dewan Sukan',
            'venue_unit' => $unit,
            'scheduled_at' => $at,
            'status' => 'scheduled',
            ...$extra,
        ]);
    }

    private function conflicts(Event $event, string $at, ?string $unit, array $extra = [], ?string $exceptId = null): array
    {
        return app(MatchScheduleConflictValidator::class)->conflictsFor($this->org, [
            'event_id' => $event->id,
            'venue' => 'Dewan Sukan',
            'venue_unit' => $unit,
            'scheduled_at' => $at,
            ...$extra,
        ], $exceptId);
    }

    public function test_same_venue_different_units_do_not_clash(): void
    {
        $event = $this->event();
        $this->fixture($event, '2026-12-04 20:00:00', 'Gelanggang A');

        $this->assertSame([], $this->conflicts($event, '2026-12-04 20:00:00', 'Gelanggang B'));
    }

    public function test_same_unit_clashes_case_insensitively(): void
    {
        $event = $this->event();
        $this->fixture($event, '2026-12-04 20:00:00', 'Gelanggang A');

        $conflicts = app(MatchScheduleConflictValidator::class)->conflictsFor($this->org, [
            'event_id' => $event->id,
            'venue' => '  dewan sukan ',
            'venue_unit' => 'gelanggang a',
            'scheduled_at' => '2026-12-04 20:30:00',
        ]);

        $this->assertCount(1, $conflicts);
        $this->assertSame('venue', $conflicts[0]['kind']);
        $this->assertSame('Dewan Sukan · Gelanggang A', $conflicts[0]['venue']);
    }

    public function test_a_fixture_without_unit_books_the_whole_venue(): void
    {
        $event = $this->event();
        $this->fixture($event, '2026-12-04 20:00:00', null);

        $this->assertCount(1, $this->conflicts($event, '2026-12-04 20:00:00', 'Gelanggang B'));

        $other = $this->event();
        $this->fixture($other, '2026-12-05 20:00:00', 'Gelanggang B');
        $this->assertCount(1, $this->conflicts($other, '2026-12-05 20:30:00', null));
    }

    public function test_event_match_duration_controls_the_overlap_window(): void
    {
        $event = $this->event(45);
        $this->fixture($event, '2026-12-04 20:00:00', 'Gelanggang 1');

        $this->assertSame([], $this->conflicts($event, '2026-12-04 20:45:00', 'Gelanggang 1'));
        $this->assertCount(1, $this->conflicts($event, '2026-12-04 20:30:00', 'Gelanggang 1'));
        $this->assertSame([], $this->conflicts($event, '2026-12-04 19:15:00', 'Gelanggang 1'));
    }

    public function test_each_fixture_uses_its_own_event_duration(): void
    {
        $long = $this->event(); // null duration falls back to 120 minutes
        $short = $this->event(45);
        $this->fixture($long, '2026-12-04 20:00:00', 'Gelanggang 1');

        // The existing 120-minute match still occupies the court at 21:30.
        $this->assertCount(1, $this->conflicts($short, '2026-12-04 21:30:00', 'Gelanggang 1'));
        $this->assertSame([], $this->conflicts($short, '2026-12-04 22:00:00', 'Gelanggang 1'));
    }

    public function test_null_duration_falls_back_to_120_minutes(): void
    {
        $event = $this->event();
        $this->fixture($event, '2026-12-04 09:00:00', 'Gelanggang 1');

        $this->assertCount(1, $this->conflicts($event, '2026-12-04 10:59:00', 'Gelanggang 1'));
        $this->assertSame([], $this->conflicts($event, '2026-12-04 11:00:00', 'Gelanggang 1'));
    }

    public function test_update_without_event_id_uses_the_existing_fixture_event_duration(): void
    {
        $event = $this->event(45);
        $this->fixture($event, '2026-12-04 20:00:00', 'Gelanggang 1');
        $moving = $this->fixture($event, '2026-12-04 10:00:00', 'Gelanggang 1');

        $conflicts = app(MatchScheduleConflictValidator::class)->conflictsFor($this->org, [
            'venue' => 'Dewan Sukan',
            'venue_unit' => 'Gelanggang 1',
            'scheduled_at' => '2026-12-04 19:15:00',
        ], $moving->id);

        $this->assertSame([], $conflicts);
    }

    public function test_participant_clash_is_detected_across_courts(): void
    {
        $event = $this->event(45);
        $team = Participant::factory()->create(['organization_id' => $this->org->id]);
        $this->fixture($event, '2026-12-04 20:00:00', 'Gelanggang 1', ['home_participant_id' => $team->id]);

        $conflicts = $this->conflicts($event, '2026-12-04 20:30:00', 'Gelanggang 2', ['away_participant_id' => $team->id]);
        $this->assertCount(1, $conflicts);
        $this->assertSame('participant', $conflicts[0]['kind']);

        $this->assertSame([], $this->conflicts($event, '2026-12-04 20:45:00', 'Gelanggang 2', ['away_participant_id' => $team->id]));
    }

    public function test_conflict_message_identifies_the_match_code(): void
    {
        $user = $this->createOrgAdmin($this->org);
        $event = $this->event(45);
        $this->fixture($event, '2026-12-04 20:00:00', 'Gelanggang C', ['match_number' => 3]);

        $this->actingAs($user)->post(route('matches.store'), [
            'event_id' => $event->id,
            'match_number' => 4,
            'venue' => 'Dewan Sukan',
            'venue_unit' => 'Gelanggang C',
            'scheduled_at' => '2026-12-04 20:15',
        ])
            ->assertSessionHasErrors('scheduled_at')
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'BC3 (Badminton — Campuran) at Dewan Sukan · Gelanggang C, 2026-12-04 20:00'));

        $this->actingAs($user)->post(route('matches.store'), [
            'event_id' => $event->id,
            'match_number' => 5,
            'venue' => 'Dewan Sukan',
            'venue_unit' => 'Gelanggang D',
            'scheduled_at' => '2026-12-04 20:15',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('matches', ['event_id' => $event->id, 'match_number' => 5, 'venue_unit' => 'Gelanggang D']);
    }
}
