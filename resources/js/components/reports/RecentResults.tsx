import { EmptyState } from '@/components/EmptyState';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDateTime } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ArrowRight, ClipboardCheck } from 'lucide-react';

import { ReportCard } from './ReportPrimitives';
import type { RecentResult, Translate } from './types';

export function RecentResults({ results, t, locale }: { results: RecentResult[]; t: Translate; locale: string }) {
    const name = (en: string | null, ms: string | null) => (locale === 'ms' ? ms ?? en : en) ?? t('TBD');
    const score = (value: number | null) => (value === null ? '–' : value);

    return (
        <ReportCard
            id="recent-results"
            title={t('Recent Results')}
            description={t('The latest results recorded by officials.')}
            icon={ClipboardCheck}
            contentClassName="px-0"
            action={(
                <Button asChild variant="ghost" size="sm">
                    <Link href={route('results.index')}>
                        {t('All results')}
                        <ArrowRight className="size-3.5" aria-hidden="true" />
                    </Link>
                </Button>
            )}
        >
            {results.length === 0 ? (
                <div className="px-5"><EmptyState icon={ClipboardCheck} title={t('No results recorded yet.')} /></div>
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow className="bg-muted/40 hover:bg-muted/40">
                            <TableHead className="pl-5">{t('Match')}</TableHead>
                            <TableHead className="hidden lg:table-cell">{t('Tournament')}</TableHead>
                            <TableHead className="pr-5 text-right">{t('Recorded')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {results.map((result) => (
                            <TableRow key={result.id}>
                                <TableCell className="pl-5">
                                    <div className="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3">
                                        <span className="truncate text-right font-medium">{name(result.home, result.home_ms)}</span>
                                        <span className="rounded-md bg-muted px-2 py-0.5 font-mono text-sm font-semibold tabular-nums">
                                            {score(result.score_home)}–{score(result.score_away)}
                                        </span>
                                        <span className="truncate font-medium">{name(result.away, result.away_ms)}</span>
                                    </div>
                                    {result.event && <p className="mt-1 text-center text-xs text-muted-foreground lg:hidden">{result.event}</p>}
                                </TableCell>
                                <TableCell className="hidden lg:table-cell">
                                    <p>{result.tournament ?? '–'}</p>
                                    {result.event && <p className="text-xs text-muted-foreground">{result.event}</p>}
                                </TableCell>
                                <TableCell className="whitespace-nowrap pr-5 text-right text-xs text-muted-foreground">{formatDateTime(result.created_at, locale)}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
        </ReportCard>
    );
}
