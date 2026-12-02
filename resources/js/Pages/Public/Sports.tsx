import PublicEmptyState from '@/components/PublicEmptyState';
import PublicErrorState from '@/components/PublicErrorState';
import PublicPageHero from '@/components/PublicPageHero';
import PublicSearchInput from '@/components/PublicSearchInput';
import PublicSectionHeading from '@/components/PublicSectionHeading';
import PublicStaleDataNotice from '@/components/PublicStaleDataNotice';
import SafeImage from '@/components/SafeImage';
import PublicLayout from '@/Layouts/PublicLayout';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { localeTag, useI18n } from '@/lib/i18n';
import { SportIcon } from '@/lib/sportIcons';
import { Link, router } from '@inertiajs/react';
import { ArrowRight, CalendarDays, FileText, MapPin, Trophy } from 'lucide-react';
import { useMemo, useState } from 'react';

type Translate = (key: string) => string;
export type SportSummary = {
    name: string;
    name_ms: string | null;
    slug: string | null;
    icon: string | null;
    categories: string[];
    events: number;
    start_date: string | null;
    end_date: string | null;
    venues: string[];
    has_groups: boolean;
    has_entries?: boolean;
    documents: number;
};
type Stats = { sports: number; events: number; venues: number; days: number };
type SortKey = 'name' | 'date' | 'events';
type Props = {
    app_name: string;
    competition: { name: string; organization: string | null } | null;
    sports: SportSummary[];
    stats: Stats;
    updated_at?: string;
    error?: string | null;
};

const MAX_VENUES = 2;

export default function PublicSports({ app_name, competition, sports, stats, updated_at, error = null }: Props) {
    const { t, locale } = useI18n();
    const title = t('Sports Programme');
    const intro = t('Explore the official sports and events in this competition.');

    return (
        <PublicLayout title={`${title} | ${competition?.name || app_name}`} appName={app_name} current="sports" description={intro} canonical={route('public.sports')}>
            <main>
                {error && <div className="mx-auto max-w-7xl px-4 pt-8 sm:px-6"><PublicErrorState title={t('Directory unavailable')} description={t(error)} onRetry={() => router.reload()} /></div>}
                <PublicPageHero eyebrow={competition?.organization || t('Official competition')} title={title} intro={intro} icon={<Trophy className="size-4" />}>
                    <HeroStats stats={stats} t={t} />
                </PublicPageHero>
                <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 sm:py-16">
                    <div className="mb-6 flex justify-end"><PublicStaleDataNotice updatedAt={updated_at} /></div>
                    {sports.length === 0
                        ? <PublicEmptyState text={t('No sports published yet.')} />
                        : <SportsDirectory sports={sports} t={t} locale={locale} />}
                </div>
            </main>
        </PublicLayout>
    );
}

function HeroStats({ stats, t }: { stats: Stats; t: Translate }) {
    const items = [
        { value: stats.sports, label: t('Sports') },
        { value: stats.events, label: t('Events') },
        { value: stats.venues, label: t('Venues') },
        { value: stats.days, label: t('Competition days') },
    ];

    return (
        <dl className="mt-8 grid max-w-3xl grid-cols-2 gap-px overflow-hidden rounded-2xl border border-white/10 bg-white/10 sm:grid-cols-4">
            {items.map(item => (
                <div key={item.label} className="bg-[var(--public-dark)] px-4 py-4 sm:px-5">
                    <dt className="text-xs font-black uppercase tracking-[.16em] text-white/75">{item.label}</dt>
                    <dd className="mt-1 text-2xl font-black tabular-nums tracking-[-.03em] text-white sm:text-3xl">{item.value}</dd>
                </div>
            ))}
        </dl>
    );
}

export function sportDisplayName(sport: Pick<SportSummary, 'name' | 'name_ms'>, locale: string): string {
    return locale === 'ms' ? (sport.name_ms || sport.name) : sport.name;
}

export function sortSports(sports: SportSummary[], sort: SortKey, locale: string): SportSummary[] {
    const byName = (a: SportSummary, b: SportSummary) => sportDisplayName(a, locale).localeCompare(sportDisplayName(b, locale));
    // Undated sports go last when sorting by date.
    const startOf = (sport: SportSummary) => sport.start_date ?? '9999-12-31';

    return [...sports].sort((a, b) => {
        if (sort === 'date') return startOf(a).localeCompare(startOf(b)) || byName(a, b);
        if (sort === 'events') return (b.events - a.events) || byName(a, b);
        return byName(a, b);
    });
}

function SportsDirectory({ sports, t, locale }: { sports: SportSummary[]; t: Translate; locale: string }) {
    const [query, setQuery] = useState('');
    const [category, setCategory] = useState('');
    const [sort, setSort] = useState<SortKey>('name');
    const normalized = query.trim().toLocaleLowerCase();

    const categories = useMemo(() => {
        const counts = new Map<string, number>();
        sports.forEach(sport => sport.categories.forEach(name => counts.set(name, (counts.get(name) ?? 0) + 1)));
        return Array.from(counts.entries()).sort((a, b) => a[0].localeCompare(b[0]));
    }, [sports]);

    const visible = useMemo(() => {
        const matches = sports.filter(sport => {
            if (category && !sport.categories.includes(category)) return false;
            if (!normalized) return true;
            return [sport.name, sport.name_ms, ...sport.categories, ...sport.venues].some(value => value?.toLocaleLowerCase().includes(normalized));
        });
        return sortSports(matches, sort, locale);
    }, [sports, normalized, category, sort, locale]);

    const sortOptions: { value: SortKey; label: string }[] = [
        { value: 'name', label: t('Name A–Z') },
        { value: 'date', label: t('Starting soonest') },
        { value: 'events', label: t('Most events') },
    ];
    const clearFilters = () => { setQuery(''); setCategory(''); };

    return (
        <section aria-labelledby="sports-directory-title">
            <div className="flex flex-col justify-between gap-5 sm:flex-row sm:items-end">
                <PublicSectionHeading id="sports-directory-title" title={t('Explore the sports')} description={t('Open a sport to see its events, groups, fixtures and rules.')} />
                <Link href={route('public.schedule')} className="inline-flex min-h-11 items-center gap-2 self-start rounded-xl border border-[var(--public-dark-border)] bg-white px-4 text-sm font-black transition hover:border-[var(--public-primary-border)] hover:text-[var(--public-primary)] sm:self-auto">{t('View full schedule')}<ArrowRight className="size-4" aria-hidden="true" /></Link>
            </div>

            <div className="mt-8 flex flex-col gap-3 rounded-2xl border border-[var(--public-dark-border)] bg-white p-3 shadow-[0_24px_70px_-48px_rgba(7,27,51,.9)] sm:flex-row sm:items-center">
                <PublicSearchInput value={query} onChange={setQuery} label={t('Search sport, category or venue')} clearLabel={t('Clear search')} className="flex-1" />
                <Select value={sort} onValueChange={value => setSort(value as SortKey)}>
                    <SelectTrigger aria-label={t('Sort')} className="h-11 rounded-xl bg-white text-sm font-semibold sm:w-56"><SelectValue /></SelectTrigger>
                    <SelectContent>{sortOptions.map(option => <SelectItem key={option.value} value={option.value}>{option.label}</SelectItem>)}</SelectContent>
                </Select>
            </div>

            {categories.length > 1 ? (
                <div role="group" aria-label={t('Filter by category')} className="mt-4 flex flex-wrap items-center gap-2">
                    <Button type="button" variant={category === '' ? 'default' : 'outline'} size="sm" onClick={() => setCategory('')} aria-pressed={category === ''} className="min-h-9 rounded-full px-3 text-xs font-black uppercase tracking-wider">{t('All')}</Button>
                    {categories.map(([name, count]) => (
                        <Button key={name} type="button" variant={category === name ? 'default' : 'outline'} size="sm" onClick={() => setCategory(previous => (previous === name ? '' : name))} aria-pressed={category === name} className="min-h-9 gap-1.5 rounded-full px-3 text-xs font-black uppercase tracking-wider">
                            {name}
                            <span className="tabular-nums opacity-70">{count}</span>
                        </Button>
                    ))}
                </div>
            ) : null}

            <p aria-live="polite" className="mt-5 text-xs font-bold text-[var(--public-dark-faint)]">{t('Showing')} {visible.length} {t('of')} {sports.length} {t('sports')}</p>

            {visible.length === 0
                ? <div className="mt-3"><PublicEmptyState text={t('No sports match your search.')}><Button type="button" variant="outline" onClick={clearFilters}>{t('Clear filters')}</Button></PublicEmptyState></div>
                : <ul className="mt-3 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">{visible.map(sport => <li key={sport.slug ?? sport.name}><SportCard sport={sport} t={t} locale={locale} /></li>)}</ul>}
        </section>
    );
}

function SportCard({ sport, t, locale }: { sport: SportSummary; t: Translate; locale: string }) {
    const name = sportDisplayName(sport, locale);
    const altName = locale === 'ms' ? (sport.name_ms ? sport.name : null) : sport.name_ms;
    const href = sport.slug ? route('public.sports.show', sport.slug) : route('public.schedule', { sport: sport.name });
    const actionLabel = sport.slug ? (sport.has_groups ? t('View groups & standings') : sport.has_entries ? t('View results') : t('View events')) : t('View fixtures');
    const shownVenues = sport.venues.slice(0, MAX_VENUES);
    const hiddenVenues = sport.venues.length - shownVenues.length;

    return (
        <Link href={href} className="public-card group flex h-full flex-col p-5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]/40 sm:p-6">
            <div className="flex items-start gap-4">
                <span className="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-[var(--public-primary-soft)] text-[var(--public-primary)] sm:size-20">
                    <SafeImage src={sport.icon} alt="" className="size-full object-contain p-1" fallback={<SportIcon name={sport.name} className="text-4xl leading-none" />} />
                </span>
                <div className="min-w-0 flex-1">
                    <h3 className="text-lg font-black leading-tight tracking-[-.02em] text-[var(--public-text)]">{name}</h3>
                    {altName && altName !== name ? <p className="mt-0.5 text-xs font-semibold text-[var(--public-dark-faint)]">{altName}</p> : null}
                    {sport.categories.length > 0 ? (
                        <ul className="mt-2.5 flex flex-wrap gap-1.5">
                            {sport.categories.map(label => <li key={label} className="rounded-md border border-[var(--public-primary-border)] bg-[var(--public-primary-soft)] px-2 py-0.5 text-xs font-bold text-[var(--public-primary)]">{label}</li>)}
                        </ul>
                    ) : null}
                </div>
            </div>

            <dl className="mt-5 space-y-2.5 text-sm">
                <div className="flex items-start gap-2.5">
                    <dt className="mt-0.5"><CalendarDays className="size-4 text-[var(--public-primary)]" aria-hidden="true" /><span className="sr-only">{t('Dates')}</span></dt>
                    <dd className="font-bold text-[var(--public-text)]">{formatDateRange(sport.start_date, sport.end_date, locale, t)}</dd>
                </div>
                <div className="flex items-start gap-2.5">
                    <dt className="mt-0.5"><MapPin className="size-4 text-[var(--public-primary)]" aria-hidden="true" /><span className="sr-only">{t('Venues')}</span></dt>
                    <dd className="font-semibold leading-5 text-[var(--public-dark-faint)]">
                        {shownVenues.length > 0 ? shownVenues.join(', ') : t('Venue TBD')}
                        {hiddenVenues > 0 ? <span className="ml-1 whitespace-nowrap font-bold">+{hiddenVenues} {t('more')}</span> : null}
                    </dd>
                </div>
            </dl>

            <div className="mt-auto pt-6"><div className="flex items-center justify-between gap-3 border-t border-[var(--public-dark-border)] pt-4">
                <p className="flex items-center gap-3 text-xs font-bold text-[var(--public-dark-faint)]">
                    <span><b className="font-black tabular-nums text-[var(--public-text)]">{sport.events}</b> {t(sport.events === 1 ? 'event' : 'events')}</span>
                    {sport.documents > 0 ? <span className="inline-flex items-center gap-1"><FileText className="size-3.5" aria-hidden="true" />{t('Rules')}</span> : null}
                </p>
                <span className="inline-flex items-center gap-1 text-xs font-black text-[var(--public-primary)]">{actionLabel}<ArrowRight className="size-3.5 transition group-hover:translate-x-0.5" aria-hidden="true" /></span>
            </div></div>
        </Link>
    );
}

function formatDateRange(start: string | null, end: string | null, locale: string, t: Translate): string {
    if (!start && !end) return t('Date to be announced');
    const format = (value: string) => new Intl.DateTimeFormat(localeTag(locale), { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Kuala_Lumpur' }).format(new Date(value));
    if (!start) return format(end!);
    if (!end || start === end) return format(start);
    return `${format(start)} – ${format(end)}`;
}
