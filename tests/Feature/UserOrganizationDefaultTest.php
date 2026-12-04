<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

/**
 * The users form has no organization picker, so users saved by a super-admin
 * without an organization must still end up in one.
 */
class UserOrganizationDefaultTest extends TestCase
{
    use CreatesTenantUsers, RefreshDatabase;

    private function newUserPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Pusat Sukan',
            'username' => 'pusat_sukan',
            'email' => 'pusatsukan@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ], $overrides);
    }

    public function test_super_admin_without_organization_creates_users_in_the_only_organization(): void
    {
        $org = Organization::factory()->create();
        $super = $this->createSuperAdmin(['organization_id' => null]);

        $this->actingAs($super)->post(route('users.store'), $this->newUserPayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users.index'));

        $this->assertSame($org->id, User::where('email', 'pusatsukan@example.com')->value('organization_id'));
    }

    public function test_super_admin_creates_users_in_their_own_organization(): void
    {
        $own = Organization::factory()->create();
        Organization::factory()->create();
        $super = $this->createSuperAdmin(['organization_id' => $own->id]);

        $this->actingAs($super)->post(route('users.store'), $this->newUserPayload())
            ->assertSessionHasNoErrors();

        $this->assertSame($own->id, User::where('email', 'pusatsukan@example.com')->value('organization_id'));
    }

    public function test_no_organization_is_guessed_when_there_are_several(): void
    {
        Organization::factory()->count(2)->create();
        $super = $this->createSuperAdmin(['organization_id' => null]);

        $this->actingAs($super)->post(route('users.store'), $this->newUserPayload())
            ->assertSessionHasNoErrors();

        $this->assertNull(User::where('email', 'pusatsukan@example.com')->value('organization_id'));
    }

    public function test_saving_a_user_without_organization_gives_them_the_only_organization(): void
    {
        $org = Organization::factory()->create();
        $super = $this->createSuperAdmin(['organization_id' => null]);
        $user = User::factory()->create(['organization_id' => null]);

        $this->actingAs($super)->put(route('users.update', $user), [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
        ])->assertSessionHasNoErrors();

        $this->assertSame($org->id, $user->fresh()->organization_id);
    }

    public function test_saving_a_user_keeps_their_organization(): void
    {
        $theirs = Organization::factory()->create();
        $other = Organization::factory()->create();
        $super = $this->createSuperAdmin(['organization_id' => $other->id]);
        $user = User::factory()->create(['organization_id' => $theirs->id]);

        $this->actingAs($super)->put(route('users.update', $user), [
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
        ])->assertSessionHasNoErrors();

        $this->assertSame($theirs->id, $user->fresh()->organization_id);
    }
}
