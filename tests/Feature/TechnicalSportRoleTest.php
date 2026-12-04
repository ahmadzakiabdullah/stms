<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Result;
use App\Models\Sport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

/**
 * technical-sport is the sports centre / chief technical officer: one level
 * above admin-sport, over every sport of its organization, and the role
 * that approves, locks and unlocks results.
 */
class TechnicalSportRoleTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private Organization $org;

    private Sport $sport;

    private Event $event;

    private Fixture $match;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->sport = Sport::factory()->create(['organization_id' => $this->org->id]);
        $this->event = Event::factory()->create(['organization_id' => $this->org->id, 'sport_id' => $this->sport->id]);
        $this->match = Fixture::factory()->create(['organization_id' => $this->org->id, 'event_id' => $this->event->id]);
    }

    private function technicalSport(?Organization $organization = null): User
    {
        $user = $this->createUserInOrganization($organization ?? $this->org);
        $user->assignRole(Role::findOrCreate('technical-sport', 'web'));

        return $user;
    }

    private function makeResult(string $status, array $attributes = []): Result
    {
        return Result::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'match_id' => $this->match->id,
            'status' => $status,
            'score_home' => 3,
            'score_away' => 2,
        ], $attributes));
    }

    public function test_the_migration_creates_the_role(): void
    {
        $this->assertTrue(Role::query()->where('name', 'technical-sport')->where('guard_name', 'web')->exists());
    }

    public function test_manages_every_sport_of_its_organization_without_assignment(): void
    {
        $user = $this->technicalSport();
        $otherOrgSport = Sport::factory()->create(['organization_id' => Organization::factory()->create()->id]);

        $this->assertTrue($user->canManageSport($this->sport->id));
        $this->assertFalse($user->canManageSport($otherOrgSport->id));
        $this->assertTrue($user->can('update', $this->match));
        $this->assertTrue($user->can('create', [Result::class, $this->sport->id]));
    }

    public function test_approves_locks_and_unlocks_results(): void
    {
        $user = $this->technicalSport();
        $result = $this->makeResult(Result::STATUS_SUBMITTED);

        $this->actingAs($user)->post(route('results.approve', $result))->assertSessionHasNoErrors();
        $this->assertSame(Result::STATUS_APPROVED, $result->fresh()->status);

        $this->actingAs($user)->post(route('results.lock', $result))->assertSessionHasNoErrors();
        $this->assertSame(Result::STATUS_LOCKED, $result->fresh()->status);

        $this->actingAs($user)->post(route('results.unlock', $result), ['correction_reason' => 'Protest upheld.'])
            ->assertSessionHasNoErrors();
        $this->assertSame(Result::STATUS_APPROVED, $result->fresh()->status);
    }

    public function test_cannot_sign_off_results_of_another_organization(): void
    {
        $user = $this->technicalSport(Organization::factory()->create());
        $result = $this->makeResult(Result::STATUS_SUBMITTED);

        $this->assertFalse($user->can('approve', $result));
        $this->assertFalse($user->can('unlock', $result));
        $this->assertFalse($user->can('delete', $result));
    }

    public function test_correction_keeps_an_approved_result_approved(): void
    {
        $user = $this->technicalSport();
        $result = $this->makeResult(Result::STATUS_APPROVED, ['approved_by' => $user->uuid, 'approved_at' => now()]);

        $this->actingAs($user)->put(route('results.update', $result), [
            'match_id' => $this->match->id,
            'score_home' => 2,
            'score_away' => 3,
            'correction_reason' => 'Scores were entered the wrong way round.',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Result updated successfully.');

        $this->assertSame(Result::STATUS_APPROVED, $result->fresh()->status);
        $this->assertSame(3, $result->fresh()->score_away);
    }

    public function test_deletes_approved_results(): void
    {
        $user = $this->technicalSport();
        $result = $this->makeResult(Result::STATUS_APPROVED);

        $this->actingAs($user)->delete(route('results.destroy', $result))->assertRedirect(route('results.index'));
        $this->assertSoftDeleted('results', ['id' => $result->id]);
    }

    public function test_admin_sport_cannot_delete_or_sign_off_an_approved_result(): void
    {
        $adminSport = $this->createAdminSport($this->org);
        $adminSport->sports()->attach($this->sport->id, ['organization_id' => $this->org->id]);
        $approved = $this->makeResult(Result::STATUS_APPROVED);

        $this->assertFalse($adminSport->can('delete', $approved));
        $this->assertFalse($adminSport->can('approve', $approved));
        $this->assertTrue($adminSport->can('update', $approved));

        $approved->update(['status' => Result::STATUS_SUBMITTED]);
        $this->assertTrue($adminSport->can('delete', $approved->fresh()));
    }

    public function test_results_page_shows_every_sport_and_sign_off_controls(): void
    {
        $user = $this->technicalSport();
        $this->makeResult(Result::STATUS_SUBMITTED);

        $props = $this->actingAs($user)->get(route('results.index'))->assertOk()->viewData('page')['props'];

        $this->assertCount(1, $props['results']['data']);
        $this->assertTrue($props['canApproveResults']);
        $this->assertTrue($props['canUnlockResults']);
        $this->assertTrue($props['canManage']);
    }
}
