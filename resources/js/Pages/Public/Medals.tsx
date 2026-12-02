import ParticipantLogo from '@/components/ParticipantLogo';
import PublicEmptyState from '@/components/PublicEmptyState';
import PublicErrorState from '@/components/PublicErrorState';
import PublicPageHero from '@/components/PublicPageHero';
import PublicSearchInput from '@/components/PublicSearchInput';
import PublicSectionHeading from '@/components/PublicSectionHeading';
import PublicStaleDataNotice from '@/components/PublicStaleDataNotice';
import PublicLayout from '@/Layouts/PublicLayout';
import { Button } from '@/components/ui/button';
import { localeTag, useI18n } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { Medal } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

type Translate = (key: string) => string;
type Team = { id: string; name: string; name_ms: string | null; logo_url: string | null; inverse_logo_url: string | null };
export type StandingRow = Team & { rank: number | null; gold: number; silver: number; bronze: number; total: number };
export type MedalEvent = {
    id: string;
    name: string;
    category: string | null;
    sport: string;
    sport_ms: string | null;
    sport_slug: string | null;
    end_date: string | null;
    gold: Team | null;
    silver: Team | null;
    bronze: Team | null;
};
type Stats = { events: number; decided: number; gold: number; silver: number; bronze: number };
type EventFilter = 'all' | 'decided' | 'pending';
type Props = {
    app_name: string;
    competition: { name: string; organization: string | null } | null;
    standings: StandingRow[];
    events: MedalEvent[];
    stats: Stats;
    updated_at?: string;
    error?: string | null;
};

const MEDALS = [
    { key: 'gold', label: 'Gold', short: 'G', dot: 'bg-amber-400' },
    { key: 'silver', label: 'Silver', short: 'S', dot: 'bg-slate-300' },
    { key: 'bronze', label: 'Bronze', short: 'B', dot: 'bg-orange-400' },
] as const;

const REFRESH_MS = 60000;

export default function PublicMedals({ app_name, competition, standings, events, stats, updated_at, error = null }: Props) {
    const { t, locale } = useI18n();
    const title = t('Medal standings');
    const intro = t('Official standings based on confirmed results.');

    // Results are approved throughout the day; keep the table fresh while the tab is open.
    useEffect(() => {
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: ['standings', 'events', 'stats', 'updated_at'] });
        }, REFRESH_MS);
        return () => window.clearInterval(timer);
    }, []);

    return (
        <PublicLayout title={`${title} | ${competition?.name || app_name}`} appName={app_name} current="medals" description={intro} canonical={route('public.medals')}>
            <main>
                {error && <div className="mx-auto max-w-7xl px-4 pt-8 sm:px-6"><PublicErrorState title={t('Directory unavailable')} description={t(error)} onRetry={() => router.reload()} /></div>}
                <PublicPageHero eyebrow={competition?.organization || t('Official competition')} title={title} intro={intro} icon={<Medal className="size-4" />}>
                    <HeroStats stats={stats} t={t} />
                </PublicPageHero>
                <div className="mx-auto max-w-7xl space-y-16 px-4 py-12 sm:px-6 sm:py-16">
                    <div className="flex justify-end"><PublicStaleDataNotice updatedAt={updated_at} /></div>
                    <StandingsTable standings={standings} hasMedals={stats.gold + stats.silver + stats.bronze > 0} t={t} locale={locale} />
                    <EventMedallists events={events} t={t} locale={locale} />
                </div>
            </main>
        </PublicLayout>
    );
}

function HeroStats({ stats, t }: { stats: Stats; t: Translate }) {
    const items = [
        { label: t('Events decided'), value: `${stats.decided}/${stats.events}` },
        { label: t('Gold'), value: stats.gold },
        { label: t('Silver'), value: stats.silver },
        { label: t('Bronze'), value: stats.bronze },
    ];

    return (
        <dl className="mt-8 grid max-w-3xl grid-cols-2 gap-px overflow-hidden rounded-2xl border border-white/10 bg-white/10 sm:grid-cols-4">
            {items.map(item => (
                <div key={item.label} className="bg-[var(--public-dark)] px-4 py-4 sm:px-5">
                    <dt className="text-xs font-bold uppercase tracking-[.14em] text-white/75">{item.label}</dt>
                    <dd className="mt-1 text-2xl font-black tabular-nums tracking-[-.03em] text-white sm:text-3xl">{item.value}</dd>
                </div>
            ))}
        </dl>
    );
}

export const teamDisplayName = (team: Pick<Team, 'name' | 'name_ms'>, locale: string) => (locale === 'ms' ? team.name_ms || team.name : team.name);

function StandingsTable({ standings, hasMedals, t, locale }: { standings: StandingRow[]; hasMedals: boolean; t: Translate; locale: string }) {
    if (standings.length === 0) return <PublicEmptyState text={t('No faculties published yet.')} />;

    return (
        <section aria-labelledby="medal-table-title">
            <PublicSectionHeading id="medal-table-title" title={t('Medal tally')} description={t('Ranked by gold, then silver, then bronze. Open a faculty to see its contingent.')} />
            {!hasMedals && <p className="mt-6 rounded-2xl border border-[var(--public-primary-border)] bg-[var(--public-primary-soft)] px-5 py-4 text-sm font-semibold text-[var(--public-text)]">{t('Medal standings will be updated after the final events are completed.')}</p>}
            <div className="mt-6 overflow-hidden rounded-2xl border border-[var(--public-dark-border)] bg-white">
                <table className="w-full text-sm">
                    <caption className="sr-only">{t('Medal tally')}</caption>
                    <thead className="bg-[var(--public-background)] text-xs font-bold uppercase tracking-wider text-[var(--public-dark-faint)]">
                        <tr>
                            <th scope="col" className="w-12 py-3 pl-4 text-left sm:pl-5">#</th>
                            <th scope="col" className="py-3 pr-2 text-left">{t('Faculty')}</th>
                            {MEDALS.map(medal => (
                                <th key={medal.key} scope="col" className="w-12 px-1 py-3 text-center sm:w-16">
                                    <span className="inline-flex items-center gap-1.5"><span aria-hidden="true" className={`size-2.5 rounded-full ${medal.dot}`} /><abbr title={t(medal.label)} className="no-underline"><span className="sm:hidden">{medal.short}</span><span className="hidden sm:inline">{t(medal.label)}</span></abbr></span>
                                </th>
                            ))}
                            <th scope="col" className="w-14 py-3 pl-1 pr-4 text-center sm:w-16 sm:pr-5">{t('Total')}</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-[var(--public-dark-border)]">
                        {standings.map(row => {
                            const name = teamDisplayName(row, locale);
                            const podium = row.rank !== null && row.rank <= 3;
                            return (
                                <tr key={row.id} className={podium ? 'bg-[var(--public-highlight-soft)]/40' : ''}>
                                    <td className="py-3 pl-4 sm:pl-5"><RankBadge rank={row.rank} /></td>
                                    <td className="py-3 pr-2">
                                        <Link href={route('public.athletes', { faculty: row.name })} className="flex min-h-11 min-w-0 items-center gap-3 rounded-lg font-bold text-[var(--public-text)] hover:text-[var(--public-primary)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]/40">
                                            <ParticipantLogo participant={{ ...row, name }} size="sm" alt="" />
                                            <span className="line-clamp-2 leading-snug">{name}</span>
                                        </Link>
                                    </td>
                                    {MEDALS.map(medal => <td key={medal.key} className="px-1 py-3 text-center tabular-nums text-[var(--public-text)]">{row[medal.key]}</td>)}
                                    <td className="py-3 pl-1 pr-4 text-center text-base font-black tabular-nums text-[var(--public-text)] sm:pr-5">{row.total}</td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

function RankBadge({ rank }: { rank: number | null }) {
    if (rank === null) return <span className="text-[var(--public-dark-faint)]">–</span>;
    const tone = rank === 1 ? 'bg-amber-400 text-[var(--public-dark)]' : rank === 2 ? 'bg-slate-300 text-[var(--public-dark)]' : rank === 3 ? 'bg-orange-400 text-[var(--public-dark)]' : 'bg-[var(--public-dark-soft)] text-[var(--public-text)]';
    return <span className={`inline-flex size-8 items-center justify-center rounded-lg text-sm font-black tabular-nums ${tone}`}>{rank}</span>;
}

export function filterMedalEvents(events: MedalEvent[], filter: EventFilter, query: string): MedalEvent[] {
    const normalized = query.trim().toLocaleLowerCase();
    return events.filter(event => {
        if (filter === 'decided' && !event.gold) return false;
        if (filter === 'pending' && event.gold) return false;
        if (!normalized) return true;
        return [event.name, event.category, event.sport, event.sport_ms, event.gold?.name, event.silver?.name, event.bronze?.name]
            .some(value => value?.toLocaleLowerCase().includes(normalized));
    });
}

function EventMedallists({ events, t, locale }: { events: MedalEvent[]; t: Translate; locale: string }) {
    const decidedCount = events.filter(event => event.gold).length;
    const [filter, setFilter] = useState<EventFilter>(() => (decidedCount > 0 ? 'all' : 'pending'));
    const [query, setQuery] = useState('');
    const visible = useMemo(() => filterMedalEvents(events, filter, query), [events, filter, query]);
    const bySport = useMemo(() => {
        const groups = new Map<string, MedalEvent[]>();
        visible.forEach(event => groups.set(event.sport, [...(groups.get(event.sport) ?? []), event]));
        return Array.from(groups.entries());
    }, [visible]);

    if (events.length === 0) return null;

    const filters: { value: EventFilter; label: string; count: number }[] = [
        { value: 'all', label: t('All'), count: events.length },
        { value: 'decided', label: t('Decided'), count: decidedCount },
        { value: 'pending', label: t('To be decided'), count: events.length - decidedCount },
    ];

    return (
        <section aria-labelledby="event-medallists-title">
            <PublicSectionHeading id="event-medallists-title" title={t('Medallists by event')} description={t('Medals come from the final and third-place match, the final league table, or the official times.')} />

            <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center">
                <div role="group" aria-label={t('Filter events')} className="flex flex-wrap gap-2">
                    {filters.map(option => (
                        <Button key={option.value} type="button" size="sm" variant={filter === option.value ? 'default' : 'outline'} aria-pressed={filter === option.value} onClick={() => setFilter(option.value)} className="min-h-10 gap-1.5 rounded-full px-3.5 text-xs font-bold">
                            {option.label}<span className="tabular-nums opacity-70">{option.count}</span>
                        </Button>
                    ))}
                </div>
                <PublicSearchInput value={query} onChange={setQuery} label={t('Search sport, event or faculty')} clearLabel={t('Clear search')} className="sm:ml-auto sm:w-80" />
            </div>

            {bySport.length === 0
                ? <div className="mt-6"><PublicEmptyState text={t('No events match your search.')} /></div>
                : (
                    <div className="mt-6 space-y-6">
                        {bySport.map(([sport, sportEvents]) => {
                            const first = sportEvents[0];
                            const sportName = locale === 'ms' ? first.sport_ms || sport : sport;
                            return (
                                <section key={sport} aria-label={sportName} className="overflow-hidden rounded-2xl border border-[var(--public-dark-border)] bg-white">
                                    <header className="flex items-center justify-between gap-3 border-b border-[var(--public-dark-border)] bg-[var(--public-background)] px-4 py-3 sm:px-5">
                                        <h3 className="text-base font-black text-[var(--public-text)]">{sportName}</h3>
                                        {first.sport_slug ? <Link href={route('public.sports.show', first.sport_slug)} className="text-xs font-bold text-[var(--public-primary)] hover:underline">{t('View sport')}</Link> : null}
                                    </header>
                                    <ul className="divide-y divide-[var(--public-dark-border)]">
                                        {sportEvents.map(event => <EventRow key={event.id} event={event} t={t} locale={locale} />)}
                                    </ul>
                                </section>
                            );
                        })}
                    </div>
                )}
        </section>
    );
}

function EventRow({ event, t, locale }: { event: MedalEvent; t: Translate; locale: string }) {
    const label = event.category && !event.name.includes(event.category) ? `${event.name} · ${event.category}` : event.name;

    return (
        <li className="grid gap-3 px-4 py-4 sm:px-5 lg:grid-cols-[minmax(0,14rem)_minmax(0,1fr)] lg:items-center">
            <p className="text-sm font-bold text-[var(--public-text)]">{label}</p>
            {event.gold ? (
                <ol className="grid gap-2 sm:grid-cols-3">
                    {MEDALS.map(medal => {
                        const team = event[medal.key];
                        return (
                            <li key={medal.key} className="flex min-w-0 items-center gap-2.5 rounded-xl bg-[var(--public-background)] px-3 py-2">
                                <span aria-hidden="true" className={`size-3 shrink-0 rounded-full ${medal.dot}`} />
                                <span className="sr-only">{t(medal.label)}:</span>
                                {team ? (
                                    <>
                                        <ParticipantLogo participant={{ ...team, name: teamDisplayName(team, locale) }} size="sm" alt="" />
                                        <span className="min-w-0 truncate text-sm font-semibold text-[var(--public-text)]">{teamDisplayName(team, locale)}</span>
                                    </>
                                ) : <span className="text-sm text-[var(--public-dark-faint)]">{t('To be decided')}</span>}
                            </li>
                        );
                    })}
                </ol>
            ) : (
                <p className="text-sm text-[var(--public-dark-faint)]">
                    {t('To be decided')}
                    {event.end_date ? <> · {t('Final by')} {new Intl.DateTimeFormat(localeTag(locale), { day: 'numeric', month: 'short', timeZone: 'Asia/Kuala_Lumpur' }).format(new Date(event.end_date))}</> : null}
                </p>
            )}
        </li>
    );
}
