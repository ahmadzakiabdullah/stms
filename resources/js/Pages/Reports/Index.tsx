import { PageHeader } from '@/components/PageHeader';
import { ActivityCard, FixtureProgressCard } from '@/components/reports/CompetitionProgress';
import { ExportJobStatus, ExportMenu, useQueuedExport } from '@/components/reports/ExportCenter';
import { GovernanceCard } from '@/components/reports/Governance';
import { RecentResults } from '@/components/reports/RecentResults';
import { StatusPill } from '@/components/reports/ReportPrimitives';
import { DataQualityCard, SystemHealthCard } from '@/components/reports/SystemStatus';
import { TournamentBreakdown } from '@/components/reports/TournamentBreakdown';
import { completionRate, type ReportsPageProps, type Severity } from '@/components/reports/types';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { formatDateTime, formatNumber, useI18n } from '@/lib/i18n';
import { Head, router } from '@inertiajs/react';
import { AlertTriangle, RefreshCw } from 'lucide-react';
import { useState } from 'react';

const RELOADABLE_PROPS = ['stats', 'fixturesByTournament', 'recentResults', 'operations', 'dataQuality', 'governance', 'reportMeta'];

export default function ReportsIndex({ stats, recentResults, fixturesByTournament, operations, dataQuality, governance, reportMeta }: ReportsPageProps) {
    const { locale, t } = useI18n();
    const [refreshing, setRefreshing] = useState(false);
    const exportJob = useQueuedExport(t);

    const refresh = () => {
        setRefreshing(true);
        router.reload({ only: RELOADABLE_PROPS, preserveScroll: true, onFinish: () => setRefreshing(false) });
    };

    const rate = completionRate(stats.completed_fixtures, stats.total_fixtures, stats.cancelled_fixtures);
    const overview: { href: string; label: string; value: string; severity: Severity; status: string }[] = [
        {
            href: '#progress',
            label: t('Competition progress'),
            value: `${rate}%`,
            severity: 'ok',
            status: `${formatNumber(stats.in_progress_fixtures, locale)} ${t('live now')}`,
        },
        {
            href: '#system-health',
            label: t('System health'),
            value: operations.status === 'ok' ? t('Healthy') : t('Attention'),
            severity: operations.status === 'ok' ? 'ok' : 'warning',
            status: operations.queue.failed > 0 ? `${formatNumber(operations.queue.failed, locale)} ${t('failed jobs')}` : t('No failed jobs'),
        },
        {
            href: '#data-quality',
            label: t('Data Quality'),
            value: dataQuality.total_issues === 0 ? t('Clean') : formatNumber(dataQuality.total_issues, locale),
            severity: dataQuality.total_issues === 0 ? 'ok' : 'warning',
            status: dataQuality.total_issues === 0 ? t('All checks passed') : t('issues to review'),
        },
        {
            href: '#governance',
            label: t('30-day exports'),
            value: formatNumber(governance.exports.total, locale),
            severity: governance.exports.failed > 0 ? 'error' : 'ok',
            status: governance.exports.failed > 0 ? `${formatNumber(governance.exports.failed, locale)} ${t('failed exports')}` : t('No failed exports'),
        },
    ];

    return (
        <AuthenticatedLayout
            header={(
                <PageHeader
                    title={t('Reports & Analytics')}
                    description={t('Competition progress, system health and exports for your organization.')}
                    actions={(
                        <>
                            {reportMeta.generated_at && (
                                <span className="text-xs text-muted-foreground">
                                    {t('Updated')} {formatDateTime(reportMeta.generated_at, locale)}
                                </span>
                            )}
                            <Button variant="outline" onClick={refresh} disabled={refreshing}>
                                <RefreshCw className={refreshing ? 'size-4 animate-spin' : 'size-4'} aria-hidden="true" />
                                {t(refreshing ? 'Refreshing' : 'Refresh')}
                            </Button>
                            <ExportMenu queueing={exportJob.queueing} onQueue={exportJob.queue} t={t} />
                        </>
                    )}
                />
            )}
        >
            <Head title={t('Reports')} />

            <div className="space-y-6">
                {reportMeta.status !== 'ok' && (
                    <Alert className="border-amber-200 bg-amber-50 text-amber-900">
                        <AlertTriangle className="text-amber-700" aria-hidden="true" />
                        <AlertTitle>{t('Some report data may be incomplete. Please review the warning details or try again.')}</AlertTitle>
                        {reportMeta.issues.length > 0 && (
                            <AlertDescription>
                                <ul className="mt-1 list-disc space-y-0.5 pl-4">
                                    {reportMeta.issues.map((issue) => <li key={issue}>{t(`report_issue_${issue}`)}</li>)}
                                </ul>
                            </AlertDescription>
                        )}
                    </Alert>
                )}

                <ExportJobStatus job={exportJob.job} error={exportJob.error} onDismiss={exportJob.dismiss} t={t} locale={locale} />

                <nav aria-label={t('Report overview')} className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {overview.map((item) => (
                        <a
                            key={item.href}
                            href={item.href}
                            className="rounded-xl bg-card p-4 ring-1 ring-foreground/10 transition hover:ring-foreground/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <p className="text-xs font-medium text-muted-foreground">{item.label}</p>
                            <p className="mt-1 text-2xl font-semibold tabular-nums">{item.value}</p>
                            <StatusPill severity={item.severity} className="mt-2 whitespace-normal">{item.status}</StatusPill>
                        </a>
                    ))}
                </nav>

                <div className="grid gap-6 xl:grid-cols-3">
                    <FixtureProgressCard stats={stats} t={t} locale={locale} />
                    <ActivityCard comparison={governance.comparison} t={t} locale={locale} />
                </div>

                <TournamentBreakdown rows={fixturesByTournament} t={t} locale={locale} />

                <div className="grid gap-6 xl:grid-cols-5">
                    <div className="xl:col-span-3">
                        <RecentResults results={recentResults} t={t} locale={locale} />
                    </div>
                    <div className="space-y-6 xl:col-span-2">
                        <SystemHealthCard operations={operations} t={t} locale={locale} />
                        <DataQualityCard dataQuality={dataQuality} t={t} locale={locale} />
                    </div>
                </div>

                <GovernanceCard governance={governance} t={t} locale={locale} />
            </div>
        </AuthenticatedLayout>
    );
}
