import ParticipantLogo from '@/components/ParticipantLogo';
import PublicEmptyState from '@/components/PublicEmptyState';
import PublicErrorState from '@/components/PublicErrorState';
import PublicLayout from '@/Layouts/PublicLayout';
import PublicLiveUpdates from '@/components/PublicLiveUpdates';
import PublicMyFaculty, { type FacultyFixtures, type FollowableFaculty } from '@/components/PublicMyFaculty';
import { type PublicMatch } from '@/components/PublicMatchCard';
import PublicPageHero from '@/components/PublicPageHero';
import PublicSectionHeading from '@/components/PublicSectionHeading';
import PublicTeamRow from '@/components/PublicTeamRow';
import SafeImage from '@/components/SafeImage';
import { Button } from '@/components/ui/button';
import { SportIcon } from '@/lib/sportIcons';
import { useI18n } from '@/lib/i18n';
import { useMyFaculty } from '@/lib/myFaculty';
import { sportEventLabel } from '@/lib/eventLabel';
import { Head, Link, router } from '@inertiajs/react';
import { Activity, ArrowRight, BellRing, CalendarDays, CheckCircle2, Clock3, MapPin, Medal, Trophy, Users } from 'lucide-react';
import { type ComponentType, Fragment, type ReactNode, useEffect, useState } from 'react';

type Faculty = { id?: string; short_name?: string | null; name: string; name_ms?: string | null; logo_url?: string | null; inverse_logo_url?: string | null } | null;
type SportChampion = { event: string; name: string; name_ms?: string | null; logo_url: string | null; inverse_logo_url: string | null };
type SportCatalogEntry = { name: string; slug?: string | null; icon: string | null; has_groups?: boolean; has_entries?: boolean; events_total?: number; events_decided?: number; champions?: SportChampion[] };
type MedalRow = { rank: number; participant_name: string; participant_name_ms?: string | null; logo_url?: string | null; inverse_logo_url?: string | null; gold: number; silver: number; bronze: number; total_medals: number };
const competitionPhases = [
    { id: 'phase-1', label: 'Phase 1', start_date: '2026-12-04', end_date: '2026-12-06' },
    { id: 'phase-2', label: 'Phase 2', start_date: '2026-12-12', end_date: '2026-12-13' },
] as const;
type Props = {
    app_name: string;
    competition: { name: string; description: string | null; start_date: string | null; end_date: string | null; organization: string | null; event_registration_start_date?: string | null; event_registration_deadline?: string | null; squad_registration_start_date?: string | null; squad_registration_deadline?: string | null } | null;
    stats: { sports: number; events: number; faculties: number; completed_matches: number; total_matches: number };
    sports: string[];
    sports_catalog: SportCatalogEntry[];
    faculties: Faculty[];
    upcoming: PublicMatch[];
    /** Every public match scheduled today (Malaysian time). */
    today?: PublicMatch[];
    /** Per faculty id: its next match and latest result. */
    faculty_fixtures?: FacultyFixtures;
    results: PublicMatch[];
    medals: MedalRow[];
    updated_at: string;
    error?: string | null;
};
type Translate = (key: string) => string;

const formatDate = (value: string | null, locale: string, includeTime = false) => {
    if (!value) return null;
    return new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', {
        day: 'numeric', month: 'short', year: 'numeric',
        timeZone: 'Asia/Kuala_Lumpur',
        ...(includeTime ? { hour: '2-digit', minute: '2-digit' } : {}),
    }).format(new Date(value));
};

const countdownParts = (target: number, now: number) => {
    const diff = target - now;
    if (!Number.isFinite(diff) || diff <= 0) return null;
    return {
        days: Math.floor(diff / 86400000),
        hours: Math.floor((diff % 86400000) / 3600000),
        minutes: Math.floor((diff % 3600000) / 60000),
    };
};

const localDateKey = (value: string | null | undefined) => {
    if (!value) return null;
    const parts = new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'Asia/Kuala_Lumpur' }).formatToParts(new Date(value));
    const part = (type: string) => parts.find((item) => item.type === type)?.value;

    return `${part('year')}-${part('month')}-${part('day')}`;
};

type PhaseState = 'done' | 'now' | 'upcoming';
type CompetitionPhase = (typeof competitionPhases)[number];
const phaseStartsAt = (phase: CompetitionPhase) => new Date(`${phase.start_date}T00:00:00+08:00`).getTime();
const phaseEndsAt = (phase: CompetitionPhase) => new Date(`${phase.end_date}T23:59:59+08:00`).getTime();

export const competitionPhaseState = (phase: CompetitionPhase, now: number): PhaseState => {
    if (now > phaseEndsAt(phase)) return 'done';
    return now >= phaseStartsAt(phase) ? 'now' : 'upcoming';
};

/** Day number within a running phase, counted in Malaysian calendar days. */
export const competitionPhaseDay = (phase: CompetitionPhase, now: number) => ({
    day: Math.floor((now - phaseStartsAt(phase)) / 86400000) + 1,
    total: Math.round((phaseEndsAt(phase) + 1000 - phaseStartsAt(phase)) / 86400000),
});

type RegistrationState = 'tba' | 'soon' | 'open' | 'closed';
const registrationLabels: Record<RegistrationState, string> = { tba: 'Dates to be announced', soon: 'Opens soon', open: 'Registration open', closed: 'Registration closed' };

export const registrationStatus = (start: string | null | undefined, end: string | null | undefined, now: number): RegistrationState => {
    const today = localDateKey(new Date(now).toISOString());
    const startDate = localDateKey(start);
    const endDate = localDateKey(end);

    if (!startDate && !endDate) return 'tba';
    if (startDate && today && today < startDate) return 'soon';
    if (endDate && today && today > endDate) return 'closed';
    return 'open';
};

export type HomePhase = 'before' | 'during' | 'after';

type HomeSection = 'myFaculty' | 'banner' | 'progress' | 'overview' | 'explore' | 'sports' | 'live' | 'faculties' | 'medals';

/**
 * Before: dates and programme first. During: live results first. After: final medals first.
 * Once matches are being played the live section carries the progress figures itself.
 */
export const homeSectionOrder: Record<HomePhase, HomeSection[]> = {
    before: ['banner', 'progress', 'overview', 'explore', 'sports', 'live', 'faculties', 'medals'],
    during: ['live', 'medals', 'sports', 'faculties', 'banner'],
    after: ['medals', 'live', 'sports', 'faculties', 'banner'],
};


/**
 * Where the competition is right now, so the homepage can lead with what
 * visitors need: dates before, live results during, medals after.
 */
/**
 * While matches are on, a followed faculty's card leads the page; the picker for
 * visitors who have not chosen yet sits below the live section instead of in front of it.
 */
export const homeSections = (phase: HomePhase, following: boolean, dismissed: boolean): HomeSection[] => {
    const order = homeSectionOrder[phase];
    if (phase !== 'during' || dismissed) return order;
    return following ? ['myFaculty', ...order] : [order[0], 'myFaculty', ...order.slice(1)];
};

export const homePhase = (now: number, hasLiveMatches: boolean): HomePhase => {
    if (hasLiveMatches) return 'during';
    const first = competitionPhases[0];
    const last = competitionPhases[competitionPhases.length - 1];
    if (now < phaseStartsAt(first)) return 'before';
    if (now > phaseEndsAt(last)) return 'after';
    return 'during';
};

export default function PublicIndex({ app_name, competition, stats, sports_catalog, faculties, upcoming, today = [], faculty_fixtures = {}, results, medals, updated_at, error = null }: Props) {
    const { t, locale } = useI18n();
    const [refreshing, setRefreshing] = useState(false);
    const [refreshStatus, setRefreshStatus] = useState<'idle' | 'success' | 'error'>('idle');
    const [now, setNow] = useState(() => Date.now());
    const progress = stats.total_matches ? Math.round((stats.completed_matches / stats.total_matches) * 100) : 0;
    const hasPublishedFixtures = stats.total_matches > 0;
    const hasMedals = medals.some(row => row.total_medals > 0);
    const liveMatches = upcoming.filter(match => match.status === 'in_progress');
    const nextMatch = upcoming[0];
    const nextMeta = nextMatch ? [nextMatch.group, nextMatch.round ? `${t('Round')} ${nextMatch.round}` : ''].filter(Boolean).join(' · ') : '';
    const phase = homePhase(now, liveMatches.length > 0);
    const followable = faculties.filter((faculty): faculty is FollowableFaculty & NonNullable<Faculty> => Boolean(faculty?.id));
    const myFaculty = useMyFaculty(followable.map((faculty) => faculty.id));
    const compactHero = phase !== 'before';
    const eventRegistration = registrationStatus(competition?.event_registration_start_date, competition?.event_registration_deadline, now);
    const squadRegistration = registrationStatus(competition?.squad_registration_start_date, competition?.squad_registration_deadline, now);
    // Once both windows have closed the panel is just noise in the hero.
    const showRegistration = Boolean(competition) && phase === 'before' && (eventRegistration !== 'closed' || squadRegistration !== 'closed');

    const refresh = (announceSuccess = false) => {
        setRefreshing(true);
        setRefreshStatus('idle');
        router.reload({
            only: ['stats', 'upcoming', 'results', 'medals', 'updated_at', 'weather', 'today', 'faculty_fixtures'],
            preserveScroll: true,
            onSuccess: () => setRefreshStatus(announceSuccess ? 'success' : 'idle'),
            onError: () => setRefreshStatus('error'),
            onFinish: () => setRefreshing(false),
        });
    };

    useEffect(() => {
        const timer = window.setInterval(() => document.visibilityState === 'visible' && refresh(), 30000);
        return () => window.clearInterval(timer);
    }, []);

    // The countdown shows minutes, so a 30 s tick is enough and avoids
    // re-rendering the whole homepage every second.
    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), 30000);
        return () => window.clearInterval(timer);
    }, []);

    const cards = [
        { value: stats.sports, label: t('Sports'), description: t('Sports programme'), icon: Trophy, href: route('public.sports') },
        { value: stats.events, label: t('Events'), description: t('Official events'), icon: Medal, href: route('public.sports') },
        { value: stats.faculties, label: t('Faculties'), description: t('Participating faculties'), icon: Users, href: route('public.faculties') },
        { value: stats.total_matches, label: t('Matches'), description: t('Fixtures scheduled'), icon: CalendarDays, href: route('public.schedule') },
    ] as const;

    const bannerSection = (
        <section className={`bg-[var(--public-dark)] px-4 pb-10 sm:pb-14 ${phase === 'before' ? '' : 'pt-10 sm:pt-14'}`}>
            <figure className="mx-auto max-w-7xl overflow-hidden rounded-[1.5rem] border border-white/15 bg-white/[.07] shadow-2xl">
                <SafeImage
                    src="/images/banner/banner-saf-20-2026.webp"
                    alt={competition?.name ? `${t('Official banner')} — ${competition.name}` : t('Official banner')}
                    className="max-h-64 w-full object-cover object-top sm:max-h-96 lg:max-h-[30rem]"
                    loading={phase === 'before' ? 'eager' : 'lazy'}
                    decoding="async"
                    fetchPriority={phase === 'before' ? 'high' : 'auto'}
                    fallback={<div role="img" data-image-fallback="official-banner" aria-label={t('Official banner')} className="flex min-h-40 items-center justify-center bg-[var(--public-dark)] px-6 text-center text-sm font-black text-white/75 sm:min-h-56">{t('Official banner')}</div>}
                />
            </figure>
        </section>
    );
    const progressSection = (
        <section aria-label={t('Competition progress')} className={`relative z-20 mx-auto max-w-7xl px-4 sm:px-6 ${phase === 'before' ? '-mt-8' : 'pt-14 sm:pt-16'}`}>
            <div className="grid gap-4 rounded-3xl border border-[var(--public-dark-border)] bg-white p-4 shadow-[0_24px_70px_-48px_rgba(7,27,51,.9)] md:grid-cols-[.8fr_1.2fr] sm:p-6">
                <div className="p-2 sm:p-4">
                    <div className="flex items-start justify-between gap-5">
                        <div><p className="text-xs font-black uppercase tracking-[.2em] text-[var(--public-primary)]">{t('Competition progress')}</p><p className="public-display mt-3 text-6xl font-extrabold tracking-[-.04em] text-[var(--public-text)] sm:text-7xl">{progress}%</p></div>
                        <span className="flex size-11 items-center justify-center rounded-2xl bg-[var(--public-highlight-soft)] text-[var(--public-dark)]"><Activity className="size-5" /></span>
                    </div>
                    {hasPublishedFixtures ? <>
                        <div className="mt-5 h-2 overflow-hidden rounded-full bg-[var(--public-dark-soft)]" role="progressbar" aria-label={t('Competition progress')} aria-valuenow={progress} aria-valuemin={0} aria-valuemax={100}><div className="h-full rounded-full bg-gradient-to-r from-[var(--public-primary)] via-[var(--public-accent)] to-[var(--public-highlight)]" style={{ width: `${progress}%` }} /></div>
                        <div className="mt-5 grid grid-cols-2 gap-3"><ProgressMetric value={stats.completed_matches} label={t('Fixtures completed')} icon={CheckCircle2} /><ProgressMetric value={stats.total_matches} label={t('Total Matches')} icon={Trophy} /></div>
                    </> : <div className="mt-5 rounded-2xl border border-[var(--public-primary-border)] bg-[var(--public-primary-soft)] p-4" aria-live="polite"><p className="text-sm font-black text-[var(--public-text)]">{t('Schedule will be shown after publication.')}</p><p className="mt-1 text-xs leading-5 text-[var(--public-dark-faint)]">{t('Explore the official sports, venues and participating faculties while fixtures are prepared.')}</p></div>}
                </div>
                <div className="rounded-2xl bg-[var(--public-dark)] p-5 text-white sm:p-6">
                    <div className="flex items-center justify-between gap-3"><p className="text-xs font-black uppercase tracking-[.18em] text-white/75">{t('Next fixture')}</p><Clock3 className="size-4 text-[var(--public-accent)]" /></div>
                    {nextMatch ? <div className="mt-4"><p className="truncate text-xs font-bold text-[var(--public-accent)]"><span className="inline-flex items-center gap-1.5"><SportIcon name={nextMatch.sport || ''} className="text-sm leading-none" />{sportEventLabel(nextMatch.sport, nextMatch.event)}</span></p><div className="mt-3 grid grid-cols-[1fr_auto_1fr] items-center gap-3"><PublicTeamRow team={nextMatch.home} surface="dark" size="lg" /><span className="rounded-lg bg-white/10 px-2.5 py-1.5 text-xs font-black">{t('VS')}</span><PublicTeamRow team={nextMatch.away} surface="dark" size="lg" right /></div><p className="mt-3 flex items-center gap-1.5 text-xs text-white/75"><CalendarDays className="size-3.5" />{nextMatch.scheduled_at ? formatDate(nextMatch.scheduled_at, locale, true) : nextMeta || t('To be determined')}</p></div> : <p className="mt-3 text-sm text-white/75">{t('Schedule will be shown after publication.')}</p>}
                </div>
            </div>
        </section>
    );
    const overviewSection = (
        <section id="overview" className="public-below-fold relative mx-auto max-w-7xl scroll-mt-24 px-4 py-20 sm:px-6 sm:py-24">
            <div className="grid grid-cols-[auto_1fr] items-center gap-4 sm:gap-8">
                <figure className="mx-auto flex h-56 w-40 items-center justify-center sm:mx-0 sm:h-72 sm:w-52">
                    <SafeImage src="/images/mascots/pose-with-flag.webp" alt={locale === 'ms' ? 'Maskot SAF 20 mengibarkan bendera UTeM' : 'SAF 20 mascot holding the UTeM flag'} loading="lazy" decoding="async" className="size-full object-contain drop-shadow-xl" />
                </figure>
                <PublicSectionHeading eyebrow={t('At a glance')} title={t('Competition overview')} description={t('Everything you need for SAF 2026')} />
            </div>
            <div className="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">{cards.map(({ value, label, description, icon: Icon, href }) => <Link key={label} href={href} className="public-card public-card--primary group p-6"><span className="relative z-10 flex size-11 items-center justify-center rounded-2xl bg-[var(--public-primary-soft)] text-[var(--public-primary)] transition group-hover:bg-[var(--public-primary)] group-hover:text-white"><Icon className="size-5" /></span><b className="relative z-10 mt-9 block text-5xl font-black tracking-[-.06em]">{value}</b><h3 className="relative z-10 mt-5 text-xs font-black uppercase tracking-[.16em]">{label}</h3><p className="relative z-10 mt-1 text-sm text-[var(--public-dark-faint)]">{description}</p></Link>)}</div>
            {stats.total_matches === 0 && (
                <p className="mt-6 flex items-start gap-3 rounded-2xl border border-[var(--public-primary-border)] bg-[var(--public-primary-soft)] px-5 py-4 text-sm font-semibold text-[var(--public-text)]">
                    <CalendarDays className="mt-0.5 size-5 shrink-0 text-[var(--public-primary)]" />
                    <span>
                        {t('Fixtures and results will appear here once published by the secretariat.')}
                        {competition?.start_date ? ` ${t('The competition starts on')} ${formatDate(competition.start_date, locale)}.` : ''}
                    </span>
                </p>
            )}
        </section>
    );
    const exploreSection = !hasPublishedFixtures && (
            <section aria-label={t('Everything you need before the fixtures')} className="public-below-fold border-y border-[var(--public-dark-border)] bg-[var(--public-dark-soft)] py-20 sm:py-24">
                <div className="mx-auto max-w-7xl px-4 sm:px-6">
                    <PublicSectionHeading eyebrow={t('Explore now')} title={t('Everything you need before the fixtures')} description={t('Explore the official sports, venues and participating faculties while fixtures are prepared.')} />
                    <div className="mt-10 grid gap-4 md:grid-cols-3">
                        <Link href={route('public.sports')} className="public-card group p-6"><span className="relative z-10 flex size-11 items-center justify-center rounded-2xl bg-[var(--public-primary-soft)] text-[var(--public-primary)] transition group-hover:bg-[var(--public-primary)] group-hover:text-white"><Trophy className="size-5" /></span><h3 className="relative z-10 mt-6 text-lg font-black">{t('Explore the sports')}</h3><p className="relative z-10 mt-2 text-sm leading-6 text-[var(--public-dark-faint)]">{t('Every official sport and event in the competition.')}</p><span className="relative z-10 mt-5 inline-flex items-center gap-1.5 text-sm font-black text-[var(--public-primary)]">{t('View all sports')}<ArrowRight className="size-4" /></span></Link>
                        <Link href={route('public.venues')} className="public-card group p-6"><span className="relative z-10 flex size-11 items-center justify-center rounded-2xl bg-[var(--public-primary-soft)] text-[var(--public-primary)] transition group-hover:bg-[var(--public-primary)] group-hover:text-white"><MapPin className="size-5" /></span><h3 className="relative z-10 mt-6 text-lg font-black">{t('Plan your visit')}</h3><p className="relative z-10 mt-2 text-sm leading-6 text-[var(--public-dark-faint)]">{t('Competition locations and venues used for official fixtures.')}</p><span className="relative z-10 mt-5 inline-flex items-center gap-1.5 text-sm font-black text-[var(--public-primary)]">{t('View venues')}<ArrowRight className="size-4" /></span></Link>
                        <Link href={route('public.athletes')} className="public-card group p-6"><span className="relative z-10 flex size-11 items-center justify-center rounded-2xl bg-[var(--public-primary-soft)] text-[var(--public-primary)] transition group-hover:bg-[var(--public-primary)] group-hover:text-white"><Users className="size-5" /></span><h3 className="relative z-10 mt-6 text-lg font-black">{t('Athletes & Teams')}</h3><p className="relative z-10 mt-2 text-sm leading-6 text-[var(--public-dark-faint)]">{t('Browse confirmed athletes and teams')}</p><span className="relative z-10 mt-5 inline-flex items-center gap-1.5 text-sm font-black text-[var(--public-primary)]">{t('View all')}<ArrowRight className="size-4" /></span></Link>
                    </div>
                </div>
            </section>
        );
    const sportsSection = (
        <section id="sports" className={`public-below-fold relative scroll-mt-24 border-y border-[var(--public-dark-border)] bg-[var(--public-dark-soft)] ${compactHero ? 'py-14 sm:py-16' : 'py-20 sm:py-24'}`}><div className="mx-auto max-w-7xl px-4 sm:px-6">
            <div className="flex flex-col justify-between gap-5 sm:flex-row sm:items-end"><PublicSectionHeading eyebrow={t('Sports programme')} title={t('Explore the sports')} description={t('Every official sport and event in the competition.')} /><Link href={route('public.sports')} className="inline-flex min-h-11 items-center gap-2 self-start rounded-xl border border-[var(--public-dark-border)] bg-white px-4 text-sm font-black transition hover:border-[var(--public-primary-border)] hover:text-[var(--public-primary)] sm:self-auto">{t('View all sports')}<ArrowRight className="size-4" /></Link></div>
            <div className={`grid ${compactHero ? 'mt-8 grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8' : 'mt-12 grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5'}`}>
                {sports_catalog.map(sport => { const decided = sport.events_decided ?? 0; const total = sport.events_total ?? 0; const finished = total > 0 && decided >= total; const champions = sport.champions ?? []; return (
                    <Link key={sport.name} href={sport.slug ? route('public.sports.show', sport.slug) : route('public.schedule', { sport: sport.name })} aria-label={`${sport.name} — ${t(sport.slug ? 'View groups & standings' : 'View fixtures')}`} className={`public-card group flex min-w-0 flex-col items-center text-center transition hover:-translate-y-1 ${compactHero ? 'p-2 sm:p-3' : 'p-3 sm:p-4'}`}>
                        <span className="relative z-10 flex aspect-square w-full max-h-56 items-center justify-center overflow-hidden rounded-2xl bg-[var(--public-primary-soft)]">
                            <SafeImage src={sport.icon} alt={`${sport.name} mascot`} className="size-full object-contain p-1 drop-shadow-lg transition-transform duration-300 group-hover:scale-105" fallback={<SportIcon name={sport.name} className="text-6xl leading-none" />} />
                            {decided > 0 ? (
                                <span className={`absolute left-2 top-2 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-black uppercase tracking-wide shadow-sm ${finished ? 'bg-[var(--public-dark)] text-white' : 'bg-white text-[var(--public-dark)] ring-1 ring-[var(--public-dark-border)]'}`}>
                                    <CheckCircle2 aria-hidden="true" className={`size-3.5 ${finished ? 'text-[var(--public-highlight)]' : 'text-emerald-600'}`} />
                                    <span className={compactHero ? 'sr-only' : undefined}>{finished ? t('Finished') : `${decided}/${total} ${t('finished')}`}</span>
                                </span>
                            ) : !compactHero && (sport.has_groups || sport.has_entries) ? (
                                <span className="absolute left-2 top-2 inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-black uppercase tracking-wide text-white shadow-sm sm:text-xs">
                                    <span aria-hidden="true" className="size-1.5 rounded-full bg-white" />
                                    {sport.has_groups ? t('Groups ready') : t('Entries ready')}
                                </span>
                            ) : null}
                        </span>
                        <span className={`mt-3 line-clamp-2 font-black text-[var(--public-text)] ${compactHero ? 'text-xs sm:text-sm' : 'text-sm sm:text-base'}`}>{sport.name}</span>
                        {champions.length > 0 && (
                            <span className="mt-2 flex max-w-full items-center justify-center gap-1.5 rounded-full bg-[var(--public-highlight-soft)] px-2 py-1">
                                <Medal aria-hidden="true" className="size-3.5 shrink-0 text-[var(--public-highlight)]" />
                                {champions.slice(0, 3).map(champion => { const championName = locale === 'ms' ? (champion.name_ms || champion.name) : champion.name; return (
                                    <span key={champion.event} title={`${t('Champion')} ${champion.event}: ${championName}`} className="flex min-w-0 items-center gap-1">
                                        <span className="flex size-6 shrink-0 items-center justify-center rounded-md bg-white p-0.5"><ParticipantLogo participant={{ name: championName, logo_url: champion.logo_url, inverse_logo_url: champion.inverse_logo_url }} size="xs" alt="" className="size-full" /></span>
                                        {champions.length === 1 && !compactHero && <span className="truncate text-xs font-bold text-[var(--public-text)]">{championName}</span>}
                                        <span className="sr-only">{`${t('Champion')} ${champion.event}: ${championName}`}</span>
                                    </span>
                                ); })}
                            </span>
                        )}
                    </Link>
                ); })}
            </div>
        </div></section>
    );
    const liveSection = (
        <PublicLiveUpdates
            upcoming={upcoming}
            results={results}
            completedMatches={stats.completed_matches}
            totalMatches={stats.total_matches}
            updatedAt={updated_at}
            refreshing={refreshing}
            refreshStatus={refreshStatus}
            onRefresh={() => refresh(true)}
            today={today}
            myFacultyId={myFaculty.facultyId}
        />
    );
    const facultiesSection = (
        <section className="public-below-fold border-y border-[var(--public-dark-border)] bg-[var(--public-background)] py-20 sm:py-24"><div className="mx-auto max-w-7xl px-4 sm:px-6">
            <div className="flex flex-col justify-between gap-5 sm:flex-row sm:items-end"><PublicSectionHeading eyebrow={t('Contingents')} title={t('Participating faculties')} description={t('Meet the faculties taking part in the competition.')} /><Link href={route('public.faculties')} className="inline-flex min-h-11 items-center gap-2 self-start rounded-xl border border-[var(--public-dark-border)] bg-white px-4 text-sm font-black transition hover:border-[var(--public-primary-border)] hover:text-[var(--public-primary)] sm:self-auto">{t('View all')}<ArrowRight className="size-4" /></Link></div>
            <div className="mt-12 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">{faculties.map(faculty => { const facultyName = locale === 'ms' ? (faculty?.name_ms || faculty?.name) : faculty?.name; return <Link key={faculty?.name} href={route('public.faculties')} aria-label={facultyName ?? t('Faculty')} className="public-card group flex min-h-36 flex-col items-center justify-center p-4 text-center"><span className="relative z-10"><ParticipantLogo participant={faculty ? { ...faculty, name: facultyName || faculty.name } : faculty} size="xl" alt="" className="size-20" /></span><span className="relative z-10 mt-3 line-clamp-2 text-xs font-black text-[var(--public-text)]">{facultyName ?? t('Faculty')}</span></Link>; })}</div>
        </div></section>
    );
    const medalsSection = (
        <section id="medals" className={`public-below-fold relative scroll-mt-24 overflow-hidden bg-[var(--public-dark-soft)] ${hasMedals ? 'py-20 sm:py-24' : 'py-14 sm:py-16'}`}>
            <div className="absolute -right-32 -top-32 size-96 rounded-full bg-[var(--public-highlight-soft)] blur-3xl" />
            <div className="relative mx-auto max-w-7xl px-4 sm:px-6">
                <div className="grid items-center gap-6 sm:grid-cols-[1fr_auto]">
                    <PublicSectionHeading eyebrow={t('Standings')} title={t('Medal standings')} description={t('Official standings based on confirmed results.')} />
                    {hasMedals && <figure className="mx-auto h-64 w-44 overflow-hidden rounded-2xl sm:mx-0 sm:h-80 sm:w-56">
                        <SafeImage src="/images/mascots/pose-piala.webp" alt={locale === 'ms' ? 'Maskot SAF 20 meraikan kemenangan dengan piala dan pingat' : 'SAF 20 mascot celebrating with a trophy and medal'} loading="lazy" decoding="async" className="size-full object-contain drop-shadow-xl" />
                    </figure>}
                </div>
                {hasMedals ? (
                    <div className="mt-10 grid gap-4 lg:grid-cols-[1.1fr_.9fr]">
                        <div className="public-card p-5 sm:p-7">
                            <div className="flex items-start justify-between gap-4"><div><p className="text-xs font-black uppercase tracking-[.18em] text-[var(--public-primary)]">{t('Leading contingents')}</p><h3 className="mt-2 text-2xl font-black tracking-tight">{t('The podium')}</h3></div><span className="flex size-11 items-center justify-center rounded-2xl bg-[var(--public-highlight-soft)] text-[var(--public-highlight)]"><Trophy className="size-5" /></span></div>
                            <div className="mt-8 grid grid-cols-3 items-end gap-2 sm:gap-4">{medals.slice(0, 3).map(row => <PodiumCard key={row.participant_name} row={row} t={t} locale={locale} />)}</div>
                        </div>
                        <div className="rounded-[1.75rem] border border-white/10 bg-[var(--public-dark)] p-5 text-white shadow-[0_24px_70px_-48px_rgba(0,0,0,.9)] sm:p-7">
                            <div className="flex items-start justify-between gap-4"><div><p className="text-xs font-black uppercase tracking-[.18em] text-[var(--public-accent)]">{t('Current table')}</p><h3 className="mt-2 text-2xl font-black tracking-tight">{t('Medal tally')}</h3></div><Medal className="size-5 text-[var(--public-highlight)]" /></div>
                            <div className="mt-7 divide-y divide-white/10">{medals.slice(3, 6).map(row => <MedalListRow key={row.participant_name} row={row} t={t} locale={locale} />)}</div>
                            <Link href={route('public.medals')} className="mt-6 inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/15 px-4 text-sm font-bold text-white transition hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-highlight)]">{t('View full standings')}<ArrowRight className="size-4" aria-hidden="true" /></Link>
                        </div>
                    </div>
                ) : <div className="mt-8"><PublicEmptyState text={t('Medal standings will be updated after the final events are completed.')}><Link href={route('public.medals')} className="inline-flex min-h-11 items-center gap-2 text-sm font-bold text-[var(--public-primary)] hover:underline">{t('View medal table')}<ArrowRight className="size-4" aria-hidden="true" /></Link></PublicEmptyState></div>}
            </div>
        </section>
    );
    const myFacultySection = (
        <PublicMyFaculty faculties={followable} fixtures={faculty_fixtures} today={today} facultyId={myFaculty.facultyId} onChoose={myFaculty.choose} onDismiss={myFaculty.dismiss} />
    );
    const sections: Record<HomeSection, ReactNode> = { myFaculty: myFacultySection, banner: bannerSection, progress: progressSection, overview: overviewSection, explore: exploreSection, sports: sportsSection, live: liveSection, faculties: facultiesSection, medals: medalsSection };

    return (
        <PublicLayout title={competition?.name || app_name} appName={app_name} current="home" description={competition?.description || t('Official competition schedules, results, athletes and medal standings.')} canonical={route('public.index')}>
            <Head>
                {phase === 'before' && <link rel="preload" as="image" href="/images/banner/banner-saf-20-2026.webp" fetchPriority="high" />}
                {!compactHero && <link rel="preload" as="image" href="/images/mascots/pose-welcome.webp" />}
            </Head>
            <main>
                {error && <div className="mx-auto max-w-7xl px-4 pt-8 sm:px-6"><PublicErrorState title={t('Competition data unavailable')} description={error} onRetry={() => router.reload()} /></div>}
                <PublicPageHero
                    eyebrow={competition?.organization || t('Universiti Teknikal Malaysia Melaka')}
                    title={competition?.name || app_name}
                    intro={competition?.description || t('Follow schedules, latest results and medal standings in one official view.')}
                    icon={<Trophy className="size-4" />}
                    compact={compactHero}
                    media={
                        <div className="relative mx-auto flex min-h-72 w-full max-w-[20rem] items-end justify-center sm:min-h-96 sm:max-w-[26rem] lg:min-h-[45rem] lg:max-w-[36rem]">
                            <div aria-hidden="true" className="absolute bottom-5 size-64 rounded-full bg-[var(--public-primary)]/25 blur-3xl sm:size-80 lg:size-[28rem]" />
                            <SafeImage src="/images/mascots/pose-welcome.webp" alt={locale === 'ms' ? 'Maskot SAF 20 menyambut pengunjung' : 'SAF 20 mascot welcoming visitors'} className="relative z-10 h-72 w-auto max-w-full object-contain drop-shadow-2xl sm:h-96 lg:h-[45rem]" loading="eager" decoding="async" />
                        </div>
                    }
                >
                    <div className={compactHero ? 'mt-6' : 'mt-7'}>
                            {liveMatches.length > 0 && (
                                <a href="#live-updates" className="mb-4 inline-flex min-h-11 items-center gap-2.5 whitespace-nowrap rounded-full border border-red-400/40 bg-red-500/15 px-4 text-sm font-black text-white transition hover:bg-red-500/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-300">
                                    <span className="relative flex size-2" aria-hidden="true"><span className="absolute inline-flex size-full animate-ping rounded-full bg-red-400 opacity-75 motion-reduce:animate-none" /><span className="relative inline-flex size-2 rounded-full bg-red-500" /></span>
                                    {t('Live now')}
                                    <span className="rounded-full bg-red-500 px-2 py-0.5 text-xs tabular-nums">{liveMatches.length}</span>
                                    <span className="inline-flex items-center gap-1 text-red-200"><span className="sr-only sm:not-sr-only">{t('Watch now')}</span><ArrowRight className="size-4" aria-hidden="true" /></span>
                                </a>
                            )}
                            {/* Compact hero: both actions share one row on phones, with a shorter visible label. */}
                            <div className={compactHero ? 'grid grid-cols-2 gap-3 sm:flex sm:flex-wrap sm:items-center' : 'flex flex-wrap items-center gap-3'}>
                                <Button asChild size="lg" className={`public-action-highlight min-h-11 bg-[var(--public-highlight)] text-sm font-bold text-[var(--public-dark)] hover:brightness-105 ${compactHero ? 'px-3 sm:px-5' : 'px-5'}`}>
                                    <Link href={hasPublishedFixtures ? route('public.schedule') : route('public.sports')} aria-label={t(hasPublishedFixtures ? 'View schedule & results' : 'Explore sports programme')}>
                                        {compactHero && hasPublishedFixtures ? <><span className="sm:hidden">{t('Schedule & results')}</span><span className="hidden sm:inline">{t('View schedule & results')}</span></> : t(hasPublishedFixtures ? 'View schedule & results' : 'Explore sports programme')}
                                        <ArrowRight className={`size-4 ${compactHero ? 'hidden sm:block' : ''}`} />
                                    </Link>
                                </Button>
                                <Button asChild variant="outline" size="lg" className={`min-h-11 border-white/15 bg-white/5 text-sm font-bold text-white hover:bg-white/10 hover:text-white ${compactHero ? 'px-3 sm:px-5' : 'px-5'}`}>
                                    {phase === 'before'
                                        ? <Link href={route('public.athletes')}>{t('Athletes & Teams')}</Link>
                                        : <Link href={route('public.medals')}><Medal className="size-4" aria-hidden="true" />{t('Medal standings')}</Link>}
                                </Button>
                            </div>
                            <PhaseTimeline now={now} locale={locale} t={t} />
                            {competition && showRegistration && <section aria-label={t('Registration dates & alerts')} className="mt-4 w-full rounded-2xl border border-white/15 bg-slate-950/45 p-4 text-left shadow-lg backdrop-blur-sm sm:p-5">
                                <div className="flex items-start gap-3">
                                    <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl bg-[var(--public-highlight)]/15 text-[var(--public-highlight)]"><BellRing className="size-4" aria-hidden="true" /></span>
                                    <div className="min-w-0 flex-1">
                                        <h2 className="text-sm font-black text-white sm:text-base">{t('Registration dates & alerts')}</h2>
                                        <p className="mt-1 text-xs leading-5 text-white/65">{t('Check the registration windows for managers and player rosters.')}</p>
                                        <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                            <RegistrationWindow label={t('Managers')} detail={t('Event registration')} start={competition.event_registration_start_date} end={competition.event_registration_deadline} status={eventRegistration} locale={locale} t={t} />
                                            <RegistrationWindow label={t('Players & officials')} detail={t('Roster registration')} start={competition.squad_registration_start_date} end={competition.squad_registration_deadline} status={squadRegistration} locale={locale} t={t} />
                                        </div>
                                    </div>
                                </div>
                            </section>}
                    </div>
                </PublicPageHero>
                {homeSections(phase, myFaculty.facultyId !== null, myFaculty.dismissed).map(key => <Fragment key={key}>{sections[key]}</Fragment>)}
            </main>
        </PublicLayout>
    );
}

/** "4 – 6 Dis 2026": the year and month are said once when the phase stays inside them. */
const formatPhaseRange = (start: string, end: string, locale: string) => {
    const formatter = new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Kuala_Lumpur' });
    const from = new Date(`${start}T00:00:00+08:00`);
    const to = new Date(`${end}T00:00:00+08:00`);

    // formatRange is ES2021; the project's TS lib predates it, every supported browser has it.
    const ranged = formatter as Intl.DateTimeFormat & { formatRange?: (from: Date, to: Date) => string };

    return ranged.formatRange ? ranged.formatRange(from, to) : `${formatter.format(from)} – ${formatter.format(to)}`;
};

/** Both competition phases with where each one stands: finished, running today, or counting down. */
function PhaseTimeline({ now, locale, t }: { now: number; locale: string; t: Translate }) {
    return <section aria-label={t('Competition dates')} className="mt-4 grid gap-2 sm:mt-5 sm:grid-cols-2">
        {competitionPhases.map((item) => {
            const state = competitionPhaseState(item, now);
            const countdown = state === 'upcoming' ? countdownParts(phaseStartsAt(item), now) : null;
            const { day, total } = competitionPhaseDay(item, now);
            const tone = state === 'now'
                ? 'border-[var(--public-highlight)]/50 bg-[var(--public-highlight)]/10'
                : state === 'done' ? 'border-white/10 bg-white/[.03]' : 'border-white/10 bg-slate-950/40';

            // Phones: one line per phase (label, dates, status). Wider screens: status beside the label, dates below.
            return <div key={item.id} aria-current={state === 'now' ? 'step' : undefined} className={`flex min-w-0 flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-2xl border px-4 py-2.5 text-left sm:py-3 ${tone}`}>
                <div className="flex min-w-0 items-baseline gap-2.5 sm:block">
                    <p className="shrink-0 text-xs font-black uppercase tracking-[.14em] text-[var(--public-highlight)]">{t(item.label)}</p>
                    <p className={`flex min-w-0 items-center gap-2 text-sm font-bold tabular-nums sm:mt-1.5 ${state === 'done' ? 'text-white/60' : 'text-white'}`}><CalendarDays className="hidden size-3.5 shrink-0 text-white/50 sm:block" aria-hidden="true" /><span className="truncate">{formatPhaseRange(item.start_date, item.end_date, locale)}</span></p>
                </div>
                {state === 'now' && <span className="inline-flex shrink-0 items-center gap-1.5 self-center rounded-full bg-[var(--public-highlight)] px-2.5 py-0.5 text-xs font-black text-[var(--public-dark)] sm:self-start"><span aria-hidden="true" className="size-1.5 rounded-full bg-[var(--public-dark)]" />{t('Day')} {day} {t('of')} {total}</span>}
                {state === 'done' && <span className="inline-flex shrink-0 items-center gap-1 text-xs font-bold text-white/60 sm:self-start"><CheckCircle2 className="size-3.5" aria-hidden="true" />{t('Completed')}</span>}
                {countdown && <span className="inline-flex shrink-0 items-center gap-1 text-xs font-bold tabular-nums text-white/75 sm:self-start"><Clock3 className="size-3.5 text-[var(--public-highlight)]" aria-hidden="true" /><span className="sr-only sm:not-sr-only">{t('Starts in')}</span> {countdown.days}d {countdown.hours}h</span>}
            </div>;
        })}
    </section>;
}

function RegistrationWindow({ label, detail, start, end, status, locale, t }: {
    label: string;
    detail: string;
    start?: string | null;
    end?: string | null;
    status: RegistrationState;
    locale: string;
    t: Translate;
}) {
    const statusIsOpen = status === 'open';
    const dateRange = [formatDate(start ?? null, locale), formatDate(end ?? null, locale)].filter(Boolean).join(' — ') || t('Dates to be announced');

    return <div className="rounded-xl border border-white/10 bg-white/[.06] p-3 sm:p-3.5">
        <div className="flex flex-wrap items-center justify-between gap-2">
            <div><p className="text-xs font-black uppercase tracking-[.12em] text-white">{label}</p><p className="mt-0.5 text-xs text-white/75">{detail}</p></div>
            <span className={`rounded-full px-2.5 py-1 text-xs font-bold ${statusIsOpen ? 'bg-emerald-400/15 text-emerald-200' : 'bg-white/10 text-white/70'}`}>{t(registrationLabels[status])}</span>
        </div>
        <p className="mt-3 flex items-center gap-2 text-sm font-bold tabular-nums text-white/90">
            <CalendarDays className="size-3.5 shrink-0 text-[var(--public-highlight)]" aria-hidden="true" />
            {dateRange}
        </p>
    </div>;
}

function PodiumCard({ row, t, locale }: { row: MedalRow; t: Translate; locale: string }) {
    const displayName = locale === 'ms' ? (row.participant_name_ms || row.participant_name) : row.participant_name;
    const isWinner = row.rank === 1;
    const medalTone = row.rank === 1 ? 'bg-[var(--public-highlight)] text-[var(--public-dark)]' : row.rank === 2 ? 'bg-slate-400 text-white' : 'bg-amber-700 text-white';
    const medalRing = row.rank === 1 ? 'ring-[var(--public-highlight)]' : row.rank === 2 ? 'ring-slate-400' : 'ring-amber-700';

    return <article className={`flex min-w-0 flex-col items-center text-center ${isWinner ? 'order-2' : row.rank === 2 ? 'order-1' : 'order-3'}`}>
        <div className={`relative flex ${isWinner ? 'size-24 sm:size-28' : 'size-20 sm:size-24'} items-center justify-center rounded-[1.5rem] bg-white p-2 ring-4 ${medalRing} shadow-lg`}>
            <ParticipantLogo participant={{ name: displayName, logo_url: row.logo_url, inverse_logo_url: row.inverse_logo_url }} size={isWinner ? 'xl' : 'lg'} alt="" className="size-full" />
            <span className={`absolute -bottom-2 flex size-7 items-center justify-center rounded-full border-4 border-white text-xs font-black ${medalTone}`}>{row.rank}</span>
        </div>
        <h4 title={displayName} className={`mt-5 line-clamp-2 w-full font-black leading-snug ${isWinner ? 'text-base' : 'text-sm'}`}>{displayName}</h4>
        <p className="mt-1 text-xs font-semibold text-[var(--public-text)]">{row.gold} {t('Gold')} · {row.silver} {t('Silver')} · {row.bronze} {t('Bronze')}</p>
        <b className={`mt-3 inline-flex items-center rounded-full px-3 py-1 text-sm ${isWinner ? 'bg-[var(--public-highlight-soft)] text-[var(--public-dark)]' : 'bg-[var(--public-background)] text-[var(--public-dark)]'}`}>{row.total_medals} {t('medals')}</b>
    </article>;
}

function MedalListRow({ row, t, locale }: { row: MedalRow; t: Translate; locale: string }) {
    const displayName = locale === 'ms' ? (row.participant_name_ms || row.participant_name) : row.participant_name;
    return <div className="flex items-center gap-3 py-4 first:pt-0 last:pb-0"><span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10 text-xs font-black text-[var(--public-highlight)]">{row.rank}</span><span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-white p-1"><ParticipantLogo participant={{ name: displayName, logo_url: row.logo_url, inverse_logo_url: row.inverse_logo_url }} size="lg" alt="" className="size-full" /></span><div className="min-w-0 flex-1"><p title={displayName} className="line-clamp-2 text-sm font-black leading-snug">{displayName}</p><p className="mt-0.5 text-xs font-semibold text-white/85">{row.gold}G · {row.silver}S · {row.bronze}B</p></div><b className="text-xl text-white">{row.total_medals}</b></div>;
}

function ProgressMetric({ value, label, icon: Icon }: { value: number; label: string; icon: ComponentType<{ className?: string }> }) { return <div className="rounded-2xl border border-[var(--public-dark-border)] bg-[var(--public-background)] p-4"><Icon className="size-4 text-[var(--public-primary)]" /><b className="public-display mt-4 block text-3xl font-extrabold text-[var(--public-text)]">{value}</b><span className="text-xs text-[var(--public-dark-faint)]">{label}</span></div>; }
