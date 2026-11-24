import { formatDateTime, formatNumber } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { DatabaseZap, ServerCog, ShieldAlert } from 'lucide-react';
import type { ReactNode } from 'react';

import { ReportCard, StatusPill } from './ReportPrimitives';
import type { DataQualitySummary, OperationsSummary, Translate } from './types';

function Row({ label, hint, value, tone = 'default' }: { label: string; hint?: string; value: ReactNode; tone?: 'default' | 'error' }) {
    return (
        <div className="flex items-start justify-between gap-4 py-3 first:pt-0 last:pb-0">
            <div className="min-w-0">
                <p className="text-sm font-medium">{label}</p>
                {hint && <p className="mt-0.5 text-xs text-muted-foreground">{hint}</p>}
            </div>
            <div className={cn('shrink-0 text-right text-sm font-semibold tabular-nums', tone === 'error' && 'text-destructive')}>{value}</div>
        </div>
    );
}

export function SystemHealthCard({ operations, t, locale }: { operations: OperationsSummary; t: Translate; locale: string }) {
    const healthy = operations.status === 'ok';
    const { queue, data_freshness: freshness, active_sessions: sessions } = operations;

    return (
        <ReportCard
            id="system-health"
            title={t('System health')}
            description={t(`incident_${operations.incident_signal}`)}
            icon={ServerCog}
            action={<StatusPill severity={healthy ? 'ok' : 'warning'}>{healthy ? t('Healthy') : t('Attention')}</StatusPill>}
        >
            <div className="divide-y">
                <Row label={t('Queue Pending')} hint={t('Background jobs waiting to run')} value={formatNumber(queue.pending, locale)} />
                <Row
                    label={t('Failed Jobs')}
                    hint={queue.failed === 0 ? t('Clear') : t('Needs review')}
                    value={formatNumber(queue.failed, locale)}
                    tone={queue.failed > 0 ? 'error' : 'default'}
                />
                <Row
                    label={t('Active Sessions')}
                    hint={sessions.application === null ? t('App session table unavailable') : `${formatNumber(sessions.application, locale)} ${t('app sessions')}`}
                    value={formatNumber(sessions.domain, locale)}
                />
                <Row
                    label={t('Last result update')}
                    hint={`${t('Last match update')}: ${freshness.last_match_update ? formatDateTime(freshness.last_match_update, locale) : t('No match updates')}`}
                    value={<span className="font-medium">{freshness.last_result_update ? formatDateTime(freshness.last_result_update, locale) : t('No results')}</span>}
                />
            </div>
        </ReportCard>
    );
}

export function DataQualityCard({ dataQuality, t, locale }: { dataQuality: DataQualitySummary; t: Translate; locale: string }) {
    const clean = dataQuality.total_issues === 0;

    return (
        <ReportCard
            id="data-quality"
            title={t('Data Quality')}
            description={t('Duplicate, parent relation, result and timeline checks for the current organization.')}
            icon={clean ? DatabaseZap : ShieldAlert}
            action={(
                <StatusPill severity={clean ? 'ok' : 'warning'}>
                    {clean ? t('Clean') : `${formatNumber(dataQuality.total_issues, locale)} ${t('issues')}`}
                </StatusPill>
            )}
        >
            {dataQuality.checks.length === 0 ? (
                <p className="text-sm text-muted-foreground">{t('No data quality checks available.')}</p>
            ) : (
                <div className="divide-y">
                    {dataQuality.checks.map((check) => (
                        <Row
                            key={check.key}
                            label={t(check.label)}
                            hint={t(check.description)}
                            value={<StatusPill severity={check.severity}>{formatNumber(check.count, locale)}</StatusPill>}
                        />
                    ))}
                </div>
            )}
        </ReportCard>
    );
}
