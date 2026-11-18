<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Services\DrawService;
use Illuminate\Console\Command;

class RenumberEventFixtures extends Command
{
    protected $signature = 'fixtures:renumber {event : Event slug, e.g. saf20-2026-bola-sepak-lelaki}';

    protected $description = 'Renumber an event\'s fixtures into round order (A R1, B R1, A R2, ...) without changing groups or pairings';

    public function handle(DrawService $drawService): int
    {
        $event = Event::query()->withoutOrganizationScope()
            ->where('slug', $this->argument('event'))
            ->first();

        if (! $event) {
            $this->error("Event '{$this->argument('event')}' not found.");

            return self::FAILURE;
        }

        try {
            $count = $drawService->resequenceFixtures($event);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        activity()
            ->performedOn($event)
            ->event('renumber_fixtures')
            ->withProperties(['fixtures' => $count])
            ->log("Fixtures renumbered for '{$event->name}': {$count} fixtures");

        $this->info("Renumbered {$count} fixtures for '{$event->name}'.");

        return self::SUCCESS;
    }
}
