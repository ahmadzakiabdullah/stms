<?php

namespace Tests\Unit;

use App\Models\Organization;
use App\Models\Setting;
use App\Services\PortalStatusService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalStatusServiceTest extends TestCase
{
    use RefreshDatabase;

    private PortalStatusService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new PortalStatusService;
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_status_is_normal_without_an_organization_or_settings(): void
    {
        $organization = Organization::factory()->create();

        $this->assertSame('normal', $this->service->forOrganization(null)['mode']);
        $this->assertSame([
            'mode' => 'normal',
            'message_ms' => '',
            'message_en' => '',
            'reopen_at' => null,
        ], $this->service->forOrganization($organization->id));
    }

    public function test_an_unknown_stored_mode_reads_as_normal(): void
    {
        $organization = Organization::factory()->create();
        Setting::create(['organization_id' => $organization->id, 'key' => 'portal_status', 'value' => 'something-else']);

        $this->assertSame('normal', $this->service->forOrganization($organization->id)['mode']);
    }

    public function test_update_stores_the_reopening_time_as_malaysian_time_and_refreshes_the_status(): void
    {
        $organization = Organization::factory()->create();
        $this->assertSame('normal', $this->service->forOrganization($organization->id)['mode']);

        $this->service->update($organization->id, [
            'mode' => 'system_closed',
            'message_ms' => ' Penyelenggaraan ',
            'message_en' => null,
            'reopen_at' => '2026-12-14T09:30',
        ]);

        $this->assertSame([
            'mode' => 'system_closed',
            'message_ms' => 'Penyelenggaraan',
            'message_en' => '',
            'reopen_at' => '2026-12-14T09:30:00+08:00',
        ], $this->service->forOrganization($organization->id));
    }

    public function test_message_falls_back_to_the_other_language(): void
    {
        $both = ['message_ms' => 'Ditutup', 'message_en' => 'Closed'];

        $this->assertSame('Ditutup', $this->service->messageFor($both, 'ms'));
        $this->assertSame('Closed', $this->service->messageFor($both, 'en'));
        $this->assertSame('Ditutup', $this->service->messageFor(['message_ms' => 'Ditutup', 'message_en' => ''], 'en'));
        $this->assertSame('Closed', $this->service->messageFor(['message_ms' => '', 'message_en' => 'Closed'], 'ms'));
    }

    public function test_retry_after_counts_down_to_the_reopening_time(): void
    {
        CarbonImmutable::setTestNow('2026-12-14T08:00:00+08:00');

        $this->assertSame(5400, $this->service->retryAfterSeconds(['reopen_at' => '2026-12-14T09:30:00+08:00']));
        $this->assertSame(600, $this->service->retryAfterSeconds(['reopen_at' => '2026-12-14T07:00:00+08:00']));
        $this->assertSame(600, $this->service->retryAfterSeconds(['reopen_at' => null]));
    }

    public function test_public_organization_follows_the_configured_slug(): void
    {
        Organization::factory()->create(['is_active' => true]);
        $public = Organization::factory()->create(['is_active' => true]);
        config(['app.public_org_slug' => $public->slug]);

        $this->assertSame($public->id, $this->service->publicOrganizationId());
    }

    public function test_public_portal_status_reads_the_public_organization_and_refreshes_after_update(): void
    {
        $other = Organization::factory()->create(['is_active' => true]);
        $public = Organization::factory()->create(['is_active' => true]);
        config(['app.public_org_slug' => $public->slug]);
        Setting::create(['organization_id' => $other->id, 'key' => 'portal_status', 'value' => 'system_closed']);

        $this->assertSame('normal', $this->service->forPublicPortal()['mode']);

        $this->service->update($public->id, ['mode' => 'public_closed']);

        $this->assertSame('public_closed', $this->service->forPublicPortal()['mode']);
    }
}
