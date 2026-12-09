import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import ParticipantLogo, { type ParticipantLogoSize } from '@/components/ParticipantLogo';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { BarChart3, CalendarDays, Eye, Pencil, Plus, RefreshCw, Save, Search, Swords, Trash2, Trophy, Users, X } from 'lucide-react';
import { FormEvent, useEffect, useMemo, useState } from 'react';
import Pagination from '@/components/Pagination';
import { RoundPointsTable, type RoundPoints } from '@/components/RoundPointsTable';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { EmptyState } from '@/components/EmptyState';
import { PageHeader } from '@/components/PageHeader';
import { matchLabel, matchNumberLabelFromParts } from '@/lib/matchNumber';
import { matchProgress } from '@/lib/matchProgress';
import { useI18n } from '@/lib/i18n';
import { formatVenueLabel } from '@/lib/venue';
import type { Event, Fixture, Participant, Pool, Result, Paginated } from '@/types';

interface StandingRow {
    participant_id: string;
    played: number;
    won: number;
    drawn: number;
    lost: number;
    goals_for: number;
    goals_against: number;
    goal_difference: number;
    points: number;
    rank?: number;
    round_points?: RoundPoints;
    participant?: { id: string; name: string; team_name?: string; short_name?: string | null; logo_url?: string | null; inverse_logo_url?: string | null } | null;
}

interface PoolWithRelations extends Pool {
    event_participants: (import('@/types').EventParticipant & { participant: Participant })[];
    fixtures: MatchRow[];
    standings: StandingRow[];
    has_standings: boolean;
}

type SidePlaceholder = { name: string; name_ms?: string | null } | null;

interface MatchRow extends Fixture {
    home_participant?: Participant;
    away_participant?: Participant;
    /** Label for a knockout side not known yet, e.g. "Group A winner". */
    home_placeholder?: SidePlaceholder;
    away_placeholder?: SidePlaceholder;
}

interface KnockoutData {
    has_stage: boolean;
    /** False for a league (round robin) event, which ends with its table. */
    enabled?: boolean;
    /** Seeded from a qualification round (format seeded_knockout). */
    seeded?: boolean;
    can_seed?: boolean;
    qualification_approved?: boolean;
    league_complete: boolean;
    semis_resolved?: boolean;
    can_schedule?: boolean;
    event_slug?: string | null;
    fixtures: MatchRow[];
}

interface EventWithRelations extends Omit<Event, 'tournament' | 'sport' | 'sport_category'> {
    tournament?: { id: string; name: string };
    sport?: { id: string; name: string };
    sport_category?: { id: string; name: string };
    pools_count?: number;
}

interface MatchesIndexProps {
    events: EventWithRelations[];
    drawnEventIds: string[];
    selectedEventId: string | null;
    pools: PoolWithRelations[];
    allFixtures: Paginated<MatchRow> | MatchRow[];
    knockout: KnockoutData;
    selectedSummary?: { total: number; completed: number } | null;
    participants: Participant[];
    canManage?: boolean;
}

interface MatchForm {
    event_id: string;
    pool_id: string;
    round: number;
    match_number: number;
    match_code: string;
    home_participant_id: string;
    away_participant_id: string;
    venue: string;
    venue_unit: string;
    scheduled_at: string;
    status: Fixture['status'];
    notes: string;
}

const eventDisplayName = (event: EventWithRelations) => {
    const sport = event.sport?.name?.trim();
    const category = event.sport_category?.name?.trim();

    if (sport && category) return `${sport} — ${category}`;
    if (sport) return sport;

    return event.name;
};

const generatedMatchCode = (matchNumber: number, event?: EventWithRelations) =>
    matchNumberLabelFromParts(matchNumber, event?.sport?.name, event?.sport_category?.name, event?.name);

type ParticipantSummary = Pick<Participant, 'id' | 'name'> & Partial<Pick<Participant, 'team_name' | 'logo_url' | 'inverse_logo_url'>>;

const participantName = (participant?: ParticipantSummary | null, fallback = 'TBD') => {
    if (!participant) return fallback;

    const code = participant.name?.trim();

    // Prefer the short code (e.g. FTKEK); fall back to the full team name
    // for long/individual names.
    if (code && code.length <= 12) return code;

    return participant.team_name || code || fallback;
};

const placeholderName = (placeholder: SidePlaceholder | undefined, locale: string) =>
    placeholder ? (locale === 'ms' ? placeholder.name_ms || placeholder.name : placeholder.name) : 'TBD';

const participantFullName = (participant?: ParticipantSummary | null, fallback = '') => {
    if (!participant) return fallback;
    return participant.team_name || participant.name || fallback;
};

const formatDateTime = (value: string | null | undefined) =>
    value ? new Date(value).toLocaleString() : 'Time TBD';

function TeamMark({ participant, fallback = 'TBD', size = 'sm', className }: { participant?: ParticipantSummary | null; fallback?: string; size?: ParticipantLogoSize; className?: string }) {
    const name = participantName(participant, fallback);

    return <ParticipantLogo participant={participant ?? { name }} size={size} className={className} alt={name} />;
}

function ParticipantIdentity({ participant, fallback = 'TBD' }: { participant?: ParticipantSummary | null; fallback?: string }) {
    const name = participantName(participant, fallback);

    return (
        <div className="flex items-center gap-2">
            <TeamMark participant={participant} fallback={fallback} size="lg" />
            <span title={participantFullName(participant)}>{name}</span>
        </div>
    );
}

function StatCard({ label, value, tone }: { label: string; value: number; tone?: 'default' | 'emerald' | 'destructive' }) {
    const toneClass =
        tone === 'emerald' ? 'text-emerald-600 dark:text-emerald-400'
        : tone === 'destructive' ? 'text-destructive'
        : '';

    return (
        <Card>
            <CardContent className="p-4">
                <p className="text-xs uppercase tracking-wide text-muted-foreground">{label}</p>
                <p className={`mt-1 text-2xl font-bold tabular-nums ${toneClass}`}>{value}</p>
            </CardContent>
        </Card>
    );
}

/** Round-by-round league points under the table; open by default for a round robin. */
function RoundPointsSection({ standings, open }: { standings: StandingRow[]; open: boolean }) {
    const { t } = useI18n();
    const teams = standings.map((row) => ({
        id: row.participant_id,
        label: row.participant?.short_name || participantName(row.participant, 'Unknown'),
        title: row.participant?.team_name || row.participant?.name,
        points: row.points,
        round_points: row.round_points,
    }));
    if (!teams.some((team) => (team.round_points ?? []).length > 0)) return null;

    return (
        <details open={open} className="mt-3 rounded-lg border">
            <summary className="cursor-pointer select-none px-3 py-2 text-sm font-medium">{t('Points by round')}</summary>
            <RoundPointsTable teams={teams} className="border-t" />
        </details>
    );
}

function LeagueTable({ standings }: { standings: StandingRow[] }) {
    const { t } = useI18n();
    return (
        <div className="overflow-hidden rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow className="bg-muted/50">
                        <TableHead className="w-10">#</TableHead>
                        <TableHead>{t('Team')}</TableHead>
                        <TableHead className="text-center">{t('Played')}</TableHead>
                        <TableHead className="text-center">{t('W')}</TableHead>
                        <TableHead className="text-center">{t('D')}</TableHead>
                        <TableHead className="text-center">{t('L')}</TableHead>
                        <TableHead className="text-center">{t('GF')}</TableHead>
                        <TableHead className="text-center">{t('GA')}</TableHead>
                        <TableHead className="text-center">{t('GD')}</TableHead>
                        <TableHead className="w-14 text-center font-semibold">{t('Pts')}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {standings.map((row, index) => {
                        const name = participantName(row.participant, 'Unknown');
                        const isLeader = index === 0 && row.points > 0;

                        return (
                            <TableRow key={row.participant_id} className={isLeader ? 'bg-emerald-50/60 dark:bg-emerald-950/20' : ''}>
                                <TableCell className="font-medium">{row.rank ?? index + 1}</TableCell>
                                <TableCell>
                                    <div className="flex items-center gap-2">
                                        <ParticipantLogo participant={row.participant ?? { name }} size="xs" alt="" />
                                        <span className="truncate font-medium">{name}</span>
                                        {isLeader && <Badge variant="secondary">{t('Leader')}</Badge>}
                                    </div>
                                </TableCell>
                                <TableCell className="text-center">{row.played}</TableCell>
                                <TableCell className="text-center">{row.won}</TableCell>
                                <TableCell className="text-center">{row.drawn}</TableCell>
                                <TableCell className="text-center">{row.lost}</TableCell>
                                <TableCell className="text-center">{row.goals_for}</TableCell>
                                <TableCell className="text-center">{row.goals_against}</TableCell>
                                <TableCell className={`text-center ${row.goal_difference > 0 ? 'font-medium text-emerald-600 dark:text-emerald-400' : row.goal_difference < 0 ? 'text-destructive' : ''}`}>
                                    {row.goal_difference > 0 ? `+${row.goal_difference}` : row.goal_difference}
                                </TableCell>
                                <TableCell className="text-center font-semibold">{row.points}</TableCell>
                            </TableRow>
                        );
                    })}
                </TableBody>
            </Table>
        </div>
    );
}

const statusBadge = (status: string) => {
    const map: Record<string, { label: string; cls: string }> = {
        scheduled: { label: 'Scheduled', cls: 'bg-yellow-100 text-yellow-700' },
        in_progress: { label: 'In Progress', cls: 'bg-blue-100 text-blue-700' },
        completed: { label: 'Completed', cls: 'bg-emerald-100 text-emerald-700' },
        cancelled: { label: 'Cancelled', cls: 'bg-red-100 text-red-700' },
    };
    const item = map[status] || { label: status, cls: 'bg-gray-100 text-gray-600' };
    return <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${item.cls}`}>{item.label}</span>;
};

const stageTitle = (stage: string, round?: number | null) => {
    const map: Record<string, string> = {
        quarter_final: `Quarter-Final ${round ?? 1}`,
        semi_final: `Semi-Final ${round ?? 1}`,
        bronze: 'Bronze · 3rd Place',
        final: 'Final',
        upper_r1: 'Upper bracket round 1',
        lower_r1: 'Lower bracket round 1',
        upper_final: 'Upper bracket semi-final',
        lower_final: 'Lower bracket round 2 (3rd/4th)',
        plate_semi_final: `Plate Semi-Final ${round ?? 1}`,
        plate_bronze: 'Plate · 3rd Place',
        plate_final: 'Plate Final',
    };
    return map[stage] || 'Knockout';
};

function KnockoutStageSection({ knockout, canManage = true, onEdit }: { knockout: KnockoutData; canManage?: boolean; onEdit?: (fixture: MatchRow) => void }) {
    const { t, locale } = useI18n();
    const [generating, setGenerating] = useState(false);
    const generate = () => {
        setGenerating(true);
        router.post(route('matches.generate-knockout', knockout.event_slug ?? ''), {}, {
            preserveScroll: true,
            onFinish: () => setGenerating(false),
        });
    };

    if (knockout.fixtures.length === 0 && knockout.seeded) {
        return (
            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="flex items-center gap-2 text-lg"><Trophy className="size-4 text-primary" /> {t('Knockout Stage')}</CardTitle>
                    <CardDescription>
                        {knockout.can_seed
                            ? t('Qualification approved — generate the bracket from the ranking: the top 8 play 1v8, 4v5, 2v7 and 3v6 (the top 4 play 1v4 and 2v3).')
                            : t('Record and approve the qualification scores first. The bracket is seeded from the qualification ranking.')}
                    </CardDescription>
                    <div className="mt-2 flex flex-wrap gap-2">
                        {knockout.can_seed && canManage && (
                            <Button onClick={generate} disabled={generating} className="w-fit">
                                <Trophy className="mr-2 size-4" /> {generating ? t('Generating…') : t('Generate seeded bracket')}
                            </Button>
                        )}
                        {knockout.event_slug && (
                            <Link href={route('events.performances', knockout.event_slug)}>
                                <Button variant="outline" className="w-fit">{t('Qualification scores')}</Button>
                            </Link>
                        )}
                    </div>
                </CardHeader>
            </Card>
        );
    }

    if (knockout.fixtures.length === 0) {
        return (
            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="flex items-center gap-2 text-lg"><Trophy className="size-4 text-primary" /> {t('Knockout Stage')}</CardTitle>
                    <CardDescription>
                        {knockout.league_complete
                            ? t('League complete — generate the knockout stage to continue.')
                            : knockout.can_schedule
                                ? t('Schedule the semi-finals, 3rd place and final now so their code, time and venue are public. Teams are filled automatically when the group stage is complete.')
                                : t('Not available yet. The knockout stage unlocks once every league fixture has a result.')}
                    </CardDescription>
                    {(knockout.league_complete || knockout.can_schedule) && canManage && (
                        <Button onClick={generate} disabled={generating} className="mt-2 w-fit">
                            <Trophy className="mr-2 size-4" /> {generating ? t('Generating…') : knockout.league_complete ? t('Generate Knockout Stage') : t('Schedule Knockout Stage')}
                        </Button>
                    )}
                </CardHeader>
            </Card>
        );
    }

    return (
        <Card>
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-lg"><Trophy className="size-4 text-primary" /> {t('Knockout Stage')}</CardTitle>
                <CardDescription>
                    {knockout.seeded
                        ? t('Seeded from the qualification ranking. Winners move on automatically.')
                        : knockout.semis_resolved
                        ? t('Semi-finals, bronze and final')
                        : t('Teams not known yet are shown by how they qualify. The semi-finals are filled automatically when the group stage is complete.')}
                </CardDescription>
                {!knockout.seeded && knockout.league_complete && !knockout.semis_resolved && canManage && (
                    <Button onClick={generate} disabled={generating} className="mt-2 w-fit">
                        <Trophy className="mr-2 size-4" /> {generating ? t('Generating…') : t('Fill Semi-finals')}
                    </Button>
                )}
            </CardHeader>
            <CardContent>
                <div className="grid gap-3 sm:grid-cols-2">
                    {knockout.fixtures.map((fixture) => {
                        const scored = fixture.result?.score_home !== null && fixture.result?.score_home !== undefined;
                        const isFinal = fixture.stage === 'final';
                        const isBronze = fixture.stage === 'bronze';

                        return (
                            <div
                                key={fixture.id}
                                className={`rounded-lg border p-4 ${isFinal ? 'border-primary/40 bg-primary/5' : ''} ${isBronze ? 'border-amber-400/40 bg-amber-50/50 dark:bg-amber-950/20' : ''}`}
                            >
                                <div className="mb-3 flex items-center justify-between gap-2">
                                    <span className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                        {stageTitle(fixture.stage ?? 'semi_final', fixture.round)}
                                    </span>
                                    <span className="flex items-center gap-2">
                                        {statusBadge(fixture.status)}
                                        {canManage && onEdit && (
                                            <Button type="button" variant="outline" size="icon" className="size-8" onClick={() => onEdit(fixture)} aria-label={t('Edit')} title={t('Edit')}>
                                                <Pencil className="size-3.5" />
                                            </Button>
                                        )}
                                    </span>
                                </div>
                                <p className="mb-2 text-center text-xs text-muted-foreground">
                                    {[fixture.match_code || null, fixture.scheduled_at ? formatDateTime(fixture.scheduled_at) : t('Time TBD'), fixture.venue].filter(Boolean).join(' · ')}
                                </p>
                                <div className="flex items-center justify-center gap-3">
                                    <div className="flex min-w-0 flex-1 flex-col items-center gap-1 text-center">
                                        <TeamMark participant={fixture.home_participant} fallback={placeholderName(fixture.home_placeholder, locale)} />
                                        <span className="truncate text-sm font-medium" title={participantFullName(fixture.home_participant)}>{participantName(fixture.home_participant, placeholderName(fixture.home_placeholder, locale))}</span>
                                    </div>
                                    <span className={`shrink-0 text-sm font-bold ${isFinal ? 'text-primary' : 'text-muted-foreground'}`}>
                                        {scored ? `${fixture.result!.score_home} : ${fixture.result!.score_away}` : t('VS')}
                                    </span>
                                    <div className="flex min-w-0 flex-1 flex-col items-center gap-1 text-center">
                                        <TeamMark participant={fixture.away_participant} fallback={placeholderName(fixture.away_placeholder, locale)} />
                                        <span className="truncate text-sm font-medium" title={participantFullName(fixture.away_participant)}>{participantName(fixture.away_participant, placeholderName(fixture.away_placeholder, locale))}</span>
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </div>
            </CardContent>
        </Card>
    );
}

const toDateTimeInput = (value: string | null) => (value ? value.slice(0, 16) : '');

const toDateInput = (value: string | null | undefined) => {
    if (!value) return '';
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value);

    return match ? `${match[1]}-${match[2]}-${match[3]}` : '';
};

interface MatchRowViewProps {
    match: MatchRow;
    onEdit: () => void;
    onDelete: () => void;
    /** Event of the match when the row itself carries no event (pool fixtures). */
    event?: EventWithRelations;
    canManage?: boolean;
}

function MatchRowView({ match, onEdit, onDelete, event, canManage = true }: MatchRowViewProps) {
    const { t, locale } = useI18n();
    const homeFallback = placeholderName(match.home_placeholder, locale);
    const awayFallback = placeholderName(match.away_placeholder, locale);
    const scored = match.result?.score_home !== null && match.result?.score_home !== undefined;
    const detail = match.pool?.name ?? (match.stage ? stageTitle(match.stage, match.round) : `Round ${match.round || 1}`);
    const label = matchLabel(match, event);

    return (
        <TableRow key={match.id}>
            <TableCell className="w-14 font-medium text-muted-foreground">#{label}</TableCell>
            <TableCell>
                <div className="flex min-w-[260px] items-center gap-2">
                    <span className="max-w-[110px] truncate font-medium text-right" title={participantFullName(match.home_participant)}>{participantName(match.home_participant, homeFallback)}</span>
                    <TeamMark participant={match.home_participant} fallback={homeFallback} size="lg" />
                    <span className={`mx-1 shrink-0 rounded-md px-2 py-0.5 text-sm font-bold tabular-nums ${scored ? 'bg-muted' : 'text-muted-foreground'}`}>
                        {scored ? `${match.result!.score_home} : ${match.result!.score_away}` : t('VS')}
                    </span>
                    <TeamMark participant={match.away_participant} fallback={awayFallback} size="lg" />
                    <span className="max-w-[110px] truncate font-medium" title={participantFullName(match.away_participant)}>{participantName(match.away_participant, awayFallback)}</span>
                </div>
            </TableCell>
            <TableCell className="text-sm text-muted-foreground">{detail}</TableCell>
            <TableCell className="text-sm">
                <div className="flex items-center gap-1.5 text-muted-foreground">
                    <CalendarDays className="size-3" />
                    {formatVenueLabel(match.venue, match.venue_unit) || t('Venue TBD')}
                </div>
                <div className="text-xs text-muted-foreground">{formatDateTime(match.scheduled_at)}</div>
            </TableCell>
            <TableCell>{statusBadge(match.status)}</TableCell>
            {canManage && (
            <TableCell className="space-x-1 text-right">
                <Button variant="outline" size="icon-sm" onClick={onEdit} aria-label={t('Edit match')}><Pencil className="size-3" /></Button>
                <Button variant="destructive" size="icon-sm" onClick={onDelete} aria-label={t('Delete match')}><Trash2 className="size-3" /></Button>
            </TableCell>
            )}
        </TableRow>
    );
}

function MatchMobileCard({ match, onEdit, onDelete, event, canManage = true }: MatchRowViewProps) {
    const { t, locale } = useI18n();
    const homeFallback = placeholderName(match.home_placeholder, locale);
    const awayFallback = placeholderName(match.away_placeholder, locale);
    const scored = match.result?.score_home !== null && match.result?.score_home !== undefined;
    const detail = match.pool?.name ?? (match.stage ? stageTitle(match.stage, match.round) : `Round ${match.round || 1}`);
    const label = matchLabel(match, event);

    return (
        <article className="rounded-xl border bg-card p-4 shadow-sm">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Match #{label} · {detail}</p>
                    <p className="mt-1 text-xs text-muted-foreground">{formatDateTime(match.scheduled_at)}</p>
                </div>
                {statusBadge(match.status)}
            </div>
            <div className="mt-4 grid grid-cols-[1fr_auto_1fr] items-center gap-2">
                <div className="min-w-0 text-center">
                    <TeamMark participant={match.home_participant} fallback={homeFallback} size="lg" className="mx-auto" />
                    <p className="mt-1 truncate text-sm font-semibold" title={participantFullName(match.home_participant)}>{participantName(match.home_participant, homeFallback)}</p>
                </div>
                <span className={`rounded-lg px-3 py-2 text-sm font-bold tabular-nums ${scored ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground'}`}>
                    {scored ? `${match.result!.score_home} : ${match.result!.score_away}` : t('VS')}
                </span>
                <div className="min-w-0 text-center">
                    <TeamMark participant={match.away_participant} fallback={awayFallback} size="lg" className="mx-auto" />
                    <p className="mt-1 truncate text-sm font-semibold" title={participantFullName(match.away_participant)}>{participantName(match.away_participant, awayFallback)}</p>
                </div>
            </div>
            <div className="mt-4 flex items-center justify-between gap-3 border-t pt-3">
                <span className="flex min-w-0 items-center gap-1.5 truncate text-xs text-muted-foreground">
                    <CalendarDays className="size-3.5 shrink-0" /> {formatVenueLabel(match.venue, match.venue_unit) || t('Venue TBD')}
                </span>
                {canManage && (
                    <div className="flex shrink-0 gap-1">
                        <Button variant="outline" size="icon-sm" onClick={onEdit} aria-label={t('Edit match')}><Pencil className="size-3" /></Button>
                        <Button variant="ghost" size="icon-sm" className="text-destructive hover:text-destructive" onClick={onDelete} aria-label={t('Delete match')}><Trash2 className="size-3" /></Button>
                    </div>
                )}
            </div>
        </article>
    );
}

export default function MatchesIndex({ events, drawnEventIds, selectedEventId, pools, allFixtures, knockout, selectedSummary, participants, canManage = true }: MatchesIndexProps) {
    const { t } = useI18n();
    const [query, setQuery] = useState(() => new URLSearchParams(window.location.search).get('search') ?? '');
    const [statusFilter, setStatusFilter] = useState(() => new URLSearchParams(window.location.search).get('status') ?? '');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editingMatch, setEditingMatch] = useState<MatchRow | null>(null);
    // The code is only sent when the organizer typed in the field; otherwise
    // the server keeps the existing custom code or the generated default.
    const [codeEdited, setCodeEdited] = useState(false);
    // Server-side rejections (e.g. a schedule clash) arrive as a flash message; show it inside the dialog.
    const [serverError, setServerError] = useState<string | null>(null);
    const flashError = (usePage().props as { flash?: { error?: string | null } }).flash?.error ?? null;
    const [deleteMatch, setDeleteMatch] = useState<MatchRow | null>(null);
    const [lastUpdated, setLastUpdated] = useState<Date | null>(null);
    const fixtures = useMemo(() => (Array.isArray(allFixtures) ? allFixtures : (allFixtures?.data ?? [])), [allFixtures]);
    const selectedEvent = events.find((event) => event.id === selectedEventId);
    const selectedFixtures = useMemo(
        () => fixtures.filter((match) => match.event_id === selectedEventId),
        [fixtures, selectedEventId]
    );
    // allFixtures is one page across all events; the server sends the selected event's own totals.
    const selectedTotal = selectedSummary?.total ?? selectedFixtures.length;
    const selectedCompleted = selectedSummary?.completed ?? selectedFixtures.filter((match) => match.status === 'completed').length;
    const selectedProgress = matchProgress(selectedTotal, selectedCompleted);

    const { data, setData, post, put, processing, errors, reset, clearErrors, transform } = useForm<MatchForm>({
        event_id: selectedEventId || '',
        pool_id: '',
        round: 1,
        match_number: 1,
        match_code: '',
        home_participant_id: '',
        away_participant_id: '',
        venue: '',
        venue_unit: '',
        scheduled_at: '',
        status: 'scheduled',
        notes: '',
    });
    transform((formData) => {
        const { match_code: rawCode, ...rest } = formData;
        if (!codeEdited) return rest;

        const selected = events.find((item) => item.id === formData.event_id);
        const code = rawCode.trim();

        // Typing the generated code back means "use the generated code".
        return { ...rest, match_code: code === generatedMatchCode(formData.match_number, selected) ? '' : code };
    });

    const filteredFixtures = useMemo(() => {
        const q = query.trim().toLowerCase();

        return fixtures.filter((match) => {
            if (statusFilter && match.status !== statusFilter) return false;
            if (!q) return true;

            const haystack = [
                String(match.match_number),
                match.match_code || '',
                matchLabel(match),
                match.venue || '',
                match.venue_unit || '',
                participantFullName(match.home_participant),
                participantFullName(match.away_participant),
                match.event?.name || '',
                match.pool?.name || '',
            ].join(' ').toLowerCase();

            return haystack.includes(q);
        });
    }, [fixtures, query, statusFilter]);

    const groupedByEvent = useMemo(
        () =>
            events
                .map((event) => ({
                    event,
                    fixtures: fixtures.filter((match) => match.event_id === event.id),
                }))
                .filter((group) => group.fixtures.length > 0),
        [events, fixtures]
    );

    const counts = useMemo(() => {
        const c: Record<MatchRow['status'], number> = { scheduled: 0, in_progress: 0, completed: 0, cancelled: 0 };
        for (const match of fixtures) c[match.status]++;
        return c;
    }, [fixtures]);

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const params: Record<string, string> = {};
        const selected = events.find((item) => item.id === selectedEventId);
        if (selected) params.event = selected.slug;
        if (query.trim()) params.search = query.trim();
        if (statusFilter) params.status = statusFilter;
        router.get(route('matches.index'), params, { preserveScroll: true, replace: true });
    };

    const clearFilters = () => {
        setQuery('');
        setStatusFilter('');
        const selected = events.find((item) => item.id === selectedEventId);
        router.get(route('matches.index'), selected ? { event: selected.slug } : {}, { preserveScroll: true, replace: true });
    };

    const handleFilterChange = (eventId: string) => {
        const event = events.find((item) => item.id === eventId);
        router.get(route('matches.index'), event ? { event: event.slug } : {}, {
            preserveScroll: true,
        });
    };

    const openCreate = (pool?: PoolWithRelations) => {
        const eventId = pool?.event_id ?? selectedEventId ?? '';
        const nextMatchNumber = Math.max(0, ...fixtures.filter((f) => f.event_id === eventId).map((f) => f.match_number)) + 1;
        setEditingMatch(null);
        setCodeEdited(false);
        clearErrors();
        setData({
            event_id: eventId,
            pool_id: pool?.id || '',
            round: Math.max(1, ...(pool?.fixtures ?? []).map((fixture) => fixture.round || 1)),
            match_number: nextMatchNumber,
            match_code: '',
            home_participant_id: '',
            away_participant_id: '',
            venue: events.find((item) => item.id === eventId)?.venues?.[0] || '',
            venue_unit: '',
            scheduled_at: '',
            status: 'scheduled',
            notes: '',
        });
        setServerError(null);
        setDialogOpen(true);
    };

    const openEdit = (match: MatchRow) => {
        setEditingMatch(match);
        setCodeEdited(false);
        clearErrors();
        setData({
            event_id: match.event_id,
            pool_id: match.pool_id || '',
            round: match.round || 1,
            match_number: match.match_number,
            match_code: match.match_code || '',
            home_participant_id: match.home_participant_id || '',
            away_participant_id: match.away_participant_id || '',
            venue: match.venue || events.find((item) => item.id === match.event_id)?.venues?.[0] || '',
            venue_unit: match.venue_unit || '',
            scheduled_at: toDateTimeInput(match.scheduled_at),
            status: match.status,
            notes: match.notes || '',
        });
        setServerError(null);
        setDialogOpen(true);
    };

    useEffect(() => {
        if (dialogOpen && flashError) setServerError(flashError);
    }, [dialogOpen, flashError]);

    const closeDialog = () => {
        setServerError(null);
        setDialogOpen(false);
        setEditingMatch(null);
        clearErrors();
        reset();
    };

    const submitMatch = (event: FormEvent) => {
        event.preventDefault();
        setServerError(null);
        const options = { preserveScroll: true, onSuccess: closeDialog };
        if (editingMatch) {
            put(route('matches.update', editingMatch.id), options);
        } else {
            post(route('matches.store'), options);
        }
    };

    const confirmDelete = () => {
        if (!deleteMatch) return;
        router.delete(route('matches.destroy', deleteMatch.id), {
            preserveScroll: true,
            onSuccess: () => setDeleteMatch(null),
        });
    };

    const refreshData = () => {
        router.reload({
            only: ['pools', 'allFixtures', 'knockout', 'selectedSummary'],
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => setLastUpdated(new Date()),
        });
    };

    useEffect(() => {
        const interval = setInterval(() => {
            if (document.hidden || dialogOpen || processing || deleteMatch) return;
            refreshData();
        }, 15000);

        return () => clearInterval(interval);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [dialogOpen, processing, deleteMatch]);

    const eventPools = pools.filter((pool) => pool.event_id === data.event_id);

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    title={t('Matches')}
                    description={t('Browse and manage all fixtures across every event.')}
                    actions={canManage && (
                        <Button onClick={() => openCreate()} disabled={!selectedEventId}>
                            <Plus className="mr-2 size-4" /> {t('Add Match')}
                        </Button>
                    )}
                />
            }
        >
            <Head title={t('Matches')} />

            <Card className="mb-4">
                <CardContent className="flex flex-col gap-3 p-4 sm:flex-row sm:items-end sm:justify-between">
                    <div className="min-w-0 flex-1">
                        <Label htmlFor="event-filter" className="mb-2 block text-xs font-semibold uppercase tracking-wide text-muted-foreground">{t('Event')}</Label>
                        <Select value={selectedEventId || 'all'} onValueChange={(v) => handleFilterChange(v === 'all' ? '' : v)}>
                            <SelectTrigger id="event-filter" className="h-10 w-full min-w-0 text-sm sm:max-w-md">
                                <SelectValue placeholder={`${t('All Matches')} (${fixtures.length})`} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('All Matches')} ({fixtures.length})</SelectItem>
                                {events.map((event) => {
                                    const count = fixtures.filter((match) => match.event_id === event.id).length;
                                    return <SelectItem key={event.id} value={event.id}>{eventDisplayName(event)} ({count})</SelectItem>;
                                })}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="flex items-center justify-between gap-2 sm:justify-end">
                        <span className="text-xs text-muted-foreground">{events.length} events</span>
                        <Button variant="outline" size="sm" onClick={refreshData}>
                            <RefreshCw className="mr-2 size-3.5" /> Refresh
                        </Button>
                    </div>
                </CardContent>
            </Card>

            {!selectedEvent ? (
                <>
                    <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-5">
                        <StatCard label={t('Total Matches')} value={counts.scheduled + counts.in_progress + counts.completed + counts.cancelled} />
                        <StatCard label={t('Completed')} value={counts.completed} tone="emerald" />
                        <StatCard label={t('In Progress')} value={counts.in_progress} />
                        <StatCard label={t('Scheduled')} value={counts.scheduled} />
                        <StatCard label={t('Cancelled')} value={counts.cancelled} tone="destructive" />
                    </div>

                    <Card className="mb-4">
                    <CardContent className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                    <form onSubmit={applyFilters} className="flex min-w-0 flex-1 flex-col gap-3 sm:flex-row sm:items-center">
                        <div className="relative min-w-0 flex-1">
                            <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                placeholder={t('Search team, venue, match #...')}
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                                className="w-full pl-8"
                            />
                        </div>
                        <Select value={statusFilter || 'all'} onValueChange={(v) => setStatusFilter(v === 'all' ? '' : v)}>
                            <SelectTrigger className="h-9 w-full text-sm sm:w-44">
                                <SelectValue placeholder={t('All Statuses')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('All Statuses')}</SelectItem>
                                <SelectItem value="scheduled">{t('Scheduled')}</SelectItem>
                                <SelectItem value="in_progress">{t('In Progress')}</SelectItem>
                                <SelectItem value="completed">{t('Completed')}</SelectItem>
                                <SelectItem value="cancelled">{t('Cancelled')}</SelectItem>
                            </SelectContent>
                        </Select>
                        <span className="text-sm text-muted-foreground">
                            {t('Showing')} {filteredFixtures.length} {t('of')} {fixtures.length} {t('matches')}
                        </span>
                        <Button type="submit" variant="secondary">{t('Apply')}</Button>
                        {(query || statusFilter) && <Button type="button" variant="ghost" size="icon" onClick={clearFilters} aria-label={t('Clear filters')}><X className="size-4" /></Button>}
                    </form>
                    </CardContent>
                    </Card>

                    <div className="space-y-6">
                    {groupedByEvent.length === 0 && (
                        <EmptyState
                            title={t('No Matches')}
                            description={query || statusFilter
                                ? t('No matches match your search or filters.')
                                : t('No matches scheduled yet. Select an event above and add a match.')}
                        />
                    )}

                        {groupedByEvent.map(({ event, fixtures: eventFixtures }) => {
                            const shown = eventFixtures.filter((match) => filteredFixtures.includes(match));
                            if (shown.length === 0) return null;

                            const completed = eventFixtures.filter((match) => match.status === 'completed').length;
                            const eventHasDraw = drawnEventIds.includes(event.id);
                            const progress = matchProgress(eventFixtures.length, completed);

                            return (
                                <Card key={event.id}>
                                    <CardHeader className="pb-3">
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <CardTitle className="flex items-center gap-2 text-lg">
                                                    {eventDisplayName(event)}
                                                        {eventHasDraw && <Badge variant="outline">{t('Drawn')}</Badge>}
                                                    <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${progress.badge}`}>{progress.label}</span>
                                                </CardTitle>
                                                <CardDescription>
                                                    {event.tournament?.name} · {event.sport?.name}
                                                    {event.sport_category && ` — ${event.sport_category.name}`}
                                                    <span className="mx-1.5">·</span>
                                                    {eventFixtures.length} matches
                                                    <span className="ml-2 inline-flex items-center gap-1.5 align-middle">
                                                        <span className="inline-block h-1 w-16 overflow-hidden rounded-full bg-gray-200">
                                                            <span className={`block h-full ${progress.bar}`} style={{ width: `${progress.pct}%` }} />
                                                        </span>
                                                        <span className="text-xs tabular-nums">{completed}/{eventFixtures.length}</span>
                                                    </span>
                                                </CardDescription>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                {eventHasDraw && (
                                                    <Link href={route('events.draw-result', event.slug)}>
                                                        <Button variant="outline" size="sm"><Eye className="mr-1 size-3" /> {t('View Draw')}</Button>
                                                    </Link>
                                                )}
                                                <Button variant="outline" size="sm" onClick={() => handleFilterChange(event.id)}>
                                                    <Swords className="mr-1 size-3" /> {t('Open Event')}
                                                </Button>
                                            </div>
                                        </div>
                                    </CardHeader>
                                    <CardContent>
                                        <div className="grid gap-3 md:hidden">
                                            {shown.map((match) => (
                                                <MatchMobileCard
                                                    key={match.id}
                                                    match={match}
                                                    onEdit={() => openEdit(match)}
                                                    onDelete={() => setDeleteMatch(match)}
                                                    canManage={canManage}
                                                />
                                            ))}
                                        </div>
                                        <div className="hidden overflow-x-auto md:block">
                                            <Table>
                                                <TableHeader>
                                                    <TableRow>
                                                        <TableHead className="w-14">#</TableHead>
                                                        <TableHead>{t('Matchup')}</TableHead>
                                                        <TableHead className="w-32">{t('Pool / Stage')}</TableHead>
                                                        <TableHead>{t('Venue / Time')}</TableHead>
                                                <TableHead className="w-28">{t('Status')}</TableHead>
                                                {canManage && <TableHead className="text-right">{t('Actions')}</TableHead>}
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {shown.map((match) => (
                                                <MatchRowView
                                                    key={match.id}
                                                    match={match}
                                                    onEdit={() => openEdit(match)}
                                                    onDelete={() => setDeleteMatch(match)}
                                                    canManage={canManage}
                                                />
                                            ))}
                                                </TableBody>
                                            </Table>
                                        </div>
                                        {shown.length < eventFixtures.length && (
                                            <p className="mt-3 text-xs text-muted-foreground">
                                                {t('Showing')} {shown.length} {t('of')} {eventFixtures.length} {t('matches')}.
                                            </p>
                                        )}
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                    {!Array.isArray(allFixtures) && <Pagination paginator={allFixtures} />}
                </>
            ) : (
                <div className="space-y-6">
                    <Card>
                        <CardHeader className="pb-3">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <CardTitle className="flex items-center gap-2 text-lg">
                                        {eventDisplayName(selectedEvent)}
                                        {drawnEventIds.includes(selectedEvent.id) && <Badge variant="outline">{t('Drawn')}</Badge>}
                                    </CardTitle>
                                    <CardDescription>
                                        {selectedEvent.tournament?.name} · {selectedEvent.sport?.name}
                                        {selectedEvent.sport_category && ` — ${selectedEvent.sport_category.name}`}
                                        {pools.length > 0 && ` · ${pools.length} Pool${pools.length > 1 ? 's' : ''}`}
                                    </CardDescription>
                                </div>
                                <div className="flex items-center gap-2">
                                    <span className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                        <RefreshCw className="size-3 animate-spin [animation-duration:3s]" />
                                        {lastUpdated ? `${t('Auto-updated')} ${lastUpdated.toLocaleTimeString()}` : t('Auto-updates every 15s')}
                                    </span>
                                    {drawnEventIds.includes(selectedEvent.id) && (
                                        <Link href={route('events.draw-result', selectedEvent.slug)}>
                                            <Button variant="outline" size="sm"><Eye className="mr-1 size-3" /> {t('View Draw')}</Button>
                                        </Link>
                                    )}
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="grid grid-cols-3 gap-3 rounded-lg bg-muted/50 p-3">
                                <div>
                                    <p className="text-xs text-muted-foreground">{t('Fixtures')}</p>
                                    <p className="mt-0.5 text-xl font-bold tabular-nums">{selectedTotal}</p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">{t('Completed')}</p>
                                    <p className="mt-0.5 text-xl font-bold tabular-nums">{selectedCompleted}</p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">{t('Progress')}</p>
                                    <p className="mt-0.5 text-xl font-bold tabular-nums">{selectedProgress.pct}%</p>
                                </div>
                            </div>
                            <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-muted">
                                <div className={`h-full rounded-full ${selectedProgress.bar}`} style={{ width: `${selectedProgress.pct}%` }} />
                            </div>
                        </CardContent>
                    </Card>

                    {knockout.enabled !== false && (knockout.league_complete || knockout.has_stage || knockout.can_schedule || knockout.seeded) && <KnockoutStageSection knockout={knockout} canManage={canManage} onEdit={openEdit} />}
                    {pools.length === 0 && !knockout.seeded && (
                        <Card>
                            <CardHeader>
                                <CardTitle>{t('No Pools')}</CardTitle>
                                <CardDescription>
                                    {t('This event has no pools yet. You can still add matches directly, or run a draw to create pools.')}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="flex flex-wrap gap-2">
                                    {canManage && (
                                    <Button variant="outline" size="sm" onClick={() => openCreate()}>
                                        <Plus className="mr-1 size-3" /> {t('Add Match')}
                                    </Button>
                                    )}
                                    <Link href={route('events.draw-result', selectedEvent.slug)}>
                                        <Button variant="outline" size="sm"><Eye className="mr-1 size-3" /> {t('View Draw')}</Button>
                                    </Link>
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    {pools.map((pool) => (
                        <Card key={pool.id}>
                            <CardHeader className="pb-3">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <CardTitle className="flex items-center gap-2 text-lg"><Users className="size-4" /> {pool.name}</CardTitle>
                                        <CardDescription>{pool.event_participants.length} participants · {pool.fixtures.length} fixtures</CardDescription>
                                    </div>
                                    {canManage && (
                                    <Button variant="outline" size="sm" onClick={() => openCreate(pool)}>
                                        <Plus className="mr-1 size-3" /> Add to {pool.name}
                                    </Button>
                                    )}
                                </div>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                    <div className="flex flex-wrap gap-2">
                                        {pool.event_participants.map((entry) => (
                                            <div key={entry.id} className="rounded-md border px-3 py-2 text-sm">
                                                <ParticipantIdentity participant={entry.participant} fallback="Unknown" />
                                            </div>
                                        ))}
                                    </div>

                                {pool.has_standings && (
                                    <div className="space-y-2">
                                        <div className="flex items-center gap-2 text-sm font-semibold">
                                            <BarChart3 className="size-4 text-primary" />
                                            {t('League Table')}
                                        </div>
                                        <LeagueTable standings={pool.standings} />
                                        <RoundPointsSection standings={pool.standings} open={selectedEvent?.format === 'league'} />
                                    </div>
                                )}

                                <div className="grid gap-3 md:hidden">
                                    {pool.fixtures.map((fixture) => (
                                        <MatchMobileCard
                                            key={fixture.id}
                                            match={fixture}
                                            event={selectedEvent}
                                            onEdit={() => openEdit(fixture)}
                                            onDelete={() => setDeleteMatch(fixture)}
                                            canManage={canManage}
                                        />
                                    ))}
                                    {pool.fixtures.length === 0 && <p className="py-6 text-center text-sm text-muted-foreground">{t('No fixtures in this pool.')}</p>}
                                </div>
                                <div className="hidden overflow-x-auto md:block">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead className="w-14">#</TableHead>
                                                <TableHead>{t('Matchup')}</TableHead>
                                                <TableHead className="w-32">{t('Pool / Stage')}</TableHead>
                                                <TableHead>{t('Venue / Time')}</TableHead>
                                                <TableHead className="w-28">{t('Status')}</TableHead>
                                                {canManage && <TableHead className="text-right">{t('Actions')}</TableHead>}
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {pool.fixtures.length === 0 && (
                                                <TableRow><TableCell colSpan={canManage ? 6 : 5} className="text-center text-muted-foreground">{t('No fixtures in this pool.')}</TableCell></TableRow>
                                            )}
                                            {pool.fixtures.map((fixture) => (
                                                <MatchRowView
                                                    key={fixture.id}
                                                    match={fixture}
                                                    event={selectedEvent}
                                                    onEdit={() => openEdit(fixture)}
                                                    onDelete={() => setDeleteMatch(fixture)}
                                                    canManage={canManage}
                                                />
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            )}

            <Dialog open={dialogOpen} onOpenChange={(open) => open ? setDialogOpen(true) : closeDialog()}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                    <form className="min-w-0" onSubmit={submitMatch}>
                        <DialogHeader>
                            <DialogTitle>{editingMatch ? t('Edit Match') : t('Add Match')}</DialogTitle>
                            <DialogDescription>{t('Set teams, pool, round, venue, schedule and status.')}</DialogDescription>
                        </DialogHeader>
                        <div className="grid min-w-0 gap-4 py-5 sm:grid-cols-2 [&>div]:min-w-0 [&_input]:w-full [&_select]:w-full">
                            <div className="grid min-w-0 gap-2 sm:col-span-2">
                                <Label htmlFor="event_id">{t('Event')}</Label>
                                <Select value={data.event_id || 'none'} onValueChange={(v) => {
                                    const val = v === 'none' ? '' : v;
                                    setData('event_id', val);
                                    const next = events.find((item) => item.id === val);
                                    if (next?.venues?.length) setData('venue', next.venues[0]);
                                    if (data.venue_unit && !(next?.venue_units ?? []).includes(data.venue_unit)) setData('venue_unit', '');
                                }}>
                                    <SelectTrigger id="event_id" className="h-9 min-w-0 text-sm">
                                        <SelectValue placeholder={t('-- Select Event --')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">{t('-- Select Event --')}</SelectItem>
                                        {events.map((event) => <SelectItem key={event.id} value={event.id}>{eventDisplayName(event)}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                                {errors.event_id && <p className="text-sm text-destructive">{errors.event_id}</p>}
                            </div>
                            <div className="grid min-w-0 gap-2">
                                <Label htmlFor="pool_id">{t('Pool')}</Label>
                                <Select value={data.pool_id || 'none'} onValueChange={(v) => setData('pool_id', v === 'none' ? '' : v)}>
                                    <SelectTrigger id="pool_id" className="h-9 min-w-0 text-sm">
                                        <SelectValue placeholder={t('-- No Pool --')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">{t('-- No Pool --')}</SelectItem>
                                        {eventPools.map((pool) => <SelectItem key={pool.id} value={pool.id}>{pool.name}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                                {errors.pool_id && <p className="text-sm text-destructive">{errors.pool_id}</p>}
                            </div>
                            <div className="grid gap-2"><Label htmlFor="match_code">{t('Match code')}</Label><Input id="match_code" value={codeEdited ? data.match_code : (data.match_code || generatedMatchCode(data.match_number, events.find((item) => item.id === data.event_id)))} placeholder={generatedMatchCode(data.match_number, events.find((item) => item.id === data.event_id))} onChange={(event) => { setCodeEdited(true); setData('match_code', event.target.value); }} maxLength={50} /><p className="text-xs text-muted-foreground">{t('Generated automatically; organizers can edit it.')} {t('Match code is the printed label; Order # controls sorting.')}</p>{errors.match_code && <p className="text-sm text-destructive">{errors.match_code}</p>}</div>
                            <div className="grid min-w-0 grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-3">
                                <div className="grid gap-2"><Label htmlFor="round">{t('Round')}</Label><Input id="round" type="number" min="1" value={data.round} onChange={(event) => setData('round', Number(event.target.value))} /></div>
                                <div className="grid gap-2"><Label htmlFor="match_number">{t('Order #')}</Label><Input id="match_number" type="number" min="1" value={data.match_number} onChange={(event) => setData('match_number', Number(event.target.value))} required />{errors.match_number && <p className="text-sm text-destructive">{errors.match_number}</p>}</div>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="home_participant_id">{t('Home')}</Label>
                                <Select value={data.home_participant_id || 'none'} onValueChange={(v) => setData('home_participant_id', v === 'none' ? '' : v)}><SelectTrigger id="home_participant_id" className="h-9 min-w-0 text-sm"><SelectValue placeholder={t('-- TBD --')} /></SelectTrigger><SelectContent><SelectItem value="none">{t('-- TBD --')}</SelectItem>{participants.map((participant) => <SelectItem key={participant.id} value={participant.id}>{participantName(participant)}</SelectItem>)}</SelectContent></Select>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="away_participant_id">{t('Away')}</Label>
                                <Select value={data.away_participant_id || 'none'} onValueChange={(v) => setData('away_participant_id', v === 'none' ? '' : v)}><SelectTrigger id="away_participant_id" className="h-9 min-w-0 text-sm"><SelectValue placeholder={t('-- TBD --')} /></SelectTrigger><SelectContent><SelectItem value="none">{t('-- TBD --')}</SelectItem>{participants.map((participant) => <SelectItem key={participant.id} value={participant.id}>{participantName(participant)}</SelectItem>)}</SelectContent></Select>
                                {errors.away_participant_id && <p className="text-sm text-destructive">{errors.away_participant_id}</p>}
                            </div>
                            <div className="grid gap-2"><Label htmlFor="venue">{t('Venue')}</Label>{(() => {
                                const formEvent = events.find((item) => item.id === data.event_id);
                                const venues = formEvent?.venues ?? [];
                                if (venues.length === 0) {
                                    return <Input id="venue" value={data.venue} onChange={(event) => setData('venue', event.target.value)} />;
                                }
                                return (
                                    <Select value={data.venue || 'none'} onValueChange={(v) => setData('venue', v === 'none' ? '' : v)}>
                                        <SelectTrigger id="venue" className="h-9 min-w-0 text-sm">
                                            <SelectValue placeholder={t('-- Venue TBD --')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">{t('-- Venue TBD --')}</SelectItem>
                                            {venues.map((venue) => <SelectItem key={venue} value={venue}>{venue}</SelectItem>)}
                                        </SelectContent>
                                    </Select>
                                );
                            })()}{errors.venue && <p className="text-sm text-destructive">{errors.venue}</p>}</div>
                            <div className="grid gap-2"><Label htmlFor="venue_unit">{t('Court / table')}</Label>{(() => {
                                const formEvent = events.find((item) => item.id === data.event_id);
                                const units = formEvent?.venue_units ?? [];
                                if (units.length === 0) {
                                    return <Input id="venue_unit" value={data.venue_unit} maxLength={100} placeholder={t('e.g. Court 1')} onChange={(event) => setData('venue_unit', event.target.value)} aria-invalid={errors.venue_unit ? true : undefined} />;
                                }
                                const options = data.venue_unit && !units.includes(data.venue_unit) ? [...units, data.venue_unit] : units;
                                return (
                                    <Select value={data.venue_unit || 'none'} onValueChange={(v) => setData('venue_unit', v === 'none' ? '' : v)}>
                                        <SelectTrigger id="venue_unit" className="h-9 min-w-0 text-sm" aria-invalid={errors.venue_unit ? true : undefined}>
                                            <SelectValue placeholder={t('-- None --')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">{t('-- None --')}</SelectItem>
                                            {options.map((unit) => <SelectItem key={unit} value={unit}>{unit}</SelectItem>)}
                                        </SelectContent>
                                    </Select>
                                );
                            })()}<p className="text-xs text-muted-foreground">{t('Leave empty to book the whole venue.')}</p>{errors.venue_unit && <p className="text-sm text-destructive">{errors.venue_unit}</p>}</div>
                            <div className="grid gap-2"><Label htmlFor="scheduled_at">{t('Scheduled At')}</Label>{(() => {
                                const formEvent = events.find((item) => item.id === data.event_id);
                                const start = formEvent?.start_date ? `${toDateInput(formEvent.start_date)}T00:00` : undefined;
                                const end = formEvent?.end_date ? `${toDateInput(formEvent.end_date)}T23:59` : undefined;

                                return <Input id="scheduled_at" type="datetime-local" value={data.scheduled_at} min={start} max={end} onChange={(event) => setData('scheduled_at', event.target.value)} aria-invalid={errors.scheduled_at ? true : undefined} />;
                            })()}{errors.scheduled_at && <p className="text-sm text-destructive">{errors.scheduled_at}</p>}</div>
                            <div className="grid gap-2"><Label htmlFor="status">{t('Status')}</Label><Select value={data.status} onValueChange={(v) => setData('status', v as Fixture['status'])}><SelectTrigger id="status" className="h-9 min-w-0 text-sm"><SelectValue /></SelectTrigger><SelectContent><SelectItem value="scheduled">{t('Scheduled')}</SelectItem><SelectItem value="in_progress">{t('In Progress')}</SelectItem><SelectItem value="completed">{t('Completed')}</SelectItem><SelectItem value="cancelled">{t('Cancelled')}</SelectItem></SelectContent></Select></div>
                            <div className="grid gap-2"><Label htmlFor="notes">{t('Notes')}</Label><Input id="notes" value={data.notes} onChange={(event) => setData('notes', event.target.value)} /></div>
                        </div>
                        {(() => {
                            const messages = Array.from(new Set([serverError, ...Object.values(errors)].filter((message): message is string => Boolean(message))));
                            return messages.length > 0 ? (
                                <div role="alert" className="mt-4 rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive">
                                    <p className="font-semibold">{t('The match was not saved')}</p>
                                    <ul className="mt-1 list-disc space-y-1 pl-5">{messages.map((message) => <li key={message}>{message}</li>)}</ul>
                                </div>
                            ) : null;
                        })()}
                        <DialogFooter><Button type="button" variant="outline" onClick={closeDialog}>{t('Cancel')}</Button><Button type="submit" disabled={processing}><Save className="mr-2 size-4" />{editingMatch ? t('Update Match') : t('Save')}</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={!!deleteMatch}
                onOpenChange={(open) => !open && setDeleteMatch(null)}
                title={t('Delete Match?')}
                description={<>Match #{matchLabel(deleteMatch, selectedEvent)} {t('will be removed. This action cannot be undone.')}</>}
                confirmLabel={t('Delete Match')}
                cancelLabel={t('Cancel')}
                destructive
                processing={processing}
                onConfirm={confirmDelete}
            />
        </AuthenticatedLayout>
    );
}
