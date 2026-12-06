import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDateTime, useI18n } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, BadgeCheck, CalendarClock, CheckCheck, ClipboardCheck, ClipboardPen, Clock3, ListChecks, Pencil, Swords, Timer, Trophy } from 'lucide-react';
import { useMemo, useState, type ReactNode } from 'react';

type SportCard = {
    id: string;
    name: string;
    matches: number;
    with_result: number;
    official: number;
    awaiting_approval: number;
    overdue: number;
    today: number;
    timed_events: number;
};

type MatchRow = {
    id: string;
    event_id: string;
    sport_id: string | null;
    code: string | null;
    event: string | null;
    sport: string | null;
    category: string | null;
    home: string | null;
    away: string | null;
    scheduled_at: string | null;
    venue: string | null;
    status: string;
    result_status: string | null;
    score_home: number | null;
    score_away: number | null;
};

type PendingResult = {
    id: string;
    match_id: string;
    code: string | null;
    event: string | null;
    sport: string | null;
    category: string | null;
    home: string | null;
    away: string | null;
    score_home: number | null;
    score_away: number | null;
    winner: string | null;
    notes: string | null;
    submitted_by: string | null;
    submitted_at: string | null;
    can_approve: boolean;
};

type TimedEvent = {
    id: string;
    slug: string;
    name: string;
    sport: string | null;
    category: string | null;
    start_date: string | null;
    recorded_count: number;
    confirmed_count: number;
    approved: boolean;
    can_approve: boolean;
};

type Props = {
    isTechnical: boolean;
    sports: SportCard[];
    totals: { today: number; overdue: number; awaiting_approval: number; official: number; matches: number };
    today: MatchRow[];
    overdue: MatchRow[];
    pendingResults: PendingResult[];
    timedEvents: TimedEvent[];
};

const TIME_ZONE = 'Asia/Kuala_Lumpur';

export default function SportDesk({ isTechnical, sports, totals, today, overdue, pendingResults, timedEvents }: Props) {
    const { t, locale } = useI18n();
    const [sportFilter, setSportFilter] = useState('');
    const [selected, setSelected] = useState<Set<string>>(new Set());
    const [approving, setApproving] = useState(false);

    const bySport = <T extends { sport: string | null }>(rows: T[]) => (sportFilter ? rows.filter((row) => row.sport === sportFilter) : rows);
    const shownPending = bySport(pendingResults);
    const approvable = shownPending.filter((row) => row.can_approve);
    const timedAwaiting = bySport(timedEvents).filter((event) => !event.approved && event.recorded_count > 0);
    const selectedIds = approvable.filter((row) => selected.has(row.id)).map((row) => row.id);
    const allSelected = approvable.length > 0 && selectedIds.length === approvable.length;

    const time = (value: string | null) =>
        value ? new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', { hour: '2-digit', minute: '2-digit', timeZone: TIME_ZONE }).format(new Date(value)) : t('Time TBD');

    const approve = (ids: string[]) => {
        if (ids.length === 0) return;
        setApproving(true);
        router.post(route('results.approve-batch'), { ids }, {
            preserveScroll: true,
            onSuccess: () => setSelected(new Set()),
            onFinish: () => setApproving(false),
        });
    };

    const toggle = (id: string) =>
        setSelected((current) => {
            const next = new Set(current);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            return next;
        });

    const sportNames = useMemo(() => sports.filter((sport) => sport.matches > 0 || sport.timed_events > 0).map((sport) => sport.name), [sports]);

    const approvals = (
        <section id="approvals" className="scroll-mt-24">
            <Card className={`border-border shadow-sm ${isTechnical && (shownPending.length > 0 || timedAwaiting.length > 0) ? 'ring-2 ring-amber-300' : ''}`}>
                <CardHeader className="flex flex-col gap-3 p-4 sm:flex-row sm:items-start sm:justify-between sm:p-6">
                    <div>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <ClipboardCheck className="size-5 text-amber-600" />
                            {isTechnical ? t('Results awaiting your approval') : t('Your results awaiting approval')}
                            <Badge variant="secondary" className="tabular-nums">{shownPending.length + timedAwaiting.length}</Badge>
                        </CardTitle>
                        <CardDescription className="mt-1">
                            {isTechnical
                                ? t('Check the score and winner, then approve. Approved results become official and public.')
                                : t('The technical director approves these. You can still correct them until they are approved.')}
                        </CardDescription>
                    </div>
                    {approvable.length > 0 && (
                        <Button onClick={() => approve(selectedIds)} disabled={approving || selectedIds.length === 0} className="shrink-0">
                            <CheckCheck className="mr-1 size-4" />
                            {t('Approve selected')} ({selectedIds.length})
                        </Button>
                    )}
                </CardHeader>
                <CardContent className="p-0 sm:p-0">
                    {shownPending.length === 0 && timedAwaiting.length === 0 ? (
                        <EmptyRow icon={<BadgeCheck className="size-5 text-emerald-600" />} text={t('Nothing waiting for approval.')} />
                    ) : (
                        <ul className="divide-y">
                            {approvable.length > 1 && (
                                <li className="flex items-center gap-3 bg-muted/40 px-4 py-2 text-xs font-medium text-muted-foreground sm:px-6">
                                    <input
                                        type="checkbox"
                                        className="size-4 accent-emerald-600"
                                        checked={allSelected}
                                        onChange={() => setSelected(allSelected ? new Set() : new Set(approvable.map((row) => row.id)))}
                                        aria-label={t('Select all')}
                                    />
                                    {t('Select all')}
                                </li>
                            )}
                            {shownPending.map((row) => (
                                <li key={row.id} className="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:px-6">
                                    <div className="flex min-w-0 flex-1 items-start gap-3">
                                        {row.can_approve && (
                                            <input
                                                type="checkbox"
                                                className="mt-1 size-4 shrink-0 accent-emerald-600"
                                                checked={selected.has(row.id)}
                                                onChange={() => toggle(row.id)}
                                                aria-label={`${t('Select')} ${row.home ?? ''} ${t('vs')} ${row.away ?? ''}`}
                                            />
                                        )}
                                        <div className="min-w-0">
                                            <p className="text-xs text-muted-foreground">
                                                {[row.sport, row.category, row.code].filter(Boolean).join(' · ')}
                                            </p>
                                            <p className="mt-0.5 font-medium">
                                                {row.home ?? t('TBD')} <span className="mx-1 rounded bg-muted px-2 py-0.5 text-sm font-bold tabular-nums">{row.score_home ?? '-'} – {row.score_away ?? '-'}</span> {row.away ?? t('TBD')}
                                            </p>
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                {row.winner ? `${t('Winner')}: ${row.winner}` : row.score_home !== null && row.score_home === row.score_away ? t('Draw') : ''}
                                                {row.submitted_by && ` · ${t('Recorded by')} ${row.submitted_by}`}
                                                {row.submitted_at && ` · ${formatDateTime(row.submitted_at, locale)}`}
                                            </p>
                                            {row.notes && <p className="mt-1 text-xs italic text-muted-foreground">{row.notes}</p>}
                                        </div>
                                    </div>
                                    <div className="flex shrink-0 gap-2 pl-7 sm:pl-0">
                                        <Button asChild size="sm" variant="outline">
                                            <Link href={`${route('results.index')}?edit=${row.id}`}><Pencil className="mr-1 size-3" />{row.can_approve ? t('Correct') : t('Edit')}</Link>
                                        </Button>
                                        {row.can_approve && (
                                            <Button size="sm" onClick={() => approve([row.id])} disabled={approving}>
                                                <BadgeCheck className="mr-1 size-3" />{t('Approve')}
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            ))}
                            {timedAwaiting.map((event) => (
                                <li key={event.id} className="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:px-6">
                                    <div className="min-w-0 flex-1 pl-7">
                                        <p className="text-xs text-muted-foreground">{[event.sport, event.category, t('Timed event')].filter(Boolean).join(' · ')}</p>
                                        <p className="mt-0.5 font-medium">{event.name}</p>
                                        <p className="mt-0.5 text-xs text-muted-foreground">{t('Times recorded')}: {event.recorded_count}/{event.confirmed_count}</p>
                                    </div>
                                    <Button asChild size="sm" variant={event.can_approve ? 'default' : 'outline'} className="ml-7 shrink-0 sm:ml-0">
                                        <Link href={route('events.performances', event.slug)}>
                                            <Timer className="mr-1 size-3" />{event.can_approve ? t('Review and approve') : t('View times')}
                                        </Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>
        </section>
    );

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 className="text-xl font-semibold leading-tight">{t('Sport desk')}</h2>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            {isTechnical ? t('Every sport of your organization: approve results and follow progress.') : t('Your assigned sports: record results and follow the schedule.')}
                        </p>
                    </div>
                    <Button asChild className="h-11 shrink-0">
                        <Link href={route('results.record')}><ClipboardPen className="mr-1 size-4" />{t('Record Results')}</Link>
                    </Button>
                </div>
            }
        >
            <Head title={t('Sport desk')} />

            <div className="space-y-6">
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <Tile href="#today" icon={<CalendarClock className="size-5" />} tone="bg-sky-50 text-sky-700 ring-sky-100" label={t('Matches today')} value={totals.today} />
                    <Tile href="#overdue" icon={<AlertTriangle className="size-5" />} tone={totals.overdue > 0 ? 'bg-red-50 text-red-700 ring-red-100' : 'bg-muted text-muted-foreground ring-border'} label={t('Waiting for a result')} value={totals.overdue} />
                    <Tile href="#approvals" icon={<ClipboardCheck className="size-5" />} tone={totals.awaiting_approval > 0 ? 'bg-amber-50 text-amber-700 ring-amber-100' : 'bg-muted text-muted-foreground ring-border'} label={t('Awaiting approval')} value={totals.awaiting_approval} />
                    <Tile href="#sports" icon={<Trophy className="size-5" />} tone="bg-emerald-50 text-emerald-700 ring-emerald-100" label={t('Official results')} value={`${totals.official}/${totals.matches}`} />
                </div>

                {sportNames.length > 1 && (
                    <div className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1" role="group" aria-label={t('Filter by sport')}>
                        <Button size="sm" variant={sportFilter === '' ? 'default' : 'outline'} onClick={() => setSportFilter('')} className="shrink-0">{t('All Sports')}</Button>
                        {sportNames.map((name) => (
                            <Button key={name} size="sm" variant={sportFilter === name ? 'default' : 'outline'} onClick={() => setSportFilter(name)} className="shrink-0">{name}</Button>
                        ))}
                    </div>
                )}

                {/* The technical director's main job is approving, so it comes first for them. */}
                {isTechnical && approvals}

                <MatchList
                    id="overdue"
                    title={t('Matches waiting for a result')}
                    description={t('These matches should have finished. Record the result, or update the match if it was postponed.')}
                    icon={<AlertTriangle className="size-5 text-red-600" />}
                    rows={bySport(overdue)}
                    empty={t('Every finished match has a result.')}
                    sheetDay="pending"
                    showDate
                    time={time}
                    t={t}
                    locale={locale}
                />

                <MatchList
                    id="today"
                    title={t("Today's matches")}
                    description={t('Record each result as soon as the match ends.')}
                    icon={<Clock3 className="size-5 text-sky-600" />}
                    rows={bySport(today)}
                    empty={t('No matches today for your sports.')}
                    sheetDay={new Intl.DateTimeFormat('en-CA', { timeZone: TIME_ZONE }).format(new Date())}
                    time={time}
                    t={t}
                    locale={locale}
                />

                {!isTechnical && approvals}

                <section id="sports" className="scroll-mt-24">
                    <h3 className="mb-3 flex items-center gap-2 text-base font-semibold"><ListChecks className="size-5" />{isTechnical ? t('Sports progress') : t('My sports')}</h3>
                    {sports.length === 0 ? (
                        <Card><EmptyRow icon={<Swords className="size-5" />} text={t('No sports are assigned to you yet. Ask the organization admin to assign your sports.')} /></Card>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {sports.filter((sport) => !sportFilter || sport.name === sportFilter).map((sport) => (
                                <SportProgress key={sport.id} sport={sport} t={t} />
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </AuthenticatedLayout>
    );
}

function Tile({ href, icon, tone, label, value }: { href: string; icon: ReactNode; tone: string; label: string; value: number | string }) {
    return (
        <a href={href} className="rounded-xl border border-border bg-card p-4 shadow-sm transition hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
            <div className="flex items-start justify-between gap-2">
                <div>
                    <p className="text-xs font-medium text-muted-foreground">{label}</p>
                    <p className="mt-1 text-2xl font-bold tabular-nums">{value}</p>
                </div>
                <span className={`flex size-10 items-center justify-center rounded-xl ring-1 ${tone}`}>{icon}</span>
            </div>
        </a>
    );
}

function EmptyRow({ icon, text }: { icon: ReactNode; text: string }) {
    return <p className="flex items-center gap-2 p-6 text-sm text-muted-foreground">{icon}{text}</p>;
}

function MatchList({ id, title, description, icon, rows, empty, sheetDay, showDate = false, time, t, locale }: {
    id: string;
    title: string;
    description: string;
    icon: ReactNode;
    rows: MatchRow[];
    empty: string;
    /** Day of the result sheet that lists these matches: a date or 'pending'. */
    sheetDay: string;
    showDate?: boolean;
    time: (value: string | null) => string;
    t: (key: string) => string;
    locale: string;
}) {
    return (
        <section id={id} className="scroll-mt-24">
            <Card className="border-border shadow-sm">
                <CardHeader className="p-4 sm:p-6">
                    <CardTitle className="flex items-center gap-2 text-base">{icon}{title}<Badge variant="secondary" className="tabular-nums">{rows.length}</Badge></CardTitle>
                    <CardDescription>{description}</CardDescription>
                </CardHeader>
                <CardContent className="p-0 sm:p-0">
                    {rows.length === 0 ? (
                        <EmptyRow icon={<BadgeCheck className="size-5 text-emerald-600" />} text={empty} />
                    ) : (
                        <ul className="divide-y">
                            {rows.map((row) => (
                                <li key={row.id} className="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:px-6">
                                    <div className="w-24 shrink-0 text-sm font-semibold tabular-nums">
                                        {showDate && row.scheduled_at ? formatDateTime(row.scheduled_at, locale) : time(row.scheduled_at)}
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <p className="text-xs text-muted-foreground">{[row.sport, row.category, row.code, row.venue].filter(Boolean).join(' · ')}</p>
                                        <p className="mt-0.5 font-medium">
                                            {row.home ?? t('TBD')} <span className="mx-1 text-muted-foreground">{t('vs')}</span> {row.away ?? t('TBD')}
                                            {row.result_status && <span className="ml-2 rounded bg-muted px-2 py-0.5 text-sm font-bold tabular-nums">{row.score_home ?? '-'} – {row.score_away ?? '-'}</span>}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2">
                                        {row.result_status ? (
                                            <ResultBadge status={row.result_status} t={t} />
                                        ) : row.status === 'in_progress' ? (
                                            <Badge className="bg-red-600 text-white hover:bg-red-600">{t('Live')}</Badge>
                                        ) : null}
                                        {!row.result_status && (
                                            <Button asChild size="sm">
                                                <Link href={`${route('results.record', { sport: row.sport_id, day: sheetDay })}#match-${row.id}`}><Trophy className="mr-1 size-3" />{t('Record result')}</Link>
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>
        </section>
    );
}

function ResultBadge({ status, t }: { status: string; t: (key: string) => string }) {
    if (status === 'approved' || status === 'locked') return <Badge className="bg-emerald-600 text-white hover:bg-emerald-600">{t('Official')}</Badge>;
    if (status === 'submitted') return <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">{t('Awaiting approval')}</Badge>;
    return <Badge variant="outline">{t('Draft')}</Badge>;
}

function SportProgress({ sport, t }: { sport: SportCard; t: (key: string) => string }) {
    const pct = sport.matches > 0 ? Math.round((sport.official / sport.matches) * 100) : 0;

    return (
        <Card className="border-border shadow-sm">
            <CardContent className="space-y-3 p-4">
                <div className="flex items-start justify-between gap-2">
                    <p className="font-semibold">{sport.name}</p>
                    {sport.overdue > 0 && <Badge className="bg-red-100 text-red-700 hover:bg-red-100">{sport.overdue} {t('overdue')}</Badge>}
                </div>
                {sport.matches > 0 && (
                    <div>
                        <div className="flex justify-between text-xs text-muted-foreground">
                            <span>{t('Official results')}</span>
                            <span className="tabular-nums">{sport.official}/{sport.matches}</span>
                        </div>
                        <div className="mt-1 h-2 overflow-hidden rounded-full bg-muted">
                            <div className="h-full rounded-full bg-emerald-500" style={{ width: `${pct}%` }} />
                        </div>
                    </div>
                )}
                <div className="flex flex-wrap gap-1.5 text-xs">
                    {sport.today > 0 && <Badge variant="outline">{sport.today} {t('today')}</Badge>}
                    {sport.awaiting_approval > 0 && <Badge variant="outline" className="border-amber-300 text-amber-800">{sport.awaiting_approval} {t('awaiting approval')}</Badge>}
                    {sport.timed_events > 0 && <Badge variant="outline">{sport.timed_events} {t('timed events')}</Badge>}
                    {sport.matches === 0 && sport.timed_events === 0 && <span className="text-muted-foreground">{t('No matches scheduled yet.')}</span>}
                </div>
                <div className="flex flex-wrap gap-2">
                    {sport.matches > 0 && (
                        <Button asChild size="sm" variant="outline">
                            <Link href={`${route('results.index')}?search=${encodeURIComponent(sport.name)}`}><Trophy className="mr-1 size-3" />{t('Results')}</Link>
                        </Button>
                    )}
                    {sport.matches > 0 && (
                        <Button asChild size="sm" variant="outline">
                            <Link href={`${route('matches.index')}?search=${encodeURIComponent(sport.name)}`}><Swords className="mr-1 size-3" />{t('Matches')}</Link>
                        </Button>
                    )}
                    {sport.timed_events > 0 && (
                        <Button asChild size="sm" variant="outline">
                            <Link href={route('performances.index')}><Timer className="mr-1 size-3" />{t('Timed Results')}</Link>
                        </Button>
                    )}
                </div>
            </CardContent>
        </Card>
    );
}
