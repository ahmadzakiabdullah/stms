<?php

namespace Tests\Feature;

use App\Exports\FixtureExport;
use App\Models\DrawVersion;
use App\Models\Event;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Result;
use App\Models\Sport;
use App\Services\DrawService;
use App\Services\MatchService;
use App\Services\PublicPortalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

class MatchCodeIntegrityTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private function badmintonEvent(Organization $org): Event
    {
        $event = Event::factory()->create(['organization_id' => $org->id]);
        $event->sport->update(['name' => 'Badminton', 'organization_id' => $org->id]);
        $event->sportCategory->update(['name' => 'Badminton Campuran', 'organization_id' => $org->id]);

        return $event->fresh(['sport', 'sportCategory']);
    }

    /** @return array<int, Fixture> */
    private function fixtures(Event $event, int $count): array
    {
        return collect(range(1, $count))->map(fn (int $number) => Fixture::factory()->create([
            'organization_id' => $event->organization_id,
            'event_id' => $event->id,
            'match_number' => $number,
            'status' => 'scheduled',
        ]))->all();
    }

    // ── 1. Cross-sport authorization ──

    public function test_admin_sport_cannot_move_a_result_onto_another_sports_match(): void
    {
        $org = Organization::factory()->create();
        $user = $this->createAdminSport($org);
        $hockey = Sport::factory()->create(['organization_id' => $org->id]);
        $user->sports()->attach($hockey->id, ['organization_id' => $org->id]);
        $hockeyEvent = Event::factory()->create(['organization_id' => $org->id, 'sport_id' => $hockey->id]);
        $otherEvent = Event::factory()->create(['organization_id' => $org->id]);
        $ownMatch = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $hockeyEvent->id, 'status' => 'completed']);
        $foreignMatch = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $otherEvent->id, 'status' => 'scheduled']);
        $result = Result::factory()->create([
            'organization_id' => $org->id,
            'match_id' => $ownMatch->id,
            'score_home' => 1,
            'score_away' => 0,
            'status' => Result::STATUS_SUBMITTED,
        ]);

        $this->actingAs($user)->put(route('results.update', $result), [
            'match_id' => $foreignMatch->id,
            'score_home' => 5,
            'score_away' => 0,
        ])->assertSessionHasErrors('match_id');

        $this->assertSame($ownMatch->id, $result->fresh()->match_id);
        $this->assertSame(1, $result->fresh()->score_home);
        $this->assertSame('scheduled', $foreignMatch->fresh()->status);

        // The same match id is still accepted (the edit form always sends it).
        $this->actingAs($user)->put(route('results.update', $result), [
            'match_id' => $ownMatch->id,
            'score_home' => 3,
            'score_away' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertSame(3, $result->fresh()->score_home);
    }

    public function test_admin_sport_cannot_move_a_match_into_another_sports_event(): void
    {
        $org = Organization::factory()->create();
        $user = $this->createAdminSport($org);
        $hockey = Sport::factory()->create(['organization_id' => $org->id]);
        $user->sports()->attach($hockey->id, ['organization_id' => $org->id]);
        $hockeyEvent = Event::factory()->create(['organization_id' => $org->id, 'sport_id' => $hockey->id]);
        $otherEvent = Event::factory()->create(['organization_id' => $org->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $hockeyEvent->id, 'match_number' => 1, 'status' => 'scheduled']);

        $this->actingAs($user)->put(route('matches.update', $match), [
            'event_id' => $otherEvent->id,
            'match_number' => 1,
        ])->assertForbidden();

        $this->assertSame($hockeyEvent->id, $match->fresh()->event_id);
    }

    public function test_admin_sport_can_move_a_match_between_events_of_assigned_sports(): void
    {
        $org = Organization::factory()->create();
        $user = $this->createAdminSport($org);
        $hockey = Sport::factory()->create(['organization_id' => $org->id]);
        $user->sports()->attach($hockey->id, ['organization_id' => $org->id]);
        $from = Event::factory()->create(['organization_id' => $org->id, 'sport_id' => $hockey->id]);
        $to = Event::factory()->create(['organization_id' => $org->id, 'sport_id' => $hockey->id]);
        $match = Fixture::factory()->create(['organization_id' => $org->id, 'event_id' => $from->id, 'match_number' => 1, 'status' => 'scheduled']);

        $this->actingAs($user)->put(route('matches.update', $match), [
            'event_id' => $to->id,
            'match_number' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame($to->id, $match->fresh()->event_id);
    }

    // ── 2. Trashed fixtures never collide ──

    public function test_reorder_succeeds_when_the_event_has_soft_deleted_fixtures(): void
    {
        $org = Organization::factory()->create();
        $event = $this->badmintonEvent($org);
        [$first, $second, $third] = $this->fixtures($event, 3);
        $trashed = Fixture::factory()->create([
            'organization_id' => $org->id, 'event_id' => $event->id, 'match_number' => 4, 'status' => 'scheduled',
        ]);
        $trashed->delete();
        $third->update(['match_number' => 9]);
        // A row trashed before this fix still holds a live number and code.
        Fixture::withoutEvents(fn () => Fixture::factory()->create([
            'organization_id' => $org->id, 'event_id' => $event->id, 'match_number' => 3, 'match_code' => 'OLD',
            'status' => 'scheduled', 'deleted_at' => now(),
        ]));

        $count = app(DrawService::class)->reorderFixtures($event, [$third->id, $first->id, $second->id]);

        $this->assertSame(3, $count);
        $this->assertSame([$third->id, $first->id, $second->id], Fixture::where('event_id', $event->id)->orderBy('match_number')->pluck('id')->all());
        $this->assertSame([1, 2, 3], Fixture::where('event_id', $event->id)->orderBy('match_number')->pluck('match_number')->all());
        $this->assertSame(0, Fixture::onlyTrashed()->where('event_id', $event->id)->whereNotNull('match_code')->count());
        $this->assertSame(0, Fixture::onlyTrashed()->where('event_id', $event->id)->where('match_number', '<', Fixture::PARKED_MATCH_NUMBER_BASE)->count());
    }

    public function test_resequence_and_rollback_succeed_with_soft_deleted_fixtures(): void
    {
        $org = Organization::factory()->create();
        $event = $this->badmintonEvent($org);
        $this->fixtures($event, 3);
        $service = app(DrawService::class);

        $service->resequenceFixtures($event);
        $version = DrawVersion::where('event_id', $event->id)->latest('version')->firstOrFail();

        Fixture::where('event_id', $event->id)->where('match_number', 2)->first()->delete();
        $service->resequenceFixtures($event);
        $this->assertSame([1, 2], Fixture::where('event_id', $event->id)->orderBy('match_number')->pluck('match_number')->all());

        Fixture::where('event_id', $event->id)->where('match_number', 1)->first()->delete();
        $service->rollback($event, $version);
        $this->assertSame([1, 2, 3], Fixture::where('event_id', $event->id)->orderBy('match_number')->pluck('match_number')->all());
    }

    public function test_deleting_a_match_frees_its_code_and_number(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        $event = $this->badmintonEvent($org);
        $match = Fixture::factory()->create([
            'organization_id' => $org->id, 'event_id' => $event->id, 'match_number' => 1, 'match_code' => 'OPENER', 'status' => 'scheduled',
        ]);

        $this->actingAs($admin)->delete(route('matches.destroy', $match))->assertSessionHasNoErrors();
        $this->assertNull(Fixture::withTrashed()->find($match->id)->match_code);

        $this->actingAs($admin)->post(route('matches.store'), [
            'event_id' => $event->id,
            'match_number' => 1,
            'match_code' => 'OPENER',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('matches', ['event_id' => $event->id, 'match_code' => 'OPENER', 'deleted_at' => null]);
    }

    public function test_a_unique_index_race_becomes_a_validation_error(): void
    {
        $org = Organization::factory()->create();
        $event = $this->badmintonEvent($org);
        $this->fixtures($event, 1);

        try {
            // Bypasses the form request; a different code keeps the label check quiet.
            app(MatchService::class)->create($org, ['event_id' => $event->id, 'match_number' => 1, 'match_code' => 'X1']);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('match_number', $exception->errors());
        }
    }

    // ── 3. Custom codes never equal another match's printed code ──

    public function test_custom_code_cannot_equal_another_matches_default_code(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        $event = $this->badmintonEvent($org);
        $fixtures = $this->fixtures($event, 9);

        $this->actingAs($admin)->put(route('matches.update', $fixtures[2]), [
            'match_code' => 'bc9',
        ])->assertSessionHasErrors('match_code');

        $this->assertNull($fixtures[2]->fresh()->match_code);
        $this->assertSame('BC9', $fixtures[8]->fresh()->display_code);
    }

    public function test_default_code_cannot_take_a_code_used_as_a_custom_code(): void
    {
        $org = Organization::factory()->create();
        $admin = $this->createOrgAdmin($org);
        $event = $this->badmintonEvent($org);
        $this->fixtures($event, 2);
        Fixture::where('event_id', $event->id)->where('match_number', 1)->update(['match_code' => 'BC3']);

        $this->actingAs($admin)->post(route('matches.store'), [
            'event_id' => $event->id,
            'match_number' => 3,
        ])->assertSessionHasErrors('match_number');
    }

    public function test_reorder_rejects_an_order_that_makes_a_kept_custom_code_clash(): void
    {
        $org = Organization::factory()->create();
        $event = $this->badmintonEvent($org);
        [$first, $second, $third] = $this->fixtures($event, 3);
        // Printed codes: BC3 (custom), BC2, BC4.
        $third->update(['match_number' => 4]);
        $first->update(['match_code' => 'BC3']);

        $this->expectException(\InvalidArgumentException::class);
        try {
            // The third match moves to position 3, so its default becomes BC3.
            app(DrawService::class)->reorderFixtures($event, [$first->id, $second->id, $third->id]);
        } finally {
            $this->assertSame(4, $third->fresh()->match_number);
        }
    }

    // ── 5/6. Exports print the effective code and neutralise formulas ──

    public function test_fixture_export_prints_effective_code_and_escapes_formulas(): void
    {
        $org = Organization::factory()->create();
        $event = $this->badmintonEvent($org);
        $fixture = Fixture::factory()->create([
            'organization_id' => $org->id, 'event_id' => $event->id, 'match_number' => 9,
            'venue' => '=HYPERLINK("http://evil")', 'status' => 'scheduled',
        ]);

        $row = (new FixtureExport($org))->map($fixture->fresh(['event.sport', 'event.sportCategory', 'event.tournament.session']));

        $this->assertSame('BC9', $row[4]);
        $this->assertSame(9, $row[5]);
        $this->assertSame("'=HYPERLINK(\"http://evil\")", $row[8]);
    }

    // ── 7. Public cache is dropped after a reorder ──

    public function test_reorder_clears_the_public_cache(): void
    {
        $org = Organization::factory()->create();
        $event = $this->badmintonEvent($org);
        [$first, $second] = $this->fixtures($event, 2);

        $portal = Mockery::mock(PublicPortalService::class);
        $portal->shouldReceive('forgetForOrganization')->once()->with($org->id);
        $this->app->instance(PublicPortalService::class, $portal);

        app(DrawService::class)->reorderFixtures($event, [$second->id, $first->id]);
    }
}
