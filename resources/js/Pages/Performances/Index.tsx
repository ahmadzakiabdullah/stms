import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDateTime, useI18n } from '@/lib/i18n';
import { PERFORMANCE_STATUSES, decodePlacings, formatPerformance, parsePerformance, rankPerformances, type PerformanceKind, type PerformanceStatus } from '@/lib/performance';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowUp, BadgeCheck, ListOrdered, Plus, Save, Scale, Timer, Trash2, Undo2 } from 'lucide-react';
import { Fragment, useEffect, useMemo, useState, type ClipboardEvent } from 'react';

type Row = {
    participant_id: string;
    participant: { id: string; name: string; name_ms: string | null };
    value: number | null;
    status: PerformanceStatus;
    notes: string | null;
    rank: number | null;
};

type Props = {
    event: {
        id: string;
        slug: string;
        name: string;
        tournament: string | null;
        sport: string | null;
        category: string | null;
        order: 'asc' | 'desc';
        kind?: PerformanceKind;
        seeded?: boolean;
        approved_at: string | null;
        /** Place-count events: the top four of each race (participant ids, null for an empty place). */
        races?: Race[];
        /** Teams still level after every tie-break, in the order the organisers decided (participant ids, best first). */
        tie_order?: string[];
    };
    rows: Row[];
    canRecord: boolean;
    canApprove: boolean;
};

type Race = { name: string; places: (string | null)[]; points?: number[]; tiebreak?: boolean; lanes?: (string | null)[] };
type RaceDraft = { name: string; places: string[]; points: string[]; tiebreak: boolean; lanes: string[] };

/** Places kept per race: 1st, 2nd, 3rd and 4th (the tie-break), as Event::PLACINGS_PLACES. */
const RACE_PLACES = 4;
/** Lanes drawn per race, as Event::RACE_LANES: lanes 1-4 race heat A, 5-8 heat B. */
const RACE_LANES = 8;
const PLACE_LABELS = ['1st place', '2nd place', '3rd place', '4th place'];
const NO_PLACE = '__none';

type Draft = { participant_id: string; name: string; time: string; status: PerformanceStatus; notes: string };

const STATUS_LABELS: Record<PerformanceStatus, string> = {
    ok: 'Finished',
    dnf: 'DNF (did not finish)',
    dns: 'DNS (did not start)',
    dq: 'DQ (disqualified)',
};

export default function PerformancesIndex({ event, rows, canRecord, canApprove }: Props) {
    const { t, locale } = useI18n();
    const approved = event.approved_at !== null;
    const editable = canRecord && !approved;
    // Qualification rounds (seeded knockout) and scored events record whole points; timed events record times.
    const kind: PerformanceKind = event.kind ?? 'time';
    const points = kind === 'points';
    const placings = kind === 'placings';
    // Race-points events (e.g. kayak): each race's places score points; one race breaks a tie.
    const racePoints = kind === 'race_points';
    const usesRaces = placings || racePoints;
    const seeded = event.seeded ?? points;
    // Place-count events speak of place counts, not times.
    const pageTitle = placings ? t('Place counts') : racePoints ? t('Race points') : t('Timed Results');
    const valueLabel = placings ? t('1st-2nd-3rd-4th places') : racePoints ? t('Points') : t(points ? 'Score' : 'Time');

    // Rebuild the baseline only when the saved data changes, so a failed save keeps the edits.
    const rowsKey = JSON.stringify(rows);
    const initial = useMemo<Draft[]>(() => rows.map((row) => ({
        participant_id: row.participant_id,
        name: locale === 'ms' ? row.participant.name_ms || row.participant.name : row.participant.name,
        time: formatPerformance(row.value, kind),
        status: row.status,
        notes: row.notes ?? '',
    })), [rowsKey, locale]); // eslint-disable-line react-hooks/exhaustive-deps

    // Place-count events: the top four of each race, from which the counts are worked out.
    const racesKey = JSON.stringify(event.races ?? []);
    const initialRaces = useMemo<RaceDraft[]>(() => (event.races ?? []).map((race) => ({
        name: race.name,
        places: Array.from({ length: RACE_PLACES }, (_, place) => race.places[place] ?? ''),
        points: Array.from({ length: RACE_PLACES }, (_, place) => String(race.points?.[place] ?? 0)),
        tiebreak: race.tiebreak ?? false,
        lanes: Array.from({ length: RACE_LANES }, (_, lane) => race.lanes?.[lane] ?? ''),
    })), [racesKey]); // eslint-disable-line react-hooks/exhaustive-deps
    const [raceDrafts, setRaceDrafts] = useState<RaceDraft[]>(initialRaces);
    useEffect(() => setRaceDrafts(initialRaces), [initialRaces]);
    const [savingRaces, setSavingRaces] = useState(false);
    const racesDirty = JSON.stringify(raceDrafts) !== JSON.stringify(initialRaces);
    const badPoints = (value: string) => !/^\d{1,4}$/.test(value.trim());
    const racesInvalid = raceDrafts.some((race) => race.name.trim() === '' || (racePoints && race.points.some(badPoints)));
    // Once any race has a placing, the counts come from the races and are not typed in.
    // Race points are only ever worked out from the races.
    const fromRaces = usesRaces && (racePoints || (event.races ?? []).some((race) => race.places.some(Boolean)));

    const updateRace = (index: number, patch: Partial<RaceDraft>) =>
        setRaceDrafts((current) => current.map((race, i) => (i === index ? { ...race, ...patch } : race)));
    const setPoints = (index: number, place: number, value: string) =>
        setRaceDrafts((current) => current.map((race, i) => (i === index ? { ...race, points: race.points.map((points, p) => (p === place ? value : points)) } : race)));
    // Only one race breaks a tie: ticking one unticks the others.
    const setTiebreak = (index: number, checked: boolean) =>
        setRaceDrafts((current) => current.map((race, i) => ({ ...race, tiebreak: i === index ? checked : checked ? false : race.tiebreak })));
    const setLane = (index: number, lane: number, participantId: string) =>
        setRaceDrafts((current) => current.map((race, i) => (i === index ? { ...race, lanes: race.lanes.map((id, l) => (l === lane ? participantId : id)) } : race)));
    const setPlace = (index: number, place: number, participantId: string) =>
        setRaceDrafts((current) => current.map((race, i) => (i === index ? { ...race, places: race.places.map((id, p) => (p === place ? participantId : id)) } : race)));

    const saveRaces = () => {
        if (racesInvalid) return;
        setSavingRaces(true);
        router.put(route('events.performances.races', event.slug), {
            races: raceDrafts.map((race) => ({
                name: race.name.trim(),
                places: race.places.map((id) => id || null),
                lanes: race.lanes.map((id) => id || null),
                ...(racePoints ? { points: race.points.map((points) => Number(points.trim())), tiebreak: race.tiebreak } : {}),
            })),
        }, { preserveScroll: true, onFinish: () => setSavingRaces(false) });
    };

    const [drafts, setDrafts] = useState<Draft[]>(initial);
    // After saving, the server's normalised times become the new baseline.
    useEffect(() => setDrafts(initial), [initial]);
    const [saving, setSaving] = useState(false);
    const [unapproveOpen, setUnapproveOpen] = useState(false);
    const [reason, setReason] = useState('');

    // Values worked out from the races are kept as saved; the box only shows them.
    const savedValues = new Map(rows.map((row) => [row.participant_id, row.value]));
    const parsed = drafts.map((draft) => ({ ...draft, value: fromRaces ? savedValues.get(draft.participant_id) ?? null : parsePerformance(draft.time, kind) }));
    const tieOrder = event.tie_order ?? [];
    const ranks = rankPerformances(parsed, event.order, tieOrder);
    const invalid = parsed.filter((row) => row.status === 'ok' && Number.isNaN(row.value));
    const dirty = JSON.stringify(drafts) !== JSON.stringify(initial);
    const rankedCount = parsed.filter((row) => ranks.get(row) !== null).length;
    // Every final awards one 1st, 2nd, 3rd and 4th place, so the four column totals should match.
    const placeTotals = placings
        ? parsed.reduce<[number, number, number, number]>((totals, row) => {
            if (row.status !== 'ok' || row.value === null || Number.isNaN(row.value)) return totals;
            const counts = decodePlacings(row.value);
            return [totals[0] + counts[0], totals[1] + counts[1], totals[2] + counts[2], totals[3] + counts[3]];
        }, [0, 0, 0, 0])
        : null;
    const totalsMismatch = placeTotals !== null && placeTotals.some((total) => total !== placeTotals[0]);

    const update = (index: number, patch: Partial<Draft>) =>
        setDrafts((current) => current.map((draft, i) => (i === index ? { ...draft, ...patch } : draft)));

    // Pasting a column of times from a spreadsheet fills this row and the rows below.
    const handlePaste = (index: number, e: ClipboardEvent<HTMLInputElement>) => {
        const lines = e.clipboardData.getData('text').split(/\r?\n/).map((line) => line.split('\t').pop()?.trim() ?? '');
        while (lines.length > 0 && lines[lines.length - 1] === '') lines.pop();
        if (lines.length < 2) return;
        e.preventDefault();
        setDrafts((current) => current.map((draft, i) => (i >= index && i - index < lines.length ? { ...draft, time: lines[i - index] } : draft)));
    };

    const save = () => {
        if (invalid.length > 0) return;
        setSaving(true);
        router.put(route('events.performances.update', event.slug), {
            rows: parsed.map((row) => ({
                participant_id: row.participant_id,
                value: row.status === 'ok' ? row.value : null,
                status: row.status,
                notes: row.notes.trim() || null,
            })),
        }, { preserveScroll: true, onFinish: () => setSaving(false) });
    };

    const approve = () => {
        if (totalsMismatch && !window.confirm(t('The place totals do not match. Approve anyway?'))) return;
        post();
    };
    const post = () => router.post(route('events.performances.approve', event.slug), {}, { preserveScroll: true });

    const unapprove = () => router.post(route('events.performances.unapprove', event.slug), { reason }, {
        preserveScroll: true,
        onSuccess: () => {
            setUnapproveOpen(false);
            setReason('');
        },
    });

    // Saved teams still level after every tie-break, one group per shared value.
    const tieGroups = useMemo(() => {
        const groups = new Map<number, string[]>();
        rows.filter((row) => row.status === 'ok' && row.value !== null).forEach((row) => {
            groups.set(row.value as number, [...(groups.get(row.value as number) ?? []), row.participant_id]);
        });
        return [...groups.entries()]
            .filter(([, ids]) => ids.length > 1)
            .sort(([a], [b]) => (event.order === 'desc' ? b - a : a - b))
            .map(([value, ids]) => ({ value, ids }));
    }, [rowsKey, event.order]); // eslint-disable-line react-hooks/exhaustive-deps
    const tieOrderKey = JSON.stringify(tieOrder);
    // Per group: the decided order (best first), or null while the teams share the place.
    const initialDecisions = useMemo(() => tieGroups.map(({ ids }) => {
        if (!ids.some((id) => tieOrder.includes(id))) return null;
        const position = (id: string) => (tieOrder.includes(id) ? tieOrder.indexOf(id) : Number.MAX_SAFE_INTEGER);
        return [...ids].sort((a, b) => position(a) - position(b));
    }), [tieGroups, tieOrderKey]); // eslint-disable-line react-hooks/exhaustive-deps
    const [decisions, setDecisions] = useState<(string[] | null)[]>(initialDecisions);
    useEffect(() => setDecisions(initialDecisions), [initialDecisions]);
    const [savingTies, setSavingTies] = useState(false);
    const tiesDirty = JSON.stringify(decisions) !== JSON.stringify(initialDecisions);
    const canDecideTies = canApprove && !approved;
    const participantName = (id: string) => initial.find((draft) => draft.participant_id === id)?.name ?? id;
    const moveTied = (group: number, from: number, to: number) =>
        setDecisions((current) => current.map((order, g) => {
            if (g !== group || order === null || to < 0 || to >= order.length) return order;
            const next = [...order];
            [next[from], next[to]] = [next[to], next[from]];
            return next;
        }));
    const saveTies = () => {
        setSavingTies(true);
        router.put(route('events.performances.tie-order', event.slug), {
            tie_order: decisions.flatMap((order) => order ?? []),
        }, { preserveScroll: true, onFinish: () => setSavingTies(false) });
    };

    const sorted = [...parsed].sort((a, b) => (ranks.get(a) ?? Number.MAX_SAFE_INTEGER) - (ranks.get(b) ?? Number.MAX_SAFE_INTEGER));

    return (
        <AuthenticatedLayout
            header={
                <div className="flex min-w-0 flex-wrap items-center gap-2 sm:gap-4">
                    <Link href={route('performances.index')}>
                        <Button variant="ghost" size="sm" className="px-2 sm:px-3">
                            <ArrowLeft className="mr-1 size-4" />
                            {t('Back')}
                        </Button>
                    </Link>
                    <h2 className="min-w-0 flex-1 truncate text-lg font-semibold leading-tight sm:text-xl">{pageTitle}</h2>
                    <div className="order-3 flex w-full items-center justify-end gap-2 sm:order-none sm:ml-auto sm:w-auto">
                        {editable && (
                            <Button size="sm" onClick={save} disabled={!dirty || saving || invalid.length > 0}>
                                <Save className="mr-1 size-4" /> {saving ? t('Saving...') : t('Save')}
                            </Button>
                        )}
                        {canApprove && !approved && (
                            <Button size="sm" variant="outline" onClick={approve} disabled={dirty || racesDirty || tiesDirty || rankedCount === 0}
                                title={dirty || racesDirty || tiesDirty ? (placings ? t('Save the place counts before approving.') : racePoints ? t('Save the results before approving.') : t('Save the times before approving.')) : undefined}>
                                <BadgeCheck className="mr-1 size-4" /> {t('Approve as official')}
                            </Button>
                        )}
                        {canApprove && approved && (
                            <Button size="sm" variant="outline" onClick={() => setUnapproveOpen(true)}>
                                <Undo2 className="mr-1 size-4" /> {t('Withdraw approval')}
                            </Button>
                        )}
                    </div>
                </div>
            }
        >
            <Head title={`${pageTitle} · ${event.name}`} />

            <div className="space-y-5 sm:space-y-6">
                <Card className="overflow-hidden border-border shadow-sm">
                    <div className="h-1.5 bg-gradient-to-r from-emerald-500 via-emerald-400 to-teal-400" />
                    <CardHeader className="p-4 sm:p-6">
                        <div className="mb-2 flex flex-wrap items-center gap-2">
                            {event.sport && <Badge variant="secondary">{event.sport}</Badge>}
                            {event.category && <Badge variant="outline">{event.category}</Badge>}
                            {event.tournament && <Badge variant="outline">{event.tournament}</Badge>}
                            {approved ? (
                                <Badge className="bg-emerald-600 text-white hover:bg-emerald-600">{t('Official')}</Badge>
                            ) : (
                                <Badge variant="outline">{t('Not yet official')}</Badge>
                            )}
                        </div>
                        <CardTitle className="text-xl sm:text-2xl">{event.name}</CardTitle>
                        <CardDescription className="mt-1">
                            {seeded ? t('Qualification score: highest ranks first. The ranking seeds the knockout bracket.') : placings ? t('Most 1st places ranks first, then most 2nd, 3rd and 4th places.') : racePoints ? t('Most points ranks first; a tie on points is decided by the tie-break race.') : points ? t('Highest score ranks first.') : event.order === 'asc' ? t('Fastest time ranks first.') : t('Highest value ranks first.')}{' '}
                            {approved
                                ? `${t('Approved')} ${formatDateTime(event.approved_at as string, locale)}. ${placings ? t('Withdraw the approval to correct a place count.') : racePoints ? t('Withdraw the approval to correct a result.') : t('Withdraw the approval to correct a time.')}`
                                : placings ? t('Place counts stay hidden from the public and medal table until approved.') : racePoints ? t('Results stay hidden from the public and medal table until approved.') : t('Times stay hidden from the public and medal table until approved.')}
                        </CardDescription>
                    </CardHeader>
                </Card>

                {usesRaces && (
                    <Card className="border-border shadow-sm">
                        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3 p-4 pb-2 sm:p-6 sm:pb-2">
                            <div className="min-w-0 space-y-1.5">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <ListOrdered className="size-4" /> {t('Results by race')}
                                </CardTitle>
                                <CardDescription>{racePoints
                                    ? t('Pick the top four of each race and set the points for 1st to 4th place. The totals and the ranking are worked out from them; the tie-break race decides a tie on points.')
                                    : t('Pick the top four of each race. The place counts and the ranking are worked out from them; 4th places break a tie.')}</CardDescription>
                            </div>
                            {editable && (
                                <Button size="sm" onClick={saveRaces} disabled={!racesDirty || savingRaces || racesInvalid}>
                                    <Save className="mr-1 size-4" /> {savingRaces ? t('Saving...') : t('Save results by race')}
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent className="p-0 sm:p-0">
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead className="min-w-40">{t('Race')}</TableHead>
                                            {PLACE_LABELS.map((label) => <TableHead key={label} className="min-w-44">{t(label)}</TableHead>)}
                                            {racePoints && <TableHead className="min-w-56">{t('Points (1st to 4th)')}</TableHead>}
                                            {racePoints && <TableHead className="w-24 text-center">{t('Tie-break')}</TableHead>}
                                            {editable && <TableHead className="w-12" />}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {raceDrafts.length === 0 && (
                                            <TableRow>
                                                <TableCell colSpan={RACE_PLACES + (racePoints ? 4 : 2)} className="text-sm text-muted-foreground">{t('No races yet. Add one for each final, e.g. 2000m, 1000m and Relay 4x500m.')}</TableCell>
                                            </TableRow>
                                        )}
                                        {raceDrafts.map((race, index) => (
                                            <Fragment key={index}>
                                            <TableRow className="border-b-0">
                                                <TableCell>
                                                    <Input
                                                        aria-label={`${t('Race')} ${index + 1}`}
                                                        value={race.name}
                                                        maxLength={60}
                                                        placeholder={racePoints ? 'Men TK1' : '2000m'}
                                                        disabled={!editable}
                                                        aria-invalid={race.name.trim() === ''}
                                                        onChange={(e) => updateRace(index, { name: e.target.value })}
                                                    />
                                                </TableCell>
                                                {race.places.map((participantId, place) => (
                                                    <TableCell key={place}>
                                                        <Select value={participantId || NO_PLACE} disabled={!editable} onValueChange={(value) => setPlace(index, place, value === NO_PLACE ? '' : value)}>
                                                            <SelectTrigger aria-label={`${race.name || t('Race')} ${t(PLACE_LABELS[place])}`} className="h-9 w-full">
                                                                <SelectValue />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                <SelectItem value={NO_PLACE}>–</SelectItem>
                                                                {initial.map((entry) => (
                                                                    <SelectItem key={entry.participant_id} value={entry.participant_id}
                                                                        disabled={entry.participant_id !== participantId && race.places.includes(entry.participant_id)}>
                                                                        {entry.name}
                                                                    </SelectItem>
                                                                ))}
                                                            </SelectContent>
                                                        </Select>
                                                    </TableCell>
                                                ))}
                                                {racePoints && (
                                                    <TableCell>
                                                        <div className="flex gap-1">
                                                            {race.points.map((value, place) => (
                                                                <Input
                                                                    key={place}
                                                                    aria-label={`${race.name || t('Race')} ${t('Points')} ${t(PLACE_LABELS[place])}`}
                                                                    value={value}
                                                                    inputMode="numeric"
                                                                    className={`h-9 w-12 px-2 text-center ${badPoints(value) ? 'border-destructive' : ''}`}
                                                                    disabled={!editable}
                                                                    aria-invalid={badPoints(value)}
                                                                    onChange={(e) => setPoints(index, place, e.target.value)}
                                                                />
                                                            ))}
                                                        </div>
                                                    </TableCell>
                                                )}
                                                {racePoints && (
                                                    <TableCell className="text-center">
                                                        <input
                                                            type="checkbox"
                                                            className="size-4 rounded border-input"
                                                            aria-label={`${t('Tie-break')} ${race.name}`}
                                                            checked={race.tiebreak}
                                                            disabled={!editable}
                                                            onChange={(e) => setTiebreak(index, e.target.checked)}
                                                        />
                                                    </TableCell>
                                                )}
                                                {editable && (
                                                    <TableCell>
                                                        <Button variant="ghost" size="sm" className="px-2" aria-label={`${t('Remove race')} ${race.name}`}
                                                            onClick={() => setRaceDrafts((current) => current.filter((_, i) => i !== index))}>
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    </TableCell>
                                                )}
                                            </TableRow>
                                            <TableRow>
                                                <TableCell colSpan={RACE_PLACES + (racePoints ? 4 : 2)} className="pt-0">
                                                    <details open={race.lanes.some(Boolean)} className="text-sm">
                                                        <summary className="cursor-pointer text-xs font-semibold text-muted-foreground">
                                                            {t('Lane draw')} · {race.name || t('Race')} ({race.lanes.filter(Boolean).length}/{RACE_LANES})
                                                        </summary>
                                                        <div className="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                                            {race.lanes.map((participantId, lane) => (
                                                                <div key={lane} className="flex items-center gap-2">
                                                                    <span className="w-14 shrink-0 text-xs font-semibold text-muted-foreground">{t('Lane')} {lane + 1}</span>
                                                                    <Select value={participantId || NO_PLACE} disabled={!editable} onValueChange={(value) => setLane(index, lane, value === NO_PLACE ? '' : value)}>
                                                                        <SelectTrigger aria-label={`${race.name || t('Race')} ${t('Lane')} ${lane + 1}`} className="h-9 w-full">
                                                                            <SelectValue />
                                                                        </SelectTrigger>
                                                                        <SelectContent>
                                                                            <SelectItem value={NO_PLACE}>–</SelectItem>
                                                                            {initial.map((entry) => (
                                                                                <SelectItem key={entry.participant_id} value={entry.participant_id}
                                                                                    disabled={entry.participant_id !== participantId && race.lanes.includes(entry.participant_id)}>
                                                                                    {entry.name}
                                                                                </SelectItem>
                                                                            ))}
                                                                        </SelectContent>
                                                                    </Select>
                                                                </div>
                                                            ))}
                                                        </div>
                                                        <p className="mt-2 text-xs text-muted-foreground">{t('Lanes 1-4 race heat A and lanes 5-8 heat B. The draw is shown on the public page before the races.')}</p>
                                                    </details>
                                                </TableCell>
                                            </TableRow>
                                            </Fragment>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                            {editable && (
                                <div className="p-4 sm:px-6">
                                    <Button variant="outline" size="sm" onClick={() => setRaceDrafts((current) => [...current, { name: '', places: Array(RACE_PLACES).fill(''), points: Array(RACE_PLACES).fill('0'), tiebreak: false, lanes: Array(RACE_LANES).fill('') }])}>
                                        <Plus className="mr-1 size-4" /> {t('Add race')}
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                <Card className="border-border shadow-sm">
                    <CardHeader className="p-4 pb-2 sm:p-6 sm:pb-2">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Timer className="size-4" /> {placings ? t('Record place counts') : racePoints ? t('Points by faculty') : t('Record times')}
                        </CardTitle>
                        <CardDescription>
                            {racePoints
                                ? t('Worked out from the results by race. To change the points, change the results by race.')
                                : fromRaces
                                ? t('Worked out from the results by race. To change a count, change the results by race.')
                                : placings
                                ? t('Type how many 1st, 2nd, 3rd and 4th places each faculty won across all the finals in this event, e.g. 2-0-1-0. Or fill in the results by race above and the counts are worked out for you.')
                                : t('Type a time as h:mm:ss.000, m:ss.000 or seconds. You can paste a column of times from Excel into the first time box.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="p-0 sm:p-0">
                        {drafts.length === 0 ? (
                            <p className="p-6 text-sm text-muted-foreground">{t('No confirmed participants in this event.')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead className="w-12">{t('No.')}</TableHead>
                                            <TableHead>{t('Faculty')}</TableHead>
                                            <TableHead className="w-40">{valueLabel}</TableHead>
                                            <TableHead className="w-52">{t('Status')}</TableHead>
                                            <TableHead>{t('Notes')}</TableHead>
                                            <TableHead className="w-20 text-center">{t('Rank')}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {parsed.map((row, index) => {
                                            const rank = ranks.get(row);
                                            const bad = row.status === 'ok' && Number.isNaN(row.value);

                                            return (
                                                <TableRow key={row.participant_id}>
                                                    <TableCell className="text-muted-foreground">{index + 1}</TableCell>
                                                    <TableCell className="font-medium">{row.name}</TableCell>
                                                    <TableCell>
                                                        <Input
                                                            aria-label={`${valueLabel} ${row.name}`}
                                                            value={row.time}
                                                            inputMode={points ? 'numeric' : placings ? 'text' : 'decimal'}
                                                            placeholder={placings ? '0-0-0-0' : points || racePoints ? '0' : '0:00.000'}
                                                            disabled={!editable || row.status !== 'ok' || fromRaces}
                                                            aria-invalid={bad}
                                                            className={bad ? 'border-destructive' : undefined}
                                                            onChange={(e) => update(index, { time: e.target.value })}
                                                            onPaste={(e) => handlePaste(index, e)}
                                                        />
                                                    </TableCell>
                                                    <TableCell>
                                                        <Select value={row.status} disabled={!editable} onValueChange={(value) => update(index, { status: value as PerformanceStatus })}>
                                                            <SelectTrigger aria-label={`${t('Status')} ${row.name}`} className="h-9 w-full">
                                                                <SelectValue />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                {PERFORMANCE_STATUSES.map((status) => (
                                                                    <SelectItem key={status} value={status}>{t(STATUS_LABELS[status])}</SelectItem>
                                                                ))}
                                                            </SelectContent>
                                                        </Select>
                                                    </TableCell>
                                                    <TableCell>
                                                        <Input
                                                            aria-label={`${t('Notes')} ${row.name}`}
                                                            value={row.notes}
                                                            maxLength={500}
                                                            disabled={!editable}
                                                            onChange={(e) => update(index, { notes: e.target.value })}
                                                        />
                                                    </TableCell>
                                                    <TableCell className="text-center font-semibold">{rank ?? '–'}</TableCell>
                                                </TableRow>
                                            );
                                        })}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                        {placeTotals !== null && drafts.length > 0 && (
                            <div className={`mx-4 mb-4 rounded-md border px-3 py-2 text-sm sm:mx-6 ${totalsMismatch ? 'border-amber-300 bg-amber-50 text-amber-900' : 'border-border bg-muted/40 text-muted-foreground'}`} role={totalsMismatch ? 'alert' : undefined}>
                                <span className="font-semibold">{t('Totals')}:</span>{' '}
                                <span className="tabular-nums">{t('1st')} {placeTotals[0]} · {t('2nd')} {placeTotals[1]} · {t('3rd')} {placeTotals[2]} · {t('4th')} {placeTotals[3]}</span>
                                {totalsMismatch && <span className="block pt-1">{t('Each final awards one 1st, 2nd, 3rd and 4th place, so the four totals should be equal to the number of finals.')}</span>}
                            </div>
                        )}
                        {invalid.length > 0 && (
                            <p className="px-4 pb-4 text-sm text-destructive sm:px-6">{placings ? t('Some place counts are not valid. Use 1st-2nd-3rd-4th, e.g. 2-0-1-0.') : t('Some times are not valid. Use h:mm:ss.000, m:ss.000 or seconds.')}</p>
                        )}
                    </CardContent>
                </Card>

                {tieGroups.length > 0 && (
                    <Card className="border-border shadow-sm">
                        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3 p-4 pb-2 sm:p-6 sm:pb-2">
                            <div className="min-w-0 space-y-1.5">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Scale className="size-4" /> {t('Teams still level')}
                                </CardTitle>
                                <CardDescription>{t('These teams are level after every tie-break and share a place. If the organisers decide the tie, put the teams in their order; the public page marks the decision.')}</CardDescription>
                            </div>
                            {canDecideTies && (
                                <Button size="sm" onClick={saveTies} disabled={!tiesDirty || savingTies || dirty || racesDirty}
                                    title={dirty || racesDirty ? t('Save the results before deciding a tie.') : undefined}>
                                    <Save className="mr-1 size-4" /> {savingTies ? t('Saving...') : t('Save tie decision')}
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent className="space-y-4 p-4 pt-0 sm:p-6 sm:pt-0">
                            {tieGroups.map((group, index) => {
                                const order = decisions[index] ?? null;

                                return (
                                    <div key={group.value} className="rounded-md border border-border p-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="text-sm font-semibold">
                                                {valueLabel}: <span className="tabular-nums">{formatPerformance(group.value, kind)}</span>
                                            </span>
                                            <label className="flex items-center gap-2 text-sm">
                                                <input
                                                    type="checkbox"
                                                    className="size-4 rounded border-input"
                                                    checked={order !== null}
                                                    disabled={!canDecideTies}
                                                    onChange={(e) => setDecisions((current) => current.map((item, g) => (g === index ? (e.target.checked ? group.ids : null) : item)))}
                                                />
                                                {t('Decided by the organisers')}
                                            </label>
                                        </div>
                                        {order === null ? (
                                            <p className="mt-2 text-sm text-muted-foreground">{t('Shared place')}: {group.ids.map(participantName).join(', ')}</p>
                                        ) : (
                                            <ol className="mt-2 divide-y divide-border">
                                                {order.map((id, position) => (
                                                    <li key={id} className="flex items-center gap-2 py-1.5 text-sm">
                                                        <span className="w-6 text-center font-bold">{position + 1}</span>
                                                        <span className="min-w-0 flex-1 truncate">{participantName(id)}</span>
                                                        {canDecideTies && (
                                                            <>
                                                                <Button variant="ghost" size="sm" className="px-2" aria-label={`${t('Move up')} ${participantName(id)}`} disabled={position === 0} onClick={() => moveTied(index, position, position - 1)}>
                                                                    <ArrowUp className="size-4" />
                                                                </Button>
                                                                <Button variant="ghost" size="sm" className="px-2" aria-label={`${t('Move down')} ${participantName(id)}`} disabled={position === order.length - 1} onClick={() => moveTied(index, position, position + 1)}>
                                                                    <ArrowDown className="size-4" />
                                                                </Button>
                                                            </>
                                                        )}
                                                    </li>
                                                ))}
                                            </ol>
                                        )}
                                    </div>
                                );
                            })}
                        </CardContent>
                    </Card>
                )}

                {rankedCount > 0 && (
                    <Card className="border-border shadow-sm">
                        <CardHeader className="p-4 pb-2 sm:p-6 sm:pb-2">
                            <CardTitle className="text-base">{t('Standings')}</CardTitle>
                        </CardHeader>
                        <CardContent className="p-4 pt-0 sm:p-6 sm:pt-0">
                            <ol className="divide-y divide-border">
                                {sorted.map((row) => {
                                    const rank = ranks.get(row);

                                    return (
                                        <li key={row.participant_id} className="flex items-center gap-3 py-2 text-sm">
                                            <span className="w-8 text-center font-bold">{rank ?? '–'}</span>
                                            <span className="min-w-0 flex-1 truncate">{row.name}</span>
                                            <span className="tabular-nums text-muted-foreground">
                                                {row.status === 'ok' ? formatPerformance(row.value, kind) || '–' : row.status.toUpperCase()}
                                            </span>
                                        </li>
                                    );
                                })}
                            </ol>
                        </CardContent>
                    </Card>
                )}
            </div>

            <Dialog open={unapproveOpen} onOpenChange={setUnapproveOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('Withdraw approval')}</DialogTitle>
                        <DialogDescription>{t('The results stop being official and leave the medal table until approved again.')}</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="unapprove-reason">{t('Reason')}</Label>
                        <Input id="unapprove-reason" value={reason} maxLength={500} onChange={(e) => setReason(e.target.value)} />
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setUnapproveOpen(false)}>{t('Cancel')}</Button>
                        <Button onClick={unapprove} disabled={reason.trim().length < 3}>{t('Withdraw approval')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
