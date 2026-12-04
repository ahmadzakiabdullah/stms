import PublicFixtureCard from '@/components/PublicFixtureCard';

export type ScheduleMatchTeam = { id?: string; name: string; name_ms?: string | null; short_name?: string | null; logo_url: string | null; inverse_logo_url: string | null } | null;

export type ScheduleMatch = {
    id: string;
    sport: string | null;
    event: string | null;
    category: string | null;
    stage: string | null;
    round: number | null;
    group: string | null;
    match_number: number;
    match_code?: string | null;
    /** Server-computed effective code (custom or sport + category default). */
    display_code?: string | null;
    scheduled_at: string | null;
    venue: string | null;
    /** Venue plus court / table, e.g. "Dewan Sukan · Gelanggang 1". */
    venue_label?: string | null;
    status: 'scheduled' | 'in_progress' | 'completed' | 'cancelled' | 'postponed';
    home: ScheduleMatchTeam;
    away: ScheduleMatchTeam;
    score_home: number | null;
    score_away: number | null;
    scoring_events?: Array<{ participant_id: string; name: string | null; minute: number | null; second: number | null; event_type: string }>;
};

type Props = { match: ScheduleMatch };

export default function ScheduleMatchCard({ match }: Props) {
    const mode = match.status === 'in_progress' ? 'live' : match.status === 'completed' ? 'result' : 'upcoming';
    return <PublicFixtureCard match={match} mode={mode} />;
}
