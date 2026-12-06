<?php

namespace Tests\Unit;

use App\Services\PublicWeatherService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The public weather badge must never hold pages up: one request per
 * refresh, a pause after a failure, and the last good reading meanwhile.
 */
class PublicWeatherServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function service(): PublicWeatherService
    {
        return app(PublicWeatherService::class);
    }

    public function test_a_good_reading_is_cached(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response(['current' => ['temperature_2m' => 31.6]])]);

        $this->assertSame(32, $this->service()->current()['temperature']);
        $this->assertFalse($this->service()->current()['is_stale']);

        Http::assertSentCount(1);
    }

    public function test_a_failure_pauses_requests_and_serves_the_last_good_reading(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::sequence()
            ->push(['current' => ['temperature_2m' => 30]])
            ->pushFailedConnection()]);

        $this->assertSame(30, $this->service()->current()['temperature']);

        // The fresh reading expires; the next refresh fails.
        $this->travel(16)->minutes();
        $stale = $this->service()->current();
        $this->assertSame(30, $stale['temperature']);
        $this->assertTrue($stale['is_stale']);

        // Later visitors don't wait on the API again.
        $this->assertTrue($this->service()->current()['is_stale']);
        $this->assertTrue($this->service()->current()['is_stale']);
        Http::assertSentCount(2);
    }

    public function test_a_failure_without_any_reading_returns_null_once(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::sequence()->pushFailedConnection()->pushFailedConnection()]);

        $this->assertNull($this->service()->current());
        $this->assertNull($this->service()->current());

        Http::assertSentCount(1);
        $this->assertTrue(Cache::has('public-weather:melaka-current:failed'));
    }

    public function test_requests_are_retried_after_the_pause(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::sequence()
            ->pushFailedConnection()
            ->push(['current' => ['temperature_2m' => 29]])]);

        $this->assertNull($this->service()->current());

        $this->travel(11)->minutes();
        $this->assertSame(29, $this->service()->current()['temperature']);
        Http::assertSentCount(2);
    }

    public function test_only_one_request_refreshes_at_a_time(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response(['current' => ['temperature_2m' => 28]])]);
        $lock = Cache::lock('public-weather:melaka-current:refresh', 10);
        $lock->get();

        $this->assertNull($this->service()->current());
        Http::assertSentCount(0);

        $lock->release();
        $this->assertSame(28, $this->service()->current()['temperature']);
    }
}
