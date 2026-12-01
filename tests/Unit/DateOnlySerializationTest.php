<?php

namespace Tests\Unit;

use App\Models\Event;
use App\Models\Participant;
use App\Models\Session;
use App\Models\Tournament;
use Tests\TestCase;

/**
 * Date-only columns must reach the browser as Y-m-d. Serialized as UTC
 * timestamps, midnight in Asia/Kuala_Lumpur became the previous day
 * (2026-12-04 -> "2026-12-03T16:00:00Z"), so forms that take the date part
 * showed, limited and re-saved every date one day early.
 */
class DateOnlySerializationTest extends TestCase
{
    private string $originalTimezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalTimezone = date_default_timezone_get();
        config(['app.timezone' => 'Asia/Kuala_Lumpur']);
        date_default_timezone_set('Asia/Kuala_Lumpur');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->originalTimezone);
        parent::tearDown();
    }

    public function test_date_only_attributes_serialize_as_calendar_dates(): void
    {
        $event = new Event(['start_date' => '2026-12-02', 'end_date' => '2026-12-04']);
        $tournament = new Tournament(['start_date' => '2026-12-04', 'end_date' => '2026-12-13']);
        $session = new Session([
            'start_date' => '2026-12-04',
            'end_date' => '2026-12-13',
            'event_registration_start_date' => '2026-11-01',
            'event_registration_deadline' => '2026-11-15',
            'squad_registration_start_date' => '2026-11-16',
            'squad_registration_deadline' => '2026-11-30',
        ]);
        $participant = new Participant;
        $participant->date_of_birth = '2004-01-01';

        $this->assertSame(['start_date' => '2026-12-02', 'end_date' => '2026-12-04'], array_intersect_key($event->toArray(), array_flip(['start_date', 'end_date'])));
        $this->assertSame('2026-12-13', $tournament->toArray()['end_date']);
        $this->assertSame('2026-11-30', $session->toArray()['squad_registration_deadline']);
        $this->assertSame('2004-01-01', $participant->toArray()['date_of_birth']);
        // Still Carbon instances server-side.
        $this->assertSame('2026-12-04', $event->end_date->toDateString());
    }
}
