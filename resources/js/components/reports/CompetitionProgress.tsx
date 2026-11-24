import { formatNumber } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Activity, ClipboardCheck, ListChecks, Trophy, Users } from 'lucide-react';

import { Delta, FixtureStatusBar, ReportCard } from './ReportPrimitives';
import { completionRate, FIXTURE_STATUS_STYLES, type FixtureStatus, type GovernanceSummary, type ReportStats, type Translate } from './types';

export function FixtureProgressCard({ stats, t, locale }: { stats: ReportStats; t: Translate; locale: string }) {
    const counts: Record<FixtureStatus, number> = {
        scheduled: stats.scheduled_fixtures,
        in_progress: stats.in_progress_fixtures,
        completed: stats.completed_fixtures,
        cancelled: stats.cancelled_fixtures,
    };
    const rate = completionRate(stats.completed_fixtures, stats.total_fixtures, stats.cancelled_fixtures);
    const playable = stats.total_fixtures - stats.cancelled_fixtures;
    const totals = [
        { label: 'Results Recorded', value: stats.total_results, icon: ClipboardCheck },
        { label: 'Participants', value: stats.total_participants, icon: Users },
        { label: 'Registrations', value: stats.total_registrations, icon: ListChecks },
        { label: 'Tournaments', value: stats.total_tournaments, icon: Trophy },
    ];

    return (
        <ReportCard id="progress" title={t('Competition progress')} description={t('Fixtures across every tournament in your organization.')} icon={Trophy} className="xl:col-span-2">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-4xl font-semibold tracking-tight tabular-nums">{rate}%</p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {formatNumber(stats.completed_fixtures, locale)} {t('of')} {formatNumber(playable, locale)} {t('playable fixtures completed')}
                    </p>
                </div>
                <div className="sm:text-right">
                    <p className="text-2xl font-semibold tabular-nums">{formatNumber(stats.total_fixtures, locale)}</p>
                    <p className="text-sm text-muted-foreground">{t('Total Fixtures')}</p>
                </div>
            </div>

            <FixtureStatusBar counts={counts} total={stats.total_fixtures} t={t} className="mt-4 h-3" />

            <dl className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                {FIXTURE_STATUS_STYLES.map(({ status, label, dot }) => (
                    <div key={status} className="rounded-lg border bg-muted/30 px-3 py-2.5">
                        <dt className="flex items-center gap-2 text-xs font-medium text-muted-foreground">
                            <span aria-hidden="true" className={cn('size-2 rounded-full', dot)} />
                            {t(label)}
                        </dt>
                        <dd className="mt-1 text-xl font-semibold tabular-nums">{formatNumber(counts[status], locale)}</dd>
                    </div>
                ))}
            </dl>

            <dl className="mt-5 grid grid-cols-2 gap-x-4 sm:grid-cols-4 gap-y-3 border-t pt-4">
                {totals.map(({ label, value, icon: Icon }) => (
                    <div key={label}>
                        <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <Icon className="size-3.5" aria-hidden="true" />
                            {t(label)}
                        </dt>
                        <dd className="text-lg font-semibold tabular-nums">{formatNumber(value, locale)}</dd>
                    </div>
                ))}
            </dl>
        </ReportCard>
    );
}

export function ActivityCard({ comparison, t, locale }: {
    comparison: GovernanceSummary['comparison'];
    t: Translate;
    locale: string;
}) {
    const trends = [
        { label: 'Completed fixtures', current: comparison.fixtures_completed_current, previous: comparison.fixtures_completed_previous, delta: comparison.completion_delta },
        { label: 'Recorded results', current: comparison.results_recorded_current, previous: comparison.results_recorded_previous, delta: comparison.results_delta },
    ];

    return (
        <ReportCard id="activity" title={t('Activity')} description={t('Last 7 days compared with the 7 days before.')} icon={Activity} contentClassName="flex-1">
            <ul className="grid h-full gap-3 sm:grid-cols-2 xl:grid-cols-1">
                {trends.map((trend) => (
                    <li key={trend.label} className="flex flex-col justify-center rounded-lg border px-4 py-3">
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-sm font-medium">{t(trend.label)}</span>
                            <Delta value={trend.delta} locale={locale} t={t} />
                        </div>
                        <p className="mt-1 text-3xl font-semibold tabular-nums">
                            {formatNumber(trend.current, locale)}
                            <span className="ml-2 text-xs font-normal text-muted-foreground">
                                {formatNumber(trend.previous, locale)} {t('previous')}
                            </span>
                        </p>
                    </li>
                ))}
            </ul>

        </ReportCard>
    );
}
