<?php

namespace App\Actions\EventPerformances;

use App\Models\Event;
use App\Models\User;
use App\Services\PerformanceService;

class TransitionEventPerformances
{
    public function __construct(
        private readonly PerformanceService $performanceService,
    ) {}

    public function handle(Event $event, User $actor, string $transition, ?string $reason = null): void
    {
        match ($transition) {
            'approve' => $this->performanceService->approve($event, $actor),
            'unapprove' => $this->performanceService->unapprove($event, $actor, (string) $reason),
            default => throw new \InvalidArgumentException('Unsupported transition.'),
        };
    }
}
