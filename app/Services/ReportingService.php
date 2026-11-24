<?php

namespace App\Services;

use App\Models\DataTransfer;
use App\Models\Fixture;
use App\Models\Organization;
use App\Models\Result;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Builds the tenant-scoped payload for the Reports & Analytics page.
 *
 * Each block degrades independently: a failing query is logged, replaced by
 * an empty value and reported through reportMeta.issues so the page still
 * renders.
 */
class ReportingService
{
    /** Match statuses accepted by the matches.status column. */
    public const FIXTURE_STATUSES = ['scheduled', 'in_progress', 'completed', 'cancelled'];

    public const COMPARISON_WINDOW_DAYS = 7;

    public const EXPORT_WINDOW_DAYS = 30;

    public const RECENT_RESULTS_LIMIT = 10;

    public function __construct(
        private readonly DataQualityService $dataQuality,
        private readonly SystemHealthService $health,
    ) {}

    /**
     * @param  array<string, mixed>  $logContext  request metadata added to fallback warnings
     */
    public function build(Organization $organization, array $logContext = []): array
    {
        $issues = [];
        $logContext = [...$logContext, 'organization_id' => $organization->id];

        $stats = $this->attempt('summary_counts', $issues, $logContext, fn () => $this->stats($organization->id), $this->emptyStats());
        $recentResults = $this->attempt('recent_results', $issues, $logContext, fn () => $this->recentResults($organization->id), []);
        $fixturesByTournament = $this->attempt('tournament_breakdown', $issues, $logContext, fn () => $this->fixturesByTournament($organization->id), []);

        return [
            'stats' => $stats,
            'recentResults' => $recentResults,
            'fixturesByTournament' => $fixturesByTournament,
            'operations' => $this->operationsSummary($organization->id),
            'dataQuality' => $this->dataQuality->summary($organization),
            'governance' => $this->governanceSummary($organization->id),
            'reportMeta' => [
                'status' => $issues === [] ? 'ok' : 'degraded',
                'issues' => $issues,
                'generated_at' => now()->toIso8601String(),
            ],
        ];
    }

    /** Payload for users without an organization context. */
    public function empty(): array
    {
        return [
            'stats' => $this->emptyStats(),
            'recentResults' => [],
            'fixturesByTournament' => [],
            'operations' => [
                'status' => 'ok',
                'queue' => ['pending' => 0, 'failed' => 0, 'status' => 'ok'],
                'data_freshness' => ['last_match_update' => null, 'last_result_update' => null],
                'active_sessions' => ['domain' => 0, 'application' => null],
                'incident_signal' => 'no_organization_context',
            ],
            'dataQuality' => ['status' => 'ok', 'total_issues' => 0, 'checks' => []],
            'governance' => $this->emptyGovernance(),
            'reportMeta' => [
                'status' => 'unavailable',
                'issues' => ['organization_context'],
                'generated_at' => now()->toIso8601String(),
            ],
        ];
    }

    private function emptyStats(): array
    {
        return [
            'total_fixtures' => 0,
            'scheduled_fixtures' => 0,
            'in_progress_fixtures' => 0,
            'completed_fixtures' => 0,
            'cancelled_fixtures' => 0,
            'total_results' => 0,
            'total_participants' => 0,
            'total_registrations' => 0,
            'total_tournaments' => 0,
        ];
    }

    private function stats(string $organizationId): array
    {
        $fixtures = DB::table('matches')
            ->select('status', DB::raw('COUNT(*) as aggregate'))
            ->where('organization_id', $organizationId)
            ->whereNull('deleted_at')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $domain = DB::selectOne(
            'select
                (select count(*) from results where organization_id = ? and deleted_at is null) as total_results,
                (select count(*) from participants where organization_id = ? and deleted_at is null) as total_participants,
                (select count(*) from registrations where organization_id = ? and deleted_at is null) as total_registrations,
                (select count(*) from tournaments where organization_id = ? and deleted_at is null) as total_tournaments',
            array_fill(0, 4, $organizationId)
        );

        return [
            'total_fixtures' => (int) $fixtures->sum(),
            'scheduled_fixtures' => (int) ($fixtures['scheduled'] ?? 0),
            'in_progress_fixtures' => (int) ($fixtures['in_progress'] ?? 0),
            'completed_fixtures' => (int) ($fixtures['completed'] ?? 0),
            'cancelled_fixtures' => (int) ($fixtures['cancelled'] ?? 0),
            'total_results' => (int) ($domain->total_results ?? 0),
            'total_participants' => (int) ($domain->total_participants ?? 0),
            'total_registrations' => (int) ($domain->total_registrations ?? 0),
            'total_tournaments' => (int) ($domain->total_tournaments ?? 0),
        ];
    }

    private function recentResults(string $organizationId): array
    {
        return Result::query()
            ->where('organization_id', $organizationId)
            ->with(['match.homeParticipant', 'match.awayParticipant', 'match.event.tournament'])
            ->orderByDesc('created_at')
            ->limit(self::RECENT_RESULTS_LIMIT)
            ->get()
            ->map(function (Result $result) {
                $match = $result->match;
                $home = $match?->homeParticipant;
                $away = $match?->awayParticipant;

                return [
                    'id' => $result->id,
                    'home' => $home?->name,
                    'home_ms' => $home?->name_ms ?: $home?->name,
                    'away' => $away?->name,
                    'away_ms' => $away?->name_ms ?: $away?->name,
                    'score_home' => $result->score_home,
                    'score_away' => $result->score_away,
                    'event' => $match?->event?->name,
                    'tournament' => $match?->event?->tournament?->name,
                    'created_at' => $result->created_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * One row per tournament (keyed by id, so tournaments that share a name in
     * different sessions stay separate), sorted by name.
     */
    private function fixturesByTournament(string $organizationId): array
    {
        $rows = Fixture::query()
            ->where('organization_id', $organizationId)
            ->selectRaw('event_id, status, count(*) as aggregate')
            ->with(['event.tournament.session'])
            ->groupBy('event_id', 'status')
            ->get();

        return $rows
            ->groupBy(fn (Fixture $row) => $row->event?->tournament?->id ?? 'unassigned')
            ->map(function ($group, string $key) {
                $tournament = $group->first()->event?->tournament;
                $counts = array_fill_keys(self::FIXTURE_STATUSES, 0);

                foreach ($group as $row) {
                    if (array_key_exists($row->status, $counts)) {
                        $counts[$row->status] += (int) $row->aggregate;
                    }
                }

                return [
                    'id' => $key,
                    'name' => $tournament?->name,
                    'session' => $tournament?->session?->name,
                    ...$counts,
                    'total' => (int) $group->sum('aggregate'),
                ];
            })
            ->sortBy(fn (array $row) => mb_strtolower($row['name'] ?? "\u{FFFF}"))
            ->values()
            ->all();
    }

    private function operationsSummary(string $organizationId): array
    {
        $health = $this->health->check();
        $queue = $health['components']['queue'] ?? ['pending' => 0, 'failed' => 0, 'status' => 'ok'];
        $freshness = DB::selectOne(
            'select
                (select max(updated_at) from matches where organization_id = ? and deleted_at is null) as last_match_update,
                (select max(updated_at) from results where organization_id = ? and deleted_at is null) as last_result_update',
            [$organizationId, $organizationId]
        );

        $applicationSessions = Schema::hasTable('sessions')
            ? DB::table('sessions')->count()
            : null;
        $domainSessions = DB::table('event_sessions')
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->count();
        $status = $health['status'] ?? 'degraded';

        return [
            'status' => $status,
            'queue' => [
                'pending' => (int) ($queue['pending'] ?? 0),
                'failed' => (int) ($queue['failed'] ?? 0),
                'status' => $queue['status'] ?? 'ok',
            ],
            'data_freshness' => [
                'last_match_update' => $this->isoTimestamp($freshness->last_match_update ?? null),
                'last_result_update' => $this->isoTimestamp($freshness->last_result_update ?? null),
            ],
            'active_sessions' => [
                'domain' => (int) $domainSessions,
                'application' => $applicationSessions === null ? null : (int) $applicationSessions,
            ],
            'incident_signal' => $status === 'ok' ? 'healthy' : 'degraded',
        ];
    }

    private function emptyGovernance(): array
    {
        return [
            'comparison' => [
                'window_days' => self::COMPARISON_WINDOW_DAYS,
                'fixtures_completed_current' => 0,
                'fixtures_completed_previous' => 0,
                'results_recorded_current' => 0,
                'results_recorded_previous' => 0,
                'completion_delta' => 0,
                'results_delta' => 0,
            ],
            'exports' => [
                'window_days' => self::EXPORT_WINDOW_DAYS,
                'total' => 0,
                'completed' => 0,
                'failed' => 0,
                'running' => 0,
                'last_export_at' => null,
                'policy' => 'Exports are tenant-scoped, permission-gated and requester-only for queued downloads.',
            ],
            'retention' => [
                'backup_retention_days' => (int) config('app.backup.retention_days', 14),
                'transfer_retention_days' => 30,
                'archive_owner' => 'Organization administrator',
                'policy' => 'Keep operational exports only while needed for competition administration, then archive official records and remove working files.',
            ],
            'ownership' => [
                ['area' => 'Competition records', 'owner' => 'Tournament manager', 'access' => 'Create/update fixtures, results and draw operations within tenant scope.'],
                ['area' => 'Participant data', 'owner' => 'Organization administrator', 'access' => 'Manage participant records, registrations and imports for the organization.'],
                ['area' => 'Exports and reports', 'owner' => 'Report/export role holders', 'access' => 'Export permission required; queued files are requester-only.'],
                ['area' => 'Audit and retention', 'owner' => 'System administrator', 'access' => 'Review activity logs, retention evidence and operational backups.'],
            ],
        ];
    }

    private function governanceSummary(string $organizationId): array
    {
        $now = now();
        $currentStart = $now->copy()->subDays(self::COMPARISON_WINDOW_DAYS);
        $previousStart = $now->copy()->subDays(self::COMPARISON_WINDOW_DAYS * 2);

        $completed = fn ($from, $to) => Fixture::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'completed')
            ->whereBetween('updated_at', [$from, $to])
            ->count();
        $recorded = fn ($from, $to) => Result::query()
            ->where('organization_id', $organizationId)
            ->whereBetween('created_at', [$from, $to])
            ->count();

        $completedCurrent = $completed($currentStart, $now);
        $completedPrevious = $completed($previousStart, $currentStart);
        $resultsCurrent = $recorded($currentStart, $now);
        $resultsPrevious = $recorded($previousStart, $currentStart);

        $exports = DataTransfer::query()
            ->where('organization_id', $organizationId)
            ->whereIn('type', [
                DataTransfer::TYPE_EXPORT_FIXTURES,
                DataTransfer::TYPE_EXPORT_RESULTS,
                DataTransfer::TYPE_EXPORT_RANKINGS,
                DataTransfer::TYPE_EXPORT_MEDALS,
            ])
            ->where('created_at', '>=', $now->copy()->subDays(self::EXPORT_WINDOW_DAYS));
        $byStatus = (clone $exports)
            ->select('status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $countOf = fn (array $statuses) => (int) collect($statuses)->sum(fn ($status) => $byStatus[$status] ?? 0);
        $lastExportAt = (clone $exports)->max('created_at');

        return array_replace_recursive($this->emptyGovernance(), [
            'comparison' => [
                'fixtures_completed_current' => $completedCurrent,
                'fixtures_completed_previous' => $completedPrevious,
                'results_recorded_current' => $resultsCurrent,
                'results_recorded_previous' => $resultsPrevious,
                'completion_delta' => $completedCurrent - $completedPrevious,
                'results_delta' => $resultsCurrent - $resultsPrevious,
            ],
            'exports' => [
                'total' => (int) $byStatus->sum(),
                'completed' => $countOf([DataTransfer::STATUS_COMPLETED, DataTransfer::STATUS_COMPLETED_WITH_ERRORS]),
                'failed' => $countOf([DataTransfer::STATUS_FAILED]),
                'running' => $countOf([DataTransfer::STATUS_PENDING, DataTransfer::STATUS_RUNNING]),
                'last_export_at' => $this->isoTimestamp($lastExportAt),
            ],
        ]);
    }

    /**
     * Raw aggregate timestamps (MAX(updated_at)) come back as zone-less strings
     * in the app timezone; send ISO-8601 with an offset so browsers do not
     * read them as local time.
     */
    private function isoTimestamp(mixed $value): ?string
    {
        return $value ? Carbon::parse($value, config('app.timezone'))->toIso8601String() : null;
    }

    /**
     * @template T
     *
     * @param  list<string>  $issues
     * @param  callable(): T  $callback
     * @param  T  $fallback
     * @return T
     */
    private function attempt(string $issue, array &$issues, array $logContext, callable $callback, mixed $fallback): mixed
    {
        try {
            return $callback();
        } catch (\Throwable $e) {
            $issues[] = $issue;
            Log::warning("Report fallback activated: {$issue}.", [...$logContext, 'exception' => $e]);

            return $fallback;
        }
    }
}
