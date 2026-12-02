<?php

namespace App\Actions\EventPerformances;

use App\Models\Event;
use App\Services\PerformanceService;

class SaveEventPerformances
{
    public function __construct(
        private readonly PerformanceService $performanceService,
    ) {}

    /**
     * @param  array<int, array{participant_id: string, value?: ?int, status?: ?string, notes?: ?string}>  $rows
     */
    public function handle(Event $event, array $rows): void
    {
        $this->performanceService->save($event, $rows);
    }
}
