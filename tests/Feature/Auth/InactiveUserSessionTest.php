<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InactiveUserSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deactivated_user_is_logged_out_on_next_request(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->update(['is_active' => false]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_soft_deleted_user_is_logged_out(): void
    {
        $user = User::factory()->create();
        $user->delete();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_active_user_and_guests_are_unaffected(): void
    {
        $this->get(route('login'))->assertOk();

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }
}
