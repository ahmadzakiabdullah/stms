import ParticipantLogo from '@/components/ParticipantLogo';
import PublicEmptyState from '@/components/PublicEmptyState';
import PublicErrorState from '@/components/PublicErrorState';
import PublicPageHero from '@/components/PublicPageHero';
import PublicSearchInput from '@/components/PublicSearchInput';
import PublicSectionHeading from '@/components/PublicSectionHeading';
import PublicStaleDataNotice from '@/components/PublicStaleDataNotice';
import PublicLayout from '@/Layouts/PublicLayout';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useI18n } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { ArrowRight, Medal, Trophy, Users } from 'lucide-react';
import { useMemo, useState } from 'react';

type Translate = (key: string) => string;
type SportRef = { name: string; name_ms: string | null };
type MedalSummary = { rank: number | null; gold: number; silver: number; bronze: number; total: number };
export type Faculty = {
    id: string;
    name: string;
    name_ms: string | null;
    logo_url: string | null;
    inverse_logo_url: string | null;
    athletes: number;
    officials: number;
    events: number;
    sports: SportRef[];
    medals: MedalSummary | null;
};
type Stats = { faculties: number; athletes: number; entries: number; sports: number };
type SortKey = 'name' | 'athletes' | 'events' | 'medals';
type Props = {
    app_name: string;
    competition: { name: string; organization: string | null } | null;
    faculties: Faculty[];
    stats: Stats;
    updated_at?: string;
    error?: string | null;
};

const MAX_SPORT_CHIPS = 4;

export default function PublicFaculties({ app_name, competition, faculties, stats, updated_at, error = null }: Props) {
    const { t, locale } = useI18n();
    const title = t('Faculties & Contingents');
    const intro = t('Meet the faculties taking part in the competition.');

    return (
        <PublicLayout title={`${title} | ${competition?.name || app_name}`} appName={app_name} current="faculties" description={intro} canonical={route('public.faculties')}>
            <main>
                {error && <div className="mx-auto max-w-7xl px-4 pt-8 sm:px-6"><PublicErrorState title={t('Directory unavailable')} description={t(error)} onRetry={() => router.reload()} /></div>}
                <PublicPageHero eyebrow={competition?.organization || t('Official competition')} title={title} intro={intro} icon={<Users className="size-4" />}>
                    <HeroStats stats={stats} t={t} />
                </PublicPageHero>
                <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 sm:py-16">
                    <div className="mb-6 flex justify-end"><PublicStaleDataNotice updatedAt={updated_at} /></div>
                    {faculties.length === 0
                        ? <PublicEmptyState text={t('No faculties published yet.')} />
                        : <FacultyDirectory faculties={faculties} t={t} locale={locale} />}
                </div>
            </main>
        </PublicLayout>
    );
}

function HeroStats({ stats, t }: { stats: Stats; t: Translate }) {
    const items = [
        { value: stats.faculties, label: t('Faculties') },
        { value: stats.athletes, label: t('Athletes') },
        { value: stats.entries, label: t('Event entries') },
        { value: stats.sports, label: t('Sports') },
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

export function facultyDisplayName(faculty: Pick<Faculty, 'name' | 'name_ms'>, locale: string): string {
    return locale === 'ms' ? (faculty.name_ms || faculty.name) : faculty.name;
}

export function sortFaculties(faculties: Faculty[], sort: SortKey, locale: string): Faculty[] {
    const byName = (a: Faculty, b: Faculty) => facultyDisplayName(a, locale).localeCompare(facultyDisplayName(b, locale));
    const medalRank = (faculty: Faculty) => faculty.medals?.rank ?? Number.MAX_SAFE_INTEGER;

    return [...faculties].sort((a, b) => {
        if (sort === 'athletes') return (b.athletes - a.athletes) || byName(a, b);
        if (sort === 'events') return (b.events - a.events) || byName(a, b);
        if (sort === 'medals') return (medalRank(a) - medalRank(b)) || byName(a, b);
        return byName(a, b);
    });
}

function FacultyDirectory({ faculties, t, locale }: { faculties: Faculty[]; t: Translate; locale: string }) {
    const [query, setQuery] = useState('');
    const hasMedals = faculties.some(faculty => faculty.medals);
    const [sort, setSort] = useState<SortKey>('name');
    const normalized = query.trim().toLocaleLowerCase();

    const visible = useMemo(() => {
        const matches = normalized === ''
            ? faculties
            : faculties.filter(faculty => [faculty.name, faculty.name_ms, ...faculty.sports.flatMap(sport => [sport.name, sport.name_ms])]
                .some(value => value?.toLocaleLowerCase().includes(normalized)));

        return sortFaculties(matches, sort, locale);
    }, [faculties, normalized, sort, locale]);

    const sortOptions: { value: SortKey; label: string }[] = [
        { value: 'name', label: t('Name A–Z') },
        { value: 'athletes', label: t('Most athletes') },
        { value: 'events', label: t('Most event entries') },
        ...(hasMedals ? [{ value: 'medals' as const, label: t('Medal standing') }] : []),
    ];

    return (
        <section aria-labelledby="faculty-directory-title">
            <PublicSectionHeading id="faculty-directory-title" title={t('Participating faculties')} description={t('Search by faculty or sport, then open a contingent to see its teams and athletes.')} />

            <div className="mt-8 flex flex-col gap-3 rounded-2xl border border-[var(--public-dark-border)] bg-white p-3 shadow-[0_24px_70px_-48px_rgba(7,27,51,.9)] sm:flex-row sm:items-center">
                <PublicSearchInput value={query} onChange={setQuery} label={t('Search faculty or sport')} clearLabel={t('Clear search')} className="flex-1" />
                <Select value={sort} onValueChange={value => setSort(value as SortKey)}>
                    <SelectTrigger aria-label={t('Sort')} className="h-11 rounded-xl bg-white text-sm font-semibold sm:w-56"><SelectValue /></SelectTrigger>
                    <SelectContent>{sortOptions.map(option => <SelectItem key={option.value} value={option.value}>{option.label}</SelectItem>)}</SelectContent>
                </Select>
            </div>

            <p aria-live="polite" className="mt-5 text-xs font-bold text-[var(--public-dark-faint)]">{t('Showing')} {visible.length} {t('of')} {faculties.length} {t(faculties.length === 1 ? 'faculty' : 'faculties')}</p>

            {visible.length === 0
                ? <div className="mt-3"><PublicEmptyState text={t('No faculties match your search.')}><Button type="button" variant="outline" onClick={() => setQuery('')}>{t('Clear search')}</Button></PublicEmptyState></div>
                : <ul className="mt-3 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">{visible.map(faculty => <li key={faculty.id}><FacultyCard faculty={faculty} t={t} locale={locale} /></li>)}</ul>}
        </section>
    );
}

function FacultyCard({ faculty, t, locale }: { faculty: Faculty; t: Translate; locale: string }) {
    const name = facultyDisplayName(faculty, locale);
    const altName = locale === 'ms' ? (faculty.name_ms ? faculty.name : null) : faculty.name_ms;
    const hasEntries = faculty.events > 0;
    const shownSports = faculty.sports.slice(0, MAX_SPORT_CHIPS);
    const hiddenSports = faculty.sports.length - shownSports.length;
    const headingId = `faculty-${faculty.id}`;

    return (
        <article aria-labelledby={headingId} className="public-card public-card--secondary group flex h-full flex-col p-5 sm:p-6">
            <div className="flex items-start gap-4">
                <ParticipantLogo participant={{ ...faculty, name }} size="xl" className="size-16 shrink-0 sm:size-20" alt="" />
                <div className="min-w-0 flex-1">
                    <h3 id={headingId} className="text-base font-black leading-snug tracking-[-.01em] text-[var(--public-text)] sm:text-lg">{name}</h3>
                    {altName && altName !== name ? <p className="mt-1 text-xs font-semibold leading-5 text-[var(--public-dark-faint)]">{altName}</p> : null}
                </div>
                {faculty.medals?.rank ? (
                    <span title={t('Medal standing')} className="inline-flex shrink-0 items-center gap-1 rounded-full bg-[var(--public-highlight-soft)] px-2.5 py-1 text-xs font-black tabular-nums text-[var(--public-dark)]">
                        <Trophy className="size-3.5" aria-hidden="true" />
                        <span className="sr-only">{t('Medal standing')}</span>#{faculty.medals.rank}
                    </span>
                ) : null}
            </div>

            <dl className="mt-5 grid grid-cols-3 divide-x divide-[var(--public-dark-border)] rounded-xl border border-[var(--public-dark-border)] bg-[var(--public-background)] text-center">
                <CardStat label={t('Athletes')} value={faculty.athletes} />
                <CardStat label={t('Officials')} value={faculty.officials} />
                <CardStat label={t('Entries')} value={faculty.events} />
            </dl>

            {faculty.medals ? <MedalStrip medals={faculty.medals} t={t} /> : null}

            <div className="mt-5">
                {hasEntries ? (
                    <>
                        <p className="text-[11px] font-black uppercase tracking-[.16em] text-[var(--public-dark-faint)]">{t('Competing in')}</p>
                        <ul className="mt-2 flex flex-wrap gap-1.5">
                            {shownSports.map(sport => <li key={sport.name} className="rounded-md border border-[var(--public-primary-border)] bg-[var(--public-primary-soft)] px-2 py-0.5 text-xs font-bold text-[var(--public-primary)]">{locale === 'ms' ? (sport.name_ms || sport.name) : sport.name}</li>)}
                            {hiddenSports > 0 ? <li className="rounded-md bg-[var(--public-dark-soft)] px-2 py-0.5 text-xs font-bold text-[var(--public-dark-faint)]">+{hiddenSports} {t('more')}</li> : null}
                        </ul>
                    </>
                ) : (
                    <p className="text-xs font-semibold text-[var(--public-dark-faint)]">{t('Event entries have not been confirmed yet.')}</p>
                )}
            </div>

            <div className="mt-auto pt-6">
                {hasEntries ? (
                    <Link href={route('public.athletes', { faculty: faculty.name })} className="inline-flex min-h-11 w-full items-center justify-between gap-2 rounded-xl border border-[var(--public-dark-border)] px-4 text-sm font-black text-[var(--public-primary)] transition hover:border-[var(--public-primary-border)] hover:bg-[var(--public-primary-soft)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]/40">
                        {t('View contingent')}
                        <ArrowRight className="size-4 transition group-hover:translate-x-0.5" aria-hidden="true" />
                        <span className="sr-only">: {name}</span>
                    </Link>
                ) : null}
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

function MedalStrip({ medals, t }: { medals: MedalSummary; t: Translate }) {
    const items = [
        { key: 'gold', label: t('Gold'), value: medals.gold, tone: 'bg-amber-400' },
        { key: 'silver', label: t('Silver'), value: medals.silver, tone: 'bg-slate-300' },
        { key: 'bronze', label: t('Bronze'), value: medals.bronze, tone: 'bg-orange-400' },
    ];

    return (
        <div className="mt-3 flex items-center justify-between gap-3 rounded-xl bg-[var(--public-dark)] px-4 py-2.5 text-white">
            <span className="inline-flex items-center gap-1.5 text-[11px] font-black uppercase tracking-[.16em] text-white/60"><Medal className="size-3.5" aria-hidden="true" />{t('Medals')}</span>
            <ul className="flex items-center gap-3">
                {items.map(item => (
                    <li key={item.key} className="inline-flex items-center gap-1.5 text-sm font-black tabular-nums">
                        <span aria-hidden="true" className={`size-2.5 rounded-full ${item.tone}`} />
                        <span className="sr-only">{item.label}</span>{item.value}
                    </li>
                ))}
            </ul>
        </div>
    );
}
