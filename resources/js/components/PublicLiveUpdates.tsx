import { type PublicMatch } from '@/components/PublicMatchCard';
import PublicMatchRow from '@/components/PublicMatchRow';
import PublicSectionHeading from '@/components/PublicSectionHeading';
import PublicTodayPanel from '@/components/PublicTodayPanel';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useI18n } from '@/lib/i18n';
import { scheduleMatchUrl } from '@/lib/scheduleLink';
import { Link } from '@inertiajs/react';
import { ArrowRight, CalendarClock, CheckCircle2, Radio, RefreshCw } from 'lucide-react';
import { type ComponentType, type ReactNode } from 'react';

type RefreshStatus = 'idle' | 'success' | 'error';
type RowVariant = 'upcoming' | 'result' | 'live';

type Props = {
    upcoming: PublicMatch[];
    results: PublicMatch[];
    completedMatches: number;
    totalMatches: number;
    updatedAt: string;
    refreshing: boolean;
    refreshStatus: RefreshStatus;
    onRefresh: () => void;
    limit?: number;
    /** Every match scheduled today; when there are any, they replace the "coming up" and "recent results" panels. */
    today?: PublicMatch[];
    myFacultyId?: string | null;
};

const TIME_ZONE = 'Asia/Kuala_Lumpur';
const language = (locale: string) => (locale === 'ms' ? 'ms-MY' : 'en-MY');

const formatUpdated = (value: string, locale: string) => {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return null;
    return new Intl.DateTimeFormat(language(locale), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: TIME_ZONE }).format(date);
};

export default function PublicLiveUpdates({ upcoming, results, completedMatches, totalMatches, updatedAt, refreshing, refreshStatus, onRefresh, limit = 5, today = [], myFacultyId = null }: Props) {
    const { t, locale } = useI18n();
    const live = upcoming.filter((match) => match.status === 'in_progress');
    const scheduled = upcoming.filter((match) => match.status !== 'in_progress');
    const updatedLabel = formatUpdated(updatedAt, locale);
    const scheduleUrl = route('public.schedule');
    const hasResults = results.length > 0;
    const hasToday = today.length > 0;
    const progress = totalMatches > 0 ? Math.round((completedMatches / totalMatches) * 100) : 0;

    return (
        <section id="live-updates" aria-labelledby="live-updates-heading" className="public-below-fold scroll-mt-24 border-y border-[var(--public-dark-border)] bg-white py-14 sm:py-16">
            <div className="mx-auto max-w-7xl px-4 sm:px-6">
                <div className="flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
                    <PublicSectionHeading id="live-updates-heading" eyebrow={t('Latest')} title={t('Live competition updates')} description={t('Fixtures and results update automatically throughout the competition.')} />
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="inline-flex min-h-11 items-center gap-2.5 rounded-xl border border-[var(--public-dark-border)] bg-[var(--public-background)] px-3.5 text-xs font-semibold text-[var(--public-dark-faint)]">
                            <span className="relative flex size-2" aria-hidden="true">
                                <span className="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-60 motion-reduce:animate-none" />
                                <span className="relative inline-flex size-2 rounded-full bg-emerald-500" />
                            </span>
                            <span>{t('Auto-refreshes every 30 seconds')}</span>
                            {updatedLabel && <><span aria-hidden="true" className="h-3.5 w-px bg-[var(--public-dark-border)]" /><span className="tabular-nums text-[var(--public-text)]">{t('Updated')} {updatedLabel}</span></>}
                        </div>
                        <Button type="button" variant="outline" onClick={onRefresh} disabled={refreshing} className="min-h-11 gap-2 border-[var(--public-dark-border)] bg-white text-sm font-black hover:border-[var(--public-primary-border)] hover:text-[var(--public-primary)]">
                            <RefreshCw className={`size-4 ${refreshing ? 'animate-spin' : ''}`} aria-hidden="true" />{t(refreshing ? 'Refreshing' : 'Refresh')}
                        </Button>
                    </div>
                </div>
                <p role="status" aria-live="polite" className={`mt-2 min-h-5 text-xs font-semibold lg:text-right ${refreshStatus === 'error' ? 'text-red-700' : 'text-[var(--public-primary)]'}`}>
                    {refreshStatus === 'success' ? t('Refresh complete') : refreshStatus === 'error' ? t('Unable to refresh. Please try again.') : ''}
                </p>

                <dl className="mt-6 grid grid-cols-3 divide-x divide-[var(--public-dark-border)] overflow-hidden rounded-2xl border border-[var(--public-dark-border)] bg-[var(--public-background)]">
                    <SummaryStat label={t('Live now')} value={live.length} tone={live.length > 0 ? 'live' : 'muted'} />
                    {/* The upcoming list is capped on the homepage, so its length is not a count worth showing. */}
                    {hasToday ? <SummaryStat label={t('Today')} value={today.length} /> : <SummaryStat label={t('Upcoming')} value={scheduled.length} />}
                    <SummaryStat label={t('Completed')} value={totalMatches > 0 ? `${completedMatches}/${totalMatches}` : completedMatches} />
                </dl>
                {totalMatches > 0 && (
                    <div className="mt-3 flex items-center gap-3">
                        <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-[var(--public-dark-soft)]" role="progressbar" aria-label={t('Competition progress')} aria-valuenow={progress} aria-valuemin={0} aria-valuemax={100}>
                            <div className="h-full rounded-full bg-gradient-to-r from-[var(--public-primary)] via-[var(--public-accent)] to-[var(--public-highlight)]" style={{ width: `${progress}%` }} />
                        </div>
                        <span className="shrink-0 text-xs font-black tabular-nums text-[var(--public-dark-faint)]">{progress}%</span>
                    </div>
                )}

                {/* Today's list already opens with the live matches. */}
                {live.length > 0 && !hasToday && (
                    <div className="mt-8 overflow-hidden rounded-2xl border border-red-200 bg-red-50/60">
                        <PanelHeader icon={Radio} title={t('Live now')} count={live.length} tone="live" href={scheduleUrl} t={t} />
                        <ul className="grid gap-px border-t border-red-100 bg-red-100 lg:grid-cols-2 [&>li]:bg-white lg:[&>li:last-child:nth-child(odd)]:col-span-2">
                            {live.slice(0, 4).map((match) => <PublicMatchRow key={match.id} match={match} variant="live" href={scheduleMatchUrl(match.id)} />)}
                        </ul>
                    </div>
                )}

                {hasToday ? <div className="mt-8"><PublicTodayPanel matches={today} myFacultyId={myFacultyId} loading={refreshing} /></div> : <>
                {/* Until the first result is in, "Coming up" takes the full width instead of sitting beside an empty panel. */}
                <div className={`mt-8 grid gap-6 ${hasResults ? 'lg:grid-cols-2' : ''}`}>
                    <Panel id="schedule" icon={CalendarClock} title={t('Coming up')} count={scheduled.length} href={scheduleUrl} matches={scheduled.slice(0, hasResults ? limit : limit + 1)} variant="upcoming" loading={refreshing} empty={t('Schedule will be shown after publication.')} wide={!hasResults} t={t} />
                    {hasResults && <Panel id="results" icon={CheckCircle2} title={t('Recent results')} count={results.length} href={scheduleUrl} matches={results.slice(0, limit)} variant="result" loading={refreshing} empty={t('No official results recorded yet.')} t={t} />}
                </div>
                {!hasResults && totalMatches > 0 && <p id="results" className="mt-4 flex scroll-mt-24 items-center gap-2 text-sm text-[var(--public-dark-faint)]"><CheckCircle2 className="size-4 shrink-0" aria-hidden="true" />{t('No official results recorded yet.')}</p>}
                </>}
            </div>
        </section>
    );
}

function SummaryStat({ label, value, tone = 'default' }: { label: string; value: ReactNode; tone?: 'default' | 'live' | 'muted' }) {
    return (
        <div className="min-w-0 px-3 py-4 text-center sm:px-6 sm:text-left">
            <dt className="flex items-center justify-center gap-1.5 truncate text-xs font-black uppercase tracking-[.14em] text-[var(--public-dark-faint)] sm:justify-start">
                {tone === 'live' && <span className="size-1.5 shrink-0 animate-pulse rounded-full bg-red-500 motion-reduce:animate-none" aria-hidden="true" />}
                {label}
            </dt>
            <dd className={`public-display mt-1 text-2xl font-extrabold tabular-nums sm:text-3xl ${tone === 'live' ? 'text-red-600' : 'text-[var(--public-text)]'}`}>{value}</dd>
        </div>
    );
}

function PanelHeader({ icon: Icon, title, count, href, tone = 'default', t }: { icon: ComponentType<{ className?: string }>; title: string; count: number; href: string; tone?: 'default' | 'live'; t: (key: string) => string }) {
    const live = tone === 'live';
    return (
        <div className={`flex items-center justify-between gap-3 px-4 py-3.5 sm:px-5 ${live ? '' : 'border-b border-[var(--public-dark-border)]'}`}>
            <div className="flex min-w-0 items-center gap-3">
                <span className={`flex size-9 shrink-0 items-center justify-center rounded-xl ${live ? 'bg-red-600 text-white' : 'bg-[var(--public-primary-soft)] text-[var(--public-primary)]'}`}><Icon className="size-4" /></span>
                <h3 className={`truncate text-base font-black sm:text-lg ${live ? 'text-red-700' : 'text-[var(--public-text)]'}`}>{title}</h3>
                <span className={`rounded-full px-2 py-0.5 text-xs font-black tabular-nums ${live ? 'bg-red-100 text-red-700' : 'bg-[var(--public-dark-soft)] text-[var(--public-dark-faint)]'}`}>{count}</span>
            </div>
            <Link href={href} className={`inline-flex shrink-0 items-center gap-1.5 rounded-lg px-2 py-1.5 text-xs font-black transition hover:underline ${live ? 'text-red-700' : 'text-[var(--public-primary)]'}`}>
                {t('View all')}<ArrowRight className="size-3.5" aria-hidden="true" />
            </Link>
        </div>
    );
}

function Panel({ id, icon, title, count, href, matches, variant, loading, empty, wide = false, t }: { id: string; icon: ComponentType<{ className?: string }>; title: string; count: number; href: string; matches: PublicMatch[]; variant: RowVariant; loading: boolean; empty: string; wide?: boolean; t: (key: string) => string }) {
    return (
        <div id={id} className="flex scroll-mt-24 flex-col overflow-hidden rounded-2xl border border-[var(--public-dark-border)] bg-white shadow-[0_18px_50px_-40px_rgba(7,27,51,.7)]">
            <PanelHeader icon={icon} title={title} count={count} href={href} t={t} />
            {loading && matches.length === 0 ? (
                <ul aria-hidden="true" className="divide-y divide-[var(--public-dark-border)]">{[0, 1, 2].map((i) => <RowSkeleton key={i} />)}</ul>
            ) : matches.length === 0 ? (
                <div role="status" className="flex flex-1 flex-col items-center justify-center gap-2 px-6 py-12 text-center">
                    <CalendarClock className="size-6 text-[var(--public-dark-faint)]" aria-hidden="true" />
                    <p className="max-w-xs text-sm text-[var(--public-dark-faint)]">{empty}</p>
                </div>
            ) : (
                <ul aria-busy={loading} className={`transition-opacity ${wide ? 'grid gap-px bg-[var(--public-dark-border)] lg:grid-cols-2 [&>li]:bg-white lg:[&>li:last-child:nth-child(odd)]:col-span-2' : 'divide-y divide-[var(--public-dark-border)]'} ${loading ? 'opacity-60' : ''}`}>
                    {matches.map((match) => <PublicMatchRow key={match.id} match={match} variant={variant} href={scheduleMatchUrl(match.id)} />)}
                </ul>
            )}
        </div>
    );
}

function RowSkeleton() {
    return (
        <li className="grid grid-cols-[3.75rem_minmax(0,1fr)] gap-3 px-4 py-4 sm:grid-cols-[4.5rem_minmax(0,1fr)] sm:gap-4 sm:px-5">
            <Skeleton className="h-16 w-full rounded-xl" />
            <div className="grid gap-2"><Skeleton className="h-3 w-32" /><Skeleton className="h-5 w-full" /><Skeleton className="h-5 w-4/5" /></div>
        </li>
    );
}
