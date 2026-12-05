import ParticipantLogo, { type ParticipantLogoSource } from '@/components/ParticipantLogo';
import ParticipantName from '@/components/ParticipantName';
import { knockoutStageLabel, placeholderLabel, type SidePlaceholder } from '@/lib/knockout';
import PublicMatchStatus from '@/components/PublicMatchStatus';
import { useI18n } from '@/lib/i18n';
import { matchNumberLabelFromParts } from '@/lib/matchNumber';
import { CalendarDays, MapPin } from 'lucide-react';

export type PublicFixtureCardMatch = {
    id: string;
    sport: string | null;
    event: string | null;
    category?: string | null;
    stage?: string | null;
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
    home: (ParticipantLogoSource & { id?: string; name_ms?: string | null; short_name?: string | null }) | null;
    away: (ParticipantLogoSource & { id?: string; name_ms?: string | null; short_name?: string | null }) | null;
    /** Knockout side not known yet, e.g. "Group A winner". */
    home_placeholder?: SidePlaceholder;
    away_placeholder?: SidePlaceholder;
    score_home: number | null;
    score_away: number | null;
    /** Finished, but the result is not approved yet, so the score is hidden. */
    result_pending?: boolean;
    scoring_events?: Array<{ participant_id: string; name: string | null; minute: number | null; second: number | null; event_type: string }>;
};

type Props = {
    match: PublicFixtureCardMatch;
    mode?: 'upcoming' | 'result' | 'live';
    /**
     * For lists already grouped by sport and day (the sport page): a one-line
     * header with the match code and venue, and no sport or status footer.
     */
    compact?: boolean;
};

const dateParts = (value: string | null, locale: string) => {
    if (!value) return null;
    const date = new Date(value);
    const language = locale === 'ms' ? 'ms-MY' : 'en-MY';
    return {
        date: new Intl.DateTimeFormat(language, { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }).format(date),
        time: new Intl.DateTimeFormat(language, { hour: '2-digit', minute: '2-digit' }).format(date),
    };
};

export default function PublicFixtureCard({ match, mode, compact = false }: Props) {
    const { t, locale } = useI18n();
    const isLive = mode === 'live' || match.status === 'in_progress';
    const isPending = !!match.result_pending;
    const isResult = !isPending && (mode === 'result' || match.status === 'completed');
    const parts = dateParts(match.scheduled_at, locale);
    const category = match.category || match.group || match.stage;
    const score = `${match.score_home ?? '—'} – ${match.score_away ?? '—'}`;
    const matchLabel = match.display_code || match.match_code || (match.match_number ? matchNumberLabelFromParts(match.match_number, match.sport, match.category, match.event) : t('Match'));
    const secondary = match.group || knockoutStageLabel(match.stage, match.round, t) || (isResult ? t('Final') : isPending ? t('Completed') : t('To be determined'));
    const scorers = match.scoring_events || [];
    const scorerLabel = (event: (typeof scorers)[number]) => `${event.name || t('Unknown')}${event.minute != null ? ` ${event.minute}'` : ''}`;
    const homeScorers = scorers.filter((event) => event.participant_id === match.home?.id);
    const awayScorers = scorers.filter((event) => event.participant_id === match.away?.id);
    const teamName = (team: typeof match.home, placeholder?: SidePlaceholder) => team ? (locale === 'ms' ? (team.name_ms || team.name) : team.name) : placeholderLabel(placeholder, locale) || t('TBD');
    const nameClass = 'line-clamp-2 text-sm font-black leading-tight text-[var(--public-text)] sm:text-base';
    const teamLabel = (team: typeof match.home, placeholder?: SidePlaceholder) => team
        ? <ParticipantName participant={team} className={nameClass} />
        : <span className={`${nameClass} font-semibold text-[var(--public-dark-faint)]`}>{teamName(team, placeholder)}</span>;

    const scorerColumn = (teamName: string, events: typeof scorers, align: 'left' | 'right') => (
        <div className={align === 'right' ? 'text-right' : 'text-left'}>
            <p className="text-xs font-black uppercase tracking-wide text-[var(--public-dark-faint)]">{teamName}</p>
            {events.length > 0 ? <div className={`mt-1 grid gap-1 text-xs font-semibold text-[var(--public-text)] ${align === 'right' ? 'justify-items-end' : 'justify-items-start'}`}>{events.map((event, index) => <span key={`${event.participant_id}-${index}`}>{scorerLabel(event)}</span>)}</div> : <p className="mt-1 text-xs text-[var(--public-dark-faint)]">—</p>}
        </div>
    );

    return (
        <article id={`match-${match.id}`} className={`public-card ${compact ? 'p-4 sm:p-5' : 'p-4 sm:p-7'}`}>
            {compact ? (
                <div className="flex items-center justify-between gap-3 text-xs font-semibold text-[var(--public-dark-faint)]">
                    <span className="truncate font-bold text-[var(--public-primary)]">{matchLabel}</span>
                    {match.venue && <span className="inline-flex min-w-0 items-center gap-1"><MapPin className="size-3.5 shrink-0" aria-hidden="true" /><span className="truncate">{match.venue_label || match.venue}</span></span>}
                </div>
            ) : (
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0">
                    <h3 className="text-base font-black leading-tight text-[var(--public-text)] sm:text-lg">{match.event || match.sport || t('Competition')}</h3>
                    <div className="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs font-semibold text-[var(--public-dark-faint)]">
                        <span>{matchLabel}</span>
                        {parts && <><span aria-hidden="true">|</span><span className="inline-flex items-center gap-1"><CalendarDays className="size-3.5" />{parts.date}</span></>}
                        {category && <span className="rounded-md bg-red-50 px-2 py-1 text-xs font-black uppercase tracking-wide text-red-700">{category}</span>}
                    </div>
                </div>
                {match.venue && <div className="inline-flex items-center gap-1.5 text-xs font-black tracking-wide text-red-600 sm:max-w-[42%] sm:justify-end sm:text-right"><MapPin className="size-4 shrink-0" />{match.venue_label || match.venue}</div>}
            </div>
            )}

            <div className={`${compact ? 'my-3' : 'my-5'} border-t border-[var(--public-dark-border)]`} />

            <div className="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3 sm:gap-6">
                <div className="flex min-w-0 flex-col-reverse items-end gap-2 text-right sm:flex-row sm:items-center sm:justify-end sm:gap-3">{teamLabel(match.home, match.home_placeholder)}<ParticipantLogo participant={match.home ? { ...match.home, name: teamName(match.home) } : match.home} size="lg" shape="wide" className="h-10 w-20 sm:h-12 sm:w-24" alt="" /></div>
                <div className="flex flex-col items-center text-center">
                    <span className="text-xs font-bold text-[var(--public-dark-faint)]">{isPending ? t('Completed') : isResult ? t('Final') : isLive ? t('Live') : t('Your Time')}</span>
                    {isPending ? (
                        <span className="mt-1 rounded-lg bg-amber-50 px-3 py-1.5 text-xs font-black uppercase tracking-wide text-amber-800 ring-1 ring-amber-200">{t('Awaiting approval')}</span>
                    ) : (
                        <span className={`mt-1 rounded-lg px-3 py-1 text-xl font-black tracking-tight ${isLive ? 'bg-red-600 text-white' : isResult ? 'bg-[var(--public-dark)] text-white' : 'bg-[var(--public-dark-soft)] text-[var(--public-text)]'}`}>{isResult || isLive ? score : parts?.time || '—'}</span>
                    )}
                    <span className="mt-1 text-xs font-semibold text-[var(--public-dark-faint)]">{secondary}</span>
                </div>
                <div className="flex min-w-0 flex-col items-start gap-2 sm:flex-row sm:items-center sm:gap-3"><ParticipantLogo participant={match.away ? { ...match.away, name: teamName(match.away) } : match.away} size="lg" shape="wide" className="h-10 w-20 sm:h-12 sm:w-24" alt="" />{teamLabel(match.away, match.away_placeholder)}</div>
            </div>

            {isResult && scorers.length > 0 && <div className="mt-4 border-t border-[var(--public-dark-border)] pt-3"><p className="text-xs font-black uppercase tracking-wide text-[var(--public-dark-faint)]">{t('Scorers')}</p><div className="mt-2 grid gap-3 sm:grid-cols-2">{scorerColumn(teamName(match.home), homeScorers, 'left')}{scorerColumn(teamName(match.away), awayScorers, 'right')}</div></div>}
            {!compact && <div className="mt-4 flex items-center justify-between gap-3 border-t border-[var(--public-dark-border)] pt-3"><PublicMatchStatus status={isLive ? 'in_progress' : isResult || isPending ? 'completed' : match.status} compact /><span className="text-xs font-black uppercase tracking-wide text-[var(--public-dark-faint)]">{match.sport || t('Competition')}</span></div>}
        </article>
    );
}
