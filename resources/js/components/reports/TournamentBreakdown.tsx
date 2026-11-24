import { EmptyState } from '@/components/EmptyState';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatNumber } from '@/lib/i18n';
import { LayoutList, Search } from 'lucide-react';
import { useMemo, useState } from 'react';

import { FixtureStatusBar, ReportCard } from './ReportPrimitives';
import { completionRate, FIXTURE_STATUS_STYLES, type TournamentBreakdownRow, type Translate } from './types';

const SEARCH_THRESHOLD = 6;

export function TournamentBreakdown({ rows, t, locale }: { rows: TournamentBreakdownRow[]; t: Translate; locale: string }) {
    const [query, setQuery] = useState('');
    const visible = useMemo(() => {
        const needle = query.trim().toLowerCase();
        return needle === ''
            ? rows
            : rows.filter((row) => `${row.name ?? ''} ${row.session ?? ''}`.toLowerCase().includes(needle));
    }, [rows, query]);

    return (
        <ReportCard
            id="tournaments"
            title={t('Fixtures by Tournament')}
            description={t('Progress of each tournament, with fixtures counted by status.')}
            icon={LayoutList}
            contentClassName="px-0"
            action={rows.length > SEARCH_THRESHOLD && (
                <div className="relative w-full max-w-56">
                    <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <Input value={query} onChange={(event) => setQuery(event.target.value)} placeholder={t('Search tournament')} aria-label={t('Search tournament')} className="h-8 pl-8" />
                </div>
            )}
        >
            {rows.length === 0 ? (
                <div className="px-5"><EmptyState icon={LayoutList} title={t('No tournament fixture breakdown available.')} /></div>
            ) : visible.length === 0 ? (
                <div className="px-5"><EmptyState icon={Search} title={t('No tournaments match your search.')} /></div>
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow className="bg-muted/40 hover:bg-muted/40">
                            <TableHead className="pl-5">{t('Tournament')}</TableHead>
                            <TableHead className="min-w-32 sm:min-w-40">{t('Progress')}</TableHead>
                            {FIXTURE_STATUS_STYLES.map(({ status, label }) => (
                                <TableHead key={status} className="hidden text-right md:table-cell">{t(label)}</TableHead>
                            ))}
                            <TableHead className="hidden pr-5 text-right sm:table-cell">{t('Total')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {visible.map((row) => {
                            const rate = completionRate(row.completed, row.total, row.cancelled);
                            return (
                                <TableRow key={row.id}>
                                    <TableCell className="pl-5">
                                        <p className="font-medium">{row.name ?? t('Unassigned')}</p>
                                        {row.session && <p className="text-xs text-muted-foreground">{row.session}</p>}
                                    </TableCell>
                                    <TableCell className="pr-5 sm:pr-2">
                                        <div className="flex items-center gap-2">
                                            <FixtureStatusBar counts={row} total={row.total} t={t} className="h-2 min-w-14 flex-1" />
                                            <span className="w-10 text-right text-xs font-semibold tabular-nums">{rate}%</span>
                                        </div>
                                    </TableCell>
                                    {FIXTURE_STATUS_STYLES.map(({ status }) => (
                                        <TableCell key={status} className="hidden text-right tabular-nums md:table-cell">
                                            {row[status] > 0 ? formatNumber(row[status], locale) : <span className="text-muted-foreground">0</span>}
                                        </TableCell>
                                    ))}
                                    <TableCell className="hidden pr-5 text-right font-semibold tabular-nums sm:table-cell">{formatNumber(row.total, locale)}</TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            )}
        </ReportCard>
    );
}
