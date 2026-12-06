<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\SportDeskService;
use Illuminate\Console\Command;

/**
 * Tells each admin-sport user once a day how many of their matches still
 * have no result. The same reminder is also sent when the user next opens
 * the system, so it arrives even where the scheduler does not run; either
 * path sends it at most once a day.
 */
class RemindOverdueResults extends Command
{
    protected $signature = 'stms:remind-overdue-results';

    protected $description = 'Notify admin-sport users of matches still waiting for a result';

    public function handle(SportDeskService $sportDesk): int
    {
        $sent = 0;

        User::query()->role('admin-sport')->where('is_active', true)
            ->each(function (User $user) use ($sportDesk, &$sent) {
                if ($sportDesk->remindOverdueIfDue($user)) {
                    $sent++;
                }
            });

        $this->info("Overdue-result reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
