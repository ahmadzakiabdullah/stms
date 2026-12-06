<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A work notice for the people who run a sport (admin-sport, technical-sport):
 * a result to approve, an approval made or withdrawn, a schedule change, or
 * matches still waiting for a result.
 *
 * Sent at once rather than queued: production has no queue worker running
 * all the time, and a notice that arrives hours late is no use at the court.
 *
 * The payload carries an English and a Malay message so the bell can show
 * either without rebuilding the text.
 */
class SportDeskNotification extends Notification
{
    /**
     * @param  array{type: string, message: string, message_ms: string, action_url?: ?string, severity?: string}  $payload
     */
    public function __construct(public array $payload) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toDatabase($notifiable): array
    {
        return $this->payload + ['severity' => 'info', 'action_url' => null];
    }
}
