import ParticipantLogo from '@/components/ParticipantLogo';
import { RoundPointsTable, type RoundPoints } from '@/components/RoundPointsTable';
import ParticipantName from '@/components/ParticipantName';
import PublicEmptyState from '@/components/PublicEmptyState';
import PublicFixtureCard, { type PublicFixtureCardMatch } from '@/components/PublicFixtureCard';
import PublicPageHero from '@/components/PublicPageHero';
import PublicLayout from '@/Layouts/PublicLayout';
import { useI18n } from '@/lib/i18n';
import { knockoutStageLabel, placeholderLabel } from '@/lib/knockout';
import { matchNumberLabelFromParts } from '@/lib/matchNumber';
import { decodePlacings, formatPerformance, formatPerformanceGap, type PerformanceKind } from '@/lib/performance';
import { router } from '@inertiajs/react';
import { ArrowRight, CalendarDays, ChevronDown, Clock3, FileText, GitBranch, Info, LayoutGrid, ListOrdered, MapPin, Timer, Trophy } from 'lucide-react';
import { type ComponentType, useEffect, useMemo, useState } from 'react';

type Match = PublicFixtureCardMatch;
type Team = { id: string; name: string; name_ms: string | null; short_name?: string | null; logo_url: string | null; inverse_logo_url: string | null };
type StandingRow = { rank: number; team: Team; played: number; won: number; drawn: number; lost: number; goals_for: number; goals_against: number; goal_difference: number; points: number; round_points?: RoundPoints };
type Group = { id: string; name: string; teams: { slot: string; team: Team }[]; standings: StandingRow[]; fixtures: Match[] };
type Quota = { mode: string | null; total: number | null; male: number | null; female: number | null; officials: number | null; min_male: number | null; min_female: number | null };
type PerformanceRow = { rank: number | null; team: Team; value: number | null; gap: number | null; status: 'ok' | 'dnf' | 'dns' | 'dq'; tie_decided?: boolean };
type RaceResult = { name: string; places: (Team | null)[]; points?: number[]; tiebreak?: boolean };
type RaceLanes = { name: string; lanes: (Team | null)[] };
type Performance = { official: boolean; order: 'asc' | 'desc'; kind?: PerformanceKind; seeded?: boolean; rows: PerformanceRow[]; races?: RaceResult[]; lanes?: RaceLanes[] };
type SportEvent = {
    id: string;
    name: string;
    /** The switcher label without the parts every event shares, e.g. "Lelaki". */
    short_label?: string;
    /** The event's path segment: /sports/bola-tampar/lelaki. */
    key?: string;
    category: string | null;
    format: string | null;
    start_date: string | null;
    end_date: string | null;
    venues: string[];
    quota: Quota;
    groups: Group[];
    /** Teams per group that go on to the knockout stage; null when the league ends at the table. */
    qualifiers?: number | null;
    knockout: Match[];
    performance?: Performance | null;
};
type SportDocument = { title: string; url: string; file_name: string; mime_type: string; file_size: number };
type Props = {
    app_name: string;
    competition: { name: string; organization: string | null } | null;
    sport: { name: string; name_ms?: string | null; slug: string; icon: string | null };
    events: SportEvent[];
    documents?: SportDocument[];
    updated_at?: string;
    /** The event named in the URL path, if any. */
    selected_event?: string | null;
};
type Translate = (key: string) => string;
type View = 'overview' | 'schedule' | 'knockout' | 'results' | 'info';
type StatusFilter = 'upcoming' | 'completed' | 'all';

const TIME_ZONE = 'Asia/Kuala_Lumpur';
const REFRESH_MS = 60_000;
const OVERVIEW_MATCHES = 8;
const FORM_LENGTH = 5;
const CARD = 'rounded-2xl border border-[var(--public-dark-border)] bg-white';

const eventLabel = (event: SportEvent) => event.category && !event.name.includes(event.category) ? `${event.name} · ${event.category}` : event.name;
const eventFixtures = (event: SportEvent) => [...event.groups.flatMap(group => group.fixtures), ...event.knockout];
const isCompleted = (match: Match) => match.status === 'completed';
const isLive = (match: Match) => match.status === 'in_progress';
const isUpcoming = (match: Match) => !isCompleted(match) && !isLive(match) && match.status !== 'cancelled';
const hasScore = (match: Match) => match.score_home != null && match.score_away != null;
const timeOf = (match: Match) => (match.scheduled_at ? new Date(match.scheduled_at).getTime() : Number.MAX_SAFE_INTEGER);
const byTime = (a: Match, b: Match) => timeOf(a) - timeOf(b) || (a.match_number ?? 0) - (b.match_number ?? 0);
const language = (locale: string) => (locale === 'ms' ? 'ms-MY' : 'en-MY');
const dayKey = (value: string | Date) => new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit', timeZone: TIME_ZONE }).format(new Date(value));
const matchCode = (match: Match) => match.display_code || match.match_code || (match.match_number ? matchNumberLabelFromParts(match.match_number, match.sport, match.category, match.event) : null);

export default function PublicSport({ app_name, competition, sport, events, documents = [], updated_at, selected_event }: Props) {
    const { t, locale } = useI18n();
    const sportName = locale === 'ms' ? (sport.name_ms || sport.name) : sport.name;
    const [activeId, setActiveId] = useState(() => events.find(event => event.id === selected_event)?.id ?? events[0]?.id ?? '');
    const active = events.find(event => event.id === activeId) ?? events[0];
    const activeKey = active?.key ?? active?.id;
    const eventUrl = (key?: string) => route('public.sports.show', key ? { sport: sport.slug, event: key } : { sport: sport.slug });

    // Each event has its own path (/sports/bola-tampar/lelaki); switching updates it in place.
    useEffect(() => {
        if (!activeKey || events.length < 2) return;
        try {
            const url = new URL(eventUrl(activeKey), window.location.origin);
            if (url.pathname !== window.location.pathname) window.history.replaceState(window.history.state, '', url.pathname + window.location.hash);
        } catch {
            // URL sync is a convenience only.
        }
    }, [activeKey, events.length, sport.slug]);

    // Keep scores current while a match is being played and the tab is open.
    const anyLive = useMemo(() => events.some(event => eventFixtures(event).some(isLive)), [events]);
    useEffect(() => {
        if (!anyLive) return;
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: ['events', 'updated_at'] });
        }, REFRESH_MS);
        return () => window.clearInterval(timer);
    }, [anyLive]);

    const teamName = (team: Team) => (locale === 'ms' ? team.name_ms || team.name : team.name);
    const updatedLabel = formatUpdated(updated_at, locale);
    const fixtures = useMemo(() => (active ? eventFixtures(active) : []), [active]);
    const completed = fixtures.filter(isCompleted).length;
    const progress = fixtures.length ? Math.round((completed / fixtures.length) * 100) : 0;

    return (
        <PublicLayout
            title={`${sportName} | ${competition?.name || app_name}`}
            appName={app_name}
            current="sports"
            description={t('Groups, standings and fixtures for every event in this sport.')}
            canonical={eventUrl(events.length > 1 ? activeKey : undefined)}
        >
            <main>
                <PublicPageHero
                    eyebrow={competition?.organization || t('Official competition')}
                    title={sportName}
                    breadcrumbParent={{ href: route('public.sports'), label: t('Sports Programme') }}
                    icon={<Trophy className="size-4" />}
                >
                    {active && (
                        <div className="mt-6 flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                            <ul className="flex flex-wrap gap-x-5 gap-y-2 text-sm text-white/80">
                                {(active.start_date || active.end_date) && (
                                    <li className="inline-flex items-center gap-1.5"><CalendarDays className="size-4 text-white/60" aria-hidden="true" />{formatRange(active.start_date, active.end_date, locale)}</li>
                                )}
                                <li className="inline-flex items-center gap-1.5"><MapPin className="size-4 text-white/60" aria-hidden="true" />{active.venues.length > 0 ? active.venues.join(', ') : t('Venue TBD')}</li>
                                {updatedLabel && <li className="inline-flex items-center gap-1.5"><Clock3 className="size-4 text-white/60" aria-hidden="true" />{t('Updated')} {updatedLabel}</li>}
                            </ul>
                            <div className="flex w-full flex-col gap-4 lg:w-96">
                                {events.length > 1 && (
                                    <div role="group" aria-label={t('Events')} className="flex flex-wrap gap-1 rounded-xl bg-white/10 p-1">
                                        {events.map(event => {
                                            const selected = event.id === active.id;
                                            return (
                                                <button
                                                    key={event.id}
                                                    type="button"
                                                    aria-pressed={selected}
                                                    title={eventLabel(event)}
                                                    onClick={() => setActiveId(event.id)}
                                                    className={`min-h-11 flex-1 basis-28 rounded-lg px-4 py-2 text-center text-sm leading-tight transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/60 ${
                                                        selected ? 'bg-white font-bold text-[var(--public-primary)]' : 'font-semibold text-white/80 hover:bg-white/10 hover:text-white'
                                                    }`}
                                                >
                                                    {event.short_label || eventLabel(event)}
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}
                                {fixtures.length > 0 && (
                                    <div>
                                        <div className="flex items-baseline justify-between gap-3 text-sm text-white/80">
                                            <span>{t('Event progress')}</span>
                                            <span className="tabular-nums"><b className="text-white">{completed}</b> / {fixtures.length} {t('matches')}</span>
                                        </div>
                                        <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-white/15" role="progressbar" aria-label={t('Event progress')} aria-valuenow={progress} aria-valuemin={0} aria-valuemax={100}>
                                            <div className="h-full rounded-full bg-[var(--public-highlight)]" style={{ width: `${progress}%` }} />
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>
                    )}
                </PublicPageHero>

                <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 sm:py-10">
                    {active ? <EventSection key={active.id} event={active} documents={documents} teamName={teamName} t={t} locale={locale} /> : <PublicEmptyState text={t('No fixtures published yet.')} />}
                </div>
            </main>
        </PublicLayout>
    );
}

function EventSection({ event, documents, teamName, t, locale }: { event: SportEvent; documents: SportDocument[]; teamName: (team: Team) => string; t: Translate; locale: string }) {
    const fixtures = useMemo(() => eventFixtures(event), [event]);
    // Timed (e.g. cycling), scored (e.g. tenpin bowling) and place-count (e.g. indoor rowing) events
    // have a ranking instead of groups and matches.
    const timed = event.format === 'timed' || event.format === 'scored' || event.format === 'placings' || event.format === 'race_points';
    // A seeded knockout ranks a qualification round, then plays its bracket.
    const seeded = event.format === 'seeded_knockout';
    const hasDraw = event.groups.length > 0 || event.knockout.length > 0;
    // Before the draw there is nothing to show in the overview, so open the event info instead.
    const [view, setView] = useState<View>(() => (timed ? 'results' : seeded ? (event.knockout.length > 0 ? 'knockout' : 'results') : hasDraw ? 'overview' : 'info'));

    const views: { id: View; label: string; icon: ComponentType<{ className?: string }>; count?: number }[] = timed ? [
        { id: 'results', label: t('Results'), icon: Timer },
        { id: 'info', label: t('Event info'), icon: Info, count: documents.length > 0 ? documents.length : undefined },
    ] : [
        ...(hasDraw && !seeded ? [{ id: 'overview' as View, label: t('Overview'), icon: LayoutGrid }] : []),
        ...(seeded ? [{ id: 'results' as View, label: t('Qualification'), icon: Timer }] : []),
        { id: 'schedule', label: t('Schedule'), icon: ListOrdered, count: fixtures.length },
        ...(event.knockout.length > 0 ? [{ id: 'knockout' as View, label: t('Knockout stage'), icon: GitBranch, count: event.knockout.length }] : []),
        { id: 'info', label: t('Event info'), icon: Info, count: documents.length > 0 ? documents.length : undefined },
    ];

    return (
        <section aria-label={eventLabel(event)}>
            {!timed && <NowStrip fixtures={fixtures} t={t} />}

            <div role="tablist" aria-label={eventLabel(event)} className="-mx-4 flex gap-1 overflow-x-auto border-b border-[var(--public-dark-border)] px-4 sm:mx-0 sm:px-0">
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
                            className={`-mb-px inline-flex min-h-12 shrink-0 items-center gap-2 border-b-[3px] px-3 text-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[var(--public-primary)]/40 ${
                                selected ? 'border-[var(--public-primary)] font-bold text-[var(--public-primary)]' : 'border-transparent font-semibold text-[var(--public-dark-faint)] hover:text-[var(--public-text)]'
                            }`}
                        >
                            <Icon className="size-4" />
                            {label}
                            {count !== undefined && <span className={`rounded-full px-1.5 text-xs tabular-nums ${selected ? 'bg-[var(--public-primary-soft)]' : 'bg-[var(--public-dark-soft)]'}`}>{count}</span>}
                        </button>
                    );
                })}
            </div>

            <div id={`panel-${event.id}-${view}`} role="tabpanel" className="mt-6">
                {view === 'overview' && <OverviewView event={event} fixtures={fixtures} teamName={teamName} t={t} locale={locale} onOpenSchedule={() => setView('schedule')} />}
                {view === 'schedule' && <ScheduleView event={event} fixtures={fixtures} t={t} locale={locale} />}
                {view === 'knockout' && <Bracket matches={event.knockout} t={t} locale={locale} />}
                {view === 'results' && <TimedResultsView performance={event.performance ?? null} heats={event.format === 'placings' || event.format === 'race_points' ? event.groups : []} teamName={teamName} t={t} />}
                {view === 'info' && <InfoView event={event} documents={documents} t={t} />}
            </div>
        </section>
    );
}

/** What a visitor looks for first: the match being played, the next ones, the latest scores. */
function NowStrip({ fixtures, t }: { fixtures: Match[]; t: Translate }) {
    const live = fixtures.filter(isLive).sort(byTime);
    const next = fixtures.filter(isUpcoming).sort(byTime).slice(0, live.length > 0 ? 1 : 2);
    const latest = fixtures.filter(match => isCompleted(match) && hasScore(match)).sort((a, b) => byTime(b, a)).slice(0, live.length > 0 ? 1 : 2);
    const panels = [
        { key: 'live', title: t('Live now'), matches: live, live: true },
        { key: 'next', title: t('Up next'), matches: next, live: false },
        { key: 'latest', title: t('Latest results'), matches: latest, live: false },
    ].filter(panel => panel.matches.length > 0);

    if (panels.length === 0) return null;

    return (
        <div className="mb-8 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            {panels.map(panel => (
                <section key={panel.key} aria-label={panel.title} className="min-w-0">
                    <h2 className={`mb-3 flex items-center gap-2 text-xs font-bold uppercase tracking-[.12em] ${panel.live ? 'text-red-700' : 'text-[var(--public-primary)]'}`}>
                        {panel.live && <span className="size-2 animate-pulse rounded-full bg-red-600 motion-reduce:animate-none" aria-hidden="true" />}
                        {panel.title}
                    </h2>
                    <div className="grid gap-3">
                        {panel.matches.map(match => <PublicFixtureCard key={match.id} match={match} compact />)}
                    </div>
                </section>
            ))}
        </div>
    );
}

function OverviewView({ event, fixtures, teamName, t, locale, onOpenSchedule }: { event: SportEvent; fixtures: Match[]; teamName: (team: Team) => string; t: Translate; locale: string; onOpenSchedule: () => void }) {
    const upcoming = fixtures.filter(match => !isCompleted(match) && match.status !== 'cancelled').sort(byTime);
    const showUpcoming = upcoming.length > 0;
    const shown = showUpcoming
        ? upcoming.slice(0, OVERVIEW_MATCHES)
        : fixtures.filter(isCompleted).sort((a, b) => byTime(b, a)).slice(0, OVERVIEW_MATCHES);
    const hasGroups = event.groups.length > 0;

    return (
        <div className="space-y-8">
            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
                <div className="min-w-0">
                    {hasGroups ? <Standings event={event} teamName={teamName} t={t} /> : <Bracket matches={event.knockout} t={t} locale={locale} />}
                </div>
                <section aria-labelledby={`overview-schedule-${event.id}`} className="min-w-0">
                    <header className="mb-1 flex items-center justify-between gap-3">
                        <h2 id={`overview-schedule-${event.id}`} className="public-display text-xl uppercase tracking-wide">{showUpcoming ? t('Upcoming') : t('Latest results')}</h2>
                        {fixtures.length > shown.length && (
                            <button type="button" onClick={onOpenSchedule} className="inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-semibold text-[var(--public-primary)] hover:bg-[var(--public-primary-soft)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]/40">
                                {t('View full schedule')}<ArrowRight className="size-4" aria-hidden="true" />
                            </button>
                        )}
                    </header>
                    {shown.length === 0 ? <PublicEmptyState text={t('No fixtures published yet.')} /> : <DayList matches={shown} t={t} locale={locale} />}
                </section>
            </div>
            {hasGroups && event.knockout.length > 0 && <Bracket matches={event.knockout} t={t} locale={locale} />}
        </div>
    );
}

/** Matches under one heading per day, in the order given. */
function DayList({ matches, t, locale, wide = false }: { matches: Match[]; t: Translate; locale: string; wide?: boolean }) {
    const days = useMemo(() => {
        const byDay = new Map<string, Match[]>();
        matches.forEach(match => {
            const key = match.scheduled_at ? dayKey(match.scheduled_at) : '';
            byDay.set(key, [...(byDay.get(key) ?? []), match]);
        });
        return Array.from(byDay.entries());
    }, [matches]);

    return (
        <div className="space-y-6">
            {days.map(([key, dayMatches]) => (
                <section key={key || 'unscheduled'} aria-label={dayLabel(key, t, locale)}>
                    <h3 className="mb-3 flex items-center gap-2 text-xs font-bold uppercase tracking-[.08em] text-[var(--public-dark-faint)]">
                        <CalendarDays className="size-4 text-[var(--public-primary)]" aria-hidden="true" />
                        {dayLabel(key, t, locale)}
                    </h3>
                    <div className={`grid gap-3 ${wide ? 'lg:grid-cols-2' : ''}`}>
                        {dayMatches.map(match => <PublicFixtureCard key={match.id} match={match} compact />)}
                    </div>
                </section>
            ))}
        </div>
    );
}

function ScheduleView({ event, fixtures, t, locale }: { event: SportEvent; fixtures: Match[]; t: Translate; locale: string }) {
    const [status, setStatus] = useState<StatusFilter>(() => (fixtures.some(match => !isCompleted(match)) ? 'upcoming' : 'all'));
    const [groupFilter, setGroupFilter] = useState<string>('all');
    const scopes = [
        { id: 'all', name: t('All') },
        ...(event.groups.length > 1 ? event.groups.map(group => ({ id: group.id, name: group.name })) : []),
        ...(event.groups.length > 1 && event.knockout.length > 0 ? [{ id: 'knockout', name: t('Knockout stage') }] : []),
    ];
    const matches = useMemo(() => {
        const inScope = groupFilter === 'all'
            ? fixtures
            : groupFilter === 'knockout' ? event.knockout : event.groups.find(group => group.id === groupFilter)?.fixtures ?? [];
        const filtered = inScope.filter(match => status === 'all' || (status === 'completed' ? isCompleted(match) : !isCompleted(match)));
        return [...filtered].sort(status === 'completed' ? (a, b) => byTime(b, a) : byTime);
    }, [event, fixtures, groupFilter, status]);

    if (fixtures.length === 0) return <PublicEmptyState text={t('The draw for this event has not been made yet.')} />;

    return (
        <section className="space-y-6">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <FilterChips label={t('Filter matches')} value={status} onChange={value => setStatus(value as StatusFilter)} options={[
                    { id: 'upcoming', name: t('Upcoming') },
                    { id: 'completed', name: t('Completed') },
                    { id: 'all', name: t('All') },
                ]} />
                {scopes.length > 1 && <FilterChips label={t('Groups')} value={groupFilter} onChange={setGroupFilter} options={scopes} />}
            </div>
            {matches.length === 0 ? <PublicEmptyState text={t('No matches in this view.')} /> : <DayList matches={matches} t={t} locale={locale} wide />}
        </section>
    );
}

function FilterChips({ label, value, onChange, options }: { label: string; value: string; onChange: (value: string) => void; options: { id: string; name: string }[] }) {
    return (
        <div className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
            <div className="flex min-w-max gap-2" role="group" aria-label={label}>
                {options.map(option => {
                    const selected = value === option.id;
                    return (
                        <button
                            key={option.id}
                            type="button"
                            aria-pressed={selected}
                            onClick={() => onChange(option.id)}
                            className={`min-h-9 rounded-full border px-3.5 text-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]/40 ${selected ? 'border-[var(--public-dark)] bg-[var(--public-dark)] font-bold text-white' : 'border-[var(--public-dark-border)] bg-white font-semibold text-[var(--public-dark-faint)] hover:text-[var(--public-text)]'}`}
                        >
                            {option.name}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

function Standings({ event, teamName, t }: { event: SportEvent; teamName: (team: Team) => string; t: Translate }) {
    const qualifiers = event.qualifiers ?? null;
    const anyStandings = event.groups.some(group => group.standings.length > 0);

    return (
        <div className="space-y-4">
            {event.groups.map(group => <GroupTable key={group.id} group={group} qualifiers={qualifiers} roundsOpen={event.format === 'league'} teamName={teamName} t={t} />)}
            <p className="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs leading-5 text-[var(--public-dark-faint)]">
                {qualifiers && anyStandings && (
                    <span className="inline-flex items-center gap-1.5"><span className="h-3.5 w-1 rounded-full bg-[var(--public-primary)]" aria-hidden="true" />{t('Qualifies for the knockout stage')}</span>
                )}
                <span>
                    {t('Group positions follow the official draw (A1, A2, ...). Only official results are counted in the standings.')}
                    {' '}<abbr title={t('Played')} className="no-underline">P</abbr> · <abbr title={t('Goal difference')} className="no-underline">+/-</abbr> · <abbr title={t('Points')} className="no-underline">{t('Pts')}</abbr>
                    {anyStandings && <> · {t('Form')}: {t('Most recent on the right.')}</>}
                </span>
            </p>
        </div>
    );
}

function GroupTable({ group, qualifiers, roundsOpen, teamName, t }: { group: Group; qualifiers: number | null; roundsOpen: boolean; teamName: (team: Team) => string; t: Translate }) {
    const slotByTeam = new Map(group.teams.map(({ slot, team }) => [team.id, slot]));
    const hasStandings = group.standings.length > 0;
    const rows = hasStandings
        ? group.standings.map(row => ({ ...row, slot: slotByTeam.get(row.team.id) ?? null }))
        : group.teams.map(({ slot, team }, index) => ({ rank: index + 1, team, slot, played: null, won: null, drawn: null, lost: null, goal_difference: null, points: null }));
    const played = group.fixtures.filter(isCompleted).length;
    const form = useMemo(() => teamForm(group.fixtures), [group.fixtures]);
    const dash = (value: number | null) => value ?? '–';
    const formLetter = { W: t('W').charAt(0), D: t('D').charAt(0), L: t('L').charAt(0) };
    const formWord = { W: t('W'), D: t('D'), L: t('L') };
    const formClass = { W: 'bg-[var(--public-primary)] text-white', D: 'bg-[var(--public-dark-soft)] text-[var(--public-text)] ring-1 ring-inset ring-[var(--public-dark-border)]', L: 'bg-red-600 text-white' };

    return (
        <article className={`${CARD} overflow-hidden`}>
            <header className="flex items-center justify-between gap-3 px-4 py-3 sm:px-5">
                <h2 className="public-display text-xl uppercase tracking-wide">{group.name}</h2>
                <span className="text-xs font-semibold tabular-nums text-[var(--public-dark-faint)]">{group.fixtures.length > 0 ? `${played}/${group.fixtures.length} ${t('matches')}` : `${group.teams.length} ${t('Teams')}`}</span>
            </header>

            {rows.length === 0 ? (
                <p className="border-t border-[var(--public-dark-border)] px-5 py-8 text-center text-sm text-[var(--public-dark-faint)]">{t('The draw for this event has not been made yet.')}</p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full text-sm tabular-nums">
                        <thead className="border-y border-[var(--public-dark-border)] bg-[var(--public-background)]">
                            <tr className="text-xs font-semibold text-[var(--public-dark-faint)]">
                                <th scope="col" className="w-10 py-2.5 pl-4 text-left sm:pl-5">#</th>
                                <th scope="col" className="py-2.5 pr-2 text-left">{t('Team')}</th>
                                <th scope="col" className="w-9 px-1 py-2.5 text-center"><abbr title={t('Played')} className="no-underline">P</abbr></th>
                                {(['W', 'D', 'L'] as const).map(key => <th key={key} scope="col" className="hidden w-9 px-1 py-2.5 text-center sm:table-cell"><abbr title={formWord[key]} className="no-underline">{formLetter[key]}</abbr></th>)}
                                <th scope="col" className="w-11 px-1 py-2.5 text-center"><abbr title={t('Goal difference')} className="no-underline">+/-</abbr></th>
                                <th scope="col" className="w-12 px-1 py-2.5 text-center">{t('Pts')}</th>
                                {hasStandings && <th scope="col" className="hidden w-32 py-2.5 pl-2 pr-4 text-left md:table-cell sm:pr-5">{t('Form')}</th>}
                                {!hasStandings && <th scope="col" className="w-2 pr-4 sm:pr-5"><span className="sr-only">—</span></th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-[var(--public-dark-border)]">
                            {rows.map(row => {
                                const qualified = hasStandings && qualifiers !== null && row.rank <= qualifiers;
                                const results = form.get(row.team.id) ?? [];
                                return (
                                    <tr key={row.team.id}>
                                        <td className="relative py-3 pl-4 font-bold text-[var(--public-text)] sm:pl-5">
                                            {qualified && <span className="absolute inset-y-2 left-0 w-1 rounded-r-full bg-[var(--public-primary)]" aria-hidden="true" />}
                                            {row.rank}
                                            {qualified && <span className="sr-only"> ({t('Qualifies for the knockout stage')})</span>}
                                        </td>
                                        <td className="py-3 pr-2">
                                            <span className="flex min-w-0 items-center gap-2.5">
                                                <ParticipantLogo participant={{ ...row.team, name: teamName(row.team) }} size="lg" shape="wide" className="h-10 w-20 sm:h-12 sm:w-24" alt="" />
                                                <span className="min-w-0">
                                                    <ParticipantName participant={row.team} className="line-clamp-2 font-bold leading-snug text-[var(--public-text)]" />
                                                    {row.slot && <span className="mt-0.5 inline-block rounded bg-[var(--public-dark-soft)] px-1.5 text-xs font-semibold text-[var(--public-dark-faint)]">{row.slot}</span>}
                                                </span>
                                            </span>
                                        </td>
                                        <td className="px-1 py-3 text-center">{dash(row.played)}</td>
                                        {[row.won, row.drawn, row.lost].map((value, index) => <td key={index} className="hidden px-1 py-3 text-center sm:table-cell">{dash(value)}</td>)}
                                        <td className="px-1 py-3 text-center">{row.goal_difference == null ? '–' : row.goal_difference > 0 ? `+${row.goal_difference}` : row.goal_difference}</td>
                                        <td className="px-1 py-3 text-center text-base font-bold text-[var(--public-text)]">{dash(row.points)}</td>
                                        {hasStandings && (
                                            <td className="hidden py-3 pl-2 pr-4 md:table-cell sm:pr-5">
                                                {results.length > 0 ? (
                                                    <span className="flex gap-1" role="img" aria-label={`${t('Form')}: ${results.map(result => formWord[result]).join(', ')}`}>
                                                        {results.map((result, index) => (
                                                            <span key={index} aria-hidden="true" className={`inline-flex size-5 items-center justify-center rounded text-[11px] font-bold ${formClass[result]}`}>{formLetter[result]}</span>
                                                        ))}
                                                    </span>
                                                ) : <span className="text-[var(--public-dark-faint)]">–</span>}
                                            </td>
                                        )}
                                        {!hasStandings && <td className="pr-4 sm:pr-5" />}
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
            {hasStandings && group.standings.some(row => (row.round_points ?? []).length > 0) && (
                <details open={roundsOpen} className="border-t border-[var(--public-dark-border)]">
                    <summary className="flex min-h-11 cursor-pointer select-none items-center px-4 text-sm font-semibold text-[var(--public-text)] sm:px-5">{t('Points by round')}</summary>
                    <RoundPointsTable
                        className="border-t border-[var(--public-dark-border)] text-[var(--public-text)]"
                        teams={group.standings.map(row => ({ id: row.team.id, label: row.team.short_name || teamName(row.team), title: teamName(row.team), points: row.points, round_points: row.round_points }))}
                    />
                </details>
            )}
        </article>
    );
}

/** Last results of each team from official group scores, oldest first. */
function teamForm(fixtures: Match[]): Map<string, ('W' | 'D' | 'L')[]> {
    const form = new Map<string, ('W' | 'D' | 'L')[]>();
    const add = (id: string | undefined, result: 'W' | 'D' | 'L') => {
        if (!id) return;
        form.set(id, [...(form.get(id) ?? []), result].slice(-FORM_LENGTH));
    };
    fixtures.filter(match => isCompleted(match) && hasScore(match)).sort(byTime).forEach(match => {
        const home = match.score_home!;
        const away = match.score_away!;
        add(match.home?.id, home > away ? 'W' : home < away ? 'L' : 'D');
        add(match.away?.id, away > home ? 'W' : away < home ? 'L' : 'D');
    });
    return form;
}

/** Bracket rounds left to right; the third-place match sits under the final. */
const BRACKET_COLUMNS: string[][] = [['quarter_final'], ['upper_r1', 'lower_r1'], ['semi_final', 'upper_final', 'lower_final'], ['final', 'bronze']];

/** The Plate (teams that miss the Cup) has its own bracket. */
const PLATE_COLUMNS: string[][] = [['plate_semi_final'], ['plate_final', 'plate_bronze']];

const isPlateStage = (stage: string | null | undefined) => (stage ?? '').startsWith('plate_');

function Bracket({ matches, t, locale }: { matches: Match[]; t: Translate; locale: string }) {
    const plate = useMemo(() => matches.filter(match => isPlateStage(match.stage)), [matches]);
    const main = useMemo(() => matches.filter(match => !isPlateStage(match.stage)), [matches]);

    if (matches.length === 0) return <PublicEmptyState text={t('No fixtures published yet.')} />;
    if (plate.length === 0) return <BracketSection matches={main} layout={BRACKET_COLUMNS} title={t('Knockout stage')} t={t} locale={locale} />;

    return (
        <div className="space-y-6">
            {main.length > 0 && <BracketSection matches={main} layout={BRACKET_COLUMNS} title={t('Cup')} t={t} locale={locale} />}
            <BracketSection matches={plate} layout={PLATE_COLUMNS} title={t('Plate')} t={t} locale={locale} />
        </div>
    );
}

function BracketSection({ matches, layout, title, t, locale }: { matches: Match[]; layout: string[][]; title: string; t: Translate; locale: string }) {
    const columns = useMemo(() => {
        const known = new Set(layout.flat());
        const fixed = layout.map(stages => stages.flatMap(stage => matches.filter(match => match.stage === stage).sort(byTime)));
        const other = matches.filter(match => !known.has(match.stage ?? '')).sort(byTime);
        return [...(other.length > 0 ? [other] : []), ...fixed].filter(column => column.length > 0);
    }, [matches, layout]);
    const pending = matches.some(match => !match.home || !match.away);

    return (
        <section aria-label={title} className={`${CARD} p-4 sm:p-5`}>
            <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h2 className="public-display text-xl uppercase tracking-wide">{title}</h2>
                {pending && <p className="text-xs text-[var(--public-dark-faint)]">{t('Teams are confirmed after the group stage.')}</p>}
            </div>
            <div className="-mx-4 mt-4 overflow-x-auto px-4 pb-1 sm:-mx-5 sm:px-5">
                <ol className="flex min-w-max items-center gap-3">
                    {columns.map((column, index) => (
                        <li key={index} className="flex items-center gap-3">
                            {index > 0 && <ArrowRight className="size-4 shrink-0 text-[var(--public-dark-faint)]" aria-hidden="true" />}
                            <div className="flex w-72 flex-col gap-3">
                                {column.map(match => <BracketMatch key={match.id} match={match} t={t} locale={locale} />)}
                            </div>
                        </li>
                    ))}
                </ol>
            </div>
        </section>
    );
}

function BracketMatch({ match, t, locale }: { match: Match; t: Translate; locale: string }) {
    const final = match.stage === 'final';
    const showScore = (isCompleted(match) || isLive(match)) && hasScore(match);
    const decided = isCompleted(match) && hasScore(match) && match.score_home !== match.score_away;
    const when = match.scheduled_at ? new Intl.DateTimeFormat(language(locale), { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: TIME_ZONE }).format(new Date(match.scheduled_at)) : null;
    const title = knockoutStageLabel(match.stage, match.round, t) || matchCode(match) || t('Match');
    const side = (team: Match['home'], placeholder: Match['home_placeholder'], score: number | null, won: boolean) => {
        const name = team ? (locale === 'ms' ? team.name_ms || team.name : team.name) : placeholderLabel(placeholder, locale) || t('TBD');
        return (
            <div className="flex min-h-12 items-center gap-2.5 border-t border-[var(--public-dark-border)] px-3 py-2">
                {team ? <ParticipantLogo participant={{ ...team, name }} size="sm" shape="wide" alt="" /> : <span className="h-9 w-[4.5rem] shrink-0 rounded-lg border border-dashed border-[var(--public-dark-border)]" aria-hidden="true" />}
                {team
                    ? <ParticipantName participant={team} className={`min-w-0 flex-1 truncate text-sm ${decided && !won ? 'font-medium text-[var(--public-dark-faint)]' : 'font-bold text-[var(--public-text)]'}`} />
                    : <span className="min-w-0 flex-1 truncate text-sm text-[var(--public-dark-faint)]">{name}</span>}
                {showScore && <span className={`text-sm font-bold tabular-nums ${isLive(match) ? 'text-red-700' : ''}`}>{score}</span>}
            </div>
        );
    };

    return (
        <article id={`match-${match.id}`} className={`overflow-hidden rounded-xl border bg-white ${final ? 'border-2 border-[var(--public-primary)]' : match.stage === 'bronze' ? 'border-dashed border-[var(--public-dark-border)]' : 'border-[var(--public-dark-border)]'}`}>
            <header className={`px-3 py-1.5 text-xs ${final ? 'bg-[var(--public-primary)] font-bold text-white' : 'bg-[var(--public-background)] font-semibold text-[var(--public-dark-faint)]'}`}>
                {[title, when, match.venue_label || match.venue].filter(Boolean).join(' · ')}
            </header>
            {side(match.home, match.home_placeholder, match.score_home, decided && match.score_home! > match.score_away!)}
            {side(match.away, match.away_placeholder, match.score_away, decided && match.score_away! > match.score_home!)}
            {match.result_pending && <p className="border-t border-[var(--public-dark-border)] bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-800">{t('Awaiting approval')}</p>}
        </article>
    );
}

function InfoView({ event, documents, t }: { event: SportEvent; documents: SportDocument[]; t: Translate }) {
    const { quota } = event;
    const hasTotal = (quota.mode === 'open_total' || quota.mode === 'mixed_total') && quota.total !== null;
    const quotaItems = [
        { label: t('Male'), value: quota.male, hint: quota.min_male ? `${t('Min')} ${quota.min_male}` : null },
        { label: t('Female'), value: quota.female, hint: quota.min_female ? `${t('Min')} ${quota.min_female}` : null },
        { label: t('Officials'), value: quota.officials, hint: null },
        ...(hasTotal ? [{ label: t('Max Total Athletes'), value: quota.total, hint: null }] : []),
    ];

    return (
        <div className="grid items-start gap-5 lg:grid-cols-2">
            <section aria-labelledby={`documents-${event.id}`} className={`${CARD} p-5 sm:p-6`}>
                <h2 id={`documents-${event.id}`} className="text-base font-bold text-[var(--public-text)]">{t('Rules & documents')}</h2>
                {documents.length === 0 ? (
                    <p className="mt-3 text-sm text-[var(--public-dark-faint)]">{t('No documents published yet.')}</p>
                ) : (
                    <ul className="mt-2 divide-y divide-[var(--public-dark-border)]">
                        {documents.map(document => (
                            <li key={document.url}>
                                <a href={document.url} target="_blank" rel="noopener noreferrer" className="-mx-2.5 flex min-h-11 items-center gap-2.5 rounded-lg px-2.5 py-2 text-sm font-semibold text-[var(--public-primary)] hover:bg-[var(--public-primary-soft)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]/40">
                                    <FileText className="size-4 shrink-0" aria-hidden="true" />
                                    <span className="min-w-0 flex-1">{publicDocumentTitle(document)}</span>
                                    <span className="shrink-0 text-xs font-semibold uppercase text-[var(--public-dark-faint)]">{document.file_name.split('.').pop()}</span>
                                </a>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section aria-labelledby={`managers-${event.id}`} className={`${CARD} p-5 sm:p-6`}>
                <h2 id={`managers-${event.id}`} className="text-base font-bold text-[var(--public-text)]">{t('For team managers')}</h2>
                <details className="group mt-2 border-t border-[var(--public-dark-border)]">
                    <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 text-sm font-semibold text-[var(--public-primary)] [&::-webkit-details-marker]:hidden">
                        {t('Squad quota per faculty')}
                        <ChevronDown className="size-4 transition group-open:rotate-180" aria-hidden="true" />
                    </summary>
                    <dl className={`grid grid-cols-2 gap-3 pb-1 pt-2 ${hasTotal ? 'sm:grid-cols-4' : 'sm:grid-cols-3'}`}>
                        {quotaItems.map(item => (
                            <div key={item.label} className="rounded-xl border border-[var(--public-dark-border)] bg-[var(--public-background)] px-4 py-3">
                                <dt className="text-xs font-semibold text-[var(--public-dark-faint)]">{item.label}</dt>
                                <dd className="mt-1 text-2xl font-bold tabular-nums text-[var(--public-text)]">{item.value ?? '—'}</dd>
                                {item.hint ? <dd className="text-xs font-semibold text-[var(--public-dark-faint)]">{item.hint}</dd> : null}
                            </div>
                        ))}
                    </dl>
                </details>
            </section>
        </div>
    );
}

/** Places kept per race of a place-count event: 1st, 2nd, 3rd and 4th (the tie-break). */
const RACE_PLACE_LABELS = ['1st place', '2nd place', '3rd place', '4th place'];

/** The heats of a place-count event (e.g. indoor rowing), from its groups: A1-A4 and B1-B4. */
function HeatsCard({ heats, t }: { heats: Group[]; t: Translate }) {
    return (
        <article className={`${CARD} overflow-hidden`}>
            <header className="px-4 py-3 sm:px-5">
                <h2 className="public-display text-xl uppercase tracking-wide">{t('Heats')}</h2>
            </header>
            <div className="grid gap-px border-t border-[var(--public-dark-border)] bg-[var(--public-dark-border)] sm:grid-cols-2">
                {heats.map(heat => (
                    <section key={heat.id} aria-label={heatLabel(heat.name, t)} className="bg-white">
                        <h3 className="bg-[var(--public-background)] px-4 py-2 text-xs font-bold uppercase tracking-wide text-[var(--public-dark-faint)] sm:px-5">{heatLabel(heat.name, t)}</h3>
                        <ol className="divide-y divide-[var(--public-dark-border)]">
                            {heat.teams.map(({ slot, team }) => (
                                <li key={slot} className="flex items-center gap-3 px-4 py-2.5 sm:px-5">
                                    <span className="w-8 shrink-0 text-sm font-bold tabular-nums text-[var(--public-dark-faint)]">{slot}</span>
                                    <ParticipantLogo participant={team} size="sm" shape="wide" alt="" />
                                    <ParticipantName participant={team} className="min-w-0 flex-1 truncate text-sm font-bold text-[var(--public-text)]" />
                                </li>
                            ))}
                        </ol>
                    </section>
                ))}
            </div>
        </article>
    );
}

/** "Group A" is shown as "Heat A". */
function heatLabel(name: string, t: Translate): string {
    const letter = /(?:^|\s)([A-Za-z])$/.exec(name.trim())?.[1];

    return letter ? `${t('Heat')} ${letter.toUpperCase()}` : name;
}

/** Lanes per heat of a race: lanes 1-4 race heat A, 5-8 heat B (four lanes on the water). */
const LANES_PER_HEAT = 4;

/** The lane draw of each race (e.g. kayak TK1 and TK2 heats), shown before the races. */
function LanesCard({ races, t }: { races: RaceLanes[]; t: Translate }) {
    return (
        <article className={`${CARD} overflow-hidden`}>
            <header className="px-4 py-3 sm:px-5">
                <h2 className="public-display text-xl uppercase tracking-wide">{t('Lane draw')}</h2>
            </header>
            <div className="grid gap-px border-t border-[var(--public-dark-border)] bg-[var(--public-dark-border)] lg:grid-cols-2">
                {races.map((race, index) => (
                    <section key={`${race.name}-${index}`} aria-label={race.name} className="bg-white">
                        <h3 className="bg-[var(--public-background)] px-4 py-2 text-xs font-bold uppercase tracking-wide text-[var(--public-text)] sm:px-5">{race.name}</h3>
                        <div className="grid grid-cols-2 divide-x divide-[var(--public-dark-border)]">
                            {[0, 1].map(heat => (
                                <div key={heat}>
                                    <p className="px-3 pt-2 text-[0.7rem] font-semibold uppercase tracking-wide text-[var(--public-dark-faint)] sm:px-4">{t('Heat')} {String.fromCharCode(65 + heat)}</p>
                                    <ol>
                                        {race.lanes.slice(heat * LANES_PER_HEAT, (heat + 1) * LANES_PER_HEAT).map((team, offset) => (
                                            <li key={offset} className="flex items-center gap-2 px-3 py-1.5 text-sm sm:px-4">
                                                <span className="w-12 shrink-0 text-xs font-semibold tabular-nums text-[var(--public-dark-faint)]">{t('Lane')} {heat * LANES_PER_HEAT + offset + 1}</span>
                                                {team ? (
                                                    <>
                                                        <ParticipantLogo participant={team} size="sm" shape="wide" className="hidden sm:inline-flex" alt="" />
                                                        <span className="truncate font-bold text-[var(--public-text)]">{team.short_name || team.name}</span>
                                                    </>
                                                ) : <span className="text-[var(--public-dark-faint)]">–</span>}
                                            </li>
                                        ))}
                                    </ol>
                                </div>
                            ))}
                        </div>
                    </section>
                ))}
            </div>
        </article>
    );
}

/** The top four of each race of an official place-count event. */
function RaceResultsCard({ races, t }: { races: RaceResult[]; t: Translate }) {
    // Race-points events (e.g. kayak) show each place's points and mark the tie-break race.
    return (
        <article className={`${CARD} overflow-hidden`}>
            <header className="px-4 py-3 sm:px-5">
                <h2 className="public-display text-xl uppercase tracking-wide">{t('Results by race')}</h2>
            </header>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[36rem] text-sm">
                    <thead className="border-y border-[var(--public-dark-border)] bg-[var(--public-background)]">
                        <tr className="text-xs font-semibold text-[var(--public-dark-faint)]">
                            <th scope="col" className="py-2.5 pl-4 pr-2 text-left sm:pl-5">{t('Race')}</th>
                            {RACE_PLACE_LABELS.map(label => <th key={label} scope="col" className="px-2 py-2.5 text-left last:pr-4 sm:last:pr-5">{t(label)}</th>)}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-[var(--public-dark-border)]">
                        {races.map((race, index) => (
                            <tr key={`${race.name}-${index}`}>
                                <th scope="row" className="py-3 pl-4 pr-2 text-left font-bold text-[var(--public-text)] sm:pl-5">
                                    {race.name}
                                    {race.tiebreak && <span className="ml-1.5 rounded bg-[var(--public-background)] px-1.5 py-0.5 text-[0.65rem] font-semibold uppercase tracking-wide text-[var(--public-dark-faint)]">{t('Tie-break')}</span>}
                                </th>
                                {RACE_PLACE_LABELS.map((label, place) => {
                                    const team = race.places[place] ?? null;
                                    return (
                                        <td key={label} className="px-2 py-3 last:pr-4 sm:last:pr-5">
                                            {team ? (
                                                <span className="flex min-w-0 items-center gap-2">
                                                    <ParticipantLogo participant={team} size="sm" shape="wide" className="hidden sm:inline-flex" alt="" />
                                                    <span className="truncate font-bold text-[var(--public-text)]">{team.short_name || team.name}</span>
                                                    {race.points && <span className="shrink-0 text-xs font-semibold tabular-nums text-[var(--public-dark-faint)]">{race.points[place] ?? 0} {t('pts')}</span>}
                                                </span>
                                            ) : <span className="text-[var(--public-dark-faint)]">–</span>}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </article>
    );
}

function TimedResultsView({ performance, heats, teamName, t }: { performance: Performance | null; heats: Group[]; teamName: (team: Team) => string; t: Translate }) {
    const lanes = performance?.lanes ?? [];
    const heatsCard = (
        <>
            {heats.some(heat => heat.teams.length > 0) && <HeatsCard heats={heats.filter(heat => heat.teams.length > 0)} t={t} />}
            {lanes.length > 0 && <LanesCard races={lanes} t={t} />}
        </>
    );

    if (!performance || performance.rows.length === 0) {
        return (
            <div className="space-y-6">
                {heatsCard}
                <PublicEmptyState text={t('Results will appear here once they are official.')} />
            </div>
        );
    }

    const statusLabel: Record<PerformanceRow['status'], string> = { ok: '', dnf: 'DNF', dns: 'DNS', dq: 'DQ' };
    // Points (seeded knockout qualification or scored event) or times (timed event).
    const kind: PerformanceKind = performance.kind ?? 'time';
    const qualification = performance.seeded ?? kind === 'points';
    // Place counts show as four columns (1st, 2nd, 3rd, 4th) instead of one value and a gap.
    const placings = kind === 'placings';
    // Race points (e.g. kayak) show one total; the races show where the points came from.
    const racePoints = kind === 'race_points';
    const tiebreakRace = (performance.races ?? []).find(race => race.tiebreak)?.name;
    const placeCounts = (row: PerformanceRow): [number, number, number, number] | null =>
        row.status === 'ok' && row.value !== null ? decodePlacings(row.value) : null;
    const races = (performance.races ?? []).filter(race => race.places.some(Boolean));
    // Teams still level after every tie-break, placed by the organisers.
    const tieDecided = performance.rows.some(row => row.tie_decided);

    return (
        <div className="space-y-6">
        {heatsCard}
        {(placings || racePoints) && races.length > 0 && <RaceResultsCard races={races} t={t} />}
        <article className={`${CARD} overflow-hidden`}>
            <header className="flex items-center justify-between gap-3 px-4 py-3 sm:px-5">
                <h2 className="public-display text-xl uppercase tracking-wide">{qualification ? t('Qualification ranking') : performance.official ? t('Official results') : t('Results')}</h2>
                <span className="text-xs font-semibold text-[var(--public-dark-faint)]">{qualification ? t('Seeds the knockout bracket') : placings ? t('Most 1st places ranks first, then 2nd, 3rd and 4th') : racePoints ? t('Most points ranks first') : performance.order === 'asc' ? t('Fastest time ranks first') : t('Highest value ranks first')}</span>
            </header>
            {placings && (
                <p className="border-t border-[var(--public-dark-border)] px-4 py-2.5 text-xs text-[var(--public-dark-faint)] sm:px-5">
                    {t('Places are counted across all the finals in this event.')}
                </p>
            )}
            {racePoints && (
                <p className="border-t border-[var(--public-dark-border)] px-4 py-2.5 text-xs text-[var(--public-dark-faint)] sm:px-5">
                    {t('Points are added up across all the finals in this event.')}
                    {tiebreakRace && ` ${t('A tie on points is decided by the result of')} ${tiebreakRace}.`}
                </p>
            )}
            {!performance.official && (
                <p className="border-t border-[var(--public-dark-border)] bg-[var(--public-background)] px-4 py-2.5 text-xs font-semibold text-[var(--public-dark-faint)] sm:px-5">
                    {placings ? t('No results yet. Place counts and rankings will appear once they are official.') : racePoints ? t('No results yet. Points and rankings will appear once they are official.') : t('No results yet. Times and rankings will appear once they are official.')}
                </p>
            )}
            <table className="w-full text-sm">
                <thead className="border-y border-[var(--public-dark-border)] bg-[var(--public-background)]">
                    <tr className="text-xs font-semibold text-[var(--public-dark-faint)]">
                        <th scope="col" className="w-12 py-2.5 pl-4 text-left sm:pl-5">#</th>
                        <th scope="col" className="py-2.5 pr-2 text-left">{t('Faculty')}</th>
                        {placings ? (
                            ['1st', '2nd', '3rd', '4th'].map((label, place) => (
                                <th key={label} scope="col" className={`w-11 px-1 py-2.5 text-center sm:w-16 ${place === 3 ? 'pr-4 sm:pr-5' : ''}`}>{t(label)}</th>
                            ))
                        ) : (
                            <>
                                <th scope="col" className={`px-2 py-2.5 text-right ${racePoints ? 'pr-4 sm:pr-5' : ''}`}>{t(racePoints ? 'Points' : kind === 'points' ? 'Score' : 'Time')}</th>
                                {!racePoints && <th scope="col" className="hidden py-2.5 pl-2 pr-4 text-right sm:table-cell sm:pr-5">{t('Gap')}</th>}
                            </>
                        )}
                    </tr>
                </thead>
                <tbody className="divide-y divide-[var(--public-dark-border)]">
                    {performance.rows.map(row => (
                        <tr key={row.team.id} className={row.rank === 1 ? 'bg-[var(--public-primary-soft)]/50' : ''}>
                            <td className="py-3 pl-4 font-bold tabular-nums text-[var(--public-text)] sm:pl-5">{row.rank ?? '–'}{row.tie_decided && <sup aria-label={t('Tie decided by the organisers')}>*</sup>}</td>
                            <td className="py-3 pr-2">
                                <span className="flex min-w-0 items-center gap-2.5">
                                    <ParticipantLogo participant={{ ...row.team, name: teamName(row.team) }} size="lg" shape="wide" className="h-10 w-20 sm:h-12 sm:w-24" alt="" />
                                    <ParticipantName participant={row.team} className="line-clamp-2 font-bold leading-snug text-[var(--public-text)]" />
                                </span>
                            </td>
                            {placings ? (
                                row.status === 'ok' ? (
                                    [0, 1, 2, 3].map(place => (
                                        <td key={place} className={`px-1 py-3 text-center font-bold tabular-nums text-[var(--public-text)] ${place === 3 ? 'pr-4 sm:pr-5' : ''}`}>{placeCounts(row)?.[place] ?? '–'}</td>
                                    ))
                                ) : (
                                    <td colSpan={4} className="px-1 py-3 pr-4 text-center font-bold text-[var(--public-text)] sm:pr-5">{statusLabel[row.status]}</td>
                                )
                            ) : (
                                <>
                                    <td className={`px-2 py-3 text-right font-bold tabular-nums text-[var(--public-text)] ${racePoints ? 'pr-4 sm:pr-5' : ''}`}>{row.status === 'ok' ? formatPerformance(row.value, kind) || '–' : statusLabel[row.status]}</td>
                                    {!racePoints && <td className="hidden py-3 pl-2 pr-4 text-right tabular-nums text-[var(--public-dark-faint)] sm:table-cell sm:pr-5">{formatPerformanceGap(row.gap, kind)}</td>}
                                </>
                            )}
                        </tr>
                    ))}
                </tbody>
            </table>
            {tieDecided && (
                <p className="border-t border-[var(--public-dark-border)] px-4 py-2.5 text-xs text-[var(--public-dark-faint)] sm:px-5">
                    * {t('These teams were level after every tie-break; the organisers decided their places.')}
                </p>
            )}
        </article>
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

/** "Today · Thursday, 3 Dec", "Tomorrow · …" or the weekday and date. */
function dayLabel(key: string, t: Translate, locale: string): string {
    if (!key) return t('Date to be announced');
    const [year, month, day] = key.split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day, 4));
    const label = new Intl.DateTimeFormat(language(locale), { weekday: 'long', day: 'numeric', month: 'short', timeZone: TIME_ZONE }).format(date);
    const today = dayKey(new Date());
    const tomorrow = dayKey(new Date(Date.now() + 86_400_000));
    if (key === today) return `${t('Today')} · ${label}`;
    if (key === tomorrow) return `${t('Tomorrow')} · ${label}`;
    return label;
}

function formatUpdated(value: string | undefined, locale: string): string | null {
    if (!value) return null;
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return null;
    return new Intl.DateTimeFormat(language(locale), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: TIME_ZONE }).format(date);
}

function formatRange(start: string | null, end: string | null, locale: string): string {
    const format = (value: string) => new Intl.DateTimeFormat(language(locale), { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(value));
    if (start && end && start !== end) return `${format(start)} – ${format(end)}`;
    return format((start || end) as string);
}
