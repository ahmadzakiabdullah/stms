import ParticipantLogo from '@/components/ParticipantLogo';
import PublicEmptyState from '@/components/PublicEmptyState';
import { type PublicFixtureCardMatch } from '@/components/PublicFixtureCard';
import PublicMatchRow from '@/components/PublicMatchRow';
import PublicPageHero from '@/components/PublicPageHero';
import PublicLayout from '@/Layouts/PublicLayout';
import { useI18n } from '@/lib/i18n';
import { matchNumberLabelFromParts } from '@/lib/matchNumber';
import { formatGap, formatTime } from '@/lib/performance';
import { CalendarDays, Clock3, FileText, GitBranch, Info, LayoutGrid, ListOrdered, MapPin, Timer, Trophy } from 'lucide-react';
import { type ComponentType, type ReactNode, useEffect, useMemo, useState } from 'react';

type Team = { id: string; name: string; name_ms: string | null; logo_url: string | null; inverse_logo_url: string | null };
type StandingRow = { rank: number; team: Team; played: number; won: number; drawn: number; lost: number; goals_for: number; goals_against: number; goal_difference: number; points: number };
type Group = { id: string; name: string; teams: { slot: string; team: Team }[]; standings: StandingRow[]; fixtures: PublicFixtureCardMatch[] };
type Quota = { mode: string | null; total: number | null; male: number | null; female: number | null; officials: number | null; min_male: number | null; min_female: number | null };
type PerformanceRow = { rank: number | null; team: Team; value: number | null; gap: number | null; status: 'ok' | 'dnf' | 'dns' | 'dq' };
type Performance = { official: boolean; order: 'asc' | 'desc'; rows: PerformanceRow[] };
type SportEvent = { id: string; name: string; category: string | null; format: string | null; start_date: string | null; end_date: string | null; venues: string[]; quota: Quota; groups: Group[]; knockout: PublicFixtureCardMatch[]; performance?: Performance | null };
type SportDocument = { title: string; url: string; file_name: string; mime_type: string; file_size: number };
type Props = {
    app_name: string;
    competition: { name: string; organization: string | null } | null;
    sport: { name: string; name_ms?: string | null; slug: string; icon: string | null };
    events: SportEvent[];
    documents?: SportDocument[];
    updated_at?: string;
};
type Translate = (key: string) => string;
type View = 'groups' | 'fixtures' | 'knockout' | 'results' | 'info';

const eventLabel = (event: SportEvent) => event.category && !event.name.includes(event.category) ? `${event.name} · ${event.category}` : event.name;
const eventFixtures = (event: SportEvent) => [...event.groups.flatMap(group => group.fixtures), ...event.knockout];
const isCompleted = (match: PublicFixtureCardMatch) => match.status === 'completed';

export default function PublicSport({ app_name, competition, sport, events, documents = [], updated_at }: Props) {
    const { t, locale } = useI18n();
    const sportName = locale === 'ms' ? (sport.name_ms || sport.name) : sport.name;
    const [activeId, setActiveId] = useState(() => {
        if (typeof window === 'undefined') return events[0]?.id ?? '';
        const requested = new URLSearchParams(window.location.search).get('event');
        return events.find(event => event.id === requested)?.id ?? events[0]?.id ?? '';
    });
    const active = events.find(event => event.id === activeId) ?? events[0];

    useEffect(() => {
        if (!active || events.length < 2) return;
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('event', active.id);
            window.history.replaceState(window.history.state, '', url);
        } catch {
            // URL sync is a convenience only.
        }
    }, [active, events.length]);

    const totals = useMemo(() => {
        const fixtures = events.flatMap(eventFixtures);
        return {
            teams: events.reduce((sum, event) => sum + event.groups.reduce((n, group) => n + group.teams.length, 0), 0),
            matches: fixtures.length,
            completed: fixtures.filter(isCompleted).length,
        };
    }, [events]);

    const teamName = (team: Team) => (locale === 'ms' ? team.name_ms || team.name : team.name);
    const updatedLabel = formatUpdated(updated_at, locale);

    return (
        <PublicLayout
            title={`${sportName} | ${competition?.name || app_name}`}
            appName={app_name}
            current="sports"
            description={t('Groups, standings and fixtures for every event in this sport.')}
            canonical={route('public.sports.show', sport.slug)}
        >
            <main>
                <PublicPageHero
                    eyebrow={competition?.organization || t('Official competition')}
                    title={sportName}
                    intro={t('Groups, standings and fixtures for every event in this sport.')}
                    breadcrumbParent={{ href: route('public.sports'), label: t('Sports Programme') }}
                    icon={<Trophy className="size-4" />}
                >
                    <dl className="mt-7 grid max-w-2xl grid-cols-2 gap-px overflow-hidden rounded-2xl border border-white/10 bg-white/10 sm:grid-cols-4">
                        {[
                            { label: t('Events'), value: events.length },
                            { label: t('Teams'), value: totals.teams },
                            { label: t('Matches'), value: totals.matches },
                            { label: t('Completed'), value: totals.matches ? `${totals.completed}/${totals.matches}` : 0 },
                        ].map(stat => (
                            <div key={stat.label} className="bg-[var(--public-dark)]/60 px-4 py-3 text-left">
                                <dt className="text-xs font-black uppercase tracking-[.14em] text-white/75">{stat.label}</dt>
                                <dd className="public-display mt-1 text-2xl font-extrabold tabular-nums text-white">{stat.value}</dd>
                            </div>
                        ))}
                    </dl>
                </PublicPageHero>

                <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-14">
                    {events.length > 1 && (
                        <nav aria-label={t('Events')} className="-mx-4 mb-6 overflow-x-auto px-4 sm:mx-0 sm:px-0">
                            <div role="tablist" className="inline-flex min-w-max gap-1 rounded-2xl border border-[var(--public-dark-border)] bg-[var(--public-dark-soft)] p-1">
                                {events.map(event => {
                                    const selected = event.id === active?.id;
                                    return (
                                        <button
                                            key={event.id}
                                            type="button"
                                            role="tab"
                                            aria-selected={selected}
                                            onClick={() => setActiveId(event.id)}
                                            className={`min-h-10 rounded-xl px-4 text-sm font-black transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]/40 ${
                                                selected ? 'bg-white text-[var(--public-primary)] shadow-sm' : 'text-[var(--public-dark-faint)] hover:text-[var(--public-text)]'
                                            }`}
                                        >
                                            {eventLabel(event)}
                                        </button>
                                    );
                                })}
                            </div>
                        </nav>
                    )}

                    {active ? <EventSection key={active.id} event={active} documents={documents} teamName={teamName} t={t} locale={locale} updatedLabel={updatedLabel} /> : <PublicEmptyState text={t('No fixtures published yet.')} />}
                </div>
            </main>
        </PublicLayout>
    );
}

function EventSection({ event, documents, teamName, t, locale, updatedLabel }: { event: SportEvent; documents: SportDocument[]; teamName: (team: Team) => string; t: Translate; locale: string; updatedLabel: string | null }) {
    const fixtures = useMemo(() => eventFixtures(event), [event]);
    const completed = fixtures.filter(isCompleted).length;
    const progress = fixtures.length ? Math.round((completed / fixtures.length) * 100) : 0;
    const groupFixtureCount = event.groups.reduce((n, group) => n + group.fixtures.length, 0);
    // Before the draw there is nothing to show in the group tabs, so open the event info instead.
    // Timed events (e.g. cycling) have ranked times instead of groups and matches.
    const timed = event.format === 'timed';
    const [view, setView] = useState<View>(() => (timed ? 'results' : event.groups.length > 0 || event.knockout.length > 0 ? 'groups' : 'info'));

    const views: { id: View; label: string; icon: ComponentType<{ className?: string }>; count?: number }[] = timed ? [
        { id: 'results', label: t('Results'), icon: Timer },
        { id: 'info', label: t('Event info'), icon: Info, count: documents.length > 0 ? documents.length : undefined },
    ] : [
        { id: 'groups', label: t('Groups & standings'), icon: LayoutGrid, count: event.groups.length },
        { id: 'fixtures', label: t('Group matches'), icon: ListOrdered, count: groupFixtureCount },
        ...(event.knockout.length > 0 ? [{ id: 'knockout' as View, label: t('Knockout stage'), icon: GitBranch, count: event.knockout.length }] : []),
        { id: 'info', label: t('Event info'), icon: Info, count: documents.length > 0 ? documents.length : undefined },
    ];

    return (
        <section aria-labelledby={`event-${event.id}`}>
            <header className="overflow-hidden rounded-3xl border border-[var(--public-dark-border)] bg-white shadow-[0_24px_70px_-56px_rgba(7,27,51,.9)]">
                <div className="flex flex-col gap-5 p-5 sm:p-7 lg:flex-row lg:items-end lg:justify-between">
                    <div className="min-w-0">
                        <p className="text-xs font-black uppercase tracking-[.2em] text-[var(--public-primary)]">{t('Event')}</p>
                        <h2 id={`event-${event.id}`} className="mt-2 text-2xl font-black tracking-[-.02em] text-[var(--public-text)] sm:text-3xl">{eventLabel(event)}</h2>
                        <div className="mt-4 flex flex-wrap gap-2 text-xs font-bold">
                            {(event.start_date || event.end_date) && (
                                <Chip icon={CalendarDays} accent>{formatRange(event.start_date, event.end_date, locale)}</Chip>
                            )}
                            <Chip icon={MapPin}>{event.venues.length > 0 ? event.venues.join(', ') : t('Venue TBD')}</Chip>
                            {updatedLabel && <Chip icon={Clock3}>{t('Updated')} {updatedLabel}</Chip>}
                        </div>
                    </div>
                    {fixtures.length > 0 && (
                        <div className="w-full shrink-0 lg:w-72">
                            <div className="flex items-baseline justify-between gap-3 text-xs font-bold text-[var(--public-dark-faint)]">
                                <span className="uppercase tracking-[.14em]">{t('Event progress')}</span>
                                <span className="tabular-nums"><b className="text-base font-black text-[var(--public-text)]">{completed}</b>/{fixtures.length} {t('matches')}</span>
                            </div>
                            <div className="mt-2 h-2 overflow-hidden rounded-full bg-[var(--public-dark-soft)]" role="progressbar" aria-label={t('Event progress')} aria-valuenow={progress} aria-valuemin={0} aria-valuemax={100}>
                                <div className="h-full rounded-full bg-gradient-to-r from-[var(--public-primary)] via-[var(--public-accent)] to-[var(--public-highlight)]" style={{ width: `${progress}%` }} />
                            </div>
                        </div>
                    )}
                </div>

                <div role="tablist" aria-label={eventLabel(event)} className="flex gap-1 overflow-x-auto border-t border-[var(--public-dark-border)] bg-[var(--public-background)] px-3 sm:px-5">
                    {views.map(({ id, label, icon: Icon, count }) => {
                        const selected = view === id;
                        return (
                            <button
                                key={id}
                                type="button"
                                role="tab"
                                aria-selected={selected}
                                aria-controls={`panel-${event.id}-${id}`}
                                onClick={() => setView(id)}
                                className={`-mb-px inline-flex min-h-12 shrink-0 items-center gap-2 border-b-2 px-3 text-sm font-black transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[var(--public-primary)]/40 ${
                                    selected ? 'border-[var(--public-primary)] text-[var(--public-primary)]' : 'border-transparent text-[var(--public-dark-faint)] hover:text-[var(--public-text)]'
                                }`}
                            >
                                <Icon className="size-4" />
                                {label}
                                {count !== undefined && <span className={`rounded-full px-1.5 text-xs tabular-nums ${selected ? 'bg-[var(--public-primary-soft)]' : 'bg-[var(--public-dark-soft)]'}`}>{count}</span>}
                            </button>
                        );
                    })}
                </div>
            </header>

            <div id={`panel-${event.id}-${view}`} role="tabpanel" className="mt-8">
                {view === 'groups' && <GroupsView event={event} teamName={teamName} t={t} />}
                {view === 'fixtures' && <FixturesView event={event} t={t} />}
                {view === 'knockout' && <KnockoutView matches={event.knockout} t={t} />}
                {view === 'results' && <TimedResultsView performance={event.performance ?? null} teamName={teamName} t={t} />}
                {view === 'info' && <InfoView event={event} documents={documents} t={t} locale={locale} />}
            </div>
        </section>
    );
}

function InfoView({ event, documents, t, locale }: { event: SportEvent; documents: SportDocument[]; t: Translate; locale: string }) {
    const { quota } = event;
    const hasTotal = (quota.mode === 'open_total' || quota.mode === 'mixed_total') && quota.total !== null;
    const quotaItems = [
        { label: t('Male'), value: quota.male, hint: quota.min_male ? `${t('Min')} ${quota.min_male}` : null },
        { label: t('Female'), value: quota.female, hint: quota.min_female ? `${t('Min')} ${quota.min_female}` : null },
        { label: t('Officials'), value: quota.officials, hint: null },
        ...(hasTotal ? [{ label: t('Max Total Athletes'), value: quota.total, hint: null }] : []),
    ];

    return (
        <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,22rem)]">
            <section aria-labelledby={`quota-${event.id}`} className="rounded-2xl border border-[var(--public-dark-border)] bg-white p-5 shadow-[0_18px_50px_-40px_rgba(7,27,51,.7)] sm:p-6">
                <h3 id={`quota-${event.id}`} className="text-sm font-black uppercase tracking-[.14em] text-[var(--public-text)]">{t('Squad quota per faculty')}</h3>
                <dl className={`mt-4 grid grid-cols-2 gap-3 ${hasTotal ? 'sm:grid-cols-4' : 'sm:grid-cols-3'}`}>
                    {quotaItems.map(item => (
                        <div key={item.label} className="rounded-xl border border-[var(--public-dark-border)] bg-[var(--public-background)] px-4 py-3">
                            <dt className="text-xs font-black uppercase tracking-wider text-[var(--public-dark-faint)]">{item.label}</dt>
                            <dd className="mt-1 text-2xl font-black tabular-nums text-[var(--public-text)]">{item.value ?? '—'}</dd>
                            {item.hint ? <dd className="text-xs font-bold text-[var(--public-dark-faint)]">{item.hint}</dd> : null}
                        </div>
                    ))}
                </dl>
                <dl className="mt-5 space-y-2.5 border-t border-[var(--public-dark-border)] pt-5 text-sm">
                    <div className="flex items-start gap-2.5">
                        <dt className="mt-0.5"><CalendarDays className="size-4 text-[var(--public-primary)]" aria-hidden="true" /><span className="sr-only">{t('Dates')}</span></dt>
                        <dd className="font-bold text-[var(--public-text)]">{event.start_date || event.end_date ? formatRange(event.start_date, event.end_date, locale) : t('Date to be announced')}</dd>
                    </div>
                    <div className="flex items-start gap-2.5">
                        <dt className="mt-0.5"><MapPin className="size-4 text-[var(--public-primary)]" aria-hidden="true" /><span className="sr-only">{t('Venues')}</span></dt>
                        <dd className="font-semibold text-[var(--public-dark-faint)]">{event.venues.length > 0 ? event.venues.join(', ') : t('Venue TBD')}</dd>
                    </div>
                </dl>
            </section>

            <section aria-labelledby={`documents-${event.id}`} className="rounded-2xl border border-[var(--public-dark-border)] bg-white p-5 shadow-[0_18px_50px_-40px_rgba(7,27,51,.7)] sm:p-6">
                <h3 id={`documents-${event.id}`} className="text-sm font-black uppercase tracking-[.14em] text-[var(--public-text)]">{t('Rules & documents')}</h3>
                {documents.length === 0 ? (
                    <p className="mt-4 text-sm text-[var(--public-dark-faint)]">{t('No documents published yet.')}</p>
                ) : (
                    <ul className="mt-3 space-y-1">
                        {documents.map(document => (
                            <li key={document.url}>
                                <a href={document.url} target="_blank" rel="noopener noreferrer" className="flex min-h-11 items-center gap-2.5 rounded-xl px-2.5 py-2 text-sm font-bold text-[var(--public-primary)] hover:bg-[var(--public-primary-soft)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]/40">
                                    <FileText className="size-4 shrink-0" aria-hidden="true" />
                                    <span className="min-w-0 flex-1">{publicDocumentTitle(document)}</span>
                                    <span className="shrink-0 text-xs font-semibold uppercase text-[var(--public-dark-faint)]">{document.file_name.split('.').pop()}</span>
                                </a>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </div>
    );
}

function publicDocumentTitle(document: SportDocument): string {
    const titleYears = document.title.match(/\b20\d{2}\b/g) ?? [];
    const fileYears = document.file_name.match(/\b20\d{2}\b/g) ?? [];
    const titleYear = titleYears[titleYears.length - 1];
    const fileYear = fileYears[fileYears.length - 1];

    // Avoid showing a year that conflicts with the year in the linked file name.
    if (titleYear && fileYear && titleYear !== fileYear) {
        return document.title.replace(new RegExp(`\\s*${titleYear}\\b`, 'g'), '').replace(/\s{2,}/g, ' ').trim();
    }

    return document.title;
}

function Chip({ icon: Icon, accent = false, children }: { icon: ComponentType<{ className?: string }>; accent?: boolean; children: ReactNode }) {
    return (
        <span className={`inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 ${accent ? 'border-[var(--public-primary-border)] bg-[var(--public-primary-soft)] text-[var(--public-primary)]' : 'border-[var(--public-dark-border)] bg-white text-[var(--public-dark-faint)]'}`}>
            <Icon className={`size-3.5 ${accent ? '' : 'text-[var(--public-primary)]'}`} aria-hidden="true" />
            {children}
        </span>
    );
}

function GroupsView({ event, teamName, t }: { event: SportEvent; teamName: (team: Team) => string; t: Translate }) {
    if (event.groups.length === 0) return <PublicEmptyState text={t('The draw for this event has not been made yet.')} />;

    return (
        <>
            <div className="grid gap-5 lg:grid-cols-2">
                {event.groups.map(group => <GroupTable key={group.id} group={group} teamName={teamName} t={t} />)}
            </div>
            <p className="mt-5 text-xs leading-5 text-[var(--public-dark-faint)]">
                {t('Group positions follow the official draw (A1, A2, ...). Only official results are counted in the standings.')}
                {' '}<abbr title={t('Played')} className="no-underline">P</abbr> · <abbr title={t('Wins')} className="no-underline">{t('W')}</abbr> · <abbr title={t('Draws')} className="no-underline">{t('D')}</abbr> · <abbr title={t('Losses')} className="no-underline">{t('L')}</abbr> · <abbr title={t('Goal difference')} className="no-underline">+/-</abbr> · <abbr title={t('Points')} className="no-underline">{t('Pts')}</abbr>
            </p>
        </>
    );
}

function TimedResultsView({ performance, teamName, t }: { performance: Performance | null; teamName: (team: Team) => string; t: Translate }) {
    if (!performance || performance.rows.length === 0) {
        return <PublicEmptyState text={t('Results will appear here once they are official.')} />;
    }

    const statusLabel: Record<PerformanceRow['status'], string> = { ok: '', dnf: 'DNF', dns: 'DNS', dq: 'DQ' };

    return (
        <article className="overflow-hidden rounded-2xl border border-[var(--public-dark-border)] bg-white shadow-[0_18px_50px_-40px_rgba(7,27,51,.7)]">
            <header className="flex items-center justify-between gap-3 bg-[var(--public-dark)] px-5 py-3.5 text-white">
                <h3 className="text-lg font-black tracking-[-.02em]">{performance.official ? t('Official results') : t('Results')}</h3>
                <span className="text-xs font-bold text-white/70">{performance.order === 'asc' ? t('Fastest time ranks first') : t('Highest value ranks first')}</span>
            </header>
            {!performance.official && (
                <p className="border-b border-[var(--public-dark-border)] bg-[var(--public-background)] px-4 py-2.5 text-xs font-bold text-[var(--public-dark-faint)] sm:px-5">
                    {t('No results yet. Times and rankings will appear once they are official.')}
                </p>
            )}
            <table className="w-full text-sm">
                <thead className="bg-[var(--public-background)]">
                    <tr className="text-xs font-black uppercase tracking-wider text-[var(--public-dark-faint)]">
                        <th scope="col" className="w-12 py-2.5 pl-4 text-left sm:pl-5">#</th>
                        <th scope="col" className="py-2.5 pr-2 text-left">{t('Faculty')}</th>
                        <th scope="col" className="py-2.5 px-2 text-right">{t('Time')}</th>
                        <th scope="col" className="hidden py-2.5 pl-2 pr-4 text-right sm:table-cell sm:pr-5">{t('Gap')}</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-[var(--public-dark-border)]">
                    {performance.rows.map(row => (
                        <tr key={row.team.id} className={row.rank === 1 ? 'bg-[var(--public-primary-soft)]/50' : ''}>
                            <td className="py-3 pl-4 font-black tabular-nums text-[var(--public-text)] sm:pl-5">{row.rank ?? '–'}</td>
                            <td className="py-3 pr-2">
                                <span className="flex min-w-0 items-center gap-2.5">
                                    <ParticipantLogo participant={{ ...row.team, name: teamName(row.team) }} size="sm" alt="" />
                                    <span className="line-clamp-2 font-bold leading-snug text-[var(--public-text)]">{teamName(row.team)}</span>
                                </span>
                            </td>
                            <td className="px-2 py-3 text-right font-black tabular-nums text-[var(--public-text)]">{row.status === 'ok' ? formatTime(row.value) || '–' : statusLabel[row.status]}</td>
                            <td className="hidden py-3 pl-2 pr-4 text-right tabular-nums text-[var(--public-dark-faint)] sm:table-cell sm:pr-5">{formatGap(row.gap)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </article>
    );
}

function GroupTable({ group, teamName, t }: { group: Group; teamName: (team: Team) => string; t: Translate }) {
    const slotByTeam = new Map(group.teams.map(({ slot, team }) => [team.id, slot]));
    const hasStandings = group.standings.length > 0;
    const rows = hasStandings
        ? group.standings.map(row => ({ ...row, slot: slotByTeam.get(row.team.id) ?? null }))
        : group.teams.map(({ slot, team }, index) => ({ rank: index + 1, team, slot, played: null, won: null, drawn: null, lost: null, goal_difference: null, points: null }));
    const played = group.fixtures.filter(isCompleted).length;
    const dash = (value: number | null) => value ?? '–';

    return (
        <article className="overflow-hidden rounded-2xl border border-[var(--public-dark-border)] bg-white shadow-[0_18px_50px_-40px_rgba(7,27,51,.7)]">
            <header className="flex items-center justify-between gap-3 bg-[var(--public-dark)] px-5 py-3.5 text-white">
                <h3 className="text-lg font-black tracking-[-.02em]">{group.name}</h3>
                <span className="text-xs font-bold tabular-nums text-white/70">{group.fixtures.length > 0 ? `${played}/${group.fixtures.length} ${t('matches')}` : `${group.teams.length} ${t('Teams')}`}</span>
            </header>

            {rows.length === 0 ? (
                <p className="px-5 py-8 text-center text-sm text-[var(--public-dark-faint)]">{t('The draw for this event has not been made yet.')}</p>
            ) : (
                <table className="w-full text-sm">
                    <thead className="bg-[var(--public-background)]">
                        <tr className="text-xs font-black uppercase tracking-wider text-[var(--public-dark-faint)]">
                            <th scope="col" className="w-10 py-2.5 pl-4 text-left sm:pl-5">#</th>
                            <th scope="col" className="py-2.5 pr-2 text-left">{t('Team')}</th>
                            <th scope="col" className="w-9 px-1 py-2.5 text-center"><abbr title={t('Played')} className="no-underline">P</abbr></th>
                            {[t('W'), t('D'), t('L')].map(label => <th key={label} scope="col" className="hidden w-9 px-1 py-2.5 text-center sm:table-cell">{label}</th>)}
                            <th scope="col" className="w-10 px-1 py-2.5 text-center">+/-</th>
                            <th scope="col" className="w-12 py-2.5 pl-1 pr-4 text-center sm:pr-5">{t('Pts')}</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-[var(--public-dark-border)]">
                        {rows.map(row => (
                            <tr key={row.team.id} className={hasStandings && row.rank === 1 ? 'bg-[var(--public-primary-soft)]/50' : ''}>
                                <td className="py-3 pl-4 font-black tabular-nums text-[var(--public-text)] sm:pl-5">{row.rank}</td>
                                <td className="py-3 pr-2">
                                    <span className="flex min-w-0 items-center gap-2.5">
                                        <ParticipantLogo participant={{ ...row.team, name: teamName(row.team) }} size="sm" alt="" />
                                        <span className="min-w-0">
                                            <span className="line-clamp-2 font-bold leading-snug text-[var(--public-text)]">{teamName(row.team)}</span>
                                            {row.slot && <span className="mt-0.5 inline-block rounded bg-[var(--public-dark-soft)] px-1.5 text-xs font-black tabular-nums text-[var(--public-dark-faint)]">{row.slot}</span>}
                                        </span>
                                    </span>
                                </td>
                                <td className="px-1 py-3 text-center tabular-nums">{dash(row.played)}</td>
                                {[row.won, row.drawn, row.lost].map((value, index) => <td key={index} className="hidden px-1 py-3 text-center tabular-nums sm:table-cell">{dash(value)}</td>)}
                                <td className="px-1 py-3 text-center tabular-nums">{row.goal_difference == null ? '–' : row.goal_difference > 0 ? `+${row.goal_difference}` : row.goal_difference}</td>
                                <td className="py-3 pl-1 pr-4 text-center font-black tabular-nums text-[var(--public-text)] sm:pr-5">{dash(row.points)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </article>
    );
}

function FixturesView({ event, t }: { event: SportEvent; t: Translate }) {
    const [groupFilter, setGroupFilter] = useState<string>('all');
    const matches = useMemo(() => event.groups
            .filter(group => groupFilter === 'all' || group.id === groupFilter)
            .flatMap(group => group.fixtures)
            .sort((a, b) => (a.match_number ?? 0) - (b.match_number ?? 0)), [event.groups, groupFilter]);

    if (event.groups.length === 0) return <PublicEmptyState text={t('The draw for this event has not been made yet.')} />;

    return (
        <div className="space-y-5">
            {event.groups.length > 1 && (
                <div className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
                    <div className="flex min-w-max gap-2" role="group" aria-label={t('Groups')}>
                        {[{ id: 'all', name: t('All groups') }, ...event.groups].map(group => {
                            const selected = groupFilter === group.id;
                            return (
                                <button
                                    key={group.id}
                                    type="button"
                                    aria-pressed={selected}
                                    onClick={() => setGroupFilter(group.id)}
                                    className={`min-h-9 rounded-full border px-3.5 text-xs font-black transition ${selected ? 'border-[var(--public-dark)] bg-[var(--public-dark)] text-white' : 'border-[var(--public-dark-border)] bg-white text-[var(--public-dark-faint)] hover:text-[var(--public-text)]'}`}
                                >
                                    {group.name}
                                </button>
                            );
                        })}
                    </div>
                </div>
            )}

            {matches.length === 0 ? <PublicEmptyState text={t('No fixtures published yet.')} /> : (
                <ul className="grid gap-px overflow-hidden rounded-2xl border border-[var(--public-dark-border)] bg-[var(--public-dark-border)] shadow-[0_18px_50px_-40px_rgba(7,27,51,.7)] lg:grid-cols-2 [&>li]:bg-white lg:[&>li:last-child:nth-child(odd)]:col-span-2">
                    {matches.map(match => (
                        <PublicMatchRow
                            key={match.id}
                            match={match}
                            hideMeta
                            eyebrow={<span className="truncate">{[match.display_code || match.match_code || (match.match_number ? matchNumberLabelFromParts(match.match_number, match.sport, match.category, match.event) : null), match.group].filter(Boolean).join(' · ')}</span>}
                        />
                    ))}
                </ul>
            )}
        </div>
    );
}

function KnockoutView({ matches, t }: { matches: PublicFixtureCardMatch[]; t: Translate }) {
    const stages = useMemo(() => {
        const byStage = new Map<string, PublicFixtureCardMatch[]>();
        matches.forEach(match => {
            const key = match.stage || '';
            byStage.set(key, [...(byStage.get(key) ?? []), match]);
        });
        return Array.from(byStage.entries());
    }, [matches]);

    return (
        <div className="space-y-8">
            {stages.map(([stage, stageMatches]) => (
                <MatchPanel
                    key={stage || 'knockout'}
                    title={stage ? t(stageLabel(stage)) : t('Knockout stage')}
                    meta={`${stageMatches.filter(isCompleted).length}/${stageMatches.length}`}
                    matches={stageMatches}
                    eyebrow={match => match.display_code || match.match_code || (match.match_number ? matchNumberLabelFromParts(match.match_number, match.sport, match.category, match.event) : t('Match'))}
                    t={t}
                />
            ))}
        </div>
    );
}

function MatchPanel({ title, meta, matches, eyebrow, t }: { title: string; meta: string; matches: PublicFixtureCardMatch[]; eyebrow: (match: PublicFixtureCardMatch) => string; t: Translate }) {
    return (
        <section className="overflow-hidden rounded-2xl border border-[var(--public-dark-border)] bg-white shadow-[0_18px_50px_-40px_rgba(7,27,51,.7)]">
            <header className="flex items-center justify-between gap-3 border-b border-[var(--public-dark-border)] px-4 py-3 sm:px-5">
                <h3 className="text-sm font-black uppercase tracking-[.14em] text-[var(--public-text)]">{title}</h3>
                <span className="text-xs font-bold tabular-nums text-[var(--public-dark-faint)]">{meta} {t('Completed').toLowerCase()}</span>
            </header>
            <ul className="grid gap-px bg-[var(--public-dark-border)] lg:grid-cols-2 [&>li]:bg-white lg:[&>li:last-child:nth-child(odd)]:col-span-2">
                {matches.map(match => (
                    <PublicMatchRow key={match.id} match={match} hideMeta eyebrow={<span className="truncate">{eyebrow(match)}</span>} />
                ))}
            </ul>
        </section>
    );
}

const STAGE_LABELS: Record<string, string> = { semi_final: 'Semi Final', final: 'Final', bronze: 'Bronze Match', quarter_final: 'Quarter Final', upper_r1: 'Upper bracket round 1', lower_r1: 'Lower bracket round 1', upper_final: 'Upper bracket semi-final', lower_final: 'Lower bracket round 2 (3rd/4th)' };
const stageLabel = (stage: string) => STAGE_LABELS[stage] ?? stage.split(/[_\s-]+/).map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' ');

function formatUpdated(value: string | undefined, locale: string): string | null {
    if (!value) return null;
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return null;
    return new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Kuala_Lumpur' }).format(date);
}

function formatRange(start: string | null, end: string | null, locale: string): string {
    const format = (value: string) => new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(value));
    if (start && end && start !== end) return `${format(start)} – ${format(end)}`;
    return format((start || end) as string);
}
