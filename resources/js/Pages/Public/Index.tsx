import ParticipantLogo from '@/components/ParticipantLogo';
import PublicEmptyState from '@/components/PublicEmptyState';
import PublicErrorState from '@/components/PublicErrorState';
import PublicLayout from '@/Layouts/PublicLayout';
import PublicMatchCard, { type PublicMatch } from '@/components/PublicMatchCard';
import PublicPageHero from '@/components/PublicPageHero';
import PublicSectionHeading from '@/components/PublicSectionHeading';
import PublicStaleDataNotice from '@/components/PublicStaleDataNotice';
import PublicTeamRow from '@/components/PublicTeamRow';
import SafeImage from '@/components/SafeImage';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { SportIcon } from '@/lib/sportIcons';
import { useI18n } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import { Activity, ArrowRight, BellRing, CalendarDays, CheckCircle2, Clock3, MapPin, Medal, RefreshCw, Trophy, Users } from 'lucide-react';
import { type ComponentType, useEffect, useState } from 'react';

type Faculty = { name: string; name_ms?: string | null; logo_url?: string | null; inverse_logo_url?: string | null } | null;
type SportCatalogEntry = { name: string; slug?: string | null; icon: string | null; has_groups?: boolean };
type MedalRow = { rank: number; participant_name: string; participant_name_ms?: string | null; logo_url?: string | null; inverse_logo_url?: string | null; gold: number; silver: number; bronze: number; total_medals: number };
const competitionPhases = [
    { id: 'phase-1', label: 'Phase 1', start_date: '2026-12-03', end_date: '2026-12-04' },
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

const formatDateRange = (start: string | null, end: string | null, locale: string, t: Translate) => {
    if (!start && !end) return t('Dates to be announced');
    if (!start) return formatDate(end, locale) ?? t('Dates to be announced');
    const startLabel = formatDate(start, locale) ?? t('Dates to be announced');
    if (!end || start === end) return startLabel;
    return `${startLabel} – ${formatDate(end, locale)}`;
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

const registrationStatus = (start: string | null | undefined, end: string | null | undefined, now: number, t: Translate) => {
    const today = localDateKey(new Date(now).toISOString());
    const startDate = localDateKey(start);
    const endDate = localDateKey(end);

    if (!startDate && !endDate) return t('Dates to be announced');
    if (startDate && today && today < startDate) return t('Opens soon');
    if (endDate && today && today > endDate) return t('Registration closed');
    return t('Registration open');
};

export default function PublicIndex({ app_name, competition, stats, sports_catalog, faculties, upcoming, results, medals, updated_at, error = null }: Props) {
    const { t, locale } = useI18n();
    const [refreshing, setRefreshing] = useState(false);
    const [refreshStatus, setRefreshStatus] = useState<'idle' | 'success' | 'error'>('idle');
    const [now, setNow] = useState(() => Date.now());
    const progress = stats.total_matches ? Math.round((stats.completed_matches / stats.total_matches) * 100) : 0;
    const hasPublishedFixtures = stats.total_matches > 0;
    const hasMedals = medals.some(row => row.total_medals > 0);
    const liveMatches = upcoming.filter(match => match.status === 'in_progress');
    const countdownPhase = competitionPhases.find(phase => new Date(`${phase.start_date}T00:00:00+08:00`).getTime() > now);
    const startTime = countdownPhase?.start_date ? new Date(`${countdownPhase.start_date}T00:00:00+08:00`).getTime() : NaN;
    const countdown = countdownParts(startTime, now);
    const nextMatch = upcoming[0];
    const nextMeta = nextMatch ? [nextMatch.group, nextMatch.round ? `${t('Round')} ${nextMatch.round}` : ''].filter(Boolean).join(' · ') : '';

    const refresh = (announceSuccess = false) => {
        setRefreshing(true);
        setRefreshStatus('idle');
        router.reload({
            only: ['stats', 'upcoming', 'results', 'medals', 'updated_at', 'weather'],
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

    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), 1000);
        return () => window.clearInterval(timer);
    }, []);

    const cards = [
        { value: stats.sports, label: t('Sports'), description: t('Sports programme'), icon: Trophy, href: route('public.sports') },
        { value: stats.events, label: t('Events'), description: t('Official events'), icon: Medal, href: route('public.sports') },
        { value: stats.faculties, label: t('Faculties'), description: t('Participating faculties'), icon: Users, href: route('public.faculties') },
        { value: stats.total_matches, label: t('Matches'), description: t('Fixtures scheduled'), icon: CalendarDays, href: route('public.schedule') },
    ] as const;

    return (
        <PublicLayout title={competition?.name || app_name} appName={app_name} current="home" description={competition?.description || t('Official competition schedules, results, athletes and medal standings.')} canonical={route('public.index')}>
            <Head>
                <link rel="preload" as="image" href="/images/banner/banner-saf-20-2026.webp" fetchPriority="high" />
                <link rel="preload" as="image" href="/images/mascots/pose-welcome.webp" />
            </Head>
            <main>
                {error && <div className="mx-auto max-w-7xl px-4 pt-8 sm:px-6"><PublicErrorState title={t('Competition data unavailable')} description={error} onRetry={() => router.reload()} /></div>}
                <PublicPageHero
                    eyebrow={competition?.organization || t('Universiti Teknikal Malaysia Melaka')}
                    title={competition?.name || app_name}
                    intro={competition?.description || t('Follow schedules, latest results and medal standings in one official view.')}
                    icon={<Trophy className="size-4" />}
                    media={
                        <div className="relative mx-auto flex min-h-72 w-full max-w-[20rem] items-end justify-center sm:min-h-96 sm:max-w-[26rem] lg:min-h-[45rem] lg:max-w-[36rem]">
                            <div aria-hidden="true" className="absolute bottom-5 size-64 rounded-full bg-[var(--public-primary)]/25 blur-3xl sm:size-80 lg:size-[28rem]" />
                            <SafeImage src="/images/mascots/pose-welcome.webp" alt={locale === 'ms' ? 'Maskot SAF 20 menyambut pengunjung' : 'SAF 20 mascot welcoming visitors'} className="relative z-10 h-72 w-auto max-w-full object-contain drop-shadow-2xl sm:h-96 lg:h-[45rem]" loading="eager" decoding="async" />
                        </div>
                    }
                >
                    <div className="mt-7">
                            <div className="flex flex-wrap items-center gap-3">
                                <Button asChild size="lg" className="public-action-highlight min-h-11 bg-[var(--public-highlight)] px-5 text-sm font-bold text-[var(--public-dark)] hover:brightness-105">
                                    <Link href={hasPublishedFixtures ? route('public.schedule') : route('public.sports')}>{t(hasPublishedFixtures ? 'View schedule & results' : 'Explore sports programme')}<ArrowRight className="size-4" /></Link>
                                </Button>
                                <Button asChild variant="outline" size="lg" className="min-h-11 border-white/15 bg-white/5 px-5 text-sm font-bold text-white hover:bg-white/10 hover:text-white">
                                    <Link href={route('public.athletes')}>{t('Athletes & Teams')}</Link>
                                </Button>
                            </div>
                            <div className="mt-5 grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
                                <section aria-label={t('Competition dates')} className="min-w-0 rounded-2xl border border-white/10 bg-white/5 p-4 text-left">
                                    <div className="flex items-center gap-2.5"><span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10 text-[var(--public-highlight)]"><CalendarDays className="size-4" aria-hidden="true" /></span><h2 className="text-xs font-black uppercase tracking-[.16em] text-white/80">{t('Competition dates')}</h2></div>
                                    <div className="mt-3 grid gap-2 sm:grid-cols-2">{competitionPhases.map((phase) => <div key={phase.id} className="min-w-0 rounded-xl border border-white/10 bg-slate-950/40 px-3 py-2.5"><p className="truncate text-[11px] font-black uppercase tracking-[.12em] text-[var(--public-highlight)]">{t(phase.label)}</p><p className="mt-1 text-sm font-bold tabular-nums text-white">{formatDateRange(phase.start_date, phase.end_date, locale, t)}</p></div>)}</div>
                                </section>
                                {countdown && <div className="inline-flex items-center gap-3 rounded-xl border border-[var(--public-highlight)]/25 bg-[var(--public-highlight)]/10 px-4 py-3 text-sm text-white/75"><span className="flex size-8 items-center justify-center rounded-lg bg-[var(--public-highlight)]/15 text-[var(--public-highlight)]"><Clock3 className="size-4" /></span><span><small className="block text-xs font-black uppercase tracking-[.12em] text-[var(--public-highlight)]">{t('Starts in')} · {t(countdownPhase.label)}</small><b className="font-black tabular-nums text-white">{countdown.days}d {countdown.hours}h {countdown.minutes}m</b></span></div>}
                            </div>
                            {competition && <section aria-label={t('Registration dates & alerts')} className="mt-4 w-full rounded-2xl border border-white/15 bg-slate-950/45 p-4 text-left shadow-lg backdrop-blur-sm sm:p-5">
                                <div className="flex items-start gap-3">
                                    <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl bg-[var(--public-highlight)]/15 text-[var(--public-highlight)]"><BellRing className="size-4" aria-hidden="true" /></span>
                                    <div className="min-w-0 flex-1">
                                        <h2 className="text-sm font-black text-white sm:text-base">{t('Registration dates & alerts')}</h2>
                                        <p className="mt-1 text-xs leading-5 text-white/65">{t('Check the registration windows for managers and player rosters.')}</p>
                                        <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                            <RegistrationWindow label={t('Managers')} detail={t('Event registration')} start={competition.event_registration_start_date} end={competition.event_registration_deadline} status={registrationStatus(competition.event_registration_start_date, competition.event_registration_deadline, now, t)} locale={locale} t={t} />
                                            <RegistrationWindow label={t('Players & officials')} detail={t('Roster registration')} start={competition.squad_registration_start_date} end={competition.squad_registration_deadline} status={registrationStatus(competition.squad_registration_start_date, competition.squad_registration_deadline, now, t)} locale={locale} t={t} />
                                        </div>
                                    </div>
                                </div>
                            </section>}
                    </div>
                </PublicPageHero>
                <section className="bg-[var(--public-dark)] px-4 pb-10 sm:pb-14">
                    <figure className="mx-auto max-w-7xl overflow-hidden rounded-[1.5rem] border border-white/15 bg-white/[.07] shadow-2xl">
                        <SafeImage
                            src="/images/banner/banner-saf-20-2026.webp"
                            alt={competition?.name ? `${t('Official banner')} — ${competition.name}` : t('Official banner')}
                            className="max-h-64 w-full object-cover object-top sm:max-h-96 lg:max-h-[30rem]"
                            loading="eager"
                            decoding="async"
                            fetchPriority="high"
                            fallback={<div role="img" data-image-fallback="official-banner" aria-label={t('Official banner')} className="flex min-h-40 items-center justify-center bg-[var(--public-dark)] px-6 text-center text-sm font-black text-white/75 sm:min-h-56">{t('Official banner')}</div>}
                        />
                    </figure>
                </section>

                <section aria-label={t('Competition progress')} className="relative z-20 mx-auto -mt-8 max-w-7xl px-4 sm:px-6">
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
                            {nextMatch ? <div className="mt-4"><p className="truncate text-xs font-bold text-[var(--public-accent)]"><span className="inline-flex items-center gap-1.5"><SportIcon name={nextMatch.sport || ''} className="text-sm leading-none" />{nextMatch.sport} · {nextMatch.event}</span></p><div className="mt-3 grid grid-cols-[1fr_auto_1fr] items-center gap-3"><PublicTeamRow team={nextMatch.home} surface="dark" size="lg" /><span className="rounded-lg bg-white/10 px-2.5 py-1.5 text-xs font-black">{t('VS')}</span><PublicTeamRow team={nextMatch.away} surface="dark" size="lg" right /></div><p className="mt-3 flex items-center gap-1.5 text-xs text-white/75"><CalendarDays className="size-3.5" />{nextMatch.scheduled_at ? formatDate(nextMatch.scheduled_at, locale, true) : nextMeta || t('To be determined')}</p></div> : <p className="mt-3 text-sm text-white/75">{t('Schedule will be shown after publication.')}</p>}
                        </div>
                    </div>
                </section>

                <section aria-label={competition?.name || app_name} className="mx-auto max-w-7xl px-4 pt-14 sm:px-6 sm:pt-16">
                    {liveMatches.length > 0 && (
                        <Link href={route('public.schedule')} className="mt-4 flex items-center justify-between gap-4 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-black text-red-700 transition hover:border-red-300 hover:bg-red-100">
                            <span className="inline-flex items-center gap-2"><span className="size-2 animate-pulse rounded-full bg-red-500" />{liveMatches.length} {t('Live')} {t('matches')}</span>
                            <span className="inline-flex items-center gap-1.5">{t('Watch now')}<ArrowRight className="size-4" /></span>
                        </Link>
                    )}
                </section>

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

                {!hasPublishedFixtures && (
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
                )}

                <section id="sports" className="public-below-fold relative scroll-mt-24 border-y border-[var(--public-dark-border)] bg-[var(--public-dark-soft)] py-20 sm:py-24"><div className="mx-auto max-w-7xl px-4 sm:px-6">
                    <div className="flex flex-col justify-between gap-5 sm:flex-row sm:items-end"><PublicSectionHeading eyebrow={t('Sports programme')} title={t('Explore the sports')} description={t('Every official sport and event in the competition.')} /><Link href={route('public.sports')} className="inline-flex min-h-11 items-center gap-2 self-start rounded-xl border border-[var(--public-dark-border)] bg-white px-4 text-sm font-black transition hover:border-[var(--public-primary-border)] hover:text-[var(--public-primary)] sm:self-auto">{t('View all sports')}<ArrowRight className="size-4" /></Link></div>
                    <div className="mt-12 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                        {sports_catalog.map(sport => (
                            <Link key={sport.name} href={sport.slug ? route('public.sports.show', sport.slug) : route('public.schedule', { sport: sport.name })} aria-label={`${sport.name} — ${t(sport.slug ? 'View groups & standings' : 'View fixtures')}`} className="public-card group flex min-w-0 flex-col items-center p-3 text-center transition hover:-translate-y-1 sm:p-4">
                                <span className="relative z-10 flex aspect-square w-full max-h-56 items-center justify-center overflow-hidden rounded-2xl bg-[var(--public-primary-soft)]">
                                    <SafeImage src={sport.icon} alt={`${sport.name} mascot`} className="size-full object-contain p-1 drop-shadow-lg transition-transform duration-300 group-hover:scale-105" fallback={<SportIcon name={sport.name} className="text-6xl leading-none" />} />
                                    {sport.has_groups ? (
                                        <span className="absolute left-2 top-2 inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2 py-0.5 text-[10px] font-black uppercase tracking-wide text-white shadow-sm sm:text-xs">
                                            <span aria-hidden="true" className="size-1.5 rounded-full bg-white" />
                                            {t('Groups ready')}
                                        </span>
                                    ) : null}
                                </span>
                                <span className="mt-3 line-clamp-2 text-sm font-black text-[var(--public-text)] sm:text-base">{sport.name}</span>
                            </Link>
                        ))}
                    </div>
                </div></section>

                <section className="public-below-fold border-y border-[var(--public-dark-border)] bg-white py-20 sm:py-24"><div className="mx-auto max-w-7xl px-4 sm:px-6">
                    <div className="flex flex-col justify-between gap-5 sm:flex-row sm:items-end"><div><PublicSectionHeading eyebrow={t('Latest')} title={t('Live competition updates')} description={`${t('Updated')} ${formatDate(updated_at, locale, true)}`} /><div className="mt-3"><PublicStaleDataNotice updatedAt={updated_at} /></div></div><div className="flex flex-col items-start gap-2 sm:items-end"><Button type="button" variant="outline" onClick={() => refresh(true)} disabled={refreshing} className="min-h-11 gap-2 self-start border-[var(--public-dark-border)] bg-white text-sm font-black hover:border-[var(--public-primary-border)] hover:text-[var(--public-primary)] sm:min-h-11 sm:self-auto"><RefreshCw className={`size-4 ${refreshing ? 'animate-spin' : ''}`} />{t(refreshing ? 'Refreshing' : 'Refresh')}</Button><p role="status" aria-live="polite" className={`min-h-5 text-xs font-semibold ${refreshStatus === 'error' ? 'text-red-700' : 'text-[var(--public-primary)]'}`}>{refreshStatus === 'success' ? t('Refresh complete') : refreshStatus === 'error' ? t('Unable to refresh. Please try again.') : ''}</p></div></div>
                    {liveMatches.length > 0 && <Link href={route('public.schedule')} className="mt-8 flex items-center justify-between gap-4 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-black text-red-700 transition hover:border-red-300 hover:bg-red-100"><span className="inline-flex items-center gap-2"><span className="size-2 animate-pulse rounded-full bg-red-500" />{liveMatches.length} {t('Live')} {t('matches')}</span><ArrowRight className="size-4" /></Link>}
                    <div className="mt-12 grid gap-14 lg:grid-cols-2"><MatchColumn id="schedule" title={t('Schedule')} href={route('public.schedule')} matches={upcoming.slice(0, 5)} variant="upcoming" t={t} loading={refreshing} /><MatchColumn id="results" title={t('Results')} href={route('public.schedule')} matches={results.slice(0, 5)} variant="result" t={t} loading={refreshing} /></div>
                </div></section>

                <section className="public-below-fold border-y border-[var(--public-dark-border)] bg-[var(--public-background)] py-20 sm:py-24"><div className="mx-auto max-w-7xl px-4 sm:px-6">
                    <div className="flex flex-col justify-between gap-5 sm:flex-row sm:items-end"><PublicSectionHeading eyebrow={t('Contingents')} title={t('Participating faculties')} description={t('Meet the faculties taking part in the competition.')} /><Link href={route('public.faculties')} className="inline-flex min-h-11 items-center gap-2 self-start rounded-xl border border-[var(--public-dark-border)] bg-white px-4 text-sm font-black transition hover:border-[var(--public-primary-border)] hover:text-[var(--public-primary)] sm:self-auto">{t('View all')}<ArrowRight className="size-4" /></Link></div>
                    <div className="mt-12 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">{faculties.map(faculty => { const facultyName = locale === 'ms' ? (faculty?.name_ms || faculty?.name) : faculty?.name; return <Link key={faculty?.name} href={route('public.faculties')} aria-label={facultyName ?? t('Faculty')} className="public-card group flex min-h-36 flex-col items-center justify-center p-4 text-center"><span className="relative z-10"><ParticipantLogo participant={faculty ? { ...faculty, name: facultyName || faculty.name } : faculty} size="xl" alt="" className="size-20" /></span><span className="relative z-10 mt-3 line-clamp-2 text-xs font-black text-[var(--public-text)]">{facultyName ?? t('Faculty')}</span></Link>; })}</div>
                </div></section>

                <section id="medals" className="public-below-fold relative scroll-mt-24 overflow-hidden bg-[var(--public-dark-soft)] py-20 sm:py-24">
                    <div className="absolute -right-32 -top-32 size-96 rounded-full bg-[var(--public-highlight-soft)] blur-3xl" />
                    <div className="relative mx-auto max-w-7xl px-4 sm:px-6">
                        <div className="grid items-center gap-6 sm:grid-cols-[1fr_auto]">
                            <PublicSectionHeading eyebrow={t('Standings')} title={t('Medal standings')} description={t('Official standings based on confirmed results.')} />
                            <figure className="mx-auto h-64 w-44 overflow-hidden rounded-2xl sm:mx-0 sm:h-80 sm:w-56">
                                <SafeImage src="/images/mascots/pose-piala.webp" alt={locale === 'ms' ? 'Maskot SAF 20 meraikan kemenangan dengan piala dan pingat' : 'SAF 20 mascot celebrating with a trophy and medal'} loading="lazy" decoding="async" className="size-full object-contain drop-shadow-xl" />
                            </figure>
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
                                    {medals.length > 6 && <p className="mt-5 text-xs font-semibold text-white/55">{t('Showing the top six standings')}</p>}
                                </div>
                            </div>
                        ) : <div className="mt-12"><PublicEmptyState text={t('Medal standings will be updated after the final events are completed.')} /></div>}
                    </div>
                </section>
            </main>
        </PublicLayout>
    );
}

function RegistrationWindow({ label, detail, start, end, status, locale, t }: {
    label: string;
    detail: string;
    start?: string | null;
    end?: string | null;
    status: string;
    locale: string;
    t: Translate;
}) {
    const statusIsOpen = status === t('Registration open');
    const dateRange = [formatDate(start ?? null, locale), formatDate(end ?? null, locale)].filter(Boolean).join(' — ') || t('Dates to be announced');

    return <div className="rounded-xl border border-white/10 bg-white/[.06] p-3 sm:p-3.5">
        <div className="flex flex-wrap items-center justify-between gap-2">
            <div><p className="text-xs font-black uppercase tracking-[.12em] text-white">{label}</p><p className="mt-0.5 text-[11px] text-white/55">{detail}</p></div>
            <span className={`rounded-full px-2.5 py-1 text-[10px] font-bold ${statusIsOpen ? 'bg-emerald-400/15 text-emerald-200' : 'bg-white/10 text-white/70'}`}>{status}</span>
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
    const medalTone = row.rank === 1 ? 'bg-[var(--public-highlight)] text-[var(--public-dark)]' : row.rank === 2 ? 'bg-[var(--public-dark-border)] text-[var(--public-text)]' : 'bg-amber-700 text-white';

    return <article className={`flex min-w-0 flex-col items-center text-center ${isWinner ? 'order-2' : row.rank === 2 ? 'order-1' : 'order-3'}`}>
        <div className={`relative flex ${isWinner ? 'size-20 sm:size-24' : 'size-16 sm:size-20'} items-center justify-center rounded-[1.5rem] ${medalTone} shadow-lg`}>
            <ParticipantLogo participant={{ name: displayName, logo_url: row.logo_url, inverse_logo_url: row.inverse_logo_url }} size={isWinner ? 'xl' : 'lg'} alt="" className={isWinner ? 'size-16 sm:size-20' : 'size-12 sm:size-16'} />
            <span className={`absolute -bottom-2 flex size-7 items-center justify-center rounded-full border-4 border-white text-xs font-black ${medalTone}`}>{row.rank}</span>
        </div>
        <h4 className={`mt-5 w-full truncate font-black ${isWinner ? 'text-base' : 'text-sm'}`}>{displayName}</h4>
        <p className="mt-1 text-xs text-[var(--public-dark-faint)]">{row.gold} {t('Gold')} · {row.silver} {t('Silver')} · {row.bronze} {t('Bronze')}</p>
        <b className={`mt-3 inline-flex items-center rounded-full px-3 py-1 text-sm ${isWinner ? 'bg-[var(--public-highlight-soft)] text-[var(--public-dark)]' : 'bg-[var(--public-background)] text-[var(--public-dark)]'}`}>{row.total_medals} {t('medals')}</b>
    </article>;
}

function MedalListRow({ row, t, locale }: { row: MedalRow; t: Translate; locale: string }) {
    const displayName = locale === 'ms' ? (row.participant_name_ms || row.participant_name) : row.participant_name;
    return <div className="flex items-center gap-3 py-4 first:pt-0 last:pb-0"><span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10 text-xs font-black text-[var(--public-highlight)]">{row.rank}</span><ParticipantLogo participant={{ name: displayName, logo_url: row.logo_url, inverse_logo_url: row.inverse_logo_url }} surface="dark" size="sm" alt="" /><div className="min-w-0 flex-1"><p className="truncate text-sm font-black">{displayName}</p><p className="mt-0.5 text-xs text-white/55">{row.gold}G · {row.silver}S · {row.bronze}B</p></div><b className="text-xl text-white">{row.total_medals}</b></div>;
}

function ProgressMetric({ value, label, icon: Icon }: { value: number; label: string; icon: ComponentType<{ className?: string }> }) { return <div className="rounded-2xl border border-[var(--public-dark-border)] bg-[var(--public-background)] p-4"><Icon className="size-4 text-[var(--public-primary)]" /><b className="public-display mt-4 block text-3xl font-extrabold text-[var(--public-text)]">{value}</b><span className="text-xs text-[var(--public-dark-faint)]">{label}</span></div>; }
function MatchColumn({ id, title, href, matches, variant, t, loading = false }: { id: string; title: string; href: string; matches: PublicMatch[]; variant: 'upcoming' | 'result'; t: Translate; loading?: boolean }) { return <div id={id} className="scroll-mt-24"><div className="mb-5 flex items-center justify-between gap-3"><div className="flex items-center gap-3"><span className="flex size-10 items-center justify-center rounded-xl bg-[var(--public-primary-soft)] text-[var(--public-primary)]">{variant === 'result' ? <CheckCircle2 className="size-5" /> : <Clock3 className="size-5" />}</span><h3 className="text-xl font-black">{title}</h3></div><Link href={href} className="inline-flex items-center gap-1.5 text-xs font-black text-[var(--public-primary)] transition hover:underline">{t('View all')}<ArrowRight className="size-3.5" /></Link></div><div className="grid gap-3">{loading ? [0, 1, 2].map(i => <div key={i} className="public-card p-4"><div className="flex items-center justify-between gap-3"><Skeleton className="h-4 w-24" /><Skeleton className="h-4 w-16" /></div><div className="mt-4 grid grid-cols-[1fr_auto_1fr] items-center gap-3"><Skeleton className="h-10 w-full" /><Skeleton className="h-6 w-8 rounded-lg" /><Skeleton className="h-10 w-full" /></div></div>) : <>{matches.map(match => <PublicMatchCard key={match.id} match={match} variant={variant} />)}{matches.length === 0 && <PublicEmptyState text={variant === 'result' ? t('No official results recorded yet.') : t('Schedule will be shown after publication.')} />}</>}</div></div>; }
function MedalCard({ row, t }: { row: MedalRow; t: Translate }) { return <article className="public-card flex items-center gap-4 p-5"><span className="relative z-10 flex size-11 shrink-0 items-center justify-center rounded-2xl bg-[var(--public-dark)] text-lg font-black text-[var(--public-highlight)]">{row.rank}</span><span className="relative z-10"><ParticipantLogo participant={{ name: row.participant_name, logo_url: row.logo_url, inverse_logo_url: row.inverse_logo_url }} size="xl" alt="" /></span><div className="relative z-10 min-w-0 flex-1"><h3 className="truncate font-black">{row.participant_name}</h3><p className="mt-1 text-xs text-[var(--public-dark-faint)]">{row.gold} {t('Gold')} · {row.silver} {t('Silver')} · {row.bronze} {t('Bronze')}</p></div><b className="relative z-10 text-2xl">{row.total_medals}</b></article>; }
