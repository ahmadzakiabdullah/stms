import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { EmptyState } from '@/components/EmptyState';
import { PageHeader } from '@/components/PageHeader';
import ParticipantLogo, { type ParticipantLogoSize } from '@/components/ParticipantLogo';
import Pagination from '@/components/Pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, router } from '@inertiajs/react';
import { Controller, useFieldArray, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { CalendarDays, CheckCircle2, CheckCheck, LockKeyhole, Minus, Pencil, Plus, Printer, Save, Search, Swords, Trash2, Trophy, UnlockKeyhole } from 'lucide-react';
import { FormEvent, useEffect, useMemo, useState } from 'react';
import { matchLabel as matchCodeLabel } from '@/lib/matchNumber';
import { useI18n } from '@/lib/i18n';
import { formatVenueLabel } from '@/lib/venue';
import { toast } from '@/lib/toast';
import type { Result, Fixture, Participant, Event, Paginated } from '@/types';

const resultSchema = z.object({
    match_id: z.string().min(1, 'Match is required'),
    score_home: z.number().nullable().optional().default(null),
    score_away: z.number().nullable().optional().default(null),
    winner_participant_id: z.string().nullable().optional().default(''),
    notes: z.string().optional().default(''),
    correction_reason: z.string().optional().default(''),
    scoring_events: z.array(z.object({
        participant_id: z.string().min(1),
        squad_member_id: z.string().min(1),
        event_type: z.string().default('goal'),
        period: z.number().nullable().optional(),
        minute: z.number().nullable().optional(),
        second: z.number().nullable().optional(),
        notes: z.string().optional().default(''),
    })).default([]),
});

type ResultForm = z.infer<typeof resultSchema>;

const scoreValue = (value: unknown): number | null => {
    if (value === '' || value === null || value === undefined) return null;
    const number = Number(value);
    return Number.isFinite(number) ? number : null;
};

type ResultRow = Result;

interface MatchOption extends Fixture {
    event?: Event & { sport?: { id: string; name: string; scoring_mode?: string; scoring_profile?: { score_step?: number | string } | null } };
    home_participant?: Participant;
    away_participant?: Participant;
    scoring_members?: Array<{ id: string; name: string; participant_id: string }>;
}

interface ResultsIndexProps {
    results: Paginated<ResultRow> | ResultRow[];
    matches?: MatchOption[];
    participants?: Participant[];
    events?: Array<{ id: string; name: string; slug?: string }>;
    canManage?: boolean;
    canApproveResults?: boolean;
    canUnlockResults?: boolean;
}

const participantName = (participant?: Participant, fallback = 'TBD') => {
    if (!participant) return fallback;

    const code = participant.name?.trim();

    // Prefer the short code (e.g. FTKEK); full team name used only for
    // long/individual names or as a subtitle/tooltip.
    if (code && code.length <= 12) return code;

    return participant.team_name || code || fallback;
};

const participantFullName = (participant?: Participant, fallback = '') => {
    if (!participant) return fallback;
    return participant.team_name || participant.name || fallback;
};

const formatDateTime = (value: string | null | undefined) =>
    value ? new Date(value).toLocaleString() : 'Time TBD';

function TeamMark({ participant, fallback = 'TBD', size = 'sm' }: { participant?: Participant; fallback?: string; size?: ParticipantLogoSize }) {
    const name = participantName(participant, fallback);

    return <ParticipantLogo participant={participant ?? { name }} size={size} alt={name} />;
}

const stageTitle = (stage: string | null | undefined, round?: number | null) => {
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
    return map[stage ?? ''] || 'Knockout';
};

const matchDetail = (match?: MatchOption) => {
    if (!match) return '';
    if (match.pool?.name) return match.pool.name;
    if (match.stage) return stageTitle(match.stage, match.round);
    return `Round ${match.round || 1}`;
};

const matchLabel = (match?: MatchOption) => {
    if (!match) return '';
    return `#${matchCodeLabel(match)} · ${participantName(match.home_participant)} vs ${participantName(match.away_participant)}`;
};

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

function MatchupPreview({ match, t }: { match?: MatchOption; t: (key: string) => string }) {
    if (!match) return null;

    return (
        <div className="rounded-lg border bg-muted/30 p-3">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                    <Swords className="size-3.5" />
                    <span>{match.event?.name || 'Match'}</span>
                    {match.pool?.name && <Badge variant="outline">{match.pool.name}</Badge>}
                    {match.scheduled_at && (
                        <span>{formatDateTime(match.scheduled_at)}</span>
                    )}
                </div>
            </div>
            <div className="flex items-center justify-center gap-2 sm:gap-4">
                <div className="flex min-w-0 flex-1 flex-col items-center gap-1 text-center">
                    <TeamMark participant={match.home_participant} />
                    <span className="line-clamp-2 max-w-full break-words text-sm font-semibold" title={participantFullName(match.home_participant)}>{participantName(match.home_participant)}</span>
                    {participantFullName(match.home_participant) !== participantName(match.home_participant) && (
                        <span className="line-clamp-1 max-w-full text-xs leading-tight text-muted-foreground" title={participantFullName(match.home_participant)}>
                            {participantFullName(match.home_participant)}
                        </span>
                    )}
                    <span className="text-xs uppercase tracking-wide text-muted-foreground">{t('Home')}</span>
                </div>
                <span className="shrink-0 text-sm font-bold text-muted-foreground">{t('VS')}</span>
                <div className="flex min-w-0 flex-1 flex-col items-center gap-1 text-center">
                    <TeamMark participant={match.away_participant} />
                    <span className="line-clamp-2 max-w-full break-words text-sm font-semibold" title={participantFullName(match.away_participant)}>{participantName(match.away_participant)}</span>
                    {participantFullName(match.away_participant) !== participantName(match.away_participant) && (
                        <span className="line-clamp-1 max-w-full text-xs leading-tight text-muted-foreground" title={participantFullName(match.away_participant)}>
                            {participantFullName(match.away_participant)}
                        </span>
                    )}
                    <span className="text-xs uppercase tracking-wide text-muted-foreground">{t('Away')}</span>
                </div>
            </div>
        </div>
    );
}

function WinnerHint({
    match,
    scoreHome,
    scoreAway,
    t,
}: {
    match?: MatchOption;
    scoreHome: number | null | undefined;
    scoreAway: number | null | undefined;
    t: (key: string) => string;
}) {
    if (!match || scoreHome == null || scoreAway == null) {
        return null;
    }

    if (scoreHome === scoreAway) {
        return (
            <p className="text-sm text-muted-foreground">
                {t('Result')}: <span className="font-semibold">{t('Draw')}</span>
            </p>
        );
    }

    const winner = scoreHome > scoreAway ? match.home_participant : match.away_participant;

    return (
        <p className="text-sm text-muted-foreground">
            {t('Winner')}: <span className="font-semibold text-emerald-600 dark:text-emerald-400">{participantName(winner)}</span>
        </p>
    );
}

interface ResultRowViewProps {
    result: ResultRow;
    onEdit: () => void;
    onDelete: () => void;
    canManage?: boolean;
    onApprove: () => void;
    onLock: () => void;
    onUnlock: () => void;
    canApprove?: boolean;
    canUnlock?: boolean;
}

function ResultRowView({ result, onEdit, onDelete, canManage = true, onApprove, onLock, onUnlock, canApprove = false, canUnlock = false }: ResultRowViewProps) {
    const { t } = useI18n();
    const scored = result.score_home !== null && result.score_home !== undefined;
    const isDraw = scored && result.score_home === result.score_away;

    return (
        <TableRow key={result.id}>
            <TableCell className="w-14 font-medium text-muted-foreground">#{matchCodeLabel(result.match)}</TableCell>
            <TableCell>
                <div className="flex min-w-[260px] items-center gap-2">
                    <span className="max-w-[110px] truncate font-medium text-right" title={participantFullName(result.match?.home_participant)}>{participantName(result.match?.home_participant)}</span>
                    <TeamMark participant={result.match?.home_participant} size="lg" />
                    <span className={`mx-1 shrink-0 rounded-md px-2 py-0.5 text-sm font-bold tabular-nums ${scored ? 'bg-muted' : 'text-muted-foreground'}`}>
                        {scored ? `${result.score_home} : ${result.score_away}` : t('VS')}
                    </span>
                    <TeamMark participant={result.match?.away_participant} size="lg" />
                    <span className="max-w-[110px] truncate font-medium" title={participantFullName(result.match?.away_participant)}>{participantName(result.match?.away_participant)}</span>
                </div>
            </TableCell>
            <TableCell className="text-sm text-muted-foreground">
                {result.match?.pool?.name || (result.match?.stage ? stageTitle(result.match.stage, result.match.round) : `Round ${result.match?.round || 1}`)}
            </TableCell>
            <TableCell className="text-sm">
                <div className="flex items-center gap-1.5 text-muted-foreground">
                    <CalendarDays className="size-3" />
                    {formatVenueLabel(result.match?.venue, result.match?.venue_unit) || t('Venue TBD')}
                </div>
                <div className="text-xs text-muted-foreground">{formatDateTime(result.match?.scheduled_at)}</div>
            </TableCell>
            <TableCell>
                {isDraw ? (
                    <span className="flex items-center gap-1.5 text-sm font-medium text-muted-foreground">
                        {t('Draw')}
                    </span>
                ) : result.winner ? (
                    <span className="flex items-center gap-1.5 text-sm font-medium text-emerald-600 dark:text-emerald-400">
                        <Trophy className="size-3.5" />
                        <span title={participantFullName(result.winner)}>{participantName(result.winner)}</span>
                    </span>
                ) : (
                    <span className="text-sm text-muted-foreground">-</span>
                )}
            </TableCell>
            <TableCell>
                <Badge variant={result.status === 'locked' ? 'default' : result.status === 'submitted' ? 'secondary' : 'outline'}>
                    {result.status || 'approved'}
                </Badge>
            </TableCell>
            {canManage && (
            <TableCell className="space-x-1 text-right">
                {result.match?.id && <Button variant="outline" size="icon-sm" asChild aria-label={t('Print result sheet')} title={t('Print result sheet')}><a href={route('exports.resultSheet', result.match.id)}><Printer className="size-3" /></a></Button>}
                {result.status === 'submitted' && canApprove && <Button variant="outline" size="icon-sm" onClick={onApprove} aria-label={t('Approve result')}><CheckCheck className="size-3" /></Button>}
                {result.status === 'approved' && canApprove && <Button variant="outline" size="icon-sm" onClick={onLock} aria-label={t('Lock result')}><LockKeyhole className="size-3" /></Button>}
                {result.status === 'locked' && canUnlock && <Button variant="outline" size="icon-sm" onClick={onUnlock} aria-label={t('Unlock result')}><UnlockKeyhole className="size-3" /></Button>}
                {result.status !== 'locked' && <Button variant="outline" size="icon-sm" onClick={onEdit} aria-label={t('Edit result')}><Pencil className="size-3" /></Button>}
                {result.status !== 'locked' && (result.status !== 'approved' || canApprove) && <Button variant="destructive" size="icon-sm" onClick={onDelete} aria-label={t('Delete result')}><Trash2 className="size-3" /></Button>}
            </TableCell>
            )}
        </TableRow>
    );
}

export default function ResultsIndex({ results: resultsProp, matches: matchesProp = [], participants: participantsProp = [], events: eventsProp = [], canManage = true, canApproveResults = false, canUnlockResults = false }: ResultsIndexProps) {
    const { t } = useI18n();
    const [open, setOpen] = useState(false);
    const [editingResult, setEditingResult] = useState<ResultRow | null>(null);
    const [deleteResult, setDeleteResult] = useState<ResultRow | null>(null);
    const [filterEventId, setFilterEventId] = useState(() => new URLSearchParams(window.location.search).get('event_id') ?? '');
    const [query, setQuery] = useState(() => new URLSearchParams(window.location.search).get('search') ?? '');

    const results = useMemo(() => (Array.isArray(resultsProp) ? resultsProp : (resultsProp?.data ?? [])), [resultsProp]);
    const matches = useMemo(() => (Array.isArray(matchesProp) ? matchesProp : []), [matchesProp]);
    const participants = useMemo(() => (Array.isArray(participantsProp) ? participantsProp : []), [participantsProp]);
    const events = useMemo(() => (Array.isArray(eventsProp) ? eventsProp : []), [eventsProp]);

    const { register, handleSubmit, reset, watch, setValue, setError, control, formState: { errors, isSubmitting } } = useForm<z.input<typeof resultSchema>, unknown, ResultForm>({
        resolver: zodResolver(resultSchema),
        defaultValues: {
            match_id: '',
            score_home: null,
            score_away: null,
            winner_participant_id: '',
            notes: '',
            correction_reason: '',
            scoring_events: [],
        },
    });
    const { fields: scoringFields, append: appendScoringEvent, remove: removeScoringEvent } = useFieldArray({
        control,
        name: 'scoring_events',
    });
    const scoringValues = watch('scoring_events') || [];

    const matchId = watch('match_id');
    const scoreHome = watch('score_home');
    const scoreAway = watch('score_away');
    const selectedMatch = useMemo(
        () => matches.find((m) => m.id === matchId) ?? (editingResult?.match as MatchOption | undefined),
        [matches, matchId, editingResult]
    );
    // 0.5 for sports scored in half points (chess board points), else 1.
    const scoreStep = Number(selectedMatch?.event?.sport?.scoring_profile?.score_step) === 0.5 ? 0.5 : 1;
    const adjustScore = (field: 'score_home' | 'score_away', direction: number) => {
        const current = watch(field);
        setValue(field, Math.max(0, (current ?? 0) + direction * scoreStep), { shouldDirty: true, shouldValidate: true });
    };

    // Auto-set winner from scores whenever they change (manual override still possible).
    useEffect(() => {
        if (!selectedMatch || scoreHome == null || scoreAway == null) {
            return;
        }

        const winnerId = scoreHome > scoreAway
            ? selectedMatch.home_participant_id
            : scoreHome < scoreAway
                ? selectedMatch.away_participant_id
                : '';

        setValue('winner_participant_id', winnerId ?? '', { shouldValidate: false });
    }, [scoreHome, scoreAway, selectedMatch, setValue]);

    const pendingMatches = useMemo(
        () => (filterEventId ? matches.filter((m) => m.event_id === filterEventId) : matches),
        [matches, filterEventId]
    );

    const filteredResults = useMemo(() => {
        const q = query.trim().toLowerCase();

        return results.filter((result) => {
            if (filterEventId && result.match?.event_id !== filterEventId) return false;
            if (!q) return true;

            const haystack = [
                String(result.match?.match_number ?? ''),
                matchCodeLabel(result.match),
                result.match?.event?.name || '',
                result.match?.pool?.name || '',
                participantFullName(result.match?.home_participant),
                participantFullName(result.match?.away_participant),
                participantFullName(result.winner),
                result.notes || '',
            ].join(' ').toLowerCase();

            return haystack.includes(q);
        });
    }, [results, filterEventId, query]);

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(route('results.index'), {
            ...(filterEventId ? { event_id: filterEventId } : {}),
            ...(query.trim() ? { search: query.trim() } : {}),
        }, { preserveScroll: true, replace: true });
    };

    const clearFilters = () => {
        setQuery('');
        setFilterEventId('');
        router.get(route('results.index'), {}, { preserveScroll: true, replace: true });
    };

    const countsByEvent = useMemo(() => {
        const map = new Map<string, { results: number; pending: number }>();

        for (const result of results) {
            const eventId = result.match?.event_id ?? '';
            const entry = map.get(eventId) ?? { results: 0, pending: 0 };
            entry.results++;
            map.set(eventId, entry);
        }

        for (const match of matches) {
            const entry = map.get(match.event_id) ?? { results: 0, pending: 0 };
            entry.pending++;
            map.set(match.event_id, entry);
        }

        return map;
    }, [results, matches]);

    const drawCount = useMemo(() => results.filter((r) => r.score_home !== null && r.score_home === r.score_away).length, [results]);
    const homeWinCount = useMemo(() => results.filter((r) => r.score_home !== null && r.score_away !== null && r.score_home > r.score_away).length, [results]);
    const awayWinCount = useMemo(() => results.filter((r) => r.score_home !== null && r.score_away !== null && r.score_away > r.score_home).length, [results]);

    const dialogMatches = useMemo(
        () => (filterEventId ? matches.filter((m) => m.event_id === filterEventId) : matches),
        [matches, filterEventId]
    );

    const openCreate = (match?: MatchOption) => {
        setEditingResult(null);
        reset({
            match_id: match?.id ?? dialogMatches[0]?.id ?? '',
            score_home: null,
            score_away: null,
            winner_participant_id: '',
            notes: '',
            correction_reason: '',
            scoring_events: [],
        });
        setOpen(true);
    };

    const openEdit = (result: ResultRow) => {
        setEditingResult(result);
        reset({
            match_id: result.match_id,
            score_home: result.score_home ?? null,
            score_away: result.score_away ?? null,
            winner_participant_id: result.winner_participant_id || '',
            notes: result.notes || '',
            correction_reason: '',
            scoring_events: (result.scoring_events || []).map((event) => ({
                participant_id: event.participant_id,
                squad_member_id: event.squad_member_id,
                event_type: event.event_type || 'goal',
                period: event.period ?? null,
                minute: event.minute ?? null,
                second: event.second ?? null,
                notes: event.notes || '',
            })),
        });
        setOpen(true);
    };

    // Links from the sport desk open the right form at once: ?record=<match id> or ?edit=<result id>.
    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        const recordId = params.get('record');
        const editId = params.get('edit');
        if (recordId) {
            const match = matches.find((m) => m.id === recordId);
            if (match) openCreate(match);
        } else if (editId) {
            const result = results.find((r) => r.id === editId);
            if (result) openEdit(result);
        }
        // Only on arrival; later changes are the user's own.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const closeDialog = () => {
        setOpen(false);
        setEditingResult(null);
        reset();
    };

    const onSubmit = (formData: ResultForm) => {
        const scoreByParticipant = new Map<string, number>([
            [selectedMatch?.home_participant_id || '', scoreHome ?? 0],
            [selectedMatch?.away_participant_id || '', scoreAway ?? 0],
        ]);
        formData.scoring_events = (formData.scoring_events || []).filter((event) => (scoreByParticipant.get(event.participant_id) || 0) > 0);

        // Server-side rule failures (e.g. draws not allowed, score above the sport's maximum,
        // duplicate result) come back as Inertia errors; show them in the dialog instead of
        // leaving it open with no feedback.
        const onError = (serverErrors: Record<string, string>) => {
            Object.entries(serverErrors).forEach(([field, message]) => {
                const key = (field.startsWith('scoring_events') ? 'scoring_events' : field) as keyof ResultForm;
                setError(key, { type: 'server', message });
            });
            toast.error(t('The result was not saved.'), Object.values(serverErrors).map((message) => t(message)).join(' '));
        };

        if (editingResult) {
            router.put(route('results.update', editingResult.id), formData, {
                onSuccess: () => closeDialog(),
                onError,
            });
        } else {
            router.post(route('results.store'), formData, {
                onSuccess: () => closeDialog(),
                onError,
            });
        }
    };

    const onInvalid = () => {
        toast.error(t('The result was not saved.'), t('Check the highlighted fields.'));
    };

    const unlockResult = (result: ResultRow) => {
        const reason = window.prompt(t('Reason for unlocking this result?'))?.trim();
        if (!reason) return;

        router.post(route('results.unlock', result.id), { correction_reason: reason }, { preserveScroll: true });
    };

    const handleDelete = () => {
        if (!deleteResult) return;
        router.delete(route('results.destroy', deleteResult.id), {
            preserveScroll: true,
            onSuccess: () => setDeleteResult(null),
        });
    };

    const selectedEvent = events.find((event) => event.id === filterEventId);

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    title={t('Results')}
                    description={t('Record and manage match results')}
                    actions={
                        <>
                        {canManage && (
                        <>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => window.location.href = route('exports.results.pdf')}
                        >
                            PDF
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => window.location.href = route('exports.results.excel')}
                        >
                            Excel
                        </Button>
                        </>
                        )}

                        {canManage && (
                        <Dialog open={open} onOpenChange={(isOpen) => {
                            if (!isOpen) closeDialog();
                            else setOpen(true);
                        }}>
                        <DialogTrigger asChild>
                            <Button onClick={() => openCreate()} disabled={dialogMatches.length === 0}>
                                <Plus className="mr-2 size-4" />
                                {t('Add Result')}
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="max-h-[90vh] sm:max-w-lg overflow-y-auto">
                            <form onSubmit={handleSubmit(onSubmit, onInvalid)}>
                                <DialogHeader>
                                    <DialogTitle>{editingResult ? t('Edit Result') : t('Record Result')}</DialogTitle>
                                    <DialogDescription>
                                        {t('Select the match, then enter the final scores.')}
                                    </DialogDescription>
                                </DialogHeader>

                                <div className="grid gap-4 py-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="match_id">{t('Match')} *</Label>
                                        <Controller
                                            control={control}
                                            name="match_id"
                                            render={({ field }) => (
                                                <Select
                                                    value={field.value || 'none'}
                                                    onValueChange={(v) => field.onChange(v === 'none' ? '' : v)}
                                                    disabled={!!editingResult}
                                                >
                                                    <SelectTrigger id="match_id">
                                                        <SelectValue placeholder={t('-- Select Match --')} />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="none">{t('-- Select Match --')}</SelectItem>
                                                        {dialogMatches.map((m) => (
                                                            <SelectItem key={m.id} value={m.id}>
                                                                {matchLabel(m)} {m.event?.name ? `(${m.event.name})` : ''}
                                                            </SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                            )}
                                        />
                                        {errors.match_id && <p className="text-sm text-destructive">{t(errors.match_id.message || '')}</p>}
                                        {dialogMatches.length === 0 && (
                                            <p className="text-sm text-muted-foreground">{t('No matches awaiting a result in this event.')}</p>
                                        )}
                                    </div>

                                    <MatchupPreview match={selectedMatch} t={t} />

                                    <div className="grid gap-3 rounded-xl border bg-muted/20 p-3">
                                        <div className="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                                            <Label>{t('Final score')}</Label>
                                            <span className="text-xs text-muted-foreground">{t('Use the buttons or type a score')}</span>
                                        </div>
                                        <div className="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-1.5 sm:gap-4">
                                            <div className="grid min-w-0 justify-items-center gap-2 text-center">
                                                <TeamMark participant={selectedMatch?.home_participant} size="md" />
                                                <span className="line-clamp-2 break-words text-xs font-bold sm:text-sm">{participantName(selectedMatch?.home_participant)}</span>
                                                <div className="flex items-center gap-0.5 sm:gap-1">
                                                    <Button type="button" variant="outline" size="icon" className="size-8 shrink-0 sm:size-9" onClick={() => adjustScore('score_home', -1)} aria-label={t('Decrease home score')}><Minus className="size-4" /></Button>
                                                    <Input id="score_home" type="number" min="0" step={scoreStep} inputMode={scoreStep < 1 ? 'decimal' : 'numeric'} className="h-11 w-12 px-1 text-center text-xl font-black tabular-nums sm:h-12 sm:w-16 sm:text-2xl" {...register('score_home', { setValueAs: scoreValue })} placeholder="0" aria-label={`${participantName(selectedMatch?.home_participant)} ${t('Score')}`} />
                                                    <Button type="button" variant="outline" size="icon" className="size-8 shrink-0 sm:size-9" onClick={() => adjustScore('score_home', 1)} aria-label={t('Increase home score')}><Plus className="size-4" /></Button>
                                                </div>
                                            </div>
                                            <span className="text-sm font-black text-muted-foreground">–</span>
                                            <div className="grid min-w-0 justify-items-center gap-2 text-center">
                                                <TeamMark participant={selectedMatch?.away_participant} size="md" />
                                                <span className="line-clamp-2 break-words text-xs font-bold sm:text-sm">{participantName(selectedMatch?.away_participant)}</span>
                                                <div className="flex items-center gap-0.5 sm:gap-1">
                                                    <Button type="button" variant="outline" size="icon" className="size-8 shrink-0 sm:size-9" onClick={() => adjustScore('score_away', -1)} aria-label={t('Decrease away score')}><Minus className="size-4" /></Button>
                                                    <Input id="score_away" type="number" min="0" step={scoreStep} inputMode={scoreStep < 1 ? 'decimal' : 'numeric'} className="h-11 w-12 px-1 text-center text-xl font-black tabular-nums sm:h-12 sm:w-16 sm:text-2xl" {...register('score_away', { setValueAs: scoreValue })} placeholder="0" aria-label={`${participantName(selectedMatch?.away_participant)} ${t('Score')}`} />
                                                    <Button type="button" variant="outline" size="icon" className="size-8 shrink-0 sm:size-9" onClick={() => adjustScore('score_away', 1)} aria-label={t('Increase away score')}><Plus className="size-4" /></Button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {(errors.score_home || errors.score_away) && (
                                        <p className="text-sm text-destructive">{t(errors.score_home?.message || errors.score_away?.message || 'Check the scores.')}</p>
                                    )}

                                    <WinnerHint match={selectedMatch} scoreHome={scoreHome} scoreAway={scoreAway} t={t} />

                                    {selectedMatch?.event?.sport?.scoring_mode === 'individual' && (
                                        <div className="grid gap-3 rounded-lg border bg-muted/20 p-3">
                                            <div>
                                                <Label>{t('Scoring events')}</Label>
                                                <p className="text-xs text-muted-foreground">{t('Only teams with a score need scorers.')}</p>
                                            </div>

                                            {[
                                                { participant: selectedMatch.home_participant, score: scoreHome ?? 0 },
                                                { participant: selectedMatch.away_participant, score: scoreAway ?? 0 },
                                            ].filter(({ participant, score }) => participant && score > 0).map(({ participant, score }) => {
                                                const participantId = participant!.id;
                                                const eventIndexes = scoringValues.map((event, index) => event.participant_id === participantId ? index : -1).filter((index) => index >= 0);
                                                const members = (selectedMatch.scoring_members || []).filter((member) => member.participant_id === participantId);
                                                const canAdd = eventIndexes.length < score;

                                                return (
                                                    <div key={participantId} className="grid gap-2 rounded-lg border bg-background p-3">
                                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                                            <div className="flex min-w-0 items-center gap-2"><TeamMark participant={participant} size="sm" /><span className="truncate text-sm font-bold">{participantName(participant)}</span></div>
                                                            <span className="text-xs font-semibold text-muted-foreground">{eventIndexes.length} / {score} {t('scorers')}</span>
                                                        </div>

                                                        {eventIndexes.length === 0 && <p className="rounded-md border border-dashed p-2 text-xs text-muted-foreground">{t('No scorers added yet.')}</p>}
                                                        {eventIndexes.map((index) => (
                                                            <div key={scoringFields[index].id} className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] gap-2 sm:grid-cols-[minmax(0,1fr)_72px_72px_auto] [&>button[role=combobox]]:col-span-3 sm:[&>button[role=combobox]]:col-span-1">
                                                                <Controller
                                                                    control={control}
                                                                    name={`scoring_events.${index}.squad_member_id`}
                                                                    render={({ field }) => (
                                                                        <Select
                                                                            value={field.value || 'none'}
                                                                            onValueChange={(v) => field.onChange(v === 'none' ? '' : v)}
                                                                        >
                                                                            <SelectTrigger>
                                                                                <SelectValue placeholder={members.length ? t('Select athlete') : t('No confirmed athletes')} />
                                                                            </SelectTrigger>
                                                                            <SelectContent>
                                                                                <SelectItem value="none">{members.length ? t('Select athlete') : t('No confirmed athletes')}</SelectItem>
                                                                                {members.map((member) => (
                                                                                    <SelectItem key={member.id} value={member.id}>{member.name}</SelectItem>
                                                                                ))}
                                                                            </SelectContent>
                                                                        </Select>
                                                                    )}
                                                                />
                                                                <Input type="number" min="0" max="120" placeholder="Min" {...register(`scoring_events.${index}.minute`, { valueAsNumber: true })} />
                                                                <Input type="number" min="0" max="59" placeholder="Sec" {...register(`scoring_events.${index}.second`, { valueAsNumber: true })} />
                                                                <Button type="button" variant="ghost" size="icon" onClick={() => removeScoringEvent(index)} aria-label={t('Remove scorer')}><Trash2 className="size-4 text-destructive" /></Button>
                                                            </div>
                                                        ))}
                                                        <Button type="button" variant="outline" size="sm" className="w-fit" disabled={!canAdd} onClick={() => appendScoringEvent({ participant_id: participantId, squad_member_id: '', event_type: 'goal', period: null, minute: null, second: null, notes: '' })}>
                                                            <Plus className="mr-1 size-3.5" /> {canAdd ? t('Add scorer') : t('Score limit reached')}
                                                        </Button>
                                                    </div>
                                                );
                                            })}

                                            {scoringFields.length === 0 && scoreHome === 0 && scoreAway === 0 && <p className="rounded-md border border-dashed p-3 text-center text-xs text-muted-foreground">{t('Enter a score before adding scorers.')}</p>}
                                            {errors.scoring_events && <p className="text-sm text-destructive">{t('Check the scorer entries and ensure their total matches the scores.')}</p>}
                                        </div>
                                    )}

                                    <div className="grid gap-2">
                                        <Label htmlFor="winner_participant_id">{t('Winner')}</Label>
                                        <Controller
                                            control={control}
                                            name="winner_participant_id"
                                            render={({ field }) => (
                                                <Select
                                                    value={field.value || 'none'}
                                                    onValueChange={(v) => field.onChange(v === 'none' ? '' : v)}
                                                >
                                                    <SelectTrigger id="winner_participant_id">
                                                        <SelectValue placeholder={t('-- Draw / None --')} />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="none">{t('-- Draw / None --')}</SelectItem>
                                                        {selectedMatch?.home_participant && (
                                                            <SelectItem value={selectedMatch.home_participant.id}>
                                                                {participantName(selectedMatch.home_participant)} ({t('Home')})
                                                            </SelectItem>
                                                        )}
                                                        {selectedMatch?.away_participant && (
                                                            <SelectItem value={selectedMatch.away_participant.id}>
                                                                {participantName(selectedMatch.away_participant)} ({t('Away')})
                                                            </SelectItem>
                                                        )}
                                                        {!selectedMatch && participants.map((p) => (
                                                            <SelectItem key={p.id} value={p.id}>{participantName(p)}</SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                            )}
                                        />
                                        <p className="text-xs text-muted-foreground">{t('Auto-set from scores — change only for special cases (e.g. forfeit).')}</p>
                                        {errors.winner_participant_id && <p className="text-sm text-destructive">{t(errors.winner_participant_id.message || '')}</p>}
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="notes">{t('Notes')}</Label>
                                        <textarea
                                            id="notes"
                                            className="flex min-h-[60px] w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                                            {...register('notes')}
                                        />
                                    </div>

                                    {editingResult?.status === 'approved' && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="correction_reason">{t('Correction reason')}</Label>
                                            <textarea
                                                id="correction_reason"
                                                className="flex min-h-[70px] w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                                                placeholder={t('Explain why this approved result is being corrected.')}
                                                {...register('correction_reason')}
                                            />
                                            {errors.correction_reason && <p className="text-sm text-destructive">{errors.correction_reason.message}</p>}
                                            {!canApproveResults && (
                                                <p className="text-sm text-amber-700 dark:text-amber-400">
                                                    {t('Saving sends this result back for approval by the technical director.')}
                                                </p>
                                            )}
                                        </div>
                                    )}
                                </div>

                                <DialogFooter>
                                    <Button type="button" variant="outline" onClick={closeDialog}>
                                        {t('Cancel')}
                                    </Button>
                                    <Button type="submit" disabled={isSubmitting}>
                                        <Save className="mr-2 size-4" />
                                        {editingResult ? t('Update') : t('Save')}
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                        </Dialog>
                        )}
                        </>
                    }
                />
            }
        >
            <Head title={t('Results')} />

            <div className="mb-4 flex flex-wrap items-center gap-2">
                <Button
                    variant={!filterEventId ? 'default' : 'outline'}
                    size="sm"
                    onClick={() => setFilterEventId('')}
                >
                    {t('All Events')}
                    <span className="ml-1.5 rounded-full bg-muted px-1.5 py-0.5 text-xs font-semibold tabular-nums">{results.length}</span>
                </Button>
                {events.map((event) => {
                    const counts = countsByEvent.get(event.id);
                    const total = (counts?.results ?? 0) + (counts?.pending ?? 0);
                    if (total === 0) return null;

                    return (
                        <Button
                            key={event.id}
                            variant={filterEventId === event.id ? 'default' : 'outline'}
                            size="sm"
                            onClick={() => setFilterEventId(event.id)}
                        >
                            {event.name}
                            {counts && counts.pending > 0 && <span className="ml-1.5 size-1.5 rounded-full bg-amber-500" />}
                            <span className="ml-1.5 rounded-full bg-muted px-1.5 py-0.5 text-xs font-semibold tabular-nums">{total}</span>
                        </Button>
                    );
                })}
            </div>

            <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-5">
                <StatCard label={t('Total Results')} value={results.length} />
                <StatCard label={t('Pending Matches')} value={pendingMatches.length} tone="destructive" />
                <StatCard label={t('Draws')} value={drawCount} />
                <StatCard label={t('Home Wins')} value={homeWinCount} tone="emerald" />
                <StatCard label={t('Away Wins')} value={awayWinCount} />
            </div>

            <Card className="mb-5 overflow-hidden border-primary/20 bg-gradient-to-r from-primary/[0.06] via-background to-amber-50/60">
                <CardContent className="flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
                    <div className="flex items-start gap-3">
                        <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <Swords className="size-5" />
                        </span>
                        <div>
                            <p className="text-sm font-semibold">{t('Result entry workspace')}</p>
                            <p className="mt-1 text-xs text-muted-foreground">{pendingMatches.length > 0
                                ? `${pendingMatches.length} ${t('matches are waiting for scores. Select an event or record the next result.')}`
                                : t('All available matches have recorded results.')}</p>
                        </div>
                    </div>
                    {canManage && pendingMatches.length > 0 && (
                        <Button onClick={() => openCreate(pendingMatches[0])} className="shrink-0">
                            <Plus className="mr-1.5 size-4" /> {t('Record Next Result')}
                        </Button>
                    )}
                </CardContent>
            </Card>

            <form onSubmit={applyFilters} className="mb-4 flex flex-wrap items-center gap-3">
                <div className="relative">
                    <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        placeholder={t('Search team, match #, venue...')}
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        className="w-72 pl-8"
                    />
                </div>
                <span className="text-sm text-muted-foreground">
                    {t('Showing')} {filteredResults.length} {t('of')} {results.length} {t('results')}
                </span>
                <Button type="submit" variant="secondary">{t('Apply')}</Button>
                {(query || filterEventId) && <Button type="button" variant="ghost" onClick={clearFilters}>{t('Clear')}</Button>}
            </form>

            {!selectedEvent ? (
                <div className="space-y-6">
                    {filteredResults.length === 0 && (
                        <Card>
                            <CardHeader>
                                <CardTitle>{t('No Results')}</CardTitle>
                                <CardDescription>
                                    {query
                                        ? t('No results match your search.')
                                        : t('No results recorded yet. Use "Add Result" to record the first match outcome.')}
                                </CardDescription>
                            </CardHeader>
                        </Card>
                    )}

                    {events
                        .map((event) => ({
                            event,
                            eventResults: filteredResults.filter((result) => result.match?.event_id === event.id),
                            pending: countsByEvent.get(event.id)?.pending ?? 0,
                        }))
                        .filter((group) => group.eventResults.length > 0 || group.pending > 0)
                        .map(({ event, eventResults, pending }) => {

                            return (
                                <Card key={event.id}>
                                    <CardHeader className="pb-3">
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <CardTitle className="text-lg">{event.name}</CardTitle>
                                                <CardDescription>
                                                    {eventResults.length} results
                                                    {pending > 0 && <span className="text-amber-600 dark:text-amber-400"> · {pending} pending</span>}
                                                </CardDescription>
                                            </div>
                                            {pending > 0 && canManage && (
                                                <Button variant="outline" size="sm" onClick={() => setFilterEventId(event.id)}>
                                                    <Plus className="mr-1 size-3" /> Record Results
                                                </Button>
                                            )}
                                        </div>
                                    </CardHeader>
                                    <CardContent>
                                        {eventResults.length === 0 ? (
                                            <div className="flex flex-col items-center justify-center rounded-lg border border-dashed bg-muted/20 px-6 py-8 text-center">
                                                <CheckCircle2 className="size-8 text-amber-500" />
                                                <p className="mt-2 text-sm font-semibold">{t('No results recorded yet')}</p>
                                                <p className="mt-1 text-xs text-muted-foreground">{pending} {t('matches are waiting for scores.')}</p>
                                                {canManage && <Button size="sm" className="mt-4" onClick={() => setFilterEventId(event.id)}><Plus className="mr-1 size-3.5" /> {t('Record Results')}</Button>}
                                            </div>
                                        ) : <div className="overflow-x-auto">
                                            <Table>
                                                <TableHeader>
                                                    <TableRow>
                                                        <TableHead className="w-14">#</TableHead>
                                                        <TableHead>{t('Matchup')}</TableHead>
                                                        <TableHead className="w-32">{t('Pool / Stage')}</TableHead>
                                                        <TableHead>{t('Venue / Time')}</TableHead>
                                                        <TableHead className="w-32">{t('Winner')}</TableHead>
                                                        <TableHead className="w-24">{t('Status')}</TableHead>
                                                        {canManage && <TableHead className="text-right">{t('Actions')}</TableHead>}
                                                    </TableRow>
                                                </TableHeader>
                                                <TableBody>
                                                    {eventResults.map((result) => (
                                                        <ResultRowView
                                                            key={result.id}
                                                            result={result}
                                                            onEdit={() => openEdit(result)}
                                                            onDelete={() => setDeleteResult(result)}
                                                            onApprove={() => router.post(route('results.approve', result.id), {}, { preserveScroll: true })}
                                                            onLock={() => router.post(route('results.lock', result.id), {}, { preserveScroll: true })}
                                                            onUnlock={() => unlockResult(result)}
                                                            canManage={canManage}
                                                            canApprove={canApproveResults}
                                                            canUnlock={canUnlockResults}
                                                        />
                                                    ))}
                                                </TableBody>
                                            </Table>
                                        </div>}
                                    </CardContent>
                                </Card>
                            );
                        })}
                    {!Array.isArray(resultsProp) && <Pagination paginator={resultsProp} />}
                </div>
            ) : (
                <div className="space-y-6">
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-lg">{selectedEvent.name}</CardTitle>
                            <CardDescription>
                                {filteredResults.length} results
                                {pendingMatches.length > 0 && <span className="text-amber-600 dark:text-amber-400"> · {pendingMatches.length} pending</span>}
                            </CardDescription>
                        </CardHeader>
                    </Card>

                    {pendingMatches.length > 0 && (
                        <Card>
                            <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-lg"><CheckCircle2 className="size-4 text-amber-500" /> {t('Pending Matches')}</CardTitle>
                            <CardDescription>{t('Matches awaiting a recorded result.')}</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="space-y-2">
                                    {pendingMatches.map((match) => (
                                        <div key={match.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg border px-3 py-2">
                                            <div className="flex min-w-0 items-center gap-3">
                                                <span className="w-14 shrink-0 text-sm font-semibold text-muted-foreground">#{matchCodeLabel(match)}</span>
                                                <span className="max-w-[110px] truncate text-sm font-medium" title={participantFullName(match.home_participant)}>{participantName(match.home_participant)}</span>
                                                <TeamMark participant={match.home_participant} size="lg" />
                                                <span className="text-xs font-bold text-muted-foreground">{t('VS')}</span>
                                                <TeamMark participant={match.away_participant} size="lg" />
                                                <span className="max-w-[110px] truncate text-sm font-medium" title={participantFullName(match.away_participant)}>{participantName(match.away_participant)}</span>
                                                <span className="hidden text-xs text-muted-foreground sm:inline">· {matchDetail(match)}</span>
                                            </div>
                                            {canManage && (
                                            <Button size="sm" variant="outline" onClick={() => openCreate(match)}>
                                                <Plus className="mr-1 size-3" /> {t('Record Result')}
                                            </Button>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-lg">{t('Recorded Results')}</CardTitle>
                                        <CardDescription>{filteredResults.length} {t(filteredResults.length === 1 ? 'result' : 'results')} {t('for')} {selectedEvent.name}.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {filteredResults.length === 0 ? (
                                <EmptyState title={t('No results recorded yet.')} />
                            ) : (
                                <div className="overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead className="w-14">#</TableHead>
                                                <TableHead>{t('Matchup')}</TableHead>
                                                <TableHead className="w-32">{t('Pool / Stage')}</TableHead>
                                                <TableHead>{t('Venue / Time')}</TableHead>
                                                <TableHead className="w-32">{t('Winner')}</TableHead>
                                                <TableHead className="w-24">{t('Status')}</TableHead>
                                                {canManage && <TableHead className="text-right">{t('Actions')}</TableHead>}
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {filteredResults.map((result) => (
                                                <ResultRowView
                                                    key={result.id}
                                                    result={result}
                                                    onEdit={() => openEdit(result)}
                                                    onDelete={() => setDeleteResult(result)}
                                                    onApprove={() => router.post(route('results.approve', result.id), {}, { preserveScroll: true })}
                                                    onLock={() => router.post(route('results.lock', result.id), {}, { preserveScroll: true })}
                                                    onUnlock={() => unlockResult(result)}
                                                    canManage={canManage}
                                                    canApprove={canApproveResults}
                                                    canUnlock={canUnlockResults}
                                                />
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            )}

            <ConfirmDialog
                open={!!deleteResult}
                onOpenChange={(isOpen) => !isOpen && setDeleteResult(null)}
                title={t('Delete Result?')}
                description={<>Result for Match #{matchCodeLabel(deleteResult?.match)} will be removed. This action cannot be undone.</>}
                confirmLabel="Yes, Delete"
                cancelLabel="Cancel"
                destructive
                processing={isSubmitting}
                onConfirm={handleDelete}
            />
        </AuthenticatedLayout>
    );
}
