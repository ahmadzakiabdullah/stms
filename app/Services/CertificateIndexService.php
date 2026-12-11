<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Event;
use App\Models\Session;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Builds the certificate pages: the event list of a session, and the
 * certificates of one event, cut down to what the signed-in user may see.
 */
class CertificateIndexService
{
    public function __construct(private readonly CertificateService $certificates) {}

    /**
     * @param  array{session_id?: string}  $filters
     */
    public function index(User $user, array $filters): array
    {
        $sessions = Session::query()
            ->when($user->organization_id, fn ($query) => $query->where('organization_id', $user->organization_id))
            ->orderByDesc('start_date')
            ->get(['id', 'organization_id', 'name', 'slug', 'start_date', 'is_active']);

        $session = $sessions->firstWhere('id', $filters['session_id'] ?? null)
            ?? $sessions->firstWhere('is_active', true)
            ?? $sessions->first();

        $facultyId = $this->facultyScope($user);
        $events = $session ? $this->events($session, $user, $facultyId) : [];
        $canManageTemplate = Gate::forUser($user)->allows('manage-certificate-template');

        return [
            'sessions' => $sessions->map(fn (Session $item) => ['id' => $item->id, 'name' => $item->name])->values(),
            'filters' => ['session_id' => $session?->id ?? ''],
            'isFaculty' => $facultyId !== null,
            'canManageTemplate' => $canManageTemplate,
            'template' => $session && $canManageTemplate ? $this->templatePayload($session) : null,
            'events' => $events,
            'faculties' => $session && ($canManageTemplate || $facultyId !== null) ? $this->faculties($session, $facultyId) : [],
            'maxPerPdf' => (int) config('certificates.max_per_pdf', 100),
        ];
    }

    /**
     * Certificates of one event, valid ones first.
     */
    public function event(User $user, Event $event): array
    {
        $canIssue = Gate::forUser($user)->allows('issue-certificates', $event);
        $facultyId = $canIssue ? null : $this->facultyScope($user);

        $rows = Certificate::query()
            ->where('event_id', $event->id)
            ->when($facultyId, fn ($query) => $query->where('participant_id', $facultyId))
            ->orderByRaw('CASE WHEN revoked_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('faculty_name')
            ->orderBy('recipient_name')
            ->orderBy('type')
            ->get()
            ->map(fn (Certificate $certificate) => [
                'id' => $certificate->id,
                'serial_no' => $certificate->serial_no,
                'type' => $certificate->type,
                'rank_label' => $this->certificates->rankLabel($certificate->rank, app()->getLocale()),
                'recipient_name' => $certificate->recipient_name,
                'recipient_matrix_no' => $certificate->recipient_matrix_no,
                'role_label' => $this->certificates->roleLabel($certificate->recipient_role, app()->getLocale()),
                'faculty_name' => $certificate->faculty_name,
                'faculty_name_ms' => $certificate->faculty_name_ms,
                'issued_at' => $certificate->issued_at->toIso8601String(),
                'revoked_at' => $certificate->revoked_at?->toIso8601String(),
                'revoked_reason' => $certificate->revoked_reason,
                'verification_code' => $certificate->verification_code,
            ])->values();

        return [
            'event' => $this->eventSummary($event),
            'canIssue' => $canIssue,
            'certificates' => $rows,
            'maxPerPdf' => (int) config('certificates.max_per_pdf', 100),
        ];
    }

    /**
     * The faculty a faculty representative is limited to, or null for staff.
     */
    public function facultyScope(User $user): ?string
    {
        if ($user->hasAnyRole(['super-admin', 'org-admin', 'technical-sport', 'admin-sport'])) {
            return null;
        }

        return $user->hasRole('faculty-representative') ? $user->participant_id : null;
    }

    /**
     * Faculties holding valid certificates in a session, for the whole-faculty
     * download. A faculty representative only gets its own row.
     *
     * @return list<array{id: string, name: string, name_ms: ?string, count: int}>
     */
    private function faculties(Session $session, ?string $facultyId): array
    {
        return Certificate::query()
            ->where('session_id', $session->id)
            ->valid()
            ->when($facultyId, fn ($query) => $query->where('participant_id', $facultyId))
            ->selectRaw('participant_id, MAX(faculty_name) as faculty_name, MAX(faculty_name_ms) as faculty_name_ms, COUNT(*) as total')
            ->groupBy('participant_id')
            ->orderBy('faculty_name')
            ->toBase()
            ->get()
            ->map(fn (object $row) => [
                'id' => $row->participant_id,
                'name' => $row->faculty_name,
                'name_ms' => $row->faculty_name_ms,
                'count' => (int) $row->total,
            ])
            ->values()
            ->all();
    }

    private function events(Session $session, User $user, ?string $facultyId): array
    {
        $events = Event::query()
            ->whereIn('tournament_id', $session->tournaments()->pluck('id'))
            ->where('is_active', true)
            ->with(['sport:id,name,name_ms', 'sportCategory:id,name,name_ms'])
            ->orderBy('name')
            ->get()
            ->filter(fn (Event $event) => $facultyId !== null || Gate::forUser($user)->allows('issue-certificates', $event))
            ->sortBy(fn (Event $event) => [$event->sport?->name ?? '', $event->name])
            ->values();

        $counts = $this->counts($events->pluck('id'), $facultyId);

        return $events
            ->map(function (Event $event) use ($counts, $facultyId): ?array {
                $count = $counts->get($event->id, ['participation' => 0, 'achievement' => 0, 'revoked' => 0]);
                if ($facultyId !== null && $count['participation'] + $count['achievement'] === 0) {
                    return null;
                }

                return [
                    ...$this->eventSummary($event),
                    'counts' => $count,
                    'readiness' => $facultyId === null ? $this->certificates->readiness($event) : null,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, string>  $eventIds
     * @return Collection<string, array{participation: int, achievement: int, revoked: int}>
     */
    private function counts(Collection $eventIds, ?string $facultyId): Collection
    {
        return Certificate::query()
            ->whereIn('event_id', $eventIds)
            ->when($facultyId, fn ($query) => $query->where('participant_id', $facultyId))
            ->get(['event_id', 'type', 'revoked_at'])
            ->groupBy('event_id')
            ->map(fn (Collection $rows) => [
                'participation' => $rows->where('type', Certificate::TYPE_PARTICIPATION)->whereNull('revoked_at')->count(),
                'achievement' => $rows->where('type', Certificate::TYPE_ACHIEVEMENT)->whereNull('revoked_at')->count(),
                'revoked' => $rows->whereNotNull('revoked_at')->count(),
            ]);
    }

    private function eventSummary(Event $event): array
    {
        $event->loadMissing(['sport:id,name,name_ms', 'sportCategory:id,name,name_ms']);

        return [
            'id' => $event->id,
            'name' => $event->name,
            'name_ms' => $event->name_ms,
            'sport' => $event->sport?->name,
            'sport_ms' => $event->sport?->name_ms,
            'category' => $event->sportCategory?->name,
            'category_ms' => $event->sportCategory?->name_ms,
        ];
    }

    private function templatePayload(Session $session): array
    {
        $template = $this->certificates->templateFor($session);

        return [
            'serial_prefix' => $template->serial_prefix,
            'achievement_ranks' => $template->achievementRanks(),
            'signatory_name' => $template->signatory_name,
            'signatory_title' => $template->signatory_title,
            'has_background' => $template->background_path !== null,
            'has_signature' => $template->signature_path !== null,
            'public_lookup_enabled' => $template->public_lookup_enabled,
            'available_ranks' => array_map('intval', array_keys(config('certificates.rank_labels', []))),
        ];
    }
}
