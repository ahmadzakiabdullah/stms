import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatNumber } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import axios from 'axios';
import { ChevronDown, Download, FileSpreadsheet, FileText, Loader2, X } from 'lucide-react';
import { Fragment, useCallback, useEffect, useState } from 'react';

import type { Translate } from './types';

export type QueueableExport = 'fixtures' | 'results';

export interface TransferStatus {
    id: string;
    type: string;
    status: 'pending' | 'running' | 'completed' | 'completed_with_errors' | 'failed';
    progress: number;
    processed: number;
    total: number | null;
    failure_report: string[];
    download_url: string | null;
}

const FINISHED: TransferStatus['status'][] = ['completed', 'completed_with_errors', 'failed'];
const POLL_INTERVAL_MS = 2000;

/** Queues an Excel export and polls its data transfer until it finishes. */
export function useQueuedExport(t: Translate) {
    const [job, setJob] = useState<TransferStatus | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [queueing, setQueueing] = useState<QueueableExport | null>(null);

    useEffect(() => {
        if (!job || FINISHED.includes(job.status)) {
            return;
        }

        const timer = window.setInterval(async () => {
            try {
                const response = await axios.get<{ data: TransferStatus }>(route('data-transfers.show', job.id));
                setJob(response.data.data);
            } catch {
                setError(t('Unable to refresh export status.'));
                window.clearInterval(timer);
            }
        }, POLL_INTERVAL_MS);

        return () => window.clearInterval(timer);
    }, [job?.id, job?.status]);

    const queue = useCallback(async (type: QueueableExport) => {
        setError(null);
        setQueueing(type);

        try {
            const key = `reports:${type}:${Date.now()}:${crypto.randomUUID?.() ?? Math.random().toString(36).slice(2)}`;
            const response = await axios.post<{ data: TransferStatus }>(route('exports.queue'), { type, idempotency_key: key });
            setJob(response.data.data);
        } catch (caught) {
            setError(axios.isAxiosError(caught) ? (caught.response?.data?.message ?? t('Unable to queue export.')) : t('Unable to queue export.'));
        } finally {
            setQueueing(null);
        }
    }, [t]);

    const dismiss = useCallback(() => {
        setJob(null);
        setError(null);
    }, []);

    return { job, error, queueing, queue, dismiss };
}

const DATASETS: { type: QueueableExport; label: string; pdfRoute: string }[] = [
    { type: 'fixtures', label: 'Fixtures', pdfRoute: 'exports.fixtures.pdf' },
    { type: 'results', label: 'Results', pdfRoute: 'exports.results.pdf' },
];

export function ExportMenu({ queueing, onQueue, t }: { queueing: QueueableExport | null; onQueue: (type: QueueableExport) => void; t: Translate }) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button>
                    {queueing ? <Loader2 className="size-4 animate-spin" aria-hidden="true" /> : <Download className="size-4" aria-hidden="true" />}
                    {queueing ? t('Queueing...') : t('Export')}
                    <ChevronDown className="size-3.5 opacity-70" aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-56">
                {DATASETS.map(({ type, label, pdfRoute }, index) => (
                    <Fragment key={type}>
                        {index > 0 && <DropdownMenuSeparator />}
                        <DropdownMenuLabel className="text-xs text-muted-foreground">{t(label)}</DropdownMenuLabel>
                        <DropdownMenuItem asChild>
                            <a href={route(pdfRoute)}>
                                <FileText className="size-4" aria-hidden="true" />
                                {t('PDF document')}
                            </a>
                        </DropdownMenuItem>
                        <DropdownMenuItem disabled={queueing !== null} onSelect={() => onQueue(type)}>
                            <FileSpreadsheet className="size-4" aria-hidden="true" />
                            {t('Excel (queued)')}
                        </DropdownMenuItem>
                    </Fragment>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export function ExportJobStatus({ job, error, onDismiss, t, locale }: {
    job: TransferStatus | null;
    error: string | null;
    onDismiss: () => void;
    t: Translate;
    locale: string;
}) {
    if (!job && !error) {
        return null;
    }

    const failed = Boolean(error) || job?.status === 'failed';
    const finished = job ? FINISHED.includes(job.status) : true;

    return (
        <div
            role="status"
            aria-live="polite"
            className={cn('rounded-xl border p-4 text-sm', failed ? 'border-red-200 bg-red-50 text-red-900' : 'bg-card')}
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex min-w-0 items-start gap-3">
                    {!finished && <Loader2 className="mt-0.5 size-4 shrink-0 animate-spin text-muted-foreground" aria-hidden="true" />}
                    <div className="min-w-0">
                        <p className="font-medium">{error ? t('Export could not be queued') : t('Queued Excel export')}</p>
                        <p className={cn('mt-0.5 text-xs', failed ? 'text-red-800' : 'text-muted-foreground')}>
                            {error ?? (job && (
                                <>
                                    {t(job.status)} · {formatNumber(job.progress, locale)}%
                                    {job.total !== null && ` · ${formatNumber(job.processed, locale)}/${formatNumber(job.total, locale)}`}
                                </>
                            ))}
                        </p>
                    </div>
                </div>
                <div className="flex items-center gap-2">
                    {job?.download_url && (
                        <Button asChild size="sm">
                            <a href={job.download_url}>
                                <Download className="size-3.5" aria-hidden="true" />
                                {t('Download ready file')}
                            </a>
                        </Button>
                    )}
                    {finished && (
                        <Button variant="ghost" size="icon-sm" onClick={onDismiss} aria-label={t('Dismiss')}>
                            <X className="size-4" aria-hidden="true" />
                        </Button>
                    )}
                </div>
            </div>
            {job && !error && (
                <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-muted" role="progressbar" aria-label={t('Queued Excel export')} aria-valuenow={job.progress} aria-valuemin={0} aria-valuemax={100}>
                    <div className="h-full rounded-full bg-primary transition-all" style={{ width: `${job.progress}%` }} />
                </div>
            )}
            {job && job.failure_report.length > 0 && <p className="mt-2 text-xs text-amber-800">{job.failure_report.join(' ')}</p>}
        </div>
    );
}
