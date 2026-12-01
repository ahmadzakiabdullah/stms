<?php

namespace App\Console\Commands;

use App\Support\VenueLabel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Split legacy "Venue – Unit" strings (e.g. "Dewan Sukan – Gelanggang A")
 * into a physical venue plus a court / table unit, on matches and on event
 * venue lists. Uses the query builder (no model events / activity log),
 * includes soft-deleted rows, never touches a match that already has a unit,
 * and writes the original values to a JSON backup before changing anything.
 */
class SplitVenueUnits extends Command
{
    protected $signature = 'stms:split-venue-units
        {--dry-run : List the rows that would change without changing anything}
        {--revert= : Restore the original values saved in this backup JSON file}
        {--organization= : Only process one organization (id or slug)}';

    protected $description = 'Split "Venue – Unit" strings into venue + court/table (with backup and revert)';

    public function handle(): int
    {
        if ($this->option('revert')) {
            return $this->revert((string) $this->option('revert'));
        }

        $organizationId = $this->resolveOrganization();
        if ($organizationId === false) {
            return self::FAILURE;
        }

        [$matches, $events] = $this->plan($organizationId);

        $this->report($matches, $events);

        if ($matches === [] && $events === []) {
            $this->info('Nothing to split.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info(sprintf('Dry run: %d match(es) and %d event(s) would change. Nothing was changed.', count($matches), count($events)));

            return self::SUCCESS;
        }

        $path = $this->writeBackup($matches, $events, $organizationId);
        $this->info("Backup of original values written to: {$path}");

        $applied = DB::transaction(function () use ($matches, $events) {
            $matchCount = 0;
            foreach ($matches as $row) {
                $matchCount += DB::table('matches')
                    ->where('id', $row['id'])
                    ->where('venue', $row['venue'])
                    ->where(fn ($query) => $query->whereNull('venue_unit')->orWhere('venue_unit', ''))
                    ->update(['venue' => $row['new_venue'], 'venue_unit' => $row['new_unit']]);
            }

            $eventCount = 0;
            foreach ($events as $row) {
                $eventCount += DB::table('events')->where('id', $row['id'])->update([
                    'venues' => json_encode($row['new_venues'], JSON_UNESCAPED_UNICODE),
                    'venue_units' => json_encode($row['new_venue_units'], JSON_UNESCAPED_UNICODE),
                ]);
            }

            return [$matchCount, $eventCount];
        });

        $this->info(sprintf('Split %d match(es) and %d event(s). Undo with: php artisan stms:split-venue-units --revert="%s"', $applied[0], $applied[1], $path));

        return self::SUCCESS;
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function plan(?string $organizationId): array
    {
        $matches = [];
        DB::table('matches')
            ->when($organizationId, fn ($query) => $query->where('organization_id', $organizationId))
            ->whereNotNull('venue')
            ->where(fn ($query) => $query->whereNull('venue_unit')->orWhere('venue_unit', ''))
            ->where(fn ($query) => $query->where('venue', 'like', '%-%')->orWhere('venue', 'like', '%–%'))
            ->orderBy('id')
            ->chunkById(500, function ($rows) use (&$matches) {
                foreach ($rows as $row) {
                    $split = VenueLabel::splitLegacy($row->venue);
                    if ($split === null) {
                        continue;
                    }

                    $matches[] = [
                        'id' => $row->id,
                        'venue' => $row->venue,
                        'venue_unit' => $row->venue_unit,
                        'new_venue' => mb_substr($split[0], 0, 255),
                        'new_unit' => mb_substr($split[1], 0, 100),
                    ];
                }
            }, 'id');

        $events = [];
        DB::table('events')
            ->when($organizationId, fn ($query) => $query->where('organization_id', $organizationId))
            ->whereNotNull('venues')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$events) {
                foreach ($rows as $row) {
                    $venues = [];
                    $units = $this->decodeList($row->venue_units);
                    $changed = false;

                    foreach ($this->decodeList($row->venues) as $entry) {
                        $split = VenueLabel::splitLegacy($entry);
                        if ($split === null) {
                            $venues[] = $entry;

                            continue;
                        }

                        $changed = true;
                        $venues[] = $split[0];
                        $units[] = mb_substr($split[1], 0, 100);
                    }

                    if (! $changed) {
                        continue;
                    }

                    $events[] = [
                        'id' => $row->id,
                        'venues' => $row->venues,
                        'venue_units' => $row->venue_units,
                        'new_venues' => $this->uniqueList($venues),
                        'new_venue_units' => $this->uniqueList($units),
                    ];
                }
            }, 'id');

        return [$matches, $events];
    }

    private function report(array $matches, array $events): void
    {
        if ($matches !== []) {
            $this->table(['Table', 'ID', 'Old venue', 'New venue', 'New unit'], array_map(fn (array $row) => [
                'matches', $row['id'], $row['venue'], $row['new_venue'], $row['new_unit'],
            ], $matches));
        }

        if ($events !== []) {
            $this->table(['Table', 'ID', 'Old venues', 'New venues', 'New venue_units'], array_map(fn (array $row) => [
                'events',
                $row['id'],
                implode(' | ', $this->decodeList($row['venues'])),
                implode(' | ', $row['new_venues']),
                implode(' | ', $row['new_venue_units']),
            ], $events));
        }

        $this->line(sprintf('Summary: %d match(es), %d event(s) to split.', count($matches), count($events)));
    }

    private function writeBackup(array $matches, array $events, ?string $organizationId): string
    {
        $directory = storage_path('app/venue-split-backups');
        File::ensureDirectoryExists($directory);

        $path = $directory.DIRECTORY_SEPARATOR.'venue-split-'.now()->format('Ymd-His-u').'.json';
        File::put($path, json_encode([
            'created_at' => now()->toIso8601String(),
            'organization_id' => $organizationId,
            'matches' => array_map(fn (array $row) => [
                'id' => $row['id'], 'venue' => $row['venue'], 'venue_unit' => $row['venue_unit'],
            ], $matches),
            'events' => array_map(fn (array $row) => [
                'id' => $row['id'], 'venues' => $row['venues'], 'venue_units' => $row['venue_units'],
            ], $events),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $path;
    }

    private function revert(string $path): int
    {
        if (! is_file($path)) {
            $this->error("Backup file not found: {$path}");

            return self::FAILURE;
        }

        $backup = json_decode((string) file_get_contents($path), true);
        if (! is_array($backup) || ! isset($backup['matches'], $backup['events'])) {
            $this->error('The backup file is not a venue split backup.');

            return self::FAILURE;
        }

        [$matchCount, $eventCount] = DB::transaction(function () use ($backup) {
            $matchCount = 0;
            foreach ($backup['matches'] as $row) {
                $matchCount += DB::table('matches')->where('id', $row['id'])->update([
                    'venue' => $row['venue'],
                    'venue_unit' => $row['venue_unit'],
                ]);
            }

            $eventCount = 0;
            foreach ($backup['events'] as $row) {
                $eventCount += DB::table('events')->where('id', $row['id'])->update([
                    'venues' => $row['venues'],
                    'venue_units' => $row['venue_units'],
                ]);
            }

            return [$matchCount, $eventCount];
        });

        $this->info("Restored {$matchCount} match(es) and {$eventCount} event(s) from {$path}.");

        return self::SUCCESS;
    }

    /** @return string|null|false organization id, null for all, false when not found */
    private function resolveOrganization(): string|null|false
    {
        $value = $this->option('organization');
        if ($value === null || $value === '') {
            return null;
        }

        $id = DB::table('organizations')->where('id', $value)->orWhere('slug', $value)->value('id');
        if (! $id) {
            $this->error("Organization not found: {$value}");

            return false;
        }

        return (string) $id;
    }

    /** @return list<string> */
    private function decodeList(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn ($item) => is_scalar($item) ? trim((string) $item) : '', $value),
            fn (string $item) => $item !== '',
        ));
    }

    /**
     * Unique case-insensitively, first occurrence wins, order preserved.
     *
     * @param  list<string>  $items
     * @return list<string>
     */
    private function uniqueList(array $items): array
    {
        $seen = [];
        $result = [];
        foreach ($items as $item) {
            $key = mb_strtolower($item);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $result[] = $item;
            }
        }

        return $result;
    }
}
