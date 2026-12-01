import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { EmptyState } from '@/components/EmptyState';
import ParticipantLogo from '@/components/ParticipantLogo';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowDown,
    ArrowUp,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    ClipboardList,
    GripVertical,
    History,
    Info,
    LayoutGrid,
    Pencil,
    Swords,
    Users,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { Event, Pool, Fixture, Participant, EventParticipant, Result } from '@/types';
import { formatDateTime, useI18n } from '@/lib/i18n';
import { matchNumberLabelFromParts } from '@/lib/matchNumber';
import { formatVenueLabel } from '@/lib/venue';

interface PoolWithRelations extends Pool {
    event_participants: (EventParticipant & { participant: Participant })[];
    fixtures: (Fixture & { home_participant?: Participant; away_participant?: Participant })[];
}

interface DrawResultProps {
    event: Event & { tournament?: { name: string }; sport?: { name: string }; sport_category?: { name: string } };
    pools: PoolWithRelations[];
    canEdit: boolean;
    drawVersions: {
        id: string;
        version: number;
        action: string;
        seed?: string | null;
        created_at: string;
        actor?: { name: string } | null;
    }[];
}

const statusStyles: Record<string, { label: string; className: string }> = {
    scheduled: { label: 'Scheduled', className: 'border-border bg-muted/50 text-muted-foreground' },
    in_progress: { label: 'In Progress', className: 'border-blue-200 bg-blue-50 text-blue-700' },
    completed: { label: 'Completed', className: 'border-emerald-200 bg-emerald-50 text-emerald-700' },
    cancelled: { label: 'Cancelled', className: 'border-red-200 bg-red-50 text-red-700' },
};

const statusBadge = (status: string, t: (key: string) => string) => {
    const s = statusStyles[status] || { label: status, className: 'border-border bg-muted/50 text-muted-foreground' };
    return <Badge variant="outline" className={`border ${s.className}`}>{t(s.label)}</Badge>;
};

const participantName = (participant?: Participant, fallback = 'TBD') => {
    if (!participant) return fallback;

    const code = participant.name?.trim();

    if (code && code.length <= 12) return code;

    return participant.team_name || code || fallback;
};

const participantFullName = (participant?: Participant, fallback = '') => {
    if (!participant) return fallback;
    return participant.team_name || participant.name || fallback;
};

/** "Group A" + position 2 → "A2"; falls back to "#2" for other group names. */
const slotLabel = (poolName: string, position: number) => {
    const letter = poolName.trim().match(/(?:^|\s)([A-Za-z])$/)?.[1];
    return letter ? `${letter.toUpperCase()}${position}` : `#${position}`;
};

const ParticipantAvatar = ({ participant, variant = 'roster' }: { participant?: Participant; variant?: 'roster' | 'matchup' }) => (
    <ParticipantLogo participant={participant} size={variant === 'matchup' ? 'lg' : 'md'} alt="" />
);

const Matchup = ({ home, away, result }: { home?: Participant; away?: Participant; result?: Result | null }) => {
    const { t } = useI18n();
    const hasScore = Boolean(result && (result.score_home !== null || result.score_away !== null));
    const isWinner = (id?: string) => hasScore && Boolean(id) && result?.winner_participant_id === id;

    return (
        <div className="grid w-full grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 sm:gap-3">
            <div className="flex min-w-0 items-center justify-end gap-2 text-right">
                <span className={`truncate text-sm font-semibold ${isWinner(home?.id) ? 'font-black text-emerald-700' : 'text-foreground'}`} title={participantFullName(home)}>{participantName(home)}</span>
                <ParticipantAvatar participant={home} variant="matchup" />
            </div>
            {hasScore ? (
                <span className="rounded-lg bg-primary px-2.5 py-1 text-sm font-black tabular-nums text-primary-foreground">
                    {result.score_home ?? '-'} - {result.score_away ?? '-'}
                </span>
            ) : (
                <span className="rounded-full bg-muted px-2 py-1 text-xs font-bold uppercase tracking-wide text-muted-foreground">{t('VS')}</span>
            )}
            <div className="flex min-w-0 items-center gap-2 text-left">
                <ParticipantAvatar participant={away} variant="matchup" />
                <span className={`truncate text-sm font-semibold ${isWinner(away?.id) ? 'font-black text-emerald-700' : 'text-foreground'}`} title={participantFullName(away)}>{participantName(away)}</span>
            </div>
        </div>
    );
};

interface StatTileProps {
    icon: typeof Users;
    label: string;
    value: number;
    accent: string;
}

const StatTile = ({ icon: Icon, label, value, accent }: StatTileProps) => (
    <div className="flex min-w-0 items-center gap-3 rounded-xl border border-border bg-card px-3 py-3 shadow-sm sm:px-4">
        <span className={`flex size-9 items-center justify-center rounded-lg ${accent}`}>
            <Icon className="size-5" />
        </span>
        <div className="min-w-0">
            <p className="text-xl font-bold leading-none">{value}</p>
            <p className="mt-1 truncate text-xs text-muted-foreground">{label}</p>
        </div>
    </div>
);

export default function DrawResult({ event, pools: initialPools, canEdit, drawVersions }: DrawResultProps) {
    const { t, locale } = useI18n();
    const [editing, setEditing] = useState(false);
    const [pools, setPools] = useState(initialPools);
    const [pendingMoves, setPendingMoves] = useState<Record<string, string>>({});
    const [isSaving, setIsSaving] = useState(false);
    const [savingOrderCount, setSavingOrderCount] = useState(0);
    const [dragging, setDragging] = useState<{ poolId: string; index: number } | null>(null);
    const [dragOver, setDragOver] = useState<{ poolId: string; index: number } | null>(null);
    const [reorderingFixtures, setReorderingFixtures] = useState(false);
    const [fixtureOrder, setFixtureOrder] = useState<string[] | null>(null);
    const [draggedFixtureId, setDraggedFixtureId] = useState<string | null>(null);
    const [restoreVersion, setRestoreVersion] = useState<DrawResultProps['drawVersions'][number] | null>(null);
    // Unsaved group order per pool (participant IDs). Rapid ↑/↓ clicks are
    // batched into one request per pool after a short pause, so reordering
    // a whole group costs a single request instead of one per click.
    const pendingOrders = useRef<Record<string, string[]>>({});
    const saveTimers = useRef<Record<string, ReturnType<typeof setTimeout>>>({});
    const latestPools = useRef(initialPools);
    latestPools.current = initialPools;

    useEffect(() => {
        // Keep local, not-yet-confirmed orders when props reload (e.g. another
        // pool finished saving), otherwise rows would jump back mid-edit.
        setPools(initialPools.map(pool => {
            const order = pendingOrders.current[pool.id];
            if (!order) return pool;
            const byId = new Map(pool.event_participants.map(item => [item.id, item]));
            const ordered = order.map(id => byId.get(id)).filter((item): item is (typeof pool.event_participants)[number] => item !== undefined);
            return ordered.length === pool.event_participants.length ? { ...pool, event_participants: ordered } : pool;
        }));
    }, [initialPools]);

    const allParticipants = pools.flatMap(p =>
        p.event_participants.map(ep => ({ ...ep, currentPoolId: p.id }))
    );

    const totalParticipants = allParticipants.length;
    const allFixtures = pools
        .flatMap(pool => pool.fixtures.map(fixture => ({ ...fixture, poolName: pool.name })))
        .sort((first, second) => first.match_number - second.match_number);
    const fixtureById = new Map(allFixtures.map(fixture => [fixture.id, fixture]));
    const displayedFixtures = fixtureOrder
        ? fixtureOrder.map(id => fixtureById.get(id)).filter((fixture): fixture is (typeof allFixtures)[number] => fixture !== undefined)
        : allFixtures;
    const fixtureOrderChanged = Boolean(fixtureOrder && fixtureOrder.some((id, index) => id !== allFixtures[index]?.id));
    const totalFixtures = pools.reduce((sum, p) => sum + p.fixtures.length, 0);
    const completedFixtures = pools.reduce(
        (sum, p) => sum + p.fixtures.filter(f => f.status === 'completed').length,
        0
    );
    const completion = totalFixtures > 0 ? Math.round((completedFixtures / totalFixtures) * 100) : 0;
    // The server rejects reordering once any match has started; hide the control too.
    const fixturesStarted = allFixtures.some(fixture => fixture.status === 'in_progress' || fixture.status === 'completed');
    const canReorderFixtures = canEdit && !fixturesStarted;

    const moveFixtureInSchedule = (fixtureId: string, targetIndex: number) => {
        const current = fixtureOrder ?? displayedFixtures.map(fixture => fixture.id);
        const fromIndex = current.indexOf(fixtureId);
        if (fromIndex < 0 || targetIndex < 0 || targetIndex >= current.length || fromIndex === targetIndex) return;
        const reordered = [...current];
        const [moved] = reordered.splice(fromIndex, 1);
        reordered.splice(targetIndex, 0, moved);
        setFixtureOrder(reordered);
    };

    const startFixtureReorder = () => {
        setFixtureOrder(allFixtures.map(fixture => fixture.id));
        setReorderingFixtures(true);
    };

    const cancelFixtureReorder = () => {
        setFixtureOrder(null);
        setReorderingFixtures(false);
        setDraggedFixtureId(null);
    };

    const saveFixtureReorder = () => {
        if (!fixtureOrder) return;
        router.post(route('events.draw.reorder-fixtures', event.slug), { ordered_ids: fixtureOrder }, {
            preserveScroll: true,
            onSuccess: () => {
                setFixtureOrder(null);
                setReorderingFixtures(false);
                setDraggedFixtureId(null);
            },
        });
    };

    const handlePoolChange = (epId: string, targetPoolId: string) => {
        setPendingMoves(prev => ({ ...prev, [epId]: targetPoolId }));
    };

    const handleReorder = (poolId: string, fromIndex: number, toIndex: number) => {
        const pool = pools.find(item => item.id === poolId);
        if (!pool || fromIndex === toIndex || toIndex < 0 || toIndex >= pool.event_participants.length) return;

        const reordered = [...pool.event_participants];
        const [moved] = reordered.splice(fromIndex, 1);
        reordered.splice(toIndex, 0, moved);

        // Optimistic update; saved after a short pause (see flushOrder).
        setPools(prev => prev.map(item => (item.id === poolId ? { ...item, event_participants: reordered } : item)));
        const isNewBatch = pendingOrders.current[poolId] === undefined;
        pendingOrders.current[poolId] = reordered.map(item => item.id);
        if (isNewBatch) setSavingOrderCount(count => count + 1);
        clearTimeout(saveTimers.current[poolId]);
        saveTimers.current[poolId] = setTimeout(() => flushOrder(poolId), 700);
    };

    const flushOrder = (poolId: string) => {
        delete saveTimers.current[poolId];
        const orderedIds = pendingOrders.current[poolId];
        if (!orderedIds) return;

        let responsePools: PoolWithRelations[] | null = null;
        router.post(route('events.draw.reorder-pool', event.slug), {
            pool_id: poolId,
            ordered_ids: orderedIds,
        }, {
            async: true,
            preserveScroll: true,
            onSuccess: (page) => {
                responsePools = (page.props as unknown as DrawResultProps).pools ?? null;
            },
            onFinish: () => {
                // A newer click during the request keeps its own pending batch.
                if (pendingOrders.current[poolId] !== orderedIds) return;
                delete pendingOrders.current[poolId];
                setSavingOrderCount(count => Math.max(0, count - 1));
                // Show the server's order for this pool: identical on success,
                // and reverts the optimistic order if the save was rejected.
                const serverPool = (responsePools ?? latestPools.current).find(item => item.id === poolId);
                if (serverPool) setPools(prev => prev.map(item => (item.id === poolId ? serverPool : item)));
            },
        });
    };

    // Save any batched order immediately if the admin leaves the page.
    useEffect(() => () => {
        Object.keys(saveTimers.current).forEach(poolId => {
            clearTimeout(saveTimers.current[poolId]);
            flushOrder(poolId);
        });
    }, []);

    const handleSave = () => {
        const entries = Object.entries(pendingMoves);
        if (entries.length === 0) {
            setEditing(false);
            return;
        }

        let i = 0;
        setIsSaving(true);
        const processNext = () => {
            if (i >= entries.length) {
                setEditing(false);
                setPendingMoves({});
                setIsSaving(false);
                router.reload({ only: ['pools', 'flash'] });
                return;
            }
            const [epId, targetPoolId] = entries[i];
            i++;
            router.post(route('events.draw.move-participant', event.slug), {
                event_participant_id: epId,
                target_pool_id: targetPoolId,
            }, {
                preserveScroll: true,
                onFinish: () => processNext(),
            });
        };
        processNext();
    };

    const handleCancel = () => {
        if (isSaving) return;
        setPendingMoves({});
        setEditing(false);
        setPools(initialPools);
    };

    const handleGenerateFixtures = () => {
        router.post(route('events.generate-fixtures', event.slug), {}, { preserveScroll: true });
    };

    const handleAutoAssign = () => {
        router.post(route('events.draw', event.slug), { format: event.format || 'group_knockout' }, { preserveScroll: true });
    };

    const showGenerateFixtures = pools.length > 0 && totalFixtures === 0;
    const currentStep = pools.length === 0 ? 1 : totalFixtures === 0 ? 2 : 3;
    const pendingChangeCount = Object.keys(pendingMoves).length;
    const canReorder = canEdit && !editing && pools.length > 0 && totalFixtures === 0;

    const workflowSteps = [
        { number: 1, label: t('Group draw'), description: t('Assign participants') },
        { number: 2, label: t('Fixtures'), description: t('Create match schedule') },
        { number: 3, label: t('Competition'), description: t('Track match progress') },
    ];

    return (
        <AuthenticatedLayout
            header={
                <div className="flex min-w-0 flex-wrap items-center gap-2 sm:gap-4">
                    <Link href={route('events.index')}>
                        <Button variant="ghost" size="sm" className="px-2 sm:px-3">
                            <ArrowLeft className="mr-1 size-4" />
                            {t('Back')}
                        </Button>
                    </Link>
                    <h2 className="min-w-0 flex-1 truncate text-lg font-semibold leading-tight sm:text-xl">{t('Draw Result')}</h2>
                    <div className="order-3 flex w-full items-center justify-end gap-2 sm:order-none sm:ml-auto sm:w-auto">
                        {editing ? (
                            <>
                                <Button variant="outline" size="sm" onClick={handleCancel} disabled={isSaving}>
                                    <X className="mr-1 size-4" /> {t('Cancel')}
                                </Button>
                                <Button size="sm" onClick={handleSave} disabled={pendingChangeCount === 0 || isSaving}>
                                    <Check className="mr-1 size-4" /> {isSaving ? t('Saving...') : `${t('Save Changes')} (${pendingChangeCount})`}
                                </Button>
                            </>
                        ) : (
                            <>
                                {canEdit && pools.length > 0 && totalFixtures === 0 && (
                                    <Button variant="outline" size="sm" onClick={() => setEditing(true)}>
                                        <Pencil className="mr-1 size-4" /> {t('Manual Assign')}
                                    </Button>
                                )}
                                {canEdit && pools.length === 0 && (
                                    <Button size="sm" onClick={handleAutoAssign}>
                                        <Users className="mr-1 size-4" /> {t('Auto Assign Groups')}
                                    </Button>
                                )}
                                {showGenerateFixtures && (
                                    <Button size="sm" onClick={handleGenerateFixtures} disabled={!canEdit || savingOrderCount > 0}
                                        title={!canEdit ? t('Fixtures cannot be changed after a match has started.') : t('Create fixtures for all pools')}>
                                        <Swords className="mr-1 size-4" /> {t('Create Fixtures')}
                                    </Button>
                                )}
                            </>
                        )}
                    </div>
                </div>
            }
        >
            <Head title={`${t('Draw Result')} · ${event.name}`} />

            <div className="space-y-5 sm:space-y-6">
                <Card className="overflow-hidden border-border shadow-sm">
                    <div className="h-1.5 bg-gradient-to-r from-emerald-500 via-emerald-400 to-teal-400" />
                    <CardHeader className="p-4 sm:p-6">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <div className="mb-2 flex flex-wrap items-center gap-2">
                                    <Badge variant="secondary">{event.sport?.name ?? t('Sport')}</Badge>
                                    {event.sport_category && <Badge variant="outline">{event.sport_category.name}</Badge>}
                                    {event.tournament && <Badge variant="outline">{event.tournament.name}</Badge>}
                                    {event.format && <Badge variant="outline">{event.format.replace(/_/g, ' ')}</Badge>}
                                </div>
                                <CardTitle className="text-xl sm:text-2xl">{event.name}</CardTitle>
                                <CardDescription className="mt-1">
                                    {pools.length} {t('Pools')} · {totalParticipants} {t('Participants')} · {totalFixtures} {t('Fixtures')}
                                </CardDescription>
                            </div>
                            <div className="w-full rounded-xl bg-muted/50 p-3 sm:max-w-xs">
                                <div className="mb-1.5 flex items-center justify-between text-xs text-muted-foreground">
                                    <span className="flex items-center gap-1"><CheckCircle2 className="size-3.5 text-emerald-500" /> {t('Completion')}</span>
                                    <span className="font-semibold text-foreground">{completion}%</span>
                                </div>
                                <div className="h-2 overflow-hidden rounded-full bg-muted">
                                    <div className="h-full rounded-full bg-emerald-500 transition-all" style={{ width: `${completion}%` }} />
                                </div>
                                <p className="mt-1.5 text-xs text-muted-foreground">
                                    {completedFixtures} {t('of')} {totalFixtures} {t('fixtures completed')}
                                </p>
                            </div>
                        </div>
                        <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <StatTile icon={LayoutGrid} label={t('Pools')} value={pools.length} accent="bg-violet-50 text-violet-600" />
                            <StatTile icon={Users} label={t('Participants')} value={totalParticipants} accent="bg-sky-50 text-sky-600" />
                            <StatTile icon={Swords} label={t('Fixtures')} value={totalFixtures} accent="bg-emerald-50 text-emerald-600" />
                            <StatTile icon={CheckCircle2} label={t('Completed')} value={completedFixtures} accent="bg-amber-50 text-amber-600" />
                        </div>
                    </CardHeader>
                </Card>

                <section aria-labelledby="draw-workflow-title" className="rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5">
                    <div className="mb-4 flex flex-wrap items-end justify-between gap-2">
                        <div>
                            <h3 id="draw-workflow-title" className="font-semibold text-foreground">{t('Competition setup')}</h3>
                            <p className="text-sm text-muted-foreground">{t('Follow these steps to prepare and monitor the event.')}</p>
                        </div>
                        <Badge variant="secondary">{t('Step')} {currentStep} {t('of')} 3</Badge>
                    </div>
                    <ol className="grid gap-2 sm:grid-cols-3">
                        {workflowSteps.map((step) => {
                            const complete = step.number < currentStep;
                            const active = step.number === currentStep;

                            return (
                                <li
                                    key={step.number}
                                    aria-current={active ? 'step' : undefined}
                                    className={`flex items-center gap-3 rounded-lg border p-3 ${
                                        active
                                            ? 'border-emerald-300 bg-emerald-50'
                                            : complete
                                                ? 'border-border bg-muted/50'
                                                : 'border-border bg-card'
                                    }`}
                                >
                                    <span className={`flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-bold ${
                                        complete
                                            ? 'bg-emerald-600 text-primary-foreground'
                                            : active
                                                ? 'bg-emerald-100 text-emerald-800 ring-1 ring-emerald-300'
                                                : 'bg-muted text-muted-foreground'
                                    }`}>
                                        {complete ? <Check className="size-4" /> : step.number}
                                    </span>
                                    <div className="min-w-0">
                                        <p className={`text-sm font-semibold ${active ? 'text-emerald-900' : 'text-foreground'}`}>{step.label}</p>
                                        <p className="truncate text-xs text-muted-foreground">{step.description}</p>
                                    </div>
                                </li>
                            );
                        })}
                    </ol>
                </section>

                {editing && (
                    <div className="flex items-center gap-2 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                        <Info className="size-4 shrink-0" />
                        {t('Manual mode: choose a new group for each participant, then save the group assignment.')}{' '}
                        {totalFixtures === 0
                            ? t('Fixtures will be generated after you click Create Fixtures.')
                            : t('Reset the draw before changing groups after fixtures exist.')}
                    </div>
                )}

                {showGenerateFixtures && (
                    <div className="flex items-start gap-2 rounded-md border border-sky-200 bg-sky-50 p-3 text-sm text-sky-800">
                        <Info className="mt-0.5 size-4 shrink-0" />
                        <div>
                            <p>{t('Groups are ready but fixtures have not been generated yet...')}</p>
                            {canReorder && (
                                <p className="mt-1">{t('Drag teams (or use the arrows) to set the order within each group: the first team is position 1 (A1), the second is A2, and so on. The order is saved immediately and decides the fixture pairings.')}</p>
                            )}
                            <p className="mt-1 font-semibold" aria-live="polite">{savingOrderCount > 0 ? t('Saving group order...') : ''}</p>
                        </div>
                    </div>
                )}

                {pools.length === 0 && (
                    <EmptyState
                        icon={ClipboardList}
                        title={t('No draw has been performed yet')}
                        description={t('Run a draw from the Events page to create groups...')}
                    />
                )}

                <div className="grid gap-5 xl:grid-cols-2">
                    {pools.map((pool, index) => {
                        const poolCompleted = pool.fixtures.filter(f => f.status === 'completed').length;
                        const poolProgress = pool.fixtures.length > 0 ? Math.round((poolCompleted / pool.fixtures.length) * 100) : 0;

                        return (
                            <Card key={pool.id} className="flex min-w-0 flex-col overflow-hidden border-border shadow-sm">
                                <CardHeader className="border-b border-border bg-muted/40 p-4 sm:p-6">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div className="flex items-center gap-2.5">
                                            <span className="flex size-8 items-center justify-center rounded-lg bg-primary text-sm font-bold text-primary-foreground">
                                                {String(index + 1).padStart(2, '0')}
                                            </span>
                                            <div>
                                                <CardTitle className="flex items-center gap-2 text-lg leading-tight">
                                                    <Users className="size-4 text-muted-foreground" />
                                                    {pool.name}
                                                </CardTitle>
                                                 <CardDescription>
                                                    {pool.event_participants.length} {t('Participants')} · {pool.fixtures.length} {t('Fixtures')}
                                                </CardDescription>
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <span className="text-sm font-bold text-foreground">{poolCompleted}/{pool.fixtures.length}</span>
                                            <div className="h-1.5 w-16 overflow-hidden rounded-full bg-muted">
                                                <div className={`h-full rounded-full transition-all ${poolProgress === 100 ? 'bg-emerald-500' : 'bg-sky-500'}`} style={{ width: `${poolProgress}%` }} />
                                            </div>
                                        </div>
                                    </div>
                                </CardHeader>
                                <CardContent className="flex-1 space-y-5 p-4 sm:p-6">
                                    {pool.event_participants.length > 0 && (
                                        <div>
                                            <h4 className="mb-2 flex items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                <Users className="size-3" />
                                                {t('Participants')}
                                            </h4>
                                            <div className="space-y-1.5">
                                                {pool.event_participants.map((ep, participantIndex) => {
                                                    const pendingTarget = pendingMoves[ep.id];
                                                    const willMove = pendingTarget !== undefined;
                                                    const shortName = participantName(ep.participant);
                                                    const fullName = participantFullName(ep.participant);
                                                    // List order = fixture order (server sorts by position).
                                                    const slot = slotLabel(pool.name, participantIndex + 1);
                                                    const isDragged = dragging?.poolId === pool.id && dragging.index === participantIndex;
                                                    const isDropTarget = dragOver?.poolId === pool.id && dragOver.index === participantIndex && !isDragged;
                                                    const lastIndex = pool.event_participants.length - 1;

                                                    return (
                                                        <div
                                                            key={ep.id}
                                                            draggable={canReorder}
                                                            onDragStart={(dragEvent) => {
                                                                dragEvent.dataTransfer.effectAllowed = 'move';
                                                                setDragging({ poolId: pool.id, index: participantIndex });
                                                            }}
                                                            onDragOver={(dragEvent) => {
                                                                if (dragging?.poolId !== pool.id) return;
                                                                dragEvent.preventDefault();
                                                                setDragOver({ poolId: pool.id, index: participantIndex });
                                                            }}
                                                            onDrop={(dragEvent) => {
                                                                dragEvent.preventDefault();
                                                                if (dragging?.poolId === pool.id) handleReorder(pool.id, dragging.index, participantIndex);
                                                                setDragging(null);
                                                                setDragOver(null);
                                                            }}
                                                            onDragEnd={() => {
                                                                setDragging(null);
                                                                setDragOver(null);
                                                            }}
                                                            className={`flex flex-wrap items-center gap-3 rounded-lg border px-3 py-2 transition-colors sm:flex-nowrap ${
                                                                willMove ? 'border-amber-300 bg-amber-50' : isDropTarget ? 'border-sky-400 bg-sky-50' : 'border-border bg-card'
                                                            } ${isDragged ? 'opacity-50' : ''} ${canReorder ? 'cursor-grab active:cursor-grabbing' : ''}`}
                                                        >
                                                            {canReorder && (
                                                                <GripVertical className="size-4 shrink-0 text-muted-foreground" aria-label={t('Drag to reorder')} />
                                                            )}
                                                            <Badge variant="secondary" className="w-9 shrink-0 justify-center text-xs font-bold tabular-nums">{slot}</Badge>
                                                            <ParticipantAvatar participant={ep.participant} />
                                                            <div className="min-w-0 flex-1">
                                                                <p className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                                                    {shortName}
                                                                    {fullName !== shortName && (
                                                                        <span className="truncate text-xs font-normal text-muted-foreground" title={fullName}>
                                                                            {fullName}
                                                                        </span>
                                                                    )}
                                                                </p>
                                                             </div>
                                                            {canReorder && (
                                                                <div className="flex shrink-0 gap-1">
                                                                    <Button type="button" variant="ghost" size="icon" className="size-8"
                                                                        disabled={participantIndex === 0}
                                                                        aria-label={`${t('Move up')}: ${shortName}`}
                                                                        onClick={() => handleReorder(pool.id, participantIndex, participantIndex - 1)}>
                                                                        <ChevronUp className="size-4" />
                                                                    </Button>
                                                                    <Button type="button" variant="ghost" size="icon" className="size-8"
                                                                        disabled={participantIndex === lastIndex}
                                                                        aria-label={`${t('Move down')}: ${shortName}`}
                                                                        onClick={() => handleReorder(pool.id, participantIndex, participantIndex + 1)}>
                                                                        <ChevronDown className="size-4" />
                                                                    </Button>
                                                                </div>
                                                            )}
                                                            {editing && (<div className="flex w-full shrink-0 gap-2 pl-11 sm:w-auto sm:pl-0">
                                                                <Select
                                                                    value={pendingTarget ?? pool.id}
                                                                    onValueChange={(value) => handlePoolChange(ep.id, value)}
                                                                >
                                                                    <SelectTrigger className="w-full text-xs sm:w-44">
                                                                        <SelectValue />
                                                                    </SelectTrigger>
                                                                    <SelectContent>
                                                                        {pools.map((p) => (
                                                                            <SelectItem key={p.id} value={p.id}>
                                                                                {p.name}{p.id === pool.id ? ` (${t('(current)')})` : ''}
                                                                            </SelectItem>
                                                                        ))}
                                                                    </SelectContent>
                                                                </Select>
                                                            </div>)}
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    )}

                                    {pool.event_participants.length === 0 && pool.fixtures.length === 0 && (
                                        <p className="py-6 text-center text-sm text-muted-foreground">{t('Empty pool')}</p>
                                    )}
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>

                {allFixtures.length > 0 && (
                    <section aria-labelledby="full-schedule-title">
                        <div className="mb-3 flex flex-wrap items-end justify-between gap-2">
                            <div>
                                <h3 id="full-schedule-title" className="text-lg font-semibold text-foreground">{t('Full match schedule')}</h3>
                                <p className="text-sm text-muted-foreground">{t(reorderingFixtures ? 'Drag matches or use arrows to set the official order.' : 'All groups in official match order for shared venue scheduling.')}</p>
                            </div>
                            <div className="flex items-center gap-2">
                                <Badge variant="outline">{allFixtures.length} {t('Fixtures')}</Badge>
                                {canReorderFixtures && !reorderingFixtures && <Button type="button" variant="outline" size="sm" onClick={startFixtureReorder}><GripVertical className="mr-1 size-4" />{t('Reorder matches')}</Button>}
                                {reorderingFixtures && <>
                                    <Button type="button" variant="outline" size="sm" onClick={cancelFixtureReorder}>{t('Cancel')}</Button>
                                    <Button type="button" size="sm" onClick={saveFixtureReorder} disabled={!fixtureOrderChanged || !canReorderFixtures}><Check className="mr-1 size-4" />{t('Save order')}</Button>
                                </>}
                                {canEdit && <Link href={route('matches.index', { event: event.slug })} className="inline-flex h-9 items-center rounded-md border border-input bg-background px-3 text-sm font-medium shadow-sm hover:bg-accent hover:text-accent-foreground">{t('Edit Schedule')}</Link>}
                            </div>
                        </div>
                        <Card className="overflow-hidden border-border shadow-sm">
                            <div className="divide-y divide-border">
                                {displayedFixtures.map((fixture, index) => (
                                    <article
                                        key={fixture.id}
                                        draggable={reorderingFixtures}
                                        onDragStart={(dragEvent) => {
                                            if (!reorderingFixtures) return;
                                            dragEvent.dataTransfer.effectAllowed = 'move';
                                            dragEvent.dataTransfer.setData('text/plain', fixture.id);
                                            setDraggedFixtureId(fixture.id);
                                        }}
                                        onDragOver={(dragEvent) => {
                                            if (reorderingFixtures) dragEvent.preventDefault();
                                        }}
                                        onDrop={(dragEvent) => {
                                            if (!reorderingFixtures) return;
                                            dragEvent.preventDefault();
                                            const draggedId = dragEvent.dataTransfer.getData('text/plain') || draggedFixtureId;
                                            if (draggedId) moveFixtureInSchedule(draggedId, index);
                                            setDraggedFixtureId(null);
                                        }}
                                        onDragEnd={() => setDraggedFixtureId(null)}
                                        className={`grid gap-3 p-4 transition-colors hover:bg-muted/40 lg:grid-cols-[9rem_minmax(18rem,1fr)_12rem] lg:items-center lg:px-5 ${reorderingFixtures ? 'cursor-grab' : ''} ${draggedFixtureId === fixture.id ? 'opacity-50' : ''}`}
                                    >
                                        <div className="flex items-center justify-between gap-3 lg:block">
                                            <div className="flex items-center gap-2">
                                                {reorderingFixtures && <div className="flex flex-col">
                                                    <Button type="button" variant="ghost" size="icon-sm" aria-label={`${t('Move up')} ${fixture.match_code || fixture.match_number}`} onClick={() => moveFixtureInSchedule(fixture.id, index - 1)} disabled={index === 0}><ArrowUp className="size-3.5" /></Button>
                                                    <Button type="button" variant="ghost" size="icon-sm" aria-label={`${t('Move down')} ${fixture.match_code || fixture.match_number}`} onClick={() => moveFixtureInSchedule(fixture.id, index + 1)} disabled={index === displayedFixtures.length - 1}><ArrowDown className="size-3.5" /></Button>
                                                </div>}
                                                {reorderingFixtures && <GripVertical className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />}
                                                <span className="flex size-8 items-center justify-center rounded-lg bg-primary text-xs font-bold text-primary-foreground">
                                                    {fixture.match_code || matchNumberLabelFromParts(reorderingFixtures ? index + 1 : fixture.match_number, event.sport?.name, event.sport_category?.name, event.name)}
                                                </span>
                                                <div>
                                                    <p className="text-sm font-semibold text-foreground">{fixture.poolName}</p>
                                                    <p className="text-xs text-muted-foreground">{t('Round')} {fixture.round ?? '-'}</p>
                                                    <p className="text-xs text-muted-foreground">{t('Order #')} {reorderingFixtures ? index + 1 : fixture.match_number}</p>
                                                </div>
                                            </div>
                                            <div className="lg:hidden">{statusBadge(fixture.status, t)}</div>
                                        </div>

                                        <div className="rounded-xl border border-border bg-card px-2 py-3 sm:px-4">
                                            <Matchup home={fixture.home_participant} away={fixture.away_participant} result={fixture.result} />
                                        </div>

                                        <div className="flex items-center justify-between gap-3 text-xs text-muted-foreground lg:block lg:text-right">
                                            <div className="hidden lg:mb-1 lg:block">{statusBadge(fixture.status, t)}</div>
                                            <p>{fixture.scheduled_at ? formatDateTime(fixture.scheduled_at, locale) : t('Time TBD')}</p>
                                            <p className="mt-0.5 font-medium text-muted-foreground">{formatVenueLabel(fixture.venue, fixture.venue_unit) || t('Venue TBD')}</p>
                                        </div>
                                    </article>
                                ))}
                            </div>
                        </Card>
                    </section>
                )}

                <Card className="border-border shadow-sm">
                    <details>
                        <summary className="flex cursor-pointer list-none items-center justify-between gap-3 p-4 sm:p-6">
                            <span className="flex min-w-0 items-center gap-3">
                                <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                                    <History className="size-4" />
                                </span>
                                <span className="min-w-0">
                                    <span className="block text-sm font-semibold sm:text-base">{t('Draw history')}</span>
                                    <span className="block truncate text-xs text-muted-foreground sm:text-sm">{drawVersions.length} {t('saved versions')}</span>
                                </span>
                            </span>
                            <Badge variant="outline">{t('View history')}</Badge>
                        </summary>
                        <CardContent className="border-t border-border pt-4 sm:pt-6">
                            <p className="mb-4 text-sm text-muted-foreground">{t('Versioned allocation and fixture snapshots for audit and rollback.')}</p>
                        {drawVersions.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('No draw versions recorded yet.')}</p>
                        ) : (
                            <div className="space-y-2">
                                {drawVersions.map((version) => (
                                    <div key={version.id} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3">
                                        <div>
                                            <p className="text-sm font-medium">{t('Version')} {version.version} · {version.action.replace(/_/g, ' ')}</p>
                                            <p className="text-xs text-muted-foreground">
                                                {new Date(version.created_at).toLocaleString()} · {version.actor?.name ?? t('System')}
                                                {version.seed ? ` · ${t('Seed')} ${version.seed}` : ''}
                                            </p>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={!canEdit}
                                            onClick={() => setRestoreVersion(version)}
                                        >
                                            {t('Restore')}
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        )}
                        </CardContent>
                    </details>
                </Card>

                    <Dialog open={restoreVersion !== null} onOpenChange={(open) => !open && setRestoreVersion(null)}>
                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>{t('Restore version')} {restoreVersion?.version}?</DialogTitle>
                                <DialogDescription>
                                    The current draw will be preserved as a new snapshot before this version is restored.
                                </DialogDescription>
                            </DialogHeader>
                            <DialogFooter>
                                <DialogClose asChild><Button variant="outline">{t('Cancel')}</Button></DialogClose>
                                <Button
                                    onClick={() => restoreVersion && router.post(
                                        route('events.draw.rollback', [event.slug, restoreVersion.id]),
                                        {},
                                        { onSuccess: () => setRestoreVersion(null) },
                                    )}
                                >
                                    {t('Restore version')}
                                </Button>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>
            </div>
        </AuthenticatedLayout>
    );
}
