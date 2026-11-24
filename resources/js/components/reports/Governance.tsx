import { formatDateTime, formatNumber } from '@/lib/i18n';
import { Archive, ShieldCheck } from 'lucide-react';

import { ReportCard, StatusPill } from './ReportPrimitives';
import type { GovernanceSummary, Translate } from './types';

export function GovernanceCard({ governance, t, locale }: { governance: GovernanceSummary; t: Translate; locale: string }) {
    const { exports, retention, ownership } = governance;
    const exportStats = [
        { label: 'Completed', value: exports.completed, hint: 'Ready or completed with errors' },
        { label: 'Running', value: exports.running, hint: 'Pending or processing' },
        { label: 'Failed', value: exports.failed, hint: exports.failed === 0 ? 'Clear' : 'Needs review' },
    ];

    return (
        <ReportCard
            id="governance"
            title={t('Exports & data governance')}
            description={t('Export activity, retention rules and who owns each kind of record.')}
            icon={ShieldCheck}
            action={(
                <StatusPill severity={exports.failed > 0 ? 'error' : 'ok'}>
                    {exports.failed > 0 ? `${formatNumber(exports.failed, locale)} ${t('failed exports')}` : t('No failed exports')}
                </StatusPill>
            )}
        >
            <div className="grid gap-6 lg:grid-cols-3">
                <section aria-labelledby="governance-exports" className="space-y-3">
                    <h4 id="governance-exports" className="text-sm font-semibold">{t('30-day exports')}</h4>
                    <p className="text-3xl font-semibold tabular-nums">{formatNumber(exports.total, locale)}</p>
                    <dl className="grid grid-cols-3 gap-2">
                        {exportStats.map((stat) => (
                            <div key={stat.label} className="rounded-lg border px-2.5 py-2" title={t(stat.hint)}>
                                <dt className="text-xs text-muted-foreground">{t(stat.label)}</dt>
                                <dd className={stat.label === 'Failed' && stat.value > 0 ? 'text-lg font-semibold tabular-nums text-destructive' : 'text-lg font-semibold tabular-nums'}>
                                    {formatNumber(stat.value, locale)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <p className="text-xs text-muted-foreground">
                        {t('Last export')}: {exports.last_export_at ? formatDateTime(exports.last_export_at, locale) : t('No exports')}
                    </p>
                    <p className="text-xs text-muted-foreground">{t(exports.policy)}</p>
                </section>

                <section aria-labelledby="governance-retention" className="space-y-3">
                    <h4 id="governance-retention" className="flex items-center gap-1.5 text-sm font-semibold">
                        <Archive className="size-4 text-muted-foreground" aria-hidden="true" />
                        {t('Retention & Archive Policy')}
                    </h4>
                    <dl className="divide-y rounded-lg border text-sm">
                        <div className="flex justify-between gap-3 px-3 py-2">
                            <dt className="text-muted-foreground">{t('Backup retention')}</dt>
                            <dd className="font-semibold tabular-nums">{formatNumber(retention.backup_retention_days, locale)} {t('days')}</dd>
                        </div>
                        <div className="flex justify-between gap-3 px-3 py-2">
                            <dt className="text-muted-foreground">{t('Transfer files')}</dt>
                            <dd className="font-semibold tabular-nums">{formatNumber(retention.transfer_retention_days, locale)} {t('days')}</dd>
                        </div>
                        <div className="flex justify-between gap-3 px-3 py-2">
                            <dt className="text-muted-foreground">{t('Archive owner')}</dt>
                            <dd className="text-right font-semibold">{t(retention.archive_owner)}</dd>
                        </div>
                    </dl>
                    <p className="text-xs text-muted-foreground">{t(retention.policy)}</p>
                </section>

                <section aria-labelledby="governance-ownership" className="space-y-3">
                    <h4 id="governance-ownership" className="text-sm font-semibold">{t('Data Ownership')}</h4>
                    <ul className="space-y-2.5">
                        {ownership.map((item) => (
                            <li key={item.area} className="text-sm">
                                <p className="font-medium">
                                    {t(item.area)} <span className="font-normal text-muted-foreground">· {t(item.owner)}</span>
                                </p>
                                <p className="text-xs text-muted-foreground">{t(item.access)}</p>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </ReportCard>
    );
}
