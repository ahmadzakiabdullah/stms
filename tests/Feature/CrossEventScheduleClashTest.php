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
 * may play at the same time; an athlete in both squads only raises a warning.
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

    private function basketballPayload(Participant $opponent, int $number, string $venue = 'Gelanggang Bola Keranjang', ?string $unit = null): array
    {
        return [
            'event_id' => $this->basketball->id,
            'match_number' => $number,
            'home_participant_id' => $this->faculty->id,
            'away_participant_id' => $opponent->id,
            'venue' => $venue,
            'venue_unit' => $unit,
            'scheduled_at' => '2026-12-05 08:00',
        ];
    }

    public function test_store_allows_a_different_sport_at_the_same_time_without_a_warning(): void
    {
        $user = $this->createOrgAdmin($this->org);
        $opponent = Participant::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($user)->post(route('matches.store'), $this->basketballPayload($opponent, 1))
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('warning');
        $this->assertDatabaseHas('matches', ['event_id' => $this->basketball->id, 'match_number' => 1]);
    }

    public function test_store_saves_a_match_with_shared_athletes_and_warns(): void
    {
        $user = $this->createOrgAdmin($this->org);
        $opponent = Participant::factory()->create(['organization_id' => $this->org->id]);
        $this->athlete($this->badminton, 'Nur Aina', 'B032110001');
        $this->athlete($this->basketball, 'Nur Aina', 'B032110001');

        $this->actingAs($user)->post(route('matches.store'), $this->basketballPayload($opponent, 2))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success')
            ->assertSessionHas('warning', fn (string $message) => str_contains($message, 'athlete(s) in both squads: Nur Aina')
                && str_contains($message, 'must choose one sport'));
        $this->assertDatabaseHas('matches', ['event_id' => $this->basketball->id, 'match_number' => 2]);
    }

    public function test_update_saves_a_match_with_shared_athletes_and_warns(): void
    {
        $user = $this->createOrgAdmin($this->org);
        $opponent = Participant::factory()->create(['organization_id' => $this->org->id]);
        $match = Fixture::factory()->create([
            'organization_id' => $this->org->id,
            'event_id' => $this->basketball->id,
            'match_number' => 3,
            'home_participant_id' => $this->faculty->id,
            'away_participant_id' => $opponent->id,
            'venue' => 'Gelanggang Bola Keranjang',
            'scheduled_at' => '2026-12-05 14:00:00',
            'status' => 'scheduled',
        ]);
        $this->athlete($this->badminton, 'Nur Aina', 'B032110001');
        $this->athlete($this->basketball, 'Nur Aina', 'B032110001');

        $this->actingAs($user)->put(route('matches.update', $match), $this->basketballPayload($opponent, 3))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning', fn (string $message) => str_contains($message, 'Nur Aina'));
        $this->assertSame('2026-12-05 08:00', $match->fresh()->scheduled_at->format('Y-m-d H:i'));
    }

    public function test_shared_athletes_on_the_same_court_are_still_blocked(): void
    {
        $user = $this->createOrgAdmin($this->org);
        $opponent = Participant::factory()->create(['organization_id' => $this->org->id]);
        $this->athlete($this->badminton, 'Nur Aina', 'B032110001');
        $this->athlete($this->basketball, 'Nur Aina', 'B032110001');

        $this->actingAs($user)->post(route('matches.store'), $this->basketballPayload($opponent, 4, 'Dewan Sukan', 'Gelanggang C'))
            ->assertSessionHasErrors('scheduled_at')
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'same venue and court / table'));
        $this->assertDatabaseMissing('matches', ['event_id' => $this->basketball->id, 'match_number' => 4]);
    }

    public function test_split_helpers_treat_only_athlete_clashes_as_warnings(): void
    {
        $conflicts = [['kind' => 'athlete'], ['kind' => 'venue_and_athlete'], ['kind' => 'participant'], ['kind' => 'venue']];

        $this->assertSame([['kind' => 'athlete']], MatchScheduleConflictValidator::warnings($conflicts));
        $this->assertCount(3, MatchScheduleConflictValidator::blocking($conflicts));
    }
}
