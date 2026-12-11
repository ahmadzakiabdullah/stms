<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Event;
use App\Models\Fixture;
use App\Models\Session;
use App\Models\SquadMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Issues and revokes certificates for an event once its results are official.
 *
 * Every active squad member of a confirmed entry gets a participation
 * certificate; members of an entry whose final place is one of the template's
 * achievement ranks also get an achievement certificate. Issuing again only
 * adds what is missing, so it is safe to repeat after late squad changes.
 */
class CertificateService
{
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly EventPodiumService $podium) {}

    public function templateFor(Session $session): CertificateTemplate
    {
        return CertificateTemplate::query()->firstOrCreate(
            ['session_id' => $session->id],
            [
                'organization_id' => $session->organization_id,
                'serial_prefix' => $this->defaultPrefix($session),
                'achievement_ranks' => config('certificates.default_achievement_ranks', [1, 2, 3]),
            ],
        );
    }

    /**
     * Whether certificates can be issued: a champion is known, every match
     * that was played has an approved or locked result, and recorded
     * performances are approved.
     *
     * @return array{ready: bool, reason: ?string, pending: int}
     */
    public function readiness(Event $event): array
    {
        if ($event->recordsPerformances() && ! $event->performancesApproved()) {
            return ['ready' => false, 'reason' => 'performances_not_approved', 'pending' => 0];
        }

        $pending = Fixture::query()
            ->where('event_id', $event->id)
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('home_participant_id')
            ->whereNotNull('away_participant_id')
            ->where(function ($query): void {
                $query->where('status', '!=', 'completed')
                    ->orWhereDoesntHave('result', fn ($result) => $result->publiclyVisible());
            })
            ->count();

        if ($pending > 0) {
            return ['ready' => false, 'reason' => 'results_pending', 'pending' => $pending];
        }

        if (! $this->podium->placings($event)->contains('rank', 1)) {
            return ['ready' => false, 'reason' => 'no_final_placings', 'pending' => 0];
        }

        return ['ready' => true, 'reason' => null, 'pending' => 0];
    }

    /**
     * @return int the number of certificates created
     */
    public function issueForEvent(Event $event, User $actor): int
    {
        $readiness = $this->readiness($event);
        if (! $readiness['ready']) {
            throw new \DomainException('Results for this event are not final yet.');
        }

        $event->loadMissing(['tournament.session', 'sport:id,name,name_ms']);
        $session = $event->tournament?->session;
        if (! $session) {
            throw new \DomainException('This event does not belong to a session.');
        }

        $template = $this->templateFor($session);
        $ranks = $this->podium->placings($event)
            ->filter(fn (array $row) => in_array($row['rank'], $template->achievementRanks(), true))
            ->mapWithKeys(fn (array $row) => [$row['participant_id'] => $row['rank']]);

        $members = SquadMember::query()
            ->where('is_active', true)
            ->whereHas('eventParticipant', fn ($query) => $query->where('event_id', $event->id)->where('status', 'confirmed'))
            ->with('eventParticipant.participant:id,name,name_ms')
            ->ordered()
            ->get();

        return DB::transaction(function () use ($event, $session, $template, $ranks, $members, $actor): int {
            // Lock the template row so two admins issuing at once never share a serial number.
            $template = CertificateTemplate::query()->whereKey($template->id)->lockForUpdate()->firstOrFail();
            $existing = Certificate::query()
                ->where('event_id', $event->id)
                ->valid()
                ->get(['squad_member_id', 'type'])
                ->map(fn (Certificate $certificate) => $certificate->squad_member_id.'|'.$certificate->type)
                ->flip();

            $created = 0;
            foreach ($members as $member) {
                $participant = $member->eventParticipant->participant;
                $wanted = [[Certificate::TYPE_PARTICIPATION, null]];
                if ($ranks->has($participant->id)) {
                    $wanted[] = [Certificate::TYPE_ACHIEVEMENT, $ranks->get($participant->id)];
                }

                foreach ($wanted as [$type, $rank]) {
                    if ($existing->has($member->id.'|'.$type)) {
                        continue;
                    }

                    $template->last_sequence++;
                    Certificate::create([
                        'organization_id' => $event->organization_id,
                        'session_id' => $session->id,
                        'event_id' => $event->id,
                        'participant_id' => $participant->id,
                        'squad_member_id' => $member->id,
                        'type' => $type,
                        'rank' => $rank,
                        'serial_no' => $template->serial_prefix.'-'.str_pad((string) $template->last_sequence, 5, '0', STR_PAD_LEFT),
                        'verification_code' => $this->newVerificationCode(),
                        'recipient_name' => $member->name,
                        'recipient_matrix_no' => $member->matrix_no ? $this->normalise($member->matrix_no) : null,
                        'recipient_role' => $member->role,
                        'faculty_name' => $participant->name,
                        'faculty_name_ms' => $participant->name_ms,
                        'event_name' => $event->name,
                        'event_name_ms' => $event->name_ms,
                        'sport_name' => $event->sport?->name,
                        'sport_name_ms' => $event->sport?->name_ms,
                        'session_name' => $session->name,
                        'issued_at' => now(),
                        'issued_by' => $actor->uuid,
                    ]);
                    $created++;
                }
            }

            $template->save();

            return $created;
        });
    }

    /**
     * @return int the number of certificates revoked
     */
    public function revokeForEvent(Event $event, User $actor, string $reason): int
    {
        $count = 0;
        Certificate::query()->where('event_id', $event->id)->valid()->each(function (Certificate $certificate) use ($actor, $reason, &$count): void {
            $this->revoke($certificate, $actor, $reason);
            $count++;
        });

        return $count;
    }

    public function revoke(Certificate $certificate, User $actor, string $reason): void
    {
        if ($certificate->isRevoked()) {
            return;
        }

        $certificate->update([
            'revoked_at' => now(),
            'revoked_reason' => $reason,
            'revoked_by' => $actor->uuid,
        ]);
    }

    public function rankLabel(?int $rank, string $locale = 'ms'): ?string
    {
        return $rank === null ? null : $this->label('certificates.rank_labels.'.$rank, $locale);
    }

    public function roleLabel(?string $role, string $locale = 'ms'): ?string
    {
        return $role === null ? null : $this->label('certificates.role_labels.'.$role, $locale);
    }

    public function title(string $type, string $locale = 'ms'): string
    {
        return $this->label('certificates.titles.'.$type, $locale) ?? $type;
    }

    /** Matrix and IC numbers are compared without spaces, dashes or case. */
    public function normalise(string $value): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value));
    }

    private function label(string $key, string $locale): ?string
    {
        $labels = config($key);
        if (! is_array($labels)) {
            return null;
        }

        return $labels[$locale] ?? $labels['ms'] ?? null;
    }

    private function defaultPrefix(Session $session): string
    {
        $prefix = strtoupper(Str::slug($session->slug ?: $session->name, ''));

        return Str::limit($prefix !== '' ? $prefix : 'CERT', 20, '');
    }

    private function newVerificationCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 12; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (Certificate::withTrashed()->where('verification_code', $code)->exists());

        return $code;
    }
}
