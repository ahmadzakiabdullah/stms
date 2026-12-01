<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Organization;
use App\Services\MatchScheduleConflictValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SplitVenueUnitsCommandTest extends TestCase
{
    use RefreshDatabase;

    private const LEGACY_VENUES = [
        'Dewan Sukan – Gelanggang A',
        'Dewan Sukan - Gelanggang B',
        'Stadium Mini UTeM',
        'Dewan Sukan – Gelanggang A',
        'dewan sukan – Gelanggang C',
    ];

    private Organization $org;

    private Event $event;

    /** @var array<string, Fixture> */
    private array $fixtures;

    /** @var list<string> */
    private array $backupsBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupsBefore = File::glob(storage_path('app/venue-split-backups/*.json')) ?: [];

        $this->org = Organization::factory()->create();
        $this->event = Event::factory()->create(['organization_id' => $this->org->id]);
        DB::table('events')->where('id', $this->event->id)->update([
            'venues' => json_encode(self::LEGACY_VENUES, JSON_UNESCAPED_UNICODE),
            'venue_units' => null,
        ]);

        $make = function (?string $venue, int $number, ?string $unit = null): Fixture {
            $fixture = Fixture::factory()->create([
                'organization_id' => $this->org->id,
                'event_id' => $this->event->id,
                'match_number' => $number,
                'scheduled_at' => null,
            ]);
            DB::table('matches')->where('id', $fixture->id)->update(['venue' => $venue, 'venue_unit' => $unit]);

            return $fixture;
        };

        $this->fixtures = [
            'en_dash' => $make('Dewan Sukan – Gelanggang A', 1),
            'hyphen' => $make('Dewan Sukan - Gelanggang B', 2),
            'plain' => $make('Stadium Mini UTeM', 3),
            'hyphenated_word' => $make('Kompleks Sukan-UTeM', 4),
            'has_unit' => $make('Dewan Sukan – Gelanggang A', 5, 'Court 9'),
            'trashed' => $make('Dewan Sukan  –  Gelanggang C', 6),
            'null' => $make(null, 7),
        ];
        $this->fixtures['trashed']->delete();
    }

    protected function tearDown(): void
    {
        foreach (array_diff(File::glob(storage_path('app/venue-split-backups/*.json')) ?: [], $this->backupsBefore) as $file) {
            File::delete($file);
        }

        parent::tearDown();
    }

    /** @return array<string, array{venue: ?string, venue_unit: ?string}> */
    private function matchRows(): array
    {
        return collect($this->fixtures)->map(fn (Fixture $fixture) => (array) DB::table('matches')
            ->where('id', $fixture->id)->first(['venue', 'venue_unit']))->all();
    }

    private function eventRow(): array
    {
        return (array) DB::table('events')->where('id', $this->event->id)->first(['venues', 'venue_units']);
    }

    /** @return list<string> */
    private function newBackups(): array
    {
        return array_values(array_diff(File::glob(storage_path('app/venue-split-backups/*.json')) ?: [], $this->backupsBefore));
    }

    public function test_migration_adds_nullable_columns_without_touching_data(): void
    {
        $this->assertTrue(Schema::hasColumn('matches', 'venue_unit'));
        $this->assertTrue(Schema::hasColumn('events', 'venue_units'));
        $this->assertTrue(Schema::hasColumn('events', 'match_duration_minutes'));
        $this->assertSame('Dewan Sukan – Gelanggang A', $this->matchRows()['en_dash']['venue']);
        $this->assertNull($this->matchRows()['en_dash']['venue_unit']);
    }

    public function test_dry_run_lists_rows_and_changes_nothing(): void
    {
        $matchesBefore = $this->matchRows();
        $eventBefore = $this->eventRow();

        $this->artisan('stms:split-venue-units', ['--dry-run' => true])
            ->expectsOutputToContain('Dewan Sukan - Gelanggang B')
            ->expectsOutputToContain('Summary: 3 match(es), 1 event(s) to split.')
            ->expectsOutputToContain('Nothing was changed.')
            ->assertSuccessful();

        $this->assertSame($matchesBefore, $this->matchRows());
        $this->assertSame($eventBefore, $this->eventRow());
        $this->assertSame([], $this->newBackups());
    }

    public function test_real_run_splits_rows_writes_a_backup_and_is_idempotent(): void
    {
        $this->artisan('stms:split-venue-units')
            ->expectsOutputToContain('Backup of original values written to:')
            ->assertSuccessful();

        $rows = $this->matchRows();
        $this->assertSame(['venue' => 'Dewan Sukan', 'venue_unit' => 'Gelanggang A'], $rows['en_dash']);
        $this->assertSame(['venue' => 'Dewan Sukan', 'venue_unit' => 'Gelanggang B'], $rows['hyphen']);
        $this->assertSame(['venue' => 'Dewan Sukan', 'venue_unit' => 'Gelanggang C'], $rows['trashed']);
        $this->assertSame(['venue' => 'Stadium Mini UTeM', 'venue_unit' => null], $rows['plain']);
        $this->assertSame(['venue' => 'Kompleks Sukan-UTeM', 'venue_unit' => null], $rows['hyphenated_word']);
        $this->assertSame(['venue' => 'Dewan Sukan – Gelanggang A', 'venue_unit' => 'Court 9'], $rows['has_unit']);
        $this->assertSame(['venue' => null, 'venue_unit' => null], $rows['null']);

        $event = Event::query()->find($this->event->id);
        $this->assertSame(['Dewan Sukan', 'Stadium Mini UTeM'], $event->venues);
        $this->assertSame(['Gelanggang A', 'Gelanggang B', 'Gelanggang C'], $event->venue_units);

        $backups = $this->newBackups();
        $this->assertCount(1, $backups);
        $backup = json_decode(File::get($backups[0]), true);
        $this->assertCount(3, $backup['matches']);
        $this->assertContains(['id' => $this->fixtures['hyphen']->id, 'venue' => 'Dewan Sukan - Gelanggang B', 'venue_unit' => null], $backup['matches']);
        $this->assertSame($this->event->id, $backup['events'][0]['id']);

        $after = [$this->matchRows(), $this->eventRow()];
        $this->artisan('stms:split-venue-units')->expectsOutputToContain('Nothing to split.')->assertSuccessful();
        $this->assertSame($after, [$this->matchRows(), $this->eventRow()]);
        $this->assertCount(1, $this->newBackups());
    }

    public function test_revert_restores_the_original_values_exactly(): void
    {
        $matchesBefore = $this->matchRows();
        $eventBefore = $this->eventRow();

        $this->artisan('stms:split-venue-units')->assertSuccessful();
        $this->assertNotSame($matchesBefore, $this->matchRows());

        $this->artisan('stms:split-venue-units', ['--revert' => $this->newBackups()[0]])
            ->expectsOutputToContain('Restored 3 match(es) and 1 event(s)')
            ->assertSuccessful();

        $this->assertSame($matchesBefore, $this->matchRows());
        $this->assertSame($eventBefore, $this->eventRow());
    }

    public function test_organization_filter_limits_the_split(): void
    {
        $other = Organization::factory()->create();
        $otherFixture = Fixture::factory()->create(['organization_id' => $other->id, 'scheduled_at' => null]);
        DB::table('matches')->where('id', $otherFixture->id)->update(['venue' => 'Dewan Sukan – Gelanggang Z', 'venue_unit' => null]);

        $this->artisan('stms:split-venue-units', ['--organization' => $other->slug])->assertSuccessful();

        $this->assertSame('Gelanggang Z', DB::table('matches')->where('id', $otherFixture->id)->value('venue_unit'));
        $this->assertNull($this->matchRows()['en_dash']['venue_unit']);

        $this->artisan('stms:split-venue-units', ['--organization' => 'no-such-org'])->assertFailed();
    }

    public function test_clash_detection_matches_before_and_after_the_split(): void
    {
        $validator = app(MatchScheduleConflictValidator::class);
        DB::table('matches')->where('id', $this->fixtures['en_dash']->id)->update(['scheduled_at' => '2026-12-04 20:00:00']);
        $check = fn (string $unit) => count($validator->conflictsFor($this->org, [
            'event_id' => $this->event->id,
            'venue' => 'Dewan Sukan',
            'venue_unit' => $unit,
            'scheduled_at' => '2026-12-04 20:30:00',
        ]));

        $before = [$check('Gelanggang A'), $check('Gelanggang B')];
        $this->artisan('stms:split-venue-units')->assertSuccessful();
        $after = [$check('Gelanggang A'), $check('Gelanggang B')];

        $this->assertSame([1, 0], $before);
        $this->assertSame($before, $after);
    }
}
