import ParticipantLogo from '@/components/ParticipantLogo';
import { type PublicMatch } from '@/components/PublicMatchCard';
import PublicMatchRow from '@/components/PublicMatchRow';
import { useI18n } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ArrowRight, CalendarClock, CheckCircle2, Star, X } from 'lucide-react';

export type FollowableFaculty = {
    id: string;
    short_name?: string | null;
    name: string;
    name_ms?: string | null;
    logo_url?: string | null;
    inverse_logo_url?: string | null;
};

export type FacultyFixtures = Record<string, { next: PublicMatch | null; last: PublicMatch | null }>;

type Props = {
    faculties: FollowableFaculty[];
    fixtures: FacultyFixtures;
    today: PublicMatch[];
    facultyId: string | null;
    onChoose: (id: string | null) => void;
    onDismiss: () => void;
};

const involves = (match: PublicMatch, id: string) => match.home?.id === id || match.away?.id === id;

/** Lets a visitor pick their faculty once, then keeps its next match and latest result at the top. */
export default function PublicMyFaculty({ faculties, fixtures, today, facultyId, onChoose, onDismiss }: Props) {
    const { t, locale } = useI18n();
    const displayName = (faculty: FollowableFaculty) => (locale === 'ms' ? faculty.name_ms || faculty.name : faculty.name);
    const faculty = faculties.find((item) => item.id === facultyId);
    const scheduleUrl = route('public.schedule');

    if (faculties.length === 0) return null;

    if (!faculty) {
        return (
            <section aria-labelledby="my-faculty-heading" className="border-b border-[var(--public-dark-border)] bg-[var(--public-background)] py-8 sm:py-10">
                <div className="mx-auto max-w-7xl px-4 sm:px-6">
                    <div className="flex items-start justify-between gap-4">
                        <div className="min-w-0">
                            <h2 id="my-faculty-heading" className="flex items-center gap-2 text-lg font-black text-[var(--public-text)] sm:text-xl"><Star className="size-5 text-[var(--public-primary)]" aria-hidden="true" />{t('Follow your faculty')}</h2>
                            <p className="mt-1 text-sm text-[var(--public-dark-faint)]">{t('Pick your faculty to see its next match and latest result first.')}</p>
                        </div>
                        <button type="button" onClick={onDismiss} className="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-xl px-3 text-sm font-bold text-[var(--public-dark-faint)] transition hover:bg-[var(--public-dark-soft)] hover:text-[var(--public-text)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]">
                            <X className="size-4" aria-hidden="true" />{t('Not now')}
                        </button>
                    </div>
                    <ul className="-mx-4 mt-5 flex snap-x gap-3 overflow-x-auto px-4 pb-1 sm:mx-0 sm:grid sm:grid-cols-4 sm:overflow-visible sm:px-0 lg:grid-cols-8">
                        {faculties.map((item) => (
                            <li key={item.id} className="w-24 shrink-0 snap-start sm:w-auto">
                                <button type="button" onClick={() => onChoose(item.id)} aria-label={`${t('Follow')} ${displayName(item)}`} className="flex w-full flex-col items-center gap-2 rounded-2xl border border-[var(--public-dark-border)] bg-white px-2 py-3 text-center transition hover:-translate-y-0.5 hover:border-[var(--public-primary-border)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]">
                                    <ParticipantLogo participant={{ ...item, name: displayName(item) }} size="lg" alt="" className="size-12" />
                                    <span className="w-full truncate text-xs font-black text-[var(--public-text)]">{item.short_name || displayName(item)}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                </div>
            </section>
        );
    }

    const { next = null, last = null } = fixtures[faculty.id] ?? {};
    const todayCount = today.filter((match) => involves(match, faculty.id)).length;
    const name = displayName(faculty);

    return (
        <section aria-labelledby="my-faculty-heading" className="border-b border-[var(--public-dark-border)] bg-[var(--public-background)] py-8 sm:py-10">
            <div className="mx-auto max-w-7xl px-4 sm:px-6">
                <div className="flex items-center gap-3">
                    <ParticipantLogo participant={{ ...faculty, name }} size="lg" alt="" className="size-12 shrink-0" />
                    <div className="min-w-0 flex-1">
                        <p className="flex items-center gap-1.5 text-xs font-black uppercase tracking-[.16em] text-[var(--public-primary)]"><Star className="size-3.5 fill-current" aria-hidden="true" />{t('My faculty')}</p>
                        <h2 id="my-faculty-heading" className="truncate text-lg font-black text-[var(--public-text)] sm:text-xl">
                            {faculty.short_name ? <>{faculty.short_name}<span className="hidden sm:inline"> · {name}</span></> : name}
                        </h2>
                    </div>
                    <button type="button" onClick={() => onChoose(null)} className="inline-flex min-h-11 shrink-0 items-center rounded-xl border border-[var(--public-dark-border)] bg-white px-3 text-sm font-bold text-[var(--public-text)] transition hover:border-[var(--public-primary-border)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)]">{t('Change faculty')}</button>
                </div>
                <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
                    {todayCount > 0 && <span className="rounded-full bg-[var(--public-primary-soft)] px-3 py-1 text-xs font-black text-[var(--public-primary)]">{t('Today')}: {todayCount} {t('matches')}</span>}
                    <Link href={route('public.athletes', { faculty: faculty.name })} className="inline-flex min-h-11 items-center gap-1.5 text-sm font-bold text-[var(--public-primary)] hover:underline">{t('View contingent')}<ArrowRight className="size-4" aria-hidden="true" /></Link>
                </div>
                <div className="mt-3 grid gap-4 lg:grid-cols-2">
                    <FacultyMatch title={t(next?.status === 'in_progress' ? 'Live now' : 'Next match')} icon={CalendarClock} match={next} empty={t('No upcoming fixtures scheduled.')} href={next ? `${scheduleUrl}#match-${next.id}` : undefined} />
                    <FacultyMatch title={t('Latest result')} icon={CheckCircle2} match={last} empty={t('No official results recorded yet.')} href={last ? `${scheduleUrl}#match-${last.id}` : undefined} />
                </div>
            </div>
        </section>
    );
}

function FacultyMatch({ title, icon: Icon, match, empty, href }: { title: string; icon: typeof CalendarClock; match: PublicMatch | null; empty: string; href?: string }) {
    return (
        <div className="overflow-hidden rounded-2xl border border-[var(--public-dark-border)] bg-white">
            <h3 className="flex items-center gap-2 border-b border-[var(--public-dark-border)] px-4 py-3 text-sm font-black text-[var(--public-text)] sm:px-5"><Icon className="size-4 text-[var(--public-primary)]" aria-hidden="true" />{title}</h3>
            {match
                ? <ul><PublicMatchRow match={match} href={href} /></ul>
                : <p className="px-5 py-8 text-center text-sm text-[var(--public-dark-faint)]">{empty}</p>}
        </div>
    );
}
