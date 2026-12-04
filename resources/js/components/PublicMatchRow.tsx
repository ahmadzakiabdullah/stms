import ParticipantLogo, { type ParticipantLogoSource } from '@/components/ParticipantLogo';
import ParticipantName from '@/components/ParticipantName';
import { useI18n } from '@/lib/i18n';
import { sportEventLabel } from '@/lib/eventLabel';
import { knockoutStageLabel, placeholderLabel, type SidePlaceholder } from '@/lib/knockout';
import { SportIcon } from '@/lib/sportIcons';
import { Link } from '@inertiajs/react';
import { ChevronRight, MapPin } from 'lucide-react';
import { type ReactNode } from 'react';

export type PublicMatchRowTeam = (ParticipantLogoSource & { name_ms?: string | null; short_name?: string | null }) | null;

export type PublicMatchRowMatch = {
    id: string;
    sport: string | null;
    event: string | null;
    round?: number | string | null;
    group?: string | null;
    match_number?: number | null;
    match_code?: string | null;
    /** Server-computed effective code (custom or sport + category default). */
    display_code?: string | null;
    scheduled_at: string | null;
    venue: string | null;
    /** Venue plus court / table, e.g. "Dewan Sukan · Gelanggang 1". */
    venue_label?: string | null;
    status: string;
    stage?: string | null;
    home: PublicMatchRowTeam;
    away: PublicMatchRowTeam;
    /** Knockout side not known yet, e.g. "Group A winner". */
    home_placeholder?: SidePlaceholder;
    away_placeholder?: SidePlaceholder;
    score_home: number | null;
    score_away: number | null;
};

export type PublicMatchRowVariant = 'upcoming' | 'result' | 'live';

type Props = {
    match: PublicMatchRowMatch;
    /** Defaults to a variant derived from the match status. */
    variant?: PublicMatchRowVariant;
    /** When set, the whole row links here. */
    href?: string;
    /** Replaces the default "sport · event" line above the teams. */
    eyebrow?: ReactNode;
    /** Hide group/round in the meta line (e.g. when the list is already grouped by them). */
    hideMeta?: boolean;
    /** Match code (e.g. "BK-W 3") shown before the venue. */
    code?: string | null;
    /** Briefly marks the row, e.g. when a link pointed straight at this match. */
    highlight?: boolean;
    /** Extra lines under the row, such as the scorers of a finished match. */
    details?: ReactNode;
};

const TIME_ZONE = 'Asia/Kuala_Lumpur';
const language = (locale: string) => (locale === 'ms' ? 'ms-MY' : 'en-MY');

const formatTime = (value: string | null, locale: string) => value
    ? new Intl.DateTimeFormat(language(locale), { hour: '2-digit', minute: '2-digit', timeZone: TIME_ZONE }).format(new Date(value))
    : null;

const formatDay = (value: string | null, locale: string) => value
    ? new Intl.DateTimeFormat(language(locale), { day: 'numeric', month: 'short', timeZone: TIME_ZONE }).format(new Date(value))
    : null;

export const matchRowVariant = (status: string): PublicMatchRowVariant => status === 'in_progress' ? 'live' : status === 'completed' ? 'result' : 'upcoming';

export default function PublicMatchRow({ match, variant, href, eyebrow, hideMeta = false, code = null, highlight = false, details }: Props) {
    const { t, locale } = useI18n();
    const mode = variant ?? matchRowVariant(match.status);
    const showScore = mode !== 'upcoming';
    const home = match.score_home;
    const away = match.score_away;
    const decided = mode === 'result' && home != null && away != null && home !== away;
    const meta = hideMeta ? (code ?? '') : [code, match.group, knockoutStageLabel(match.stage, match.round, t) ?? (match.round ? `${t('Round')} ${match.round}` : null)].filter(Boolean).join(' · ');
    const time = formatTime(match.scheduled_at, locale);
    const day = formatDay(match.scheduled_at, locale);
    const rowClass = 'group grid grid-cols-[3.75rem_minmax(0,1fr)_auto] items-center gap-3 px-4 py-4 sm:grid-cols-[4.5rem_minmax(0,1fr)_auto] sm:gap-4 sm:px-5';

    const body = (
        <>
            <div className="flex flex-col items-center justify-center self-stretch rounded-xl border border-[var(--public-dark-border)] bg-[var(--public-background)] px-1 py-2 text-center">
                {mode === 'live' ? (
                    <span className="inline-flex items-center gap-1 text-xs font-black uppercase tracking-wider text-red-600"><span className="size-1.5 animate-pulse rounded-full bg-red-500 motion-reduce:animate-none" aria-hidden="true" />{t('Live')}</span>
                ) : mode === 'result' ? (
                    <span className="text-xs font-black uppercase tracking-wider text-emerald-700">{t('Final')}</span>
                ) : (
                    <span className="text-sm font-black tabular-nums text-[var(--public-text)]">{time ?? t('TBD')}</span>
                )}
                <span className="mt-0.5 text-xs font-semibold tabular-nums text-[var(--public-dark-faint)]">{mode === 'live' ? time ?? '' : day ?? '—'}</span>
            </div>

            <div className="min-w-0">
                <p className="flex min-w-0 items-center gap-1.5 text-xs font-black uppercase tracking-[.1em] text-[var(--public-primary)]">
                    {eyebrow ?? <>
                        <SportIcon name={match.sport || ''} className="shrink-0 text-xs leading-none" />
                        <span className="truncate">{sportEventLabel(match.sport, match.event) || t('Competition')}</span>
                    </>}
                </p>
                <div className="mt-2 grid gap-1.5">
                    <TeamLine team={match.home} placeholder={match.home_placeholder} score={showScore ? home : undefined} state={decided ? (home! > away! ? 'win' : 'loss') : 'neutral'} live={mode === 'live'} />
                    <TeamLine team={match.away} placeholder={match.away_placeholder} score={showScore ? away : undefined} state={decided ? (away! > home! ? 'win' : 'loss') : 'neutral'} live={mode === 'live'} />
                </div>
                {(match.venue || meta) && (
                    <p className="mt-2 flex min-w-0 items-center gap-1.5 text-xs text-[var(--public-dark-faint)]">
                        {match.venue && <><MapPin className="size-3.5 shrink-0" aria-hidden="true" /><span className="truncate">{match.venue_label || match.venue}</span></>}
                        {match.venue && meta && <span aria-hidden="true">·</span>}
                        {meta && <span className="shrink-0">{meta}</span>}
                    </p>
                )}
            </div>

            {href ? <ChevronRight className="size-4 text-[var(--public-dark-faint)] transition group-hover:translate-x-0.5 group-hover:text-[var(--public-primary)]" aria-hidden="true" /> : <span />}
        </>
    );

    return (
        <li id={href ? undefined : `match-${match.id}`} className={`scroll-mt-28 transition-shadow duration-700 ${highlight ? 'relative z-10 shadow-[inset_0_0_0_2px_var(--public-primary)]' : ''}`}>
            {href ? (
                <Link href={href} className={`${rowClass} transition hover:bg-[var(--public-background)] focus-visible:bg-[var(--public-background)] focus-visible:outline-none`}>{body}</Link>
            ) : (
                <div className={rowClass}>{body}</div>
            )}
            {details}
        </li>
    );
}

function TeamLine({ team, placeholder, score, state, live }: { team: PublicMatchRowTeam; placeholder?: SidePlaceholder; score?: number | null; state: 'win' | 'loss' | 'neutral'; live: boolean }) {
    const { t, locale } = useI18n();
    const name = (team && (locale === 'ms' ? (team.name_ms || team.name) : team.name)) || placeholderLabel(placeholder, locale) || t('TBD');

    return (
        <div className="flex min-w-0 items-center gap-2.5">
            <ParticipantLogo participant={team ? { ...team, name } : team} size="sm" shape="wide" alt="" />
            {team
                ? <ParticipantName participant={team} className={`min-w-0 flex-1 truncate text-sm ${state === 'loss' ? 'font-semibold text-[var(--public-dark-faint)]' : 'font-black text-[var(--public-text)]'}`} />
                : <span className="min-w-0 flex-1 truncate text-sm font-semibold text-[var(--public-dark-faint)]">{name}</span>}
            {score !== undefined && (
                <span className={`min-w-7 rounded-md px-1.5 py-0.5 text-center text-sm font-black tabular-nums ${live ? 'bg-red-600 text-white' : state === 'win' ? 'bg-[var(--public-dark)] text-white' : 'bg-[var(--public-dark-soft)] text-[var(--public-text)]'}`}>{score ?? '–'}</span>
            )}
        </div>
    );
}
