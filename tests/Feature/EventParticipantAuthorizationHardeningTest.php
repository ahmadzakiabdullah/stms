<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Organization;
use App\Models\Participant;
use App\Models\Session;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

/**
 * Faculty representatives and deans hold the generic "edit/delete event
 * participants" permissions, but may only act on their own faculty's entries
 * and must never make approval decisions through the generic endpoints.
 */
class EventParticipantAuthorizationHardeningTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private Organization $organization;

    private Event $event;

    private Participant $facultyA;

    private Participant $facultyB;

    protected function setUp(): void
    {
        parent::setUp();

        $permissions = ['view event participants', 'create event participants', 'edit event participants', 'delete event participants'];
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        Role::firstOrCreate(['name' => 'faculty-representative', 'guard_name' => 'web'])->givePermissionTo($permissions);
        Role::firstOrCreate(['name' => 'dean', 'guard_name' => 'web'])->givePermissionTo($permissions);

        $this->organization = Organization::factory()->create();
        $session = Session::factory()->create(['organization_id' => $this->organization->id]);
        $tournament = Tournament::factory()->forSession($session)->create();
        $this->event = Event::factory()->forTournament($tournament)->create();
        $this->facultyA = Participant::factory()->create(['organization_id' => $this->organization->id, 'session_id' => $session->id]);
        $this->facultyB = Participant::factory()->create(['organization_id' => $this->organization->id, 'session_id' => $session->id]);
    }

    private function entry(Participant $participant, string $status = 'pending'): EventParticipant
    {
        return EventParticipant::factory()->create([
            'organization_id' => $this->organization->id,
            'event_id' => Event::factory()->forTournament($this->event->tournament)->create()->id,
            'participant_id' => $participant->id,
            'status' => $status,
        ]);
    }

    private function facultyUser(string $role, Participant $participant): User
    {
        $user = $this->createUserInOrganization($this->organization, ['participant_id' => $participant->id]);
        $user->assignRole($role);

        return $user;
    }

    public function test_faculty_representative_cannot_confirm_own_entry_via_status_endpoint(): void
    {
        $rep = $this->facultyUser('faculty-representative', $this->facultyA);
        $own = $this->entry($this->facultyA);

        $this->actingAs($rep)
            ->post(route('event-participants.status-post', $own), ['status' => 'confirmed'])
            ->assertForbidden();

        $this->assertSame('pending', $own->fresh()->status);
    }

    public function test_faculty_representative_cannot_reject_other_faculty_entry(): void
    {
        $rep = $this->facultyUser('faculty-representative', $this->facultyA);
        $other = $this->entry($this->facultyB);

        $this->actingAs($rep)
            ->patch(route('event-participants.status', $other), ['status' => 'rejected', 'notes' => 'sabotage'])
            ->assertForbidden();

        $this->assertSame('pending', $other->fresh()->status);
    }

    public function test_dean_cannot_use_generic_status_endpoint(): void
    {
        $dean = $this->facultyUser('dean', $this->facultyA);
        $own = $this->entry($this->facultyA);

        $this->actingAs($dean)
            ->post(route('event-participants.status-post', $own), ['status' => 'confirmed'])
            ->assertForbidden();

        $this->assertSame('pending', $own->fresh()->status);
    }

    public function test_faculty_representative_batch_status_changes_nothing(): void
    {
        $rep = $this->facultyUser('faculty-representative', $this->facultyA);
        $own = $this->entry($this->facultyA);
        $other = $this->entry($this->facultyB);

        $this->actingAs($rep)
            ->post(route('event-participants.batch-status'), [
                'ids' => [$own->id, $other->id],
                'status' => 'rejected',
                'notes' => 'bulk',
            ])
            ->assertRedirect();

        $this->assertSame('pending', $own->fresh()->status);
        $this->assertSame('pending', $other->fresh()->status);
    }

    public function test_faculty_representative_cannot_withdraw_or_delete_other_faculty_entry(): void
    {
        $rep = $this->facultyUser('faculty-representative', $this->facultyA);
        $other = $this->entry($this->facultyB, 'confirmed');

        $this->actingAs($rep)
            ->post(route('event-participants.withdraw', $other))
            ->assertForbidden();
        $this->actingAs($rep)
            ->delete(route('event-participants.destroy', $other))
            ->assertForbidden();

        $this->assertDatabaseHas('event_participants', ['id' => $other->id, 'status' => 'confirmed']);
    }

    public function test_dean_cannot_withdraw_other_faculty_entry(): void
    {
        $dean = $this->facultyUser('dean', $this->facultyA);
        $other = $this->entry($this->facultyB, 'confirmed');

        $this->actingAs($dean)
            ->post(route('event-participants.withdraw', $other))
            ->assertForbidden();

        $this->assertSame('confirmed', $other->fresh()->status);
    }

    public function test_faculty_representative_can_still_withdraw_and_delete_own_entry(): void
    {
        $rep = $this->facultyUser('faculty-representative', $this->facultyA);
        $withdrawable = $this->entry($this->facultyA, 'confirmed');

        $this->actingAs($rep)
            ->post(route('event-participants.withdraw', $withdrawable))
            ->assertRedirect();
        $this->assertSame('withdrawn', $withdrawable->fresh()->status);

        $deletable = EventParticipant::factory()->create([
            'organization_id' => $this->organization->id,
            'event_id' => Event::factory()->forTournament($this->event->tournament)->create()->id,
            'participant_id' => $this->facultyA->id,
            'status' => 'pending',
        ]);
        $this->actingAs($rep)
            ->delete(route('event-participants.destroy', $deletable))
            ->assertRedirect(route('event-participants.index'));
        $this->assertNull(EventParticipant::find($deletable->id));
    }

    public function test_org_admin_can_still_approve_and_bulk_reject(): void
    {
        $admin = $this->createOrgAdmin($this->organization);
        $first = $this->entry($this->facultyA);
        $second = $this->entry($this->facultyB);

        $this->actingAs($admin)
            ->post(route('event-participants.status-post', $first), ['status' => 'confirmed'])
            ->assertRedirect();
        $this->assertSame('confirmed', $first->fresh()->status);

        $this->actingAs($admin)
            ->post(route('event-participants.batch-status'), ['ids' => [$second->id], 'status' => 'rejected', 'notes' => 'Incomplete'])
            ->assertRedirect();
        $this->assertSame('rejected', $second->fresh()->status);
    }

    public function test_staff_cannot_read_team_form_but_org_admin_and_owner_can(): void
    {
        $entry = $this->entry($this->facultyA, 'confirmed');

        $this->actingAs($this->createStaffUser($this->organization))
            ->get(route('event-participants.team-form', $entry))
            ->assertForbidden();

        $this->actingAs($this->facultyUser('dean', $this->facultyB))
            ->get(route('event-participants.team-form', $entry))
            ->assertForbidden();

        $this->actingAs($this->createOrgAdmin($this->organization))
            ->get(route('event-participants.team-form', $entry))
            ->assertOk();

        $this->actingAs($this->facultyUser('dean', $this->facultyA))
            ->get(route('event-participants.team-form', $entry))
            ->assertOk();
    }

    public function test_admin_sport_can_read_team_form_only_for_assigned_sport(): void
    {
        $entry = $this->entry($this->facultyA, 'confirmed');
        $adminSport = $this->createAdminSport($this->organization);

        $this->actingAs($adminSport)
            ->get(route('event-participants.team-form', $entry))
            ->assertForbidden();

        $adminSport->sports()->attach($entry->event->sport_id, ['organization_id' => $this->organization->id]);

        $this->actingAs($adminSport->fresh())
            ->get(route('event-participants.team-form', $entry))
            ->assertOk();
    }

    public function test_dean_verification_respects_status_machine(): void
    {
        $dean = $this->facultyUser('dean', $this->facultyA);
        $disqualified = $this->entry($this->facultyA, 'disqualified');
        $withdrawn = $this->entry($this->facultyA, 'withdrawn');
        $confirmed = $this->entry($this->facultyA, 'confirmed');

        $this->actingAs($dean)->post(route('dean.approve', $disqualified))->assertRedirect(route('dean.dashboard'));
        $this->actingAs($dean)->post(route('dean.approve', $withdrawn))->assertRedirect(route('dean.dashboard'));
        $this->actingAs($dean)->post(route('dean.reject', $confirmed))->assertRedirect(route('dean.dashboard'));

        $this->assertSame('disqualified', $disqualified->fresh()->status);
        $this->assertSame('withdrawn', $withdrawn->fresh()->status);
        $this->assertSame('confirmed', $confirmed->fresh()->status);
    }

    public function test_dean_can_verify_own_pending_entries_but_not_other_faculty(): void
    {
        $dean = $this->facultyUser('dean', $this->facultyA);
        $toApprove = $this->entry($this->facultyA);
        $toReject = $this->entry($this->facultyA);
        $other = $this->entry($this->facultyB);

        $this->actingAs($dean)->post(route('dean.approve', $toApprove))->assertRedirect(route('dean.dashboard'));
        $this->actingAs($dean)->post(route('dean.reject', $toReject))->assertRedirect(route('dean.dashboard'));
        $this->actingAs($dean)->post(route('dean.approve', $other))->assertForbidden();

        $this->assertSame('confirmed', $toApprove->fresh()->status);
        $this->assertSame('rejected', $toReject->fresh()->status);
        $this->assertSame('pending', $other->fresh()->status);
    }
}
