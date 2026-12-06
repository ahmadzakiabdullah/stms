<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Fixture;
use App\Models\Result;
use App\Models\User;
use App\Notifications\SportDeskNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Tells the people who run a sport what needs them:
 * - technical-sport (sports centre) when a result or set of times waits for approval;
 * - admin-sport of the sport when a result is approved, locked or reopened,
 *   when timed results are approved or withdrawn, and when its schedule changes.
 *
 * The person who made the change is never notified of it. A failure to notify
 * is logged and never undoes the change that caused it.
 */
class SportStaffNotifier
{
    public function resultAwaitingApproval(Result $result, ?User $actor, string $action): void
    {
        $this->safely(function () use ($result, $actor, $action) {
            if ($result->status !== Result::STATUS_SUBMITTED) {
                return;
            }

            $fixture = $this->fixtureOf($result);
            if (! $fixture) {
                return;
            }

            $label = $this->matchLabel($fixture);
            $score = $this->score($result);
            $updated = $action === 'updated';

            $this->send($this->technicalSport($result->organization_id, $actor), [
                'type' => 'result_awaiting_approval',
                'severity' => 'warning',
                'message' => ($updated ? 'Corrected result awaiting approval: ' : 'Result awaiting approval: ').$label.$score,
                'message_ms' => ($updated ? 'Keputusan dibetulkan menunggu kelulusan: ' : 'Keputusan menunggu kelulusan: ').$label.$score,
                'action_url' => route('dashboard', [], false).'#approvals',
                'result_id' => $result->id,
                'match_id' => $fixture->id,
                'event_name' => $fixture->event?->name,
                'sport_name' => $fixture->event?->sport?->name,
                'organization_id' => $result->organization_id,
            ]);
        });
    }

    /**
     * @param  Collection<int, Result>|Result  $results  approved, locked or unlocked together
     */
    public function resultsSignedOff(Collection|Result $results, ?User $actor, string $transition, ?string $reason = null): void
    {
        $this->safely(function () use ($results, $actor, $transition, $reason) {
            $results = $results instanceof Result ? collect([$results]) : $results;

            $fixtures = $results->map(fn (Result $result) => $this->fixtureOf($result))->filter();

            // One notice per sport, so approving twenty results does not send twenty.
            foreach ($fixtures->groupBy(fn (Fixture $fixture) => $fixture->event?->sport_id) as $sportId => $group) {
                if (! $sportId) {
                    continue;
                }

                $first = $group->first();
                $count = $group->count();
                $what = $count === 1 ? $this->matchLabel($first) : null;
                $sport = $first->event?->sport?->name ?? '';

                [$en, $ms, $severity] = match ($transition) {
                    'approve' => [
                        $what ? "Result approved: {$what}" : "{$count} {$sport} results approved",
                        $what ? "Keputusan diluluskan: {$what}" : "{$count} keputusan {$sport} diluluskan",
                        'success',
                    ],
                    'lock' => [
                        $what ? "Result locked: {$what}" : "{$count} {$sport} results locked",
                        $what ? "Keputusan dikunci: {$what}" : "{$count} keputusan {$sport} dikunci",
                        'success',
                    ],
                    default => [
                        "Result reopened for correction: {$what}".($reason ? ". Reason: {$reason}" : ''),
                        "Keputusan dibuka semula untuk pembetulan: {$what}".($reason ? ". Sebab: {$reason}" : ''),
                        'warning',
                    ],
                };

                $this->send($this->adminSport($sportId, $actor), [
                    'type' => match ($transition) {
                        'approve' => 'result_approved',
                        'lock' => 'result_locked',
                        default => 'result_reopened',
                    },
                    'severity' => $severity,
                    'message' => $en,
                    'message_ms' => $ms,
                    'action_url' => route('results.index', ['event_id' => $first->event_id], false),
                    'result_id' => $count === 1 ? $results->first()->id : null,
                    'event_name' => $first->event?->name,
                    'sport_name' => $sport,
                    'organization_id' => $first->organization_id,
                ]);
            }
        });
    }

    public function performancesAwaitingApproval(Event $event, ?User $actor): void
    {
        $this->safely(function () use ($event, $actor) {
            if ($event->performancesApproved()) {
                return;
            }

            $this->send($this->technicalSport($event->organization_id, $actor), [
                'type' => 'timed_awaiting_approval',
                'severity' => 'warning',
                'message' => "Times recorded and awaiting approval: {$event->name}",
                'message_ms' => "Masa direkod dan menunggu kelulusan: {$event->name}",
                'action_url' => route('events.performances', $event, false),
                'event_name' => $event->name,
                'organization_id' => $event->organization_id,
            ]);
        });
    }

    public function performancesSignedOff(Event $event, ?User $actor, string $transition, ?string $reason = null): void
    {
        $this->safely(function () use ($event, $actor, $transition, $reason) {
            $approved = $transition === 'approve';

            $this->send($this->adminSport($event->sport_id, $actor), [
                'type' => $approved ? 'timed_approved' : 'timed_reopened',
                'severity' => $approved ? 'success' : 'warning',
                'message' => $approved
                    ? "Timed results approved: {$event->name}"
                    : "Timed results reopened for correction: {$event->name}".($reason ? ". Reason: {$reason}" : ''),
                'message_ms' => $approved
                    ? "Keputusan catatan masa diluluskan: {$event->name}"
                    : "Keputusan catatan masa dibuka semula untuk pembetulan: {$event->name}".($reason ? ". Sebab: {$reason}" : ''),
                'action_url' => route('events.performances', $event, false),
                'event_name' => $event->name,
                'organization_id' => $event->organization_id,
            ]);
        });
    }

    /**
     * A match was added, or its time or venue changed.
     */
    public function matchScheduled(Fixture $fixture, ?User $actor, bool $created): void
    {
        $this->safely(function () use ($fixture, $actor, $created) {
            $fixture->loadMissing(['event.sport', 'homeParticipant:id,name', 'awayParticipant:id,name']);
            if (! $fixture->event) {
                return;
            }

            $when = $fixture->scheduled_at?->timezone(config('app.timezone'))->format('d/m/Y H:i');
            $where = $fixture->venue ? ' @ '.$fixture->venue : '';
            $label = $this->matchLabel($fixture);
            $detail = $when ? " ({$when}{$where})" : ($where ? " ({$fixture->venue})" : '');

            $this->send($this->adminSport($fixture->event->sport_id, $actor), [
                'type' => 'schedule_changed',
                'message' => ($created ? 'New match scheduled: ' : 'Match schedule changed: ').$label.$detail,
                'message_ms' => ($created ? 'Perlawanan baharu dijadualkan: ' : 'Jadual perlawanan berubah: ').$label.$detail,
                'action_url' => route('matches.index', ['event_id' => $fixture->event_id], false),
                'match_id' => $fixture->id,
                'event_name' => $fixture->event->name,
                'sport_name' => $fixture->event->sport?->name,
                'organization_id' => $fixture->organization_id,
            ]);
        });
    }

    /**
     * Fixtures were generated for an event (group stage or knockout).
     */
    public function fixturesGenerated(Event $event, ?User $actor, int $count): void
    {
        $this->safely(function () use ($event, $actor, $count) {
            if ($count < 1) {
                return;
            }

            $this->send($this->adminSport($event->sport_id, $actor), [
                'type' => 'schedule_changed',
                'message' => "{$count} ".($count === 1 ? 'match' : 'matches')." added to the schedule: {$event->name}",
                'message_ms' => "{$count} perlawanan ditambah ke jadual: {$event->name}",
                'action_url' => route('matches.index', ['event_id' => $event->id], false),
                'event_name' => $event->name,
                'organization_id' => $event->organization_id,
            ]);
        });
    }

    /**
     * Active technical-sport users of the organization, except the actor.
     *
     * @return Collection<int, User>
     */
    public function technicalSport(?string $organizationId, ?User $actor = null): Collection
    {
        if (! $organizationId) {
            return collect();
        }

        return $this->activeStaff('technical-sport', $actor)
            ->where('organization_id', $organizationId)
            ->get();
    }

    /**
     * Active admin-sport users assigned to the sport, except the actor.
     *
     * @return Collection<int, User>
     */
    public function adminSport(?string $sportId, ?User $actor = null): Collection
    {
        if (! $sportId) {
            return collect();
        }

        return $this->activeStaff('admin-sport', $actor)
            ->whereHas('sports', fn (Builder $query) => $query->whereKey($sportId))
            ->get();
    }

    private function activeStaff(string $role, ?User $actor): Builder
    {
        return User::query()
            ->role($role)
            ->where('is_active', true)
            ->when($actor, fn (Builder $query) => $query->where('uuid', '!=', $actor->uuid));
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function send(Collection $users, array $payload): void
    {
        $notification = new SportDeskNotification($payload);

        foreach ($users as $user) {
            $user->notify($notification);
        }
    }

    private function fixtureOf(Result $result): ?Fixture
    {
        return $result->match()
            ->with(['event.sport', 'homeParticipant:id,name', 'awayParticipant:id,name'])
            ->first();
    }

    private function matchLabel(Fixture $fixture): string
    {
        $code = $fixture->match_code ?: ($fixture->match_number ? '#'.$fixture->match_number : null);
        $teams = trim(($fixture->homeParticipant?->name ?? 'TBD').' vs '.($fixture->awayParticipant?->name ?? 'TBD'));

        return trim(($fixture->event?->name ?? '').($code ? " ({$code})" : '')).' — '.$teams;
    }

    private function score(Result $result): string
    {
        return $result->score_home !== null || $result->score_away !== null
            ? " ({$result->score_home} - {$result->score_away})"
            : '';
    }

    private function safely(\Closure $send): void
    {
        try {
            $send();
        } catch (\Throwable $exception) {
            Log::warning('Sport staff notification failed.', ['exception' => $exception]);
        }
    }
}
