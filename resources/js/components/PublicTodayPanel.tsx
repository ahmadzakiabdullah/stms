import { type PublicMatch } from '@/components/PublicMatchCard';
import PublicMatchRow from '@/components/PublicMatchRow';
import { useI18n } from '@/lib/i18n';
import { scheduleMatchUrl } from '@/lib/scheduleLink';
import { SportIcon } from '@/lib/sportIcons';
import { Link } from '@inertiajs/react';
import { ArrowRight, CalendarDays, ChevronDown, Star } from 'lucide-react';
import { useMemo, useState } from 'react';

type Props = {
    matches: PublicMatch[];
    myFacultyId: string | null;
    loading: boolean;
};

/** Even, so the two-column list never ends on a lone row before "show all". */
const COLLAPSED = 10;
const MINE = '__mine__';
const ALL = '';

const statusRank = (status: string) => (status === 'in_progress' ? 0 : status === 'completed' ? 2 : 1);
const time = (match: PublicMatch) => (match.scheduled_at ? new Date(match.scheduled_at).getTime() : Number.MAX_SAFE_INTEGER);

/**
 * Live first, then what is still to come in time order, then today's results newest first:
 * a morning's finished matches should not push the afternoon out of view.
 */
export const orderTodayMatches = (matches: PublicMatch[]) => [...matches].sort((a, b) => {
    const rank = statusRank(a.status) - statusRank(b.status);
    if (rank !== 0) return rank;
    return a.status === 'completed' ? time(b) - time(a) : time(a) - time(b);
});

/** Every match scheduled today, filterable by sport or by the visitor's own faculty. */
export default function PublicTodayPanel({ matches, myFacultyId, loading }: Props) {
    const { t } = useI18n();
    const [filter, setFilter] = useState(ALL);
    const [expanded, setExpanded] = useState(false);
    const scheduleUrl = route('public.schedule');

    const mine = useMemo(() => (myFacultyId ? matches.filter((match) => match.home?.id === myFacultyId || match.away?.id === myFacultyId) : []), [matches, myFacultyId]);
    const sports = useMemo(() => {
        const counts = new Map<string, number>();
        matches.forEach((match) => match.sport && counts.set(match.sport, (counts.get(match.sport) ?? 0) + 1));
        return [...counts.entries()].sort(([a], [b]) => a.localeCompare(b));
    }, [matches]);

    // A filter can outlive its matches (faculty changed, sport finished): fall back to all.
    const active = filter === MINE ? (mine.length > 0 ? MINE : ALL) : sports.some(([sport]) => sport === filter) ? filter : ALL;
    const filtered = active === MINE ? mine : active ? matches.filter((match) => match.sport === active) : matches;
    const ordered = useMemo(() => orderTodayMatches(filtered), [filtered]);
    const visible = expanded ? ordered : ordered.slice(0, COLLAPSED);
    const choose = (value: string) => {
        setFilter(value);
        setExpanded(false);
    };

    return (
        <div id="today" className="scroll-mt-24 overflow-hidden rounded-2xl border border-[var(--public-dark-border)] bg-white shadow-[0_18px_50px_-40px_rgba(7,27,51,.7)]">
            <div className="flex items-center justify-between gap-3 border-b border-[var(--public-dark-border)] px-4 py-3.5 sm:px-5">
                <div className="flex min-w-0 items-center gap-3">
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[var(--public-primary-soft)] text-[var(--public-primary)]"><CalendarDays className="size-4" aria-hidden="true" /></span>
                    <h3 className="truncate text-base font-black text-[var(--public-text)] sm:text-lg">{t("Today's matches")}</h3>
                    <span className="rounded-full bg-[var(--public-dark-soft)] px-2 py-0.5 text-xs font-black tabular-nums text-[var(--public-dark-faint)]">{matches.length}</span>
                </div>
                <Link href={scheduleUrl} className="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-2 py-1.5 text-xs font-black text-[var(--public-primary)] transition hover:underline">
                    {t('View full schedule')}<ArrowRight className="size-3.5" aria-hidden="true" />
                </Link>
            </div>

            <div role="group" aria-label={t('Filter matches')} className="flex gap-2 overflow-x-auto border-b border-[var(--public-dark-border)] px-4 py-3 sm:flex-wrap sm:px-5">
                <FilterChip pressed={active === ALL} onClick={() => choose(ALL)} label={t('All')} count={matches.length} />
                {mine.length > 0 && <FilterChip pressed={active === MINE} onClick={() => choose(MINE)} label={t('My faculty')} count={mine.length} icon={<Star className="size-3.5 fill-current" aria-hidden="true" />} />}
                {sports.map(([sport, count]) => <FilterChip key={sport} pressed={active === sport} onClick={() => choose(sport)} label={sport} count={count} icon={<SportIcon name={sport} className="text-xs leading-none" />} />)}
            </div>

            <ul aria-busy={loading} className={`grid gap-px bg-[var(--public-dark-border)] transition-opacity lg:grid-cols-2 [&>li]:bg-white lg:[&>li:last-child:nth-child(odd)]:col-span-2 ${loading ? 'opacity-60' : ''}`}>
                {visible.map((match) => <PublicMatchRow key={match.id} match={match} href={scheduleMatchUrl(match.id)} />)}
            </ul>

            {ordered.length > COLLAPSED && (
                <button type="button" onClick={() => setExpanded((value) => !value)} aria-expanded={expanded} className="flex min-h-12 w-full items-center justify-center gap-1.5 border-t border-[var(--public-dark-border)] text-sm font-black text-[var(--public-primary)] transition hover:bg-[var(--public-primary-soft)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[var(--public-primary)]">
                    {expanded ? t('Show fewer') : `${t('Show all')} (${ordered.length})`}
                    <ChevronDown className={`size-4 transition-transform ${expanded ? 'rotate-180' : ''}`} aria-hidden="true" />
                </button>
            )}
        </div>
    );
}

function FilterChip({ pressed, onClick, label, count, icon }: { pressed: boolean; onClick: () => void; label: string; count: number; icon?: React.ReactNode }) {
    return (
        <button type="button" aria-pressed={pressed} onClick={onClick} className={`inline-flex min-h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-3 text-xs font-black transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)] ${pressed ? 'border-[var(--public-primary)] bg-[var(--public-primary)] text-white' : 'border-[var(--public-dark-border)] bg-white text-[var(--public-text)] hover:border-[var(--public-primary-border)]'}`}>
            {icon}{label}<span className={`tabular-nums ${pressed ? 'text-white/80' : 'text-[var(--public-dark-faint)]'}`}>{count}</span>
        </button>
    );
}
