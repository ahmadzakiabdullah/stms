import PublicEmptyState from '@/components/PublicEmptyState';
import PublicErrorState from '@/components/PublicErrorState';
import PublicPageHero from '@/components/PublicPageHero';
import PublicSearchInput from '@/components/PublicSearchInput';
import PublicSectionHeading from '@/components/PublicSectionHeading';
import PublicStaleDataNotice from '@/components/PublicStaleDataNotice';
import SafeImage from '@/components/SafeImage';
import PublicLayout from '@/Layouts/PublicLayout';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useI18n } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { ArrowRight, CalendarClock, ChevronLeft, ChevronRight, Expand, MapPin, X } from 'lucide-react';
import { type KeyboardEvent, useMemo, useRef, useState } from 'react';

type Translate = (key: string) => string;
type SportRef = { name: string; name_ms: string | null; slug: string | null };
type FixtureCounts = { total: number; upcoming: number; live: number; completed: number };
export type Venue = { name: string; sports: SportRef[]; events: number; fixtures: FixtureCounts; next_match_at: string | null };
type Stats = { venues: number; sports: number; fixtures: number; live: number };
type SortKey = 'name' | 'fixtures' | 'next';
type Props = {
    app_name: string;
    competition: { name: string; organization: string | null } | null;
    venues: Venue[];
    stats: Stats;
    updated_at?: string;
    error?: string | null;
};

const venueMaps = [
    { src: '/images/venues/venue-saf20-1.webp', alt: 'Map of SAF 20 sports venues at UTeM, group one' },
    { src: '/images/venues/venue-saf20-2.webp', alt: 'Map of SAF 20 sports venues at UTeM, group two' },
];

export default function PublicVenues({ app_name, competition, venues, stats, updated_at, error = null }: Props) {
    const { t, locale } = useI18n();
    const title = t('Venues');
    const intro = t('Competition locations and venues used for official fixtures.');

    return (
        <PublicLayout title={`${title} | ${competition?.name || app_name}`} appName={app_name} current="venues" description={intro} canonical={route('public.venues')}>
            <main>
                {error && <div className="mx-auto max-w-7xl px-4 pt-8 sm:px-6"><PublicErrorState title={t('Directory unavailable')} description={t(error)} onRetry={() => router.reload()} /></div>}
                <PublicPageHero eyebrow={competition?.organization || t('Official competition')} title={title} intro={intro} icon={<MapPin className="size-4" />}>
                    <HeroStats stats={stats} t={t} />
                </PublicPageHero>
                <div className="mx-auto max-w-7xl space-y-16 px-4 py-12 sm:px-6 sm:py-16">
                    <div>
                        <div className="mb-6 flex justify-end"><PublicStaleDataNotice updatedAt={updated_at} /></div>
                        {venues.length === 0
                            ? <PublicEmptyState text={t('The venue directory is not available yet.')} />
                            : <VenueDirectory venues={venues} t={t} locale={locale} />}
                    </div>
                    <VenueMaps t={t} />
                    <ScheduleCallout t={t} />
                </div>
            </main>
        </PublicLayout>
    );
}

function HeroStats({ stats, t }: { stats: Stats; t: Translate }) {
    const items = [
        { value: stats.venues, label: t('Venues') },
        { value: stats.sports, label: t('Sports') },
        { value: stats.fixtures, label: t('Fixtures') },
        { value: stats.live, label: t('Live now') },
    ];

    return (
        <dl className="mt-8 grid max-w-3xl grid-cols-2 gap-px overflow-hidden rounded-2xl border border-white/10 bg-white/10 sm:grid-cols-4">
            {items.map(item => (
                <div key={item.label} className="bg-[var(--public-dark)] px-4 py-4 sm:px-5">
                    <dt className="text-[11px] font-black uppercase tracking-[.16em] text-white/55">{item.label}</dt>
                    <dd className="mt-1 text-2xl font-black tabular-nums tracking-[-.03em] text-white sm:text-3xl">{item.value}</dd>
                </div>
            ))}
        </dl>
    );
}

const sportLabel = (sport: SportRef, locale: string) => locale === 'ms' ? (sport.name_ms || sport.name) : sport.name;

export function sortVenues(venues: Venue[], sort: SortKey): Venue[] {
    const byName = (a: Venue, b: Venue) => a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: 'base' });
    const nextTime = (venue: Venue) => venue.next_match_at ? Date.parse(venue.next_match_at) : Number.MAX_SAFE_INTEGER;

    return [...venues].sort((a, b) => {
        if (sort === 'fixtures') return (b.fixtures.total - a.fixtures.total) || byName(a, b);
        // Venues with a live match come first, then the soonest scheduled match.
        if (sort === 'next') return (Number(b.fixtures.live > 0) - Number(a.fixtures.live > 0)) || (nextTime(a) - nextTime(b)) || byName(a, b);
        return byName(a, b);
    });
}

function VenueDirectory({ venues, t, locale }: { venues: Venue[]; t: Translate; locale: string }) {
    const [query, setQuery] = useState('');
    const [sport, setSport] = useState('');
    const [sort, setSort] = useState<SortKey>('name');
    const normalized = query.trim().toLocaleLowerCase();

    const sports = useMemo(() => {
        const unique = new Map<string, SportRef>();
        venues.forEach(venue => venue.sports.forEach(item => unique.set(item.name, item)));
        return Array.from(unique.values()).sort((a, b) => sportLabel(a, locale).localeCompare(sportLabel(b, locale)));
    }, [venues, locale]);

    const visible = useMemo(() => sortVenues(venues.filter(venue => {
        if (sport && !venue.sports.some(item => item.name === sport)) return false;
        if (!normalized) return true;
        return [venue.name, ...venue.sports.flatMap(item => [item.name, item.name_ms])].some(value => value?.toLocaleLowerCase().includes(normalized));
    }), sort), [venues, sport, normalized, sort]);

    const reset = () => { setQuery(''); setSport(''); };

    return (
        <section aria-labelledby="venue-directory-title">
            <div className="flex flex-col justify-between gap-5 sm:flex-row sm:items-end">
                <PublicSectionHeading id="venue-directory-title" eyebrow={t('Competition locations')} title={t('Find your competition venue')} description={t('Search by venue or sport, then open the fixtures played there.')} />
                <Link href={route('public.schedule')} className="inline-flex min-h-11 items-center gap-2 self-start rounded-xl border border-[var(--public-dark-border)] bg-white px-4 text-sm font-black transition hover:border-[var(--public-primary-border)] hover:text-[var(--public-primary)] sm:self-auto">
                    {t('View full schedule')}
                    <ArrowRight className="size-4" aria-hidden="true" />
                </Link>
            </div>

            <div className="mt-8 grid gap-3 rounded-2xl border border-[var(--public-dark-border)] bg-white p-3 shadow-[0_24px_70px_-48px_rgba(7,27,51,.9)] sm:grid-cols-[minmax(0,1fr)_13rem_13rem]">
                <PublicSearchInput value={query} onChange={setQuery} label={t('Search venue or sport')} clearLabel={t('Clear search')} />
                <Select value={sport || 'all'} onValueChange={value => setSport(value === 'all' ? '' : value)}>
                    <SelectTrigger aria-label={t('Filter by sport')} className="h-11 rounded-xl bg-white text-sm font-semibold"><SelectValue placeholder={t('All Sports')} /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('All Sports')}</SelectItem>
                        {sports.map(item => <SelectItem key={item.name} value={item.name}>{sportLabel(item, locale)}</SelectItem>)}
                    </SelectContent>
                </Select>
                <Select value={sort} onValueChange={value => setSort(value as SortKey)}>
                    <SelectTrigger aria-label={t('Sort')} className="h-11 rounded-xl bg-white text-sm font-semibold"><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="name">{t('Name A–Z')}</SelectItem>
                        <SelectItem value="next">{t('Next match')}</SelectItem>
                        <SelectItem value="fixtures">{t('Most fixtures')}</SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <p aria-live="polite" className="mt-5 text-xs font-bold text-[var(--public-dark-faint)]">{t('Showing')} {visible.length} {t('of')} {venues.length} {t(venues.length === 1 ? 'venue' : 'venues')}</p>

            {visible.length === 0
                ? <div className="mt-3"><PublicEmptyState text={t('No venues match your search.')}><Button type="button" variant="outline" onClick={reset}>{t('Clear search')}</Button></PublicEmptyState></div>
                : <ul className="mt-3 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">{visible.map(venue => <li key={venue.name}><VenueCard venue={venue} t={t} locale={locale} /></li>)}</ul>}
        </section>
    );
}

function formatNextMatch(value: string, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        hour: 'numeric',
        minute: '2-digit',
        timeZone: 'Asia/Kuala_Lumpur',
    }).format(new Date(value));
}

function VenueCard({ venue, t, locale }: { venue: Venue; t: Translate; locale: string }) {
    const headingId = `venue-${venue.name.replace(/[^a-z0-9]+/gi, '-').toLowerCase()}`;
    const { fixtures } = venue;

    return (
        <article aria-labelledby={headingId} className="public-card public-card--secondary group flex h-full flex-col p-5 sm:p-6">
            <div className="flex items-start gap-4">
                <span className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-[var(--public-primary-soft)] text-[var(--public-primary)]">
                    <MapPin className="size-6" aria-hidden="true" />
                </span>
                <div className="min-w-0 flex-1">
                    <h3 id={headingId} className="text-lg font-black leading-tight tracking-[-.02em] text-[var(--public-text)]">{venue.name}</h3>
                    <p className="mt-1 text-xs font-semibold text-[var(--public-dark-faint)]">{t('Official competition venue')}</p>
                </div>
                {fixtures.live > 0 ? (
                    <span className="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-1 text-xs font-black text-red-700">
                        <span aria-hidden="true" className="size-2 animate-pulse rounded-full bg-red-600 motion-reduce:animate-none" />
                        {t('Live')} {fixtures.live}
                    </span>
                ) : null}
            </div>

            {venue.sports.length > 0 ? (
                <ul className="mt-4 flex flex-wrap gap-1.5" aria-label={t('Sports')}>
                    {venue.sports.map(item => <li key={item.name} className="rounded-md border border-[var(--public-primary-border)] bg-[var(--public-primary-soft)] px-2 py-0.5 text-xs font-bold text-[var(--public-primary)]">{sportLabel(item, locale)}</li>)}
                </ul>
            ) : null}

            <dl className="mt-5 grid grid-cols-3 divide-x divide-[var(--public-dark-border)] rounded-xl border border-[var(--public-dark-border)] bg-[var(--public-background)] text-center">
                <CardStat label={t('Upcoming')} value={fixtures.upcoming} />
                <CardStat label={t('Completed')} value={fixtures.completed} />
                <CardStat label={t('Events')} value={venue.events} />
            </dl>

            <p className="mt-4 flex items-start gap-2 text-sm font-semibold text-[var(--public-dark-faint)]">
                <CalendarClock className="mt-0.5 size-4 shrink-0 text-[var(--public-primary)]" aria-hidden="true" />
                {venue.next_match_at
                    ? <span>{t('Next match')}: <time dateTime={venue.next_match_at} className="font-black text-[var(--public-text)]">{formatNextMatch(venue.next_match_at, locale)}</time></span>
                    : <span>{t('No upcoming fixtures scheduled.')}</span>}
            </p>

            <div className="mt-auto pt-6">
                <Link href={route('public.schedule', { venue: venue.name })} className="inline-flex min-h-11 w-full items-center justify-between gap-2 rounded-xl border border-[var(--public-dark-border)] px-4 text-sm font-black text-[var(--public-primary)] transition hover:border-[var(--public-primary-border)] hover:bg-[var(--public-primary-soft)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]/40">
                    {t('View fixtures')}
                    <ArrowRight className="size-4 transition group-hover:translate-x-0.5" aria-hidden="true" />
                    <span className="sr-only">: {venue.name}</span>
                </Link>
            </div>
        </article>
    );
}

function CardStat({ label, value }: { label: string; value: number }) {
    return (
        <div className="px-2 py-3">
            <dt className="text-[10px] font-black uppercase tracking-wider text-[var(--public-dark-faint)]">{label}</dt>
            <dd className="mt-0.5 text-lg font-black tabular-nums text-[var(--public-text)]">{value}</dd>
        </div>
    );
}

function VenueMaps({ t }: { t: Translate }) {
    const [activeMap, setActiveMap] = useState<number | null>(null);
    const triggerRef = useRef<HTMLButtonElement | null>(null);
    const step = (delta: number) => setActiveMap(current => current === null ? current : (current + delta + venueMaps.length) % venueMaps.length);
    const onKeyDown = (event: KeyboardEvent) => {
        if (event.key === 'ArrowLeft') { event.preventDefault(); step(-1); }
        if (event.key === 'ArrowRight') { event.preventDefault(); step(1); }
    };

    return (
        <section aria-labelledby="venue-maps-title">
            <PublicSectionHeading id="venue-maps-title" eyebrow={t('Venue maps')} title={t('Explore the SAF 20 venue map')} description={t('Open the official venue maps to plan your route between competition locations at UTeM.')} />
            <div className="mt-6 grid gap-5 md:grid-cols-2">
                {venueMaps.map((map, index) => (
                    <button
                        key={map.src}
                        type="button"
                        onClick={event => { triggerRef.current = event.currentTarget; setActiveMap(index); }}
                        className="group overflow-hidden rounded-2xl border border-[var(--public-dark-border)] bg-white text-left transition hover:border-[var(--public-primary-border)] hover:shadow-[0_20px_45px_-30px_rgba(7,27,51,.8)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]/50"
                    >
                        <div className="flex aspect-[4/3] items-center justify-center overflow-hidden bg-[var(--public-dark)]/5 p-3">
                            <img src={map.src} alt={t(map.alt)} loading="lazy" className="h-full w-full object-contain transition duration-500 group-hover:scale-[1.02] motion-reduce:transition-none" />
                        </div>
                        <div className="flex items-center justify-between gap-3 border-t border-[var(--public-dark-border)] px-4 py-3">
                            <span className="text-sm font-black text-[var(--public-text)]">{t('Venue map')} {index + 1}</span>
                            <span className="inline-flex items-center gap-1.5 text-xs font-black text-[var(--public-primary)]"><Expand className="size-3.5" aria-hidden="true" />{t('Open map')}</span>
                        </div>
                    </button>
                ))}
            </div>

            <Dialog open={activeMap !== null} onOpenChange={open => { if (!open) setActiveMap(null); }}>
                {activeMap !== null && (
                    <DialogContent showCloseButton={false} onKeyDown={onKeyDown} onCloseAutoFocus={event => { event.preventDefault(); triggerRef.current?.focus(); }} className="flex max-h-[calc(100vh-2rem)] w-full max-w-5xl flex-col overflow-hidden rounded-3xl border-white/10 bg-[var(--public-dark)] p-4 text-white sm:max-w-5xl sm:p-6">
                        <div className="flex items-center justify-between gap-3">
                            <DialogTitle className="text-sm font-black">{t('Venue map')} {activeMap + 1} / {venueMaps.length}</DialogTitle>
                            <DialogDescription className="sr-only">{t('Use the arrows to browse maps')}</DialogDescription>
                            <DialogClose asChild>
                                <button type="button" aria-label={t('Close')} className="inline-flex size-11 shrink-0 items-center justify-center rounded-xl bg-white/10 text-white transition hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-highlight)]">
                                    <X className="size-5" />
                                </button>
                            </DialogClose>
                        </div>
                        <div className="relative mt-3 flex min-h-0 flex-1 items-center justify-center overflow-auto rounded-2xl bg-black/20 p-2 sm:p-4">
                            <img src={venueMaps[activeMap].src} alt={t(venueMaps[activeMap].alt)} className="max-h-[70vh] w-auto max-w-full object-contain" />
                            {venueMaps.length > 1 ? (
                                <>
                                    <MapNavButton direction="previous" label={t('Previous map')} onClick={() => step(-1)} />
                                    <MapNavButton direction="next" label={t('Next map')} onClick={() => step(1)} />
                                </>
                            ) : null}
                        </div>
                    </DialogContent>
                )}
            </Dialog>
        </section>
    );
}

function MapNavButton({ direction, label, onClick }: { direction: 'previous' | 'next'; label: string; onClick: () => void }) {
    const Icon = direction === 'previous' ? ChevronLeft : ChevronRight;

    return (
        <button type="button" onClick={onClick} aria-label={label} className={`absolute top-1/2 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-[var(--public-dark)]/85 text-white transition hover:bg-[var(--public-primary)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-highlight)] ${direction === 'previous' ? 'left-3' : 'right-3'}`}>
            <Icon className="size-5" />
        </button>
    );
}

function ScheduleCallout({ t }: { t: Translate }) {
    return (
        <div className="flex flex-col gap-4 rounded-3xl bg-[var(--public-dark)] p-6 text-white sm:flex-row sm:items-center sm:justify-between sm:p-8">
            <div className="flex items-center gap-4">
                <SafeImage src="/images/mascots/pose-tunjuk-arah.webp" alt={t('Mascot pointing toward venue directions')} loading="lazy" decoding="async" className="h-28 w-24 shrink-0 object-contain drop-shadow-xl sm:h-36 sm:w-32" />
                <div>
                    <p className="text-xs font-black uppercase tracking-[.18em] text-[var(--public-accent)]">{t('Plan your visit')}</p>
                    <p className="mt-2 max-w-2xl text-sm leading-6 text-white/70">{t('Find upcoming fixtures by sport, event, venue and time.')}</p>
                </div>
            </div>
            <Link href={route('public.schedule')} className="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-[var(--public-highlight)] px-4 text-sm font-black text-[var(--public-dark)] transition hover:brightness-105">
                {t('Explore schedule')}
                <ArrowRight className="size-4" aria-hidden="true" />
            </Link>
        </div>
    );
}
