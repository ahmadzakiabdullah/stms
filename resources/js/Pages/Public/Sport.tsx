import ParticipantLogo from '@/components/ParticipantLogo';
import PublicEmptyState from '@/components/PublicEmptyState';
import PublicFixtureCard, { type PublicFixtureCardMatch } from '@/components/PublicFixtureCard';
import PublicPageHero from '@/components/PublicPageHero';
import PublicSectionHeading from '@/components/PublicSectionHeading';
import PublicStaleDataNotice from '@/components/PublicStaleDataNotice';
import PublicLayout from '@/Layouts/PublicLayout';
import { useI18n } from '@/lib/i18n';
import { CalendarDays, MapPin, Trophy, Users } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

type Team = { id: string; name: string; name_ms: string | null; logo_url: string | null; inverse_logo_url: string | null };
type StandingRow = { rank: number; team: Team; played: number; won: number; drawn: number; lost: number; goals_for: number; goals_against: number; goal_difference: number; points: number };
type Group = { id: string; name: string; teams: { slot: string; team: Team }[]; standings: StandingRow[]; fixtures: PublicFixtureCardMatch[] };
type SportEvent = { id: string; name: string; category: string | null; format: string | null; start_date: string | null; end_date: string | null; venues: string[]; groups: Group[]; knockout: PublicFixtureCardMatch[] };
type Props = {
    app_name: string;
    competition: { name: string; organization: string | null } | null;
    sport: { name: string; slug: string; icon: string | null };
    events: SportEvent[];
    updated_at?: string;
};

const eventLabel = (event: SportEvent) => event.category && !event.name.includes(event.category) ? `${event.name} · ${event.category}` : event.name;

export default function PublicSport({ app_name, competition, sport, events, updated_at }: Props) {
    const { t, locale } = useI18n();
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

    const teamName = (team: Team) => (locale === 'ms' ? team.name_ms || team.name : team.name);

    return (
        <PublicLayout
            title={`${sport.name} | ${competition?.name || app_name}`}
            appName={app_name}
            current="sports"
            description={t('Groups, standings and fixtures for every event in this sport.')}
            canonical={route('public.sports.show', sport.slug)}
        >
            <main>
                <PublicPageHero
                    eyebrow={competition?.organization || t('Official competition')}
                    title={sport.name}
                    intro={t('Groups, standings and fixtures for every event in this sport.')}
                    breadcrumbParent={{ href: route('public.sports'), label: t('Sports Programme') }}
                    icon={<Trophy className="size-4" />}
                />
                <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-14">
                    <div className="mb-6 flex justify-end"><PublicStaleDataNotice updatedAt={updated_at} /></div>

                    {events.length > 1 && (
                        <nav aria-label={t('Events')} className="-mx-4 mb-8 overflow-x-auto px-4 sm:mx-0 sm:px-0">
                            <div role="tablist" className="flex min-w-max gap-2">
                                {events.map(event => {
                                    const selected = event.id === active?.id;
                                    return (
                                        <button
                                            key={event.id}
                                            type="button"
                                            role="tab"
                                            aria-selected={selected}
                                            onClick={() => setActiveId(event.id)}
                                            className={`min-h-11 rounded-xl border px-4 text-sm font-black transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]/40 ${
                                                selected
                                                    ? 'border-[var(--public-primary)] bg-[var(--public-primary)] text-white'
                                                    : 'border-[var(--public-dark-border)] bg-white text-[var(--public-text)] hover:border-[var(--public-primary-border)] hover:text-[var(--public-primary)]'
                                            }`}
                                        >
                                            {eventLabel(event)}
                                        </button>
                                    );
                                })}
                            </div>
                        </nav>
                    )}

                    {active ? <EventSection key={active.id} event={active} teamName={teamName} t={t} locale={locale} /> : <PublicEmptyState text={t('No fixtures published yet.')} />}
                </div>
            </main>
        </PublicLayout>
    );
}

function EventSection({ event, teamName, t, locale }: { event: SportEvent; teamName: (team: Team) => string; t: (key: string) => string; locale: string }) {
    const groupFixtures = useMemo(
        () => event.groups.flatMap(group => group.fixtures).sort((a, b) => (a.match_number ?? 0) - (b.match_number ?? 0)),
        [event.groups],
    );
    const rounds = useMemo(() => {
        const byRound = new Map<string, PublicFixtureCardMatch[]>();
        groupFixtures.forEach(match => {
            const key = String(match.round ?? '-');
            byRound.set(key, [...(byRound.get(key) ?? []), match]);
        });
        return Array.from(byRound.entries());
    }, [groupFixtures]);

    return (
        <section aria-labelledby={`event-${event.id}`} className="space-y-12">
            <header>
                <h2 id={`event-${event.id}`} className="text-2xl font-black tracking-[-.02em] sm:text-3xl">{eventLabel(event)}</h2>
                <div className="mt-3 flex flex-wrap gap-2 text-xs font-bold">
                    {(event.start_date || event.end_date) && (
                        <span className="inline-flex items-center gap-1.5 rounded-lg border border-[var(--public-primary-border)] bg-[var(--public-primary-soft)] px-2.5 py-1.5 text-[var(--public-primary)]">
                            <CalendarDays className="size-3.5" aria-hidden="true" />
                            {formatRange(event.start_date, event.end_date, locale)}
                        </span>
                    )}
                    <span className="inline-flex items-center gap-1.5 rounded-lg border border-[var(--public-dark-border)] bg-white px-2.5 py-1.5 text-[var(--public-dark-faint)]">
                        <MapPin className="size-3.5 text-[var(--public-primary)]" aria-hidden="true" />
                        {event.venues.length > 0 ? event.venues.join(', ') : t('Venue TBD')}
                    </span>
                </div>
            </header>

            <div>
                <PublicSectionHeading title={t('Groups')} description={t('Group positions follow the official draw (A1, A2, ...). Only official results are counted in the standings.')} />
                {event.groups.length === 0 ? (
                    <div className="mt-4"><PublicEmptyState text={t('The draw for this event has not been made yet.')} /></div>
                ) : (
                    <div className="mt-5 grid gap-5 lg:grid-cols-2">
                        {event.groups.map(group => <GroupCard key={group.id} group={group} teamName={teamName} t={t} />)}
                    </div>
                )}
            </div>

            {event.groups.length > 0 && (
                <div>
                    <PublicSectionHeading title={t('Group matches')} />
                    {rounds.length === 0 ? (
                        <div className="mt-4"><PublicEmptyState text={t('No fixtures published yet.')} /></div>
                    ) : (
                        <div className="mt-5 space-y-8">
                            {rounds.map(([round, matches]) => (
                                <div key={round}>
                                    <h3 className="mb-3 text-xs font-black uppercase tracking-[.16em] text-[var(--public-dark-faint)]">{t('Round')} {round}</h3>
                                    <div className="grid gap-3 md:grid-cols-2">
                                        {matches.map(match => <PublicFixtureCard key={match.id} match={match} />)}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}

            {event.knockout.length > 0 && (
                <div>
                    <PublicSectionHeading title={t('Knockout stage')} />
                    <div className="mt-5 grid gap-3 md:grid-cols-2">
                        {event.knockout.map(match => <PublicFixtureCard key={match.id} match={match} />)}
                    </div>
                </div>
            )}
        </section>
    );
}

function GroupCard({ group, teamName, t }: { group: Group; teamName: (team: Team) => string; t: (key: string) => string }) {
    return (
        <article className="public-card overflow-hidden p-0">
            <header className="flex items-center justify-between gap-3 border-b border-[var(--public-dark-border)] bg-[var(--public-dark)] px-5 py-3 text-white">
                <h3 className="text-lg font-black tracking-[-.02em]">{group.name}</h3>
                <span className="inline-flex items-center gap-1.5 text-xs font-bold text-white/70"><Users className="size-3.5" aria-hidden="true" />{group.teams.length}</span>
            </header>

            <ol className="divide-y divide-[var(--public-dark-border)]">
                {group.teams.map(({ slot, team }) => (
                    <li key={team.id} className="flex items-center gap-3 px-5 py-3">
                        <span className="flex h-8 w-10 shrink-0 items-center justify-center rounded-lg bg-[var(--public-primary-soft)] text-sm font-black tabular-nums text-[var(--public-primary)]">{slot}</span>
                        <ParticipantLogo participant={team} size="md" alt="" />
                        <span className="min-w-0 flex-1 text-sm font-bold leading-snug">{teamName(team)}</span>
                    </li>
                ))}
            </ol>

            <div className="border-t border-[var(--public-dark-border)] px-5 py-4">
                <h4 className="text-xs font-black uppercase tracking-[.16em] text-[var(--public-dark-faint)]">{t('Standings')}</h4>
                {group.standings.length === 0 ? (
                    <p className="mt-2 text-sm text-[var(--public-dark-faint)]">{t('Standings will appear once official results are recorded.')}</p>
                ) : (
                    <div className="-mx-5 mt-2 overflow-x-auto px-5">
                        <table className="w-full min-w-[30rem] text-sm">
                            <thead>
                                <tr className="text-left text-xs font-black text-[var(--public-dark-faint)]">
                                    <th scope="col" className="py-2 pr-2">#</th>
                                    <th scope="col" className="py-2 pr-2">{t('Team')}</th>
                                    {[t('Played'), t('W'), t('D'), t('L'), '+/-', t('Pts')].map(label => (
                                        <th key={label} scope="col" className="px-1.5 py-2 text-center">{label}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-[var(--public-dark-border)]">
                                {group.standings.map(row => (
                                    <tr key={row.team.id}>
                                        <td className="py-2 pr-2 font-black tabular-nums">{row.rank}</td>
                                        <td className="py-2 pr-2">
                                            <span className="flex items-center gap-2">
                                                <ParticipantLogo participant={row.team} size="sm" alt="" />
                                                <span className="font-bold leading-snug">{teamName(row.team)}</span>
                                            </span>
                                        </td>
                                        {[row.played, row.won, row.drawn, row.lost].map((value, index) => (
                                            <td key={index} className="px-1.5 py-2 text-center tabular-nums">{value}</td>
                                        ))}
                                        <td className="px-1.5 py-2 text-center tabular-nums">{row.goal_difference > 0 ? `+${row.goal_difference}` : row.goal_difference}</td>
                                        <td className="px-1.5 py-2 text-center font-black tabular-nums">{row.points}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </article>
    );
}

function formatRange(start: string | null, end: string | null, locale: string): string {
    const format = (value: string) => new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(value));
    if (start && end && start !== end) return `${format(start)} – ${format(end)}`;
    return format((start || end) as string);
}
