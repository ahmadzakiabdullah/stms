import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { localeTag } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

import { FIXTURE_STATUS_STYLES, type FixtureStatus, type Severity, type Translate } from './types';

const PILL_TONES: Record<Severity, string> = {
    ok: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    warning: 'border-amber-200 bg-amber-50 text-amber-800',
    error: 'border-red-200 bg-red-50 text-red-800',
};

const DOT_TONES: Record<Severity, string> = {
    ok: 'bg-emerald-500',
    warning: 'bg-amber-500',
    error: 'bg-red-500',
};

export function StatusPill({ severity, children, className }: { severity: Severity; children: ReactNode; className?: string }) {
    return (
        <span className={cn('inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold', PILL_TONES[severity], className)}>
            <span aria-hidden="true" className={cn('size-1.5 rounded-full', DOT_TONES[severity])} />
            {children}
        </span>
    );
}

export function ReportCard({ id, title, description, icon: Icon, action, children, className, contentClassName }: {
    id?: string;
    title: string;
    description?: string;
    icon?: LucideIcon;
    action?: ReactNode;
    children: ReactNode;
    className?: string;
    contentClassName?: string;
}) {
    const headingId = id ? `${id}-title` : undefined;

    return (
        <Card id={id} aria-labelledby={headingId} className={cn('scroll-mt-24 gap-4 py-5', className)} role={id ? 'region' : undefined}>
            <CardHeader className="flex flex-col gap-3 px-5 sm:flex-row sm:items-start sm:justify-between">
                <div className="flex min-w-0 items-start gap-3">
                    {Icon && (
                        <span className="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                            <Icon className="size-4" aria-hidden="true" />
                        </span>
                    )}
                    <div className="min-w-0">
                        <CardTitle id={headingId} className="text-base font-semibold">{title}</CardTitle>
                        {description && <CardDescription className="mt-0.5">{description}</CardDescription>}
                    </div>
                </div>
                {action && <div className="shrink-0 sm:pl-0 pl-11">{action}</div>}
            </CardHeader>
            <CardContent className={cn('px-5', contentClassName)}>{children}</CardContent>
        </Card>
    );
}

/** Horizontal stacked bar of fixture statuses; the segments' widths are relative to the row total. */
export function FixtureStatusBar({ counts, total, t, className }: {
    counts: Record<FixtureStatus, number>;
    total: number;
    t: Translate;
    className?: string;
}) {
    const summary = FIXTURE_STATUS_STYLES.map(({ status, label }) => `${t(label)} ${counts[status]}`).join(', ');

    return (
        <div role="img" aria-label={summary} className={cn('flex h-2.5 w-full overflow-hidden rounded-full bg-muted', className)}>
            {total > 0 && FIXTURE_STATUS_STYLES.map(({ status, bar }) => counts[status] > 0 && (
                <span key={status} className={cn('h-full', bar)} style={{ width: `${(counts[status] / total) * 100}%` }} />
            ))}
        </div>
    );
}

export function Delta({ value, locale, t }: { value: number; locale: string; t: Translate }) {
    const formatted = new Intl.NumberFormat(localeTag(locale), { signDisplay: 'exceptZero' }).format(value);
    const tone = value > 0 ? 'text-emerald-700' : value < 0 ? 'text-amber-700' : 'text-muted-foreground';

    return (
        <span className={cn('text-xs font-semibold tabular-nums', tone)} title={t('Change from the previous period')}>
            {value === 0 ? t('No change') : formatted}
        </span>
    );
}
