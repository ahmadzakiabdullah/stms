<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Setting;
use App\Services\PortalStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\Traits\CreatesTenantUsers;

class PortalStatusTest extends TestCase
{
    use CreatesTenantUsers;
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'api.open-meteo.com/*' => Http::response(['current' => ['temperature_2m' => 30.2]]),
        ]);

        $this->organization = Organization::factory()->create(['is_active' => true]);
        config(['app.public_org_slug' => $this->organization->slug]);
    }

    private function setMode(string $mode, array $extra = [], ?Organization $organization = null): void
    {
        $organization ??= $this->organization;

        foreach (['portal_status' => $mode, ...$extra] as $key => $value) {
            Setting::create(['organization_id' => $organization->id, 'key' => $key, 'value' => $value]);
        }
    }

    public function test_public_pages_are_open_in_normal_mode(): void
    {
        $this->get(route('public.medals'))->assertOk();
    }

    public function test_closed_public_portal_shows_maintenance_page_to_guests(): void
    {
        $this->setMode(PortalStatusService::MODE_PUBLIC_CLOSED, [
            'portal_status_message_ms' => 'Keputusan sedang dikemas kini.',
            'portal_status_message_en' => 'Results are being updated.',
            'portal_status_reopen_at' => now()->addHour()->toIso8601String(),
        ]);

        $response = $this->get(route('public.medals'));

        $response->assertStatus(503)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Maintenance')
                ->where('scope', PortalStatusService::MODE_PUBLIC_CLOSED)
                ->where('signedIn', false)
                ->has('reopenAt'));
        $this->assertGreaterThan(3000, (int) $response->headers->get('Retry-After'));
        $this->assertSame(
            app()->getLocale() === 'ms' ? 'Keputusan sedang dikemas kini.' : 'Results are being updated.',
            $response->viewData('page')['props']['message'],
        );
    }

    public function test_sign_in_and_file_routes_stay_open_while_closed(): void
    {
        $this->setMode(PortalStatusService::MODE_SYSTEM_CLOSED);

        $this->get(route('login'))->assertOk();
        $this->get(route('public.robots'))->assertOk();
    }

    public function test_closed_public_portal_leaves_signed_in_staff_working(): void
    {
        $this->setMode(PortalStatusService::MODE_PUBLIC_CLOSED);
        $staff = $this->createAdminSport($this->organization);

        $this->actingAs($staff)->get(route('dashboard'))->assertOk();
        $this->actingAs($staff)->get(route('public.medals'))->assertStatus(503);
    }

    public function test_settings_managers_can_still_preview_the_closed_public_portal(): void
    {
        $this->setMode(PortalStatusService::MODE_PUBLIC_CLOSED);

        $this->actingAs($this->createOrgAdmin($this->organization))
            ->get(route('public.medals'))
            ->assertOk();
    }

    public function test_closed_system_blocks_signed_in_users_who_do_not_manage_settings(): void
    {
        $this->setMode(PortalStatusService::MODE_SYSTEM_CLOSED);
        $staff = $this->createAdminSport($this->organization);

        $this->actingAs($staff)
            ->get(route('dashboard'))
            ->assertStatus(503)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Maintenance')
                ->where('scope', PortalStatusService::MODE_SYSTEM_CLOSED)
                ->where('signedIn', true));

        $this->actingAs($staff)->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_closed_system_answers_json_requests_with_json(): void
    {
        $this->setMode(PortalStatusService::MODE_SYSTEM_CLOSED);

        $this->actingAs($this->createAdminSport($this->organization))
            ->getJson(route('dashboard'))
            ->assertStatus(503)
            ->assertJson(['message' => 'The portal is closed for maintenance.'])
            ->assertHeader('Retry-After', '600');
    }

    public function test_closed_system_still_lets_settings_managers_in_to_reopen_it(): void
    {
        $this->setMode(PortalStatusService::MODE_SYSTEM_CLOSED);
        $admin = $this->createOrgAdmin($this->organization);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('settings.index'))->assertOk();
    }

    public function test_guests_on_signed_in_pages_are_still_sent_to_login(): void
    {
        $this->setMode(PortalStatusService::MODE_SYSTEM_CLOSED);

        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_another_organizations_closed_system_does_not_block_this_one(): void
    {
        $other = Organization::factory()->create(['is_active' => true]);
        $this->setMode(PortalStatusService::MODE_SYSTEM_CLOSED, [], $other);

        $this->actingAs($this->createAdminSport($this->organization))
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_settings_manager_can_close_and_reopen_the_portal(): void
    {
        $admin = $this->createOrgAdmin($this->organization);
        $staff = $this->createAdminSport($this->organization);

        $this->actingAs($admin)
            ->put(route('settings.portal-status.update'), [
                'mode' => PortalStatusService::MODE_PUBLIC_CLOSED,
                'message_ms' => '  Kemas kini keputusan.  ',
                'message_en' => '',
                'reopen_at' => '2026-12-14T15:00',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('settings', ['organization_id' => $this->organization->id, 'key' => 'portal_status', 'value' => 'public_closed']);
        $this->assertDatabaseHas('settings', ['organization_id' => $this->organization->id, 'key' => 'portal_status_message_ms', 'value' => 'Kemas kini keputusan.']);
        $this->assertDatabaseHas('settings', ['organization_id' => $this->organization->id, 'key' => 'portal_status_reopen_at', 'value' => '2026-12-14T15:00:00+08:00']);
        $this->actingAs($staff)->get(route('public.medals'))->assertStatus(503);

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('portalStatus.mode', 'public_closed')
                ->where('portalStatus.reopen_at', '2026-12-14T15:00:00+08:00'));

        $this->actingAs($admin)
            ->put(route('settings.portal-status.update'), ['mode' => PortalStatusService::MODE_NORMAL])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('settings', ['organization_id' => $this->organization->id, 'key' => 'portal_status', 'value' => 'normal']);
        $this->assertDatabaseHas('settings', ['organization_id' => $this->organization->id, 'key' => 'portal_status_reopen_at', 'value' => '']);
        $this->actingAs($staff)->get(route('public.medals'))->assertOk();
    }

    public function test_portal_status_changes_are_recorded_in_the_activity_log(): void
    {
        $this->actingAs($this->createOrgAdmin($this->organization))
            ->put(route('settings.portal-status.update'), ['mode' => PortalStatusService::MODE_SYSTEM_CLOSED])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('activity_log', ['subject_type' => Setting::class, 'description' => 'created']);
    }

    public function test_portal_status_rejects_an_unknown_mode(): void
    {
        $this->actingAs($this->createOrgAdmin($this->organization))
            ->put(route('settings.portal-status.update'), ['mode' => 'closed-forever'])
            ->assertSessionHasErrors('mode');

        $this->assertDatabaseMissing('settings', ['key' => 'portal_status']);
    }

    public function test_users_who_do_not_manage_settings_cannot_change_the_portal_status(): void
    {
        $this->actingAs($this->createAdminSport($this->organization))
            ->put(route('settings.portal-status.update'), ['mode' => PortalStatusService::MODE_SYSTEM_CLOSED])
            ->assertForbidden();

        $this->assertDatabaseMissing('settings', ['key' => 'portal_status']);
    }

    public function test_signed_in_pages_receive_the_portal_status_for_the_banner(): void
    {
        $this->setMode(PortalStatusService::MODE_PUBLIC_CLOSED);

        $this->actingAs($this->createOrgAdmin($this->organization))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('portalStatus.mode', 'public_closed'));
    }
}
