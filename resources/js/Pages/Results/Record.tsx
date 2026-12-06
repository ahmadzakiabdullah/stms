import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useI18n } from '@/lib/i18n';
import { placeholderLabel, type SidePlaceholder } from '@/lib/knockout';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, BadgeCheck, CalendarDays, ClipboardList, Goal, Lock, MapPin, Minus, Pencil, Plus, Radio, Save, StickyNote, Timer, Trophy, Undo2 } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

type Side = { id: string; name: string } | null;

type Member = { id: string; name: string; participant_id: string };
type Scorer = { participant_id: string; squad_member_id: string };

type SheetMatch = {
    id: string;
    code: string | null;
    event: string | null;
    category: string | null;
    group: string | null;
    stage: string | null;
    knockout: boolean;
    scheduled_at: string | null;
    venue: string | null;
    status: string;
    home: Side;
    away: Side;
    home_placeholder: SidePlaceholder;
    away_placeholder: SidePlaceholder;
    result: { id: string; status: string; score_home: number | null; score_away: number | null; winner_participant_id: string | null; scorers: Scorer[] } | null;
    members: Member[];
};

type Props = {
    sports: { id: string; name: string; today: number; pending: number; timed: boolean }[];
    sport: { id: string; name: string; scoring_mode: string; allow_draw: boolean; max_score: number | null; score_step?: number } | null;
    day: string;
    days: { key: string; count: number }[];
    pendingCount: number;
    today: string;
    matches: SheetMatch[];
    timedEvents: { slug: string; name: string; approved: boolean }[];
    canRecord: boolean;
};

const TIME_ZONE = 'Asia/Kuala_Lumpur';
const PENDING = 'pending';

export default function RecordResults({ sports, sport, day, days, pendingCount, today, matches, timedEvents, canRecord }: Props) {
    const { t, locale } = useI18n();
    const lang = locale === 'ms' ? 'ms-MY' : 'en-MY';

    const visit = (params: { sport?: string; day?: string }) =>
        router.get(route('results.record'), { sport: params.sport ?? sport?.id, day: params.day }, { preserveState: false, preserveScroll: false });

    const dayLabel = (key: string) => {
        if (key === PENDING) return t('Waiting for a result');
        const date = new Date(`${key}T12:00:00+08:00`);
        const short = new Intl.DateTimeFormat(lang, { weekday: 'short', day: 'numeric', month: 'short', timeZone: TIME_ZONE }).format(date);
        return key === today ? `${t('Today')} · ${short}` : short;
    };

    // Matches grouped under their start time, in playing order.
    const slots = useMemo(() => {
        const groups = new Map<string, SheetMatch[]>();
        matches.forEach((match) => {
            const key = match.scheduled_at
                ? new Intl.DateTimeFormat(lang, {
                      ...(day === PENDING ? { day: 'numeric', month: 'short' } : {}),
                      hour: '2-digit',
                      minute: '2-digit',
                      timeZone: TIME_ZONE,
                  }).format(new Date(match.scheduled_at))
                : t('Time TBD');
            groups.set(key, [...(groups.get(key) ?? []), match]);
        });
        return [...groups.entries()];
    }, [matches, day, lang, t]);

    const recorded = matches.filter((match) => match.result).length;

    return (
        <AuthenticatedLayout
            header={
                <div>
                    <h2 className="flex items-center gap-2 text-xl font-semibold leading-tight"><ClipboardList className="size-5" />{t('Record Results')}</h2>
                    <p className="mt-0.5 text-sm text-muted-foreground">{t('Pick the sport and day, then enter each score as the match ends.')}</p>
                </div>
            }
        >
            <Head title={t('Record Results')} />

            {sports.length === 0 || !sport ? (
                <Card><CardContent className="p-6 text-sm text-muted-foreground">{t('No matches for your sports in the active session yet.')}</CardContent></Card>
            ) : (
                <div className="space-y-4">
                    <nav aria-label={t('Sport')} className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0">
                        {sports.map((item) => (
                            <Button
                                key={item.id}
                                variant={item.id === sport.id ? 'default' : 'outline'}
                                className="h-11 shrink-0 gap-2"
                                aria-pressed={item.id === sport.id}
                                onClick={() => visit({ sport: item.id })}
                            >
                                {item.name}
                                {item.pending > 0 && (
                                    <span className={`rounded-full px-1.5 text-xs font-bold tabular-nums ${item.id === sport.id ? 'bg-white/25 text-white' : 'bg-red-100 text-red-700'}`}>{item.pending}</span>
                                )}
                            </Button>
                        ))}
                    </nav>

                    <nav aria-label={t('Pick a day')} className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0">
                        <DayChip active={day === PENDING} onClick={() => visit({ day: PENDING })} label={dayLabel(PENDING)} count={pendingCount} warn={pendingCount > 0} />
                        {days.map((item) => (
                            <DayChip key={item.key} active={day === item.key} onClick={() => visit({ day: item.key })} label={dayLabel(item.key)} count={item.count} />
                        ))}
                    </nav>

                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                        <span className="font-medium text-foreground">{sport.name} · {dayLabel(day)}</span>
                        {matches.length > 0 && <span className="tabular-nums">{recorded}/{matches.length} {t('recorded')}</span>}
                        {!sport.allow_draw && <span>{t('Draws are not allowed in this sport.')}</span>}
                        {sport.max_score && <span>{t('Maximum score')}: {sport.max_score}</span>}
                    </div>

                    {timedEvents.length > 0 && (
                        <Card className="border-border">
                            <CardContent className="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between">
                                <p className="flex items-center gap-2 text-sm font-medium"><Timer className="size-4" />{t('This sport has timed events: enter times on their own page.')}</p>
                                <div className="flex flex-wrap gap-2">
                                    {timedEvents.map((event) => (
                                        <Button key={event.slug} asChild size="sm" variant="outline">
                                            <Link href={route('events.performances', event.slug)}>{event.name}{event.approved && <BadgeCheck className="ml-1 size-3 text-emerald-600" />}</Link>
                                        </Button>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    {matches.length === 0 ? (
                        <Card>
                            <CardContent className="flex items-center gap-2 p-6 text-sm text-muted-foreground">
                                <BadgeCheck className="size-5 text-emerald-600" />
                                {day === PENDING ? t('Every finished match has a result.') : t('No matches on this day.')}
                            </CardContent>
                        </Card>
                    ) : (
                        slots.map(([time, list]) => (
                            <section key={time} aria-label={time} className="space-y-3">
                                <h3 className="sticky top-16 z-10 -mx-1 flex items-center gap-2 rounded-md bg-background/95 px-1 py-1 text-sm font-bold backdrop-blur">
                                    <CalendarDays className="size-4 text-muted-foreground" />{time}
                                </h3>
                                <div className="grid gap-3 lg:grid-cols-2">
                                    {list.map((match) => (
                                        <MatchCard key={match.id} match={match} allowDraw={sport.allow_draw} maxScore={sport.max_score} scoreStep={sport.score_step ?? 1} withScorers={sport.scoring_mode === 'individual'} canRecord={canRecord} t={t} />
                                    ))}
                                </div>
                            </section>
                        ))
                    )}
                </div>
            )}
        </AuthenticatedLayout>
    );
}

function DayChip({ active, onClick, label, count, warn = false }: { active: boolean; onClick: () => void; label: string; count: number; warn?: boolean }) {
    const ref = useRef<HTMLButtonElement>(null);
    // On a phone the chips scroll sideways: bring the chosen day into view.
    useEffect(() => {
        if (active) ref.current?.scrollIntoView({ block: 'nearest', inline: 'center' });
    }, [active]);

    return (
        <Button ref={ref} variant={active ? 'default' : 'outline'} className="h-10 shrink-0 gap-2" aria-pressed={active} onClick={onClick}>
            {warn && <AlertTriangle className={`size-4 ${active ? '' : 'text-red-600'}`} />}
            {label}
            <span className={`rounded-full px-1.5 text-xs font-bold tabular-nums ${active ? 'bg-white/25 text-white' : 'bg-muted text-muted-foreground'}`}>{count}</span>
        </Button>
    );
}

function MatchCard({ match, allowDraw, maxScore, scoreStep, withScorers, canRecord, t }: { match: SheetMatch; allowDraw: boolean; maxScore: number | null; scoreStep: number; withScorers: boolean; canRecord: boolean; t: (key: string) => string }) {
    const { locale } = useI18n();
    const result = match.result;
    const official = result?.status === 'approved' || result?.status === 'locked';
    const [editing, setEditing] = useState(!result);
    const [home, setHome] = useState<number | null>(result?.score_home ?? null);
    const [away, setAway] = useState<number | null>(result?.score_away ?? null);
    const [winner, setWinner] = useState<string>(result?.winner_participant_id ?? '');
    const [notes, setNotes] = useState('');
    const [showNotes, setShowNotes] = useState(false);
    const [saving, setSaving] = useState(false);
    const [cardErrors, setCardErrors] = useState<string[]>([]);
    const [scorers, setScorers] = useState<Record<string, string[]>>(() => scorersBySide(result?.scorers));
    const [switching, setSwitching] = useState(false);

    // After a save the server's copy is the truth again.
    useEffect(() => {
        setHome(result?.score_home ?? null);
        setAway(result?.score_away ?? null);
        setWinner(result?.winner_participant_id ?? '');
        setScorers(scorersBySide(result?.scorers));
        setEditing(!result);
    }, [result?.id, result?.score_home, result?.score_away, result?.winner_participant_id, result?.status]); // eslint-disable-line react-hooks/exhaustive-deps

    const teamsKnown = Boolean(match.home && match.away);
    const level = home !== null && away !== null && home === away;
    // A knockout match may be recorded with its winner only when no score was kept.
    const winnerOnly = match.knockout && home === null && away === null;
    const needsWinner = winnerOnly || (level && (match.knockout || !allowDraw));
    const autoWinner = home === null || away === null || level ? '' : home > away ? match.home?.id ?? '' : match.away?.id ?? '';
    const chosenWinner = level || winnerOnly ? (needsWinner ? winner : '') : autoWinner;

    // Scorers: one pick per point, for each side that scored. Optional, but all or nothing.
    const scoringSides = [
        { side: match.home, score: home ?? 0 },
        { side: match.away, score: away ?? 0 },
    ].filter((item): item is { side: { id: string; name: string }; score: number } => Boolean(item.side) && item.score > 0);
    const rosterOf = (participantId: string) => match.members.filter((member) => member.participant_id === participantId);
    const scorersPossible = withScorers && scoringSides.length > 0 && scoringSides.every(({ side }) => rosterOf(side.id).length > 0);
    const slotsOf = (participantId: string, score: number) => Array.from({ length: score }, (_, index) => scorers[participantId]?.[index] ?? '');
    const picked = scoringSides.flatMap(({ side, score }) => slotsOf(side.id, score).map((memberId) => ({ participant_id: side.id, squad_member_id: memberId })));
    const pickedCount = picked.filter((item) => item.squad_member_id !== '').length;
    const scorersComplete = picked.length > 0 && pickedCount === picked.length;
    const scorersBlocking = scorersPossible && pickedCount > 0 && !scorersComplete;
    const setScorer = (participantId: string, index: number, memberId: string) =>
        setScorers((current) => {
            const list = [...(current[participantId] ?? [])];
            list[index] = memberId;
            return { ...current, [participantId]: list };
        });

    const ready = teamsKnown && ((home !== null && away !== null) || winnerOnly) && (!needsWinner || chosenWinner !== '') && !scorersBlocking;

    const setLive = (live: boolean) => {
        setSwitching(true);
        setCardErrors([]);
        router.post(route('results.live', match.id), { live }, {
            preserveScroll: true,
            onError: (errors: Record<string, string>) => setCardErrors(Object.values(errors)),
            onFinish: () => setSwitching(false),
        });
    };

    const save = () => {
        if (!ready) return;
        setSaving(true);
        setCardErrors([]);
        const payload = {
            match_id: match.id,
            score_home: home,
            score_away: away,
            winner_participant_id: chosenWinner || null,
            ...(notes.trim() ? { notes: notes.trim() } : {}),
            ...(scorersPossible && scorersComplete ? { scoring_events: picked.map((item) => ({ ...item, event_type: 'goal' })) } : {}),
            return_to: 'record',
        };
        const options = {
            preserveScroll: true,
            onError: (errors: Record<string, string>) => setCardErrors(Object.values(errors)),
            onSuccess: () => {
                setNotes('');
                setShowNotes(false);
            },
            onFinish: () => setSaving(false),
        };
        if (result) router.put(route('results.update', result.id), payload, options);
        else router.post(route('results.store'), payload, options);
    };

    // A knockout side not known yet arrives as { name, name_ms }, e.g. "Winner SF1".
    const sideName = (side: Side, placeholder: SidePlaceholder) => side?.name ?? placeholderLabel(placeholder, locale) ?? t('TBD');

    return (
        <Card id={`match-${match.id}`} className={`border-border shadow-sm ${official ? 'bg-emerald-50/40' : ''}`}>
            <CardContent className="space-y-3 p-4">
                <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0 text-xs text-muted-foreground">
                        <p className="font-semibold text-foreground">{[match.code, match.category, match.group].filter(Boolean).join(' · ')}</p>
                        {match.venue && <p className="mt-0.5 flex items-center gap-1"><MapPin className="size-3" />{match.venue}</p>}
                    </div>
                    <StatusBadge match={match} t={t} />
                </div>

                {!editing && result ? (
                    <div className="space-y-3">
                        <ScoreLine name={sideName(match.home, match.home_placeholder)} score={result.score_home} winner={result.winner_participant_id !== null && result.winner_participant_id === match.home?.id} />
                        <ScoreLine name={sideName(match.away, match.away_placeholder)} score={result.score_away} winner={result.winner_participant_id !== null && result.winner_participant_id === match.away?.id} />
                        {result.scorers.length > 0 && (
                            <p className="flex items-start gap-1 text-xs text-muted-foreground"><Goal className="mt-0.5 size-3 shrink-0" />{scorerSummary(result.scorers, match.members)}</p>
                        )}
                        <div className="flex flex-wrap gap-2">
                            {result.status === 'locked' ? (
                                <span className="flex items-center gap-1 text-xs text-muted-foreground"><Lock className="size-3" />{t('Locked. Ask the technical director to unlock it.')}</span>
                            ) : official ? (
                                <Button asChild size="sm" variant="outline"><Link href={`${route('results.index')}?edit=${result.id}`}><Pencil className="mr-1 size-3" />{t('Correct')}</Link></Button>
                            ) : canRecord ? (
                                <Button size="sm" variant="outline" onClick={() => setEditing(true)}><Pencil className="mr-1 size-3" />{t('Edit')}</Button>
                            ) : null}
                        </div>
                    </div>
                ) : !teamsKnown ? (
                    <div className="space-y-1 text-sm">
                        <p className="font-medium">{sideName(match.home, match.home_placeholder)} <span className="text-muted-foreground">{t('vs')}</span> {sideName(match.away, match.away_placeholder)}</p>
                        <p className="text-xs text-muted-foreground">{t('The teams are not known yet.')}</p>
                    </div>
                ) : !canRecord ? (
                    <p className="text-sm font-medium">{sideName(match.home, match.home_placeholder)} <span className="text-muted-foreground">{t('vs')}</span> {sideName(match.away, match.away_placeholder)}</p>
                ) : (
                    <div className="space-y-3">
                        {!result && (match.status === 'in_progress' ? (
                            <div className="flex items-center justify-between gap-2 rounded-md bg-red-50 px-3 py-2">
                                <span className="flex items-center gap-2 text-sm font-semibold text-red-700"><Radio className="size-4 animate-pulse" />{t('Live on the public schedule')}</span>
                                <Button type="button" variant="ghost" size="sm" onClick={() => setLive(false)} disabled={switching}><Undo2 className="mr-1 size-3" />{t('Undo')}</Button>
                            </div>
                        ) : (
                            <Button type="button" variant="outline" className="h-11 w-full border-red-200 text-red-700 hover:bg-red-50 hover:text-red-800" onClick={() => setLive(true)} disabled={switching}>
                                <Radio className="mr-1 size-4" />{t('Start match (Live)')}
                            </Button>
                        ))}
                        <ScoreInput label={sideName(match.home, null)} value={home} onChange={setHome} max={maxScore} step={scoreStep} t={t} />
                        <ScoreInput label={sideName(match.away, null)} value={away} onChange={setAway} max={maxScore} step={scoreStep} t={t} />

                        {(level || winnerOnly) && (needsWinner ? (
                            <div role="group" aria-label={t('Winner')} className="space-y-1.5">
                                <p className="text-xs font-medium text-amber-700">{winnerOnly ? t('No score kept? Choose the winner only.') : match.knockout ? t('Level score in a knockout match: choose the winner (e.g. on penalties).') : t('Draws are not allowed in this sport.')}</p>
                                <div className="grid grid-cols-2 gap-2">
                                    {[match.home, match.away].map((side) => side && (
                                        <Button key={side.id} type="button" variant={winner === side.id ? 'default' : 'outline'} className="h-11" aria-pressed={winner === side.id} onClick={() => setWinner(side.id)}>
                                            <Trophy className="mr-1 size-4" />{side.name}
                                        </Button>
                                    ))}
                                </div>
                            </div>
                        ) : (
                            <p className="text-xs text-muted-foreground">{t('Draw')}</p>
                        ))}
                        {withScorers && scoringSides.length > 0 && (scorersPossible ? (
                            <div className="space-y-2 rounded-md border bg-muted/20 p-3">
                                <p className="flex items-center justify-between gap-2 text-xs font-medium">
                                    <span className="flex items-center gap-1"><Goal className="size-3.5" />{t('Scorers (optional)')}</span>
                                    <span className="tabular-nums text-muted-foreground">{pickedCount}/{picked.length}</span>
                                </p>
                                {scoringSides.map(({ side, score }) => (
                                    <div key={side.id} className="space-y-1.5">
                                        <p className="truncate text-xs font-semibold">{side.name}</p>
                                        {slotsOf(side.id, score).map((memberId, index) => (
                                            <select
                                                key={index}
                                                value={memberId}
                                                onChange={(e) => setScorer(side.id, index, e.target.value)}
                                                aria-label={`${t('Scorer')} ${index + 1} ${side.name}`}
                                                className="h-11 w-full rounded-md border border-input bg-background px-2 text-sm"
                                            >
                                                <option value="">{`${index + 1}. ${t('Select athlete')}`}</option>
                                                {rosterOf(side.id).map((member) => <option key={member.id} value={member.id}>{member.name}</option>)}
                                            </select>
                                        ))}
                                    </div>
                                ))}
                                {scorersBlocking && <p className="text-xs font-medium text-amber-700">{t('Pick every scorer, or leave them all blank.')}</p>}
                            </div>
                        ) : (
                            <p className="text-xs text-muted-foreground">{t('No confirmed athletes on a team roster: add scorers later in the full form.')}</p>
                        ))}

                        {!level && autoWinner && <p className="text-xs text-muted-foreground">{t('Winner')}: <span className="font-medium text-foreground">{autoWinner === match.home?.id ? match.home?.name : match.away?.name}</span></p>}

                        {showNotes ? (
                            <textarea
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                rows={2}
                                placeholder={t('Notes (e.g. walkover, protest)')}
                                aria-label={t('Notes')}
                                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                            />
                        ) : null}

                        {cardErrors.length > 0 && (
                            <ul role="alert" className="space-y-0.5 rounded-md bg-red-50 p-2 text-xs text-red-700">
                                {cardErrors.map((message) => <li key={message}>{t(message)}</li>)}
                            </ul>
                        )}

                        <Button className="h-11 w-full" onClick={save} disabled={!ready || saving}>
                            <Save className="mr-1 size-4" />{result ? t('Save changes') : t('Save result')}
                        </Button>
                        <div className="flex flex-wrap items-center gap-2">
                            {!showNotes && <Button type="button" variant="ghost" size="sm" onClick={() => setShowNotes(true)}><StickyNote className="mr-1 size-3" />{t('Add a note')}</Button>}
                            {result && <Button type="button" variant="ghost" size="sm" onClick={() => setEditing(false)}>{t('Cancel')}</Button>}
                            <Link href={`${route('results.index')}?${result ? `edit=${result.id}` : `record=${match.id}`}`} className="text-xs text-muted-foreground underline-offset-2 hover:underline">{t('Full form')}</Link>
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function ScoreInput({ label, value, onChange, max, step, t }: { label: string; value: number | null; onChange: (value: number | null) => void; max: number | null; step: number; t: (key: string) => string }) {
    // Snap to the sport's score step (1, or 0.5 for chess board points).
    const set = (next: number | null) => {
        if (next === null || Number.isNaN(next)) return onChange(null);
        const snapped = Math.round(next / step) * step;
        onChange(Math.max(0, max ? Math.min(max, snapped) : snapped));
    };

    return (
        <div className="flex items-center gap-2">
            <span className="min-w-0 flex-1 truncate text-sm font-semibold">{label}</span>
            <Button type="button" variant="outline" size="icon" className="size-11 shrink-0" onClick={() => set((value ?? 0) - step)} disabled={value === null || value <= 0} aria-label={`${t('Decrease')} ${label}`}>
                <Minus className="size-4" />
            </Button>
            <input
                type="number"
                inputMode={step < 1 ? 'decimal' : 'numeric'}
                min={0}
                max={max ?? undefined}
                step={step}
                value={value ?? ''}
                onChange={(e) => set(e.target.value === '' ? null : Number.parseFloat(e.target.value))}
                aria-label={`${t('Score')} ${label}`}
                className="h-11 w-16 shrink-0 rounded-md border border-input bg-background text-center text-lg font-bold tabular-nums [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
            />
            <Button type="button" variant="outline" size="icon" className="size-11 shrink-0" onClick={() => set(value === null ? 0 : value + step)} disabled={max !== null && value !== null && value >= max} aria-label={`${t('Increase')} ${label}`}>
                <Plus className="size-4" />
            </Button>
        </div>
    );
}

function ScoreLine({ name, score, winner }: { name: string; score: number | null; winner: boolean }) {
    return (
        <div className="flex items-center justify-between gap-3">
            <span className={`truncate text-sm ${winner ? 'font-bold' : 'font-medium'}`}>{winner && <Trophy className="mr-1 inline size-3 text-amber-500" />}{name}</span>
            <span className="text-xl font-bold tabular-nums">{score ?? '-'}</span>
        </div>
    );
}

function StatusBadge({ match, t }: { match: SheetMatch; t: (key: string) => string }) {
    const status = match.result?.status;
    if (status === 'approved' || status === 'locked') return <Badge className="shrink-0 bg-emerald-600 text-white hover:bg-emerald-600">{t('Official')}</Badge>;
    if (status) return <Badge className="shrink-0 bg-amber-100 text-amber-800 hover:bg-amber-100">{t('Awaiting approval')}</Badge>;
    if (match.status === 'in_progress') return <Badge className="shrink-0 bg-red-600 text-white hover:bg-red-600">{t('Live')}</Badge>;
    return null;
}

function scorersBySide(list: Scorer[] | undefined): Record<string, string[]> {
    const sides: Record<string, string[]> = {};
    (list ?? []).forEach((item) => {
        sides[item.participant_id] = [...(sides[item.participant_id] ?? []), item.squad_member_id];
    });
    return sides;
}

function scorerSummary(list: Scorer[], members: Member[]): string {
    const counts = new Map<string, number>();
    list.forEach((item) => counts.set(item.squad_member_id, (counts.get(item.squad_member_id) ?? 0) + 1));
    return [...counts.entries()]
        .map(([id, count]) => {
            const name = members.find((member) => member.id === id)?.name ?? '?';
            return count > 1 ? `${name} (${count})` : name;
        })
        .join(', ');
}
