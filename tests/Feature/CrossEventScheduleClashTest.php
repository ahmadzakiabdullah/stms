<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\SquadMember;
use App\Services\MatchScheduleConflictValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

/**
 * A participant is a whole faculty contingent: its teams in different events
 * may play at the same time unless the same athlete is in both squads.
 */
class CrossEventScheduleClashTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private Organization $org;

    private Participant $faculty;

    private Event $badminton;

    private Event $basketball;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->faculty = Participant::factory()->create(['organization_id' => $this->org->id, 'name' => 'FTMK']);
        $this->badminton = Event::factory()->create(['organization_id' => $this->org->id, 'name' => 'Badminton — Campuran']);
        $this->basketball = Event::factory()->create(['organization_id' => $this->org->id, 'name' => 'Bola Keranjang — Wanita']);

        Fixture::factory()->create([
            'organization_id' => $this->org->id,
            'event_id' => $this->badminton->id,
            'home_participant_id' => $this->faculty->id,
            'venue' => 'Dewan Sukan',
            'venue_unit' => 'Gelanggang C',
            'scheduled_at' => '2026-12-05 08:00:00',
            'status' => 'scheduled',
        ]);
    }

    private function athlete(Event $event, string $name, ?string $matrix, ?string $ic = null, bool $active = true): SquadMember
    {
        $registration = EventParticipant::query()->firstOrCreate(
            ['event_id' => $event->id, 'participant_id' => $this->faculty->id],
            ['organization_id' => $this->org->id, 'status' => 'confirmed', 'registration_date' => now()],
        );

        return SquadMember::factory()->create([
            'event_participant_id' => $registration->id,
            'organization_id' => $this->org->id,
            'name' => $name,
            'role' => 'athlete_female',
            'matrix_no' => $matrix,
            'identification_no' => $ic,
            'is_active' => $active,
        ]);
    }

    private function basketballConflicts(): array
    {
        return app(MatchScheduleConflictValidator::class)->conflictsFor($this->org, [
            'event_id' => $this->basketball->id,
            'home_participant_id' => $this->faculty->id,
            'venue' => 'Gelanggang Bola Keranjang',
            'scheduled_at' => '2026-12-05 08:00:00',
        ]);
    }

    public function test_same_faculty_in_another_event_without_shared_athletes_does_not_clash(): void
    {
        $this->athlete($this->badminton, 'Aina', 'B032110001');
        $this->athlete($this->basketball, 'Siti', 'B032110002');

        $this->assertSame([], $this->basketballConflicts());
    }

    public function test_same_faculty_in_another_event_with_empty_squads_does_not_clash(): void
    {
        $this->assertSame([], $this->basketballConflicts());
    }

    public function test_athlete_in_both_squads_clashes_and_is_named(): void
    {
        $this->athlete($this->badminton, 'Nur Aina', 'b032110001');
        $this->athlete($this->basketball, 'Nur Aina', ' B03211-0001 ');

        $conflicts = $this->basketballConflicts();

        $this->assertCount(1, $conflicts);
        $this->assertSame('athlete', $conflicts[0]['kind']);
        $this->assertSame(['Nur Aina'], $conflicts[0]['athletes']);
        $this->assertStringContainsString(
            'athlete(s) in both squads: Nur Aina',
            MatchScheduleConflictValidator::describe($conflicts),
        );
    }

    public function test_athletes_without_matric_are_matched_by_identification_number(): void
    {
        $this->athlete($this->badminton, 'Siti', null, '030101-04-1234');
        $this->athlete($this->basketball, 'Siti', null, '030101041234');

        $this->assertSame('athlete', $this->basketballConflicts()[0]['kind']);
    }

    public function test_inactive_athletes_and_officials_are_ignored(): void
    {
        $this->athlete($this->badminton, 'Aina', 'B032110001');
        $this->athlete($this->basketball, 'Aina', 'B032110001', active: false);
        $this->athlete($this->badminton, 'Coach', 'S0001')->update(['role' => 'coach']);
        $this->athlete($this->basketball, 'Coach', 'S0001')->update(['role' => 'coach']);

        $this->assertSame([], $this->basketballConflicts());
    }

    public function test_same_faculty_in_the_same_event_still_clashes(): void
    {
        $conflicts = app(MatchScheduleConflictValidator::class)->conflictsFor($this->org, [
            'event_id' => $this->badminton->id,
            'home_participant_id' => $this->faculty->id,
            'venue' => 'Dewan Sukan',
            'venue_unit' => 'Gelanggang D',
            'scheduled_at' => '2026-12-05 08:30:00',
        ]);

        $this->assertCount(1, $conflicts);
        $this->assertSame('participant', $conflicts[0]['kind']);
        $this->assertStringContainsString(
            'the same team already plays in this event',
            MatchScheduleConflictValidator::describe($conflicts),
        );
    }

    public function test_store_allows_a_different_sport_at_the_same_time_and_blocks_shared_athletes(): void
    {
        $user = $this->createOrgAdmin($this->org);
        $opponent = Participant::factory()->create(['organization_id' => $this->org->id]);

        $payload = fn (int $number) => [
            'event_id' => $this->basketball->id,
            'match_number' => $number,
            'home_participant_id' => $this->faculty->id,
            'away_participant_id' => $opponent->id,
            'venue' => 'Gelanggang Bola Keranjang',
            'scheduled_at' => '2026-12-05 08:00',
        ];

        $this->actingAs($user)->post(route('matches.store'), $payload(1))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('matches', ['event_id' => $this->basketball->id, 'match_number' => 1]);

        Fixture::query()->where('event_id', $this->basketball->id)->forceDelete();
        $this->athlete($this->badminton, 'Nur Aina', 'B032110001');
        $this->athlete($this->basketball, 'Nur Aina', 'B032110001');

        $this->actingAs($user)->post(route('matches.store'), $payload(2))
            ->assertSessionHasErrors('scheduled_at')
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'athlete(s) in both squads: Nur Aina'));
    }
}
