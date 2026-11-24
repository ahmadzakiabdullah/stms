export type FixtureStatus = 'scheduled' | 'in_progress' | 'completed' | 'cancelled';

export interface ReportStats {
    total_fixtures: number;
    scheduled_fixtures: number;
    in_progress_fixtures: number;
    completed_fixtures: number;
    cancelled_fixtures: number;
    total_results: number;
    total_participants: number;
    total_registrations: number;
    total_tournaments: number;
}

export interface TournamentBreakdownRow extends Record<FixtureStatus, number> {
    id: string;
    name: string | null;
    session: string | null;
    total: number;
}

export interface RecentResult {
    id: string;
    home: string | null;
    home_ms: string | null;
    away: string | null;
    away_ms: string | null;
    score_home: number | null;
    score_away: number | null;
    event: string | null;
    tournament: string | null;
    created_at: string | null;
}

export interface OperationsSummary {
    status: string;
    queue: { pending: number; failed: number; status: string };
    data_freshness: { last_match_update: string | null; last_result_update: string | null };
    active_sessions: { domain: number; application: number | null };
    incident_signal: string;
}

export type Severity = 'ok' | 'warning' | 'error';

export interface DataQualityCheck {
    key: string;
    label: string;
    count: number;
    severity: Severity;
    description: string;
}

export interface DataQualitySummary {
    status: string;
    total_issues: number;
    checks: DataQualityCheck[];
}

export interface GovernanceSummary {
    comparison: {
        window_days: number;
        fixtures_completed_current: number;
        fixtures_completed_previous: number;
        results_recorded_current: number;
        results_recorded_previous: number;
        completion_delta: number;
        results_delta: number;
    };
    exports: {
        window_days: number;
        total: number;
        completed: number;
        failed: number;
        running: number;
        last_export_at: string | null;
        policy: string;
    };
    retention: {
        backup_retention_days: number;
        transfer_retention_days: number;
        archive_owner: string;
        policy: string;
    };
    ownership: { area: string; owner: string; access: string }[];
}

export interface ReportMeta {
    status: 'ok' | 'degraded' | 'unavailable';
    issues: string[];
    generated_at: string | null;
}

export interface ReportsPageProps {
    stats: ReportStats;
    recentResults: RecentResult[];
    fixturesByTournament: TournamentBreakdownRow[];
    operations: OperationsSummary;
    dataQuality: DataQualitySummary;
    governance: GovernanceSummary;
    reportMeta: ReportMeta;
}

export type Translate = (key: string) => string;

/** Display order and colour of each fixture status, shared by every progress bar. */
export const FIXTURE_STATUS_STYLES: { status: FixtureStatus; label: string; bar: string; dot: string }[] = [
    { status: 'completed', label: 'Completed', bar: 'bg-emerald-500', dot: 'bg-emerald-500' },
    { status: 'in_progress', label: 'In Progress', bar: 'bg-blue-500', dot: 'bg-blue-500' },
    { status: 'scheduled', label: 'Scheduled', bar: 'bg-amber-400', dot: 'bg-amber-400' },
    { status: 'cancelled', label: 'Cancelled', bar: 'bg-slate-300', dot: 'bg-slate-300' },
];

/** Completion rate over fixtures that can still be played (cancelled fixtures are excluded). */
export function completionRate(completed: number, total: number, cancelled: number): number {
    const playable = total - cancelled;
    return playable > 0 ? Math.round((completed / playable) * 100) : 0;
}
