import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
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

import Pagination from '@/components/Pagination';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { EmptyState } from '@/components/EmptyState';
import { PageHeader } from '@/components/PageHeader';
import SafeImage from '@/components/SafeImage';
import { SportIcon } from '@/lib/sportIcons';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, Ban, CalendarDays, Check, CheckCircle2, ChevronDown, CircleDashed, CircleX, Clock, ClipboardList, Download, FileText, Filter, Inbox, LayoutGrid, List, LogOut, Pencil, Phone, Plus, RotateCcw, Search, SearchX, Trash2, Upload, UserPlus, Users, X, XCircle } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Fragment, useEffect, useMemo, useRef, useState } from 'react';
import type { ChangeEvent, FormEvent, ReactNode } from 'react';
import { useI18n } from '@/lib/i18n';
import { displayName } from '@/lib/displayName';
import { formatPersonName } from '@/lib/formatPersonName';
import axios from 'axios';
import type {
    Event as EventType,
    EventParticipant as EventParticipantType,
    Participant,
    Paginated,
    SquadMember,
} from '@/types';

interface TransferStatus {
    id: string;
    type: string;
    status: 'pending' | 'running' | 'completed' | 'completed_with_errors' | 'failed';
    progress: number;
    processed: number;
    total: number | null;
    failure_report: string[];
    download_url: string | null;
}

interface ParticipantWithEvents extends Participant {
    event_participants?: (EventParticipantType & {
        event?: EventType & { sport?: { name: string; icon?: string | null }; sport_category?: { name: string }; tournament?: { name: string } };
    })[];
}

interface ScheduleConflict {
    fixture_a_id: string;
    fixture_b_id: string;
    event_a: string | null;
    event_b: string | null;
    date: string;
    venue: string;
    time_a: string;
    time_b: string;
}

interface EventParticipantsIndexProps {
    participants: Paginated<ParticipantWithEvents> | ParticipantWithEvents[];
    events: (EventType & { sport?: { name: string; icon?: string | null }; sport_category?: { name: string }; tournament?: { name: string } })[];
    faculties?: ParticipantWithEvents[];
    isFacultyRepresentative?: boolean;
    statusCounts?: Record<string, number>;
    conflicts?: Record<string, ScheduleConflict[]>;
    eventRegistrationDeadline?: string | null;
    eventRegistrationStartDate?: string | null;
    squadRegistrationStartDate?: string | null;
    squadRegistrationDeadline?: string | null;
}

const squadRoleConfig: Record<string, { label: string; class: string }> = {
    athlete_male: { label: 'Male Athlete', class: 'bg-blue-100 text-blue-700' },
    athlete_female: { label: 'Female Athlete', class: 'bg-pink-100 text-pink-700' },
    assistant_manager: { label: 'Asst. Manager', class: 'bg-orange-100 text-orange-700' },
    manager: { label: 'Manager', class: 'bg-purple-100 text-purple-700' },
    coach: { label: 'Coach', class: 'bg-amber-100 text-amber-700' },
    physio: { label: 'Physio', class: 'bg-teal-100 text-teal-700' },
};

const statusConfig: Record<string, { label: string; class: string; variant: 'default' | 'secondary' | 'destructive' | 'outline' }> = {
    pending: { label: 'Pending', class: 'bg-amber-100 text-amber-700 border-amber-200', variant: 'outline' },
    confirmed: { label: 'Confirmed', class: 'bg-emerald-100 text-emerald-700 border-emerald-200', variant: 'default' },
    withdrawn: { label: 'Withdrawn', class: 'bg-gray-100 text-gray-500 border-gray-200', variant: 'secondary' },
    disqualified: { label: 'Disqualified', class: 'bg-red-100 text-red-700 border-red-200', variant: 'destructive' },
    rejected: { label: 'Rejected', class: 'bg-rose-100 text-rose-700 border-rose-200', variant: 'destructive' },
};

const statusDot: Record<string, string> = {
    pending: 'bg-amber-500',
    confirmed: 'bg-emerald-500',
    withdrawn: 'bg-gray-400',
    disqualified: 'bg-red-500',
    rejected: 'bg-rose-500',
};

const statIcon: Record<string, { icon: LucideIcon; tint: string; iconClass: string }> = {
    '': { icon: ClipboardList, tint: 'bg-primary/10', iconClass: 'text-primary' },
    pending: { icon: Clock, tint: 'bg-amber-100', iconClass: 'text-amber-600' },
    confirmed: { icon: CheckCircle2, tint: 'bg-emerald-100', iconClass: 'text-emerald-600' },
    rejected: { icon: XCircle, tint: 'bg-rose-100', iconClass: 'text-rose-600' },
    withdrawn: { icon: CircleDashed, tint: 'bg-gray-100', iconClass: 'text-gray-500' },
    disqualified: { icon: Ban, tint: 'bg-red-100', iconClass: 'text-red-600' },
};

function initialsOf(name = ''): string {
    return name.split(' ').filter(Boolean).slice(0, 2).map((p) => p[0]?.toUpperCase()).join('');
}

function facultyName(participant: Pick<Participant, 'name' | 'name_ms'>, locale: string): string {
    return locale === 'ms'
        ? displayName(participant.name_ms, locale) || displayName(participant.name, locale)
        : displayName(participant.name, locale);
}

function FacultyMark({ participant, locale }: { participant: Participant; locale: string }) {
    const name = facultyName(participant, locale);

    return (
        <span className="flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-full bg-primary/10 text-xs font-semibold text-primary">
            <SafeImage
                src={participant.logo_url ?? undefined}
                alt=""
                className="size-full object-contain p-1"
                fallback={initialsOf(name)}
            />
        </span>
    );
}

function SportMark({ sport, size = 'md' }: { sport?: { name?: string; icon?: string | null }; size?: 'sm' | 'md' }) {
    return (
        <span className={`flex shrink-0 items-center justify-center rounded-xl bg-primary/10 ${size === 'sm' ? 'size-9' : 'size-11'}`}>
            <SafeImage
                src={sport?.icon ?? undefined}
                alt=""
                className={size === 'sm' ? 'size-6 object-contain' : 'size-7 object-contain'}
                fallback={<SportIcon name={sport?.name ?? ''} className={size === 'sm' ? 'size-5' : 'size-6'} />}
            />
        </span>
    );
}

const sportColors: Record<string, string> = {
    badminton: 'border-l-emerald-400', 'bola sepak': 'border-l-sky-400',
    'bola keranjang': 'border-l-orange-400', 'bola tampar': 'border-l-blue-400',
    hoki: 'border-l-amber-400', ragbi: 'border-l-red-400',
    memanah: 'border-l-purple-400', catur: 'border-l-stone-400',
};

function getSportBorder(name?: string): string {
    if (!name) return 'border-l-gray-300';
    const lower = name.toLowerCase();
    for (const [key, color] of Object.entries(sportColors)) {
        if (lower.includes(key)) return color;
    }
    return 'border-l-gray-300';
}

const tournamentColors = ['border-l-emerald-400', 'border-l-sky-400', 'border-l-violet-400', 'border-l-rose-400', 'border-l-amber-400', 'border-l-teal-400'];

function AddEventDialog({
    open, onClose, participantId, participantName, events, participants,
}: {
    open: boolean; onClose: () => void; participantId: string; participantName: string;
    events: EventParticipantsIndexProps['events'];
    participants?: ParticipantWithEvents[];
}) {
    const { t, locale } = useI18n();
    const [selectedEventIds, setSelectedEventIds] = useState<string[]>([]);
    const [selectedParticipantId, setSelectedParticipantId] = useState(participantId);
    const [search, setSearch] = useState('');
    const [groupBy, setGroupBy] = useState<'tournament' | 'sport'>('sport');
    const [showRegistered, setShowRegistered] = useState(false);

    useEffect(() => {
        if (open) {
            setSelectedParticipantId(participantId);
            setSelectedEventIds([]);
            setSearch('');
            setShowRegistered(false);
        }
    }, [open, participantId]);

    const registeredIds = useMemo(() => {
        const pid = selectedParticipantId || participantId;
        if (!pid) return [];
        const p = participants?.find(p => p.id === pid);
        return p?.event_participants?.map(ep => ep.event_id) ?? [];
    }, [selectedParticipantId, participantId, participants]);

    const selectedEventsPreview = useMemo(() => selectedEventIds
        .map((id) => events.find((event) => event.id === id))
        .filter((event): event is EventParticipantsIndexProps['events'][number] => Boolean(event))
        .map((event) => {
            const deadlinePassed = Boolean((event as any).registration_deadline && new Date((event as any).registration_deadline) < new Date());
            const alreadyRegistered = registeredIds.includes(event.id);

            return {
                id: event.id,
                name: displayName(event.name, locale),
                meta: [event.sport?.name, event.sport_category?.name, event.tournament?.name].map((name) => displayName(name, locale)).filter(Boolean).join(' · '),
                status: alreadyRegistered ? 'registered' : deadlinePassed ? 'deadline' : 'eligible',
            };
        }), [selectedEventIds, events, registeredIds]);

    const selectedEligibleCount = selectedEventsPreview.filter((event) => event.status === 'eligible').length;

    const filtered = useMemo(() => {
        const q = search.toLowerCase();
        return events.filter(
            (e) => (showRegistered || !registeredIds.includes(e.id)) &&
                (displayName(e.name, locale).toLowerCase().includes(q) || displayName(e.sport?.name, locale).toLowerCase().includes(q) ||
                 displayName(e.sport_category?.name, locale).toLowerCase().includes(q) || displayName(e.tournament?.name, locale).toLowerCase().includes(q))
        );
    }, [search, events, registeredIds, showRegistered]);

    const grouped = useMemo(() => {
        const g: Record<string, typeof filtered> = {};
        for (const e of filtered) {
            const key = (groupBy === 'tournament' ? displayName(e.tournament?.name, locale) : displayName(e.sport?.name, locale)) || 'Other';
            if (!g[key]) g[key] = [];
            g[key].push(e);
        }
        return g;
    }, [filtered, groupBy]);

    const reset = () => {
        setSelectedEventIds([]); setSelectedParticipantId(''); setSearch(''); setShowRegistered(false); onClose();
    };

    const toggleEvent = (eventId: string) => {
        setSelectedEventIds((current) => current.includes(eventId)
            ? current.filter((id) => id !== eventId)
            : [...current, eventId]);
    };

    const handleRegister = () => {
        const pid = selectedParticipantId || participantId;
        if (selectedEventIds.length === 0 || !pid) return;
        router.post(route('event-participants.store-batch'), { event_ids: selectedEventIds, participant_id: pid }, {
            onSuccess: reset,
        });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => { if (!o) reset(); }}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('Register to Event')}</DialogTitle>
                    <DialogDescription>{participantName
                        ? <>{t('Add an event for...')} <strong>{participantName}</strong></>
                        : <>{t('Select a participant and choose an event...')}</>}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-4 py-4">
                    {!participantId && participants && (
                        <div className="grid gap-2">
                            <Label htmlFor="dialog-participant">{t('Participant')}</Label>
                            <Select value={selectedParticipantId || 'none'} onValueChange={(v) => setSelectedParticipantId(v === 'none' ? '' : v)}>
                                <SelectTrigger id="dialog-participant">
                                    <SelectValue placeholder={t('-- Select Participant --')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">{t('-- Select Participant --')}</SelectItem>
                                {participants.map((p) => <SelectItem key={p.id} value={p.id}>{facultyName(p, locale)}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </div>
                    )}
                    <div className="relative">
                        <Search className="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input placeholder={t('Search by event, sport, or tournament...')} value={search}
                            onChange={(e) => setSearch(e.target.value)} className="pl-9" />
                    </div>
                    <div className="flex items-center gap-2 text-xs text-muted-foreground">
                        <span>{t('Group by:')}</span>
                        <button type="button" onClick={() => setGroupBy('sport')}
                            className={`px-2 py-1 rounded ${groupBy === 'sport' ? 'bg-primary/10 text-primary font-medium' : 'hover:bg-muted'}`}>{t('Sport')}</button>
                        <button type="button" onClick={() => setGroupBy('tournament')}
                            className={`px-2 py-1 rounded ${groupBy === 'tournament' ? 'bg-primary/10 text-primary font-medium' : 'hover:bg-muted'}`}>{t('Tournament')}</button>
                        <button type="button" onClick={() => setShowRegistered((value) => !value)}
                            className={`ml-auto rounded px-2 py-1 ${showRegistered ? 'bg-amber-100 text-amber-700 font-medium' : 'hover:bg-muted'}`}>
                            {showRegistered ? t('Hide registered') : t('Show registered')}
                        </button>
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('Available Events')}</Label>
                        <div className="max-h-60 overflow-y-auto rounded-md border">
                            {filtered.length === 0 && (
                                <p className="p-3 text-sm text-muted-foreground">{search ? t('No matching events.') : t('Already registered for all available events.')}</p>
                            )}
                            {Object.entries(grouped).map(([groupName, evts], gi) => (
                                <div key={groupName}>
                                    <div className="sticky top-0 bg-muted/80 px-3 py-1.5 text-xs font-semibold uppercase tracking-wider text-muted-foreground backdrop-blur flex items-center gap-2">
                                        <span className={`inline-block size-2 rounded-full ${tournamentColors[gi % tournamentColors.length]}`} />
                                        {groupName} <span className="font-normal text-xs">({evts.length})</span>
                                    </div>
                                    {evts.map((evt) => (
                                        <label key={evt.id}
                                            className={`flex items-center gap-3 px-3 py-2 text-sm cursor-pointer transition ${selectedEventIds.includes(evt.id) ? 'bg-primary/10 font-medium' : 'hover:bg-muted/50'}`}>
                                            <input type="checkbox" value={evt.id}
                                                checked={selectedEventIds.includes(evt.id)}
                                                onChange={() => toggleEvent(evt.id)} className="size-4 rounded" />
                                            <SportMark sport={evt.sport} size="sm" />
                                            <div className="min-w-0 flex-1">
                                                <div className="truncate">{displayName(evt.name, locale)}</div>
                                                <div className="text-xs text-muted-foreground">{displayName(evt.sport?.name, locale)}{evt.sport_category?.name ? ` · ${displayName(evt.sport_category.name, locale)}` : ''}{evt.tournament?.name ? ` · ${displayName(evt.tournament.name, locale)}` : ''}</div>
                                            </div>
                                        </label>
                                    ))}
                                </div>
                            ))}
                        </div>
                    </div>
                    <div className="rounded-md bg-primary/5 px-3 py-2 text-sm">
                        <span className="font-semibold">{selectedEventIds.length}</span>{' '}
                        {t('event(s) selected')}.
                        {selectedEventIds.length > 0 && <button type="button" className="ml-2 text-primary underline" onClick={() => setSelectedEventIds([])}>{t('Clear selection')}</button>}
                    </div>
                    {selectedEventsPreview.length > 0 && (
                        <div className="rounded-md border bg-muted/30 p-3">
                            <p className="text-sm font-medium">{selectedEligibleCount} {t('will be registered')}</p>
                            <ul className="mt-2 space-y-1 text-sm text-muted-foreground">
                                {selectedEventsPreview.slice(0, 6).map((event) => (
                                    <li key={event.id} className="flex items-start justify-between gap-3">
                                        <span className="min-w-0">
                                            <span className="block truncate">{displayName(event.name, locale)}</span>
                                            {event.meta && <span className="block truncate text-xs">{event.meta}</span>}
                                        </span>
                                        <span className={`shrink-0 text-xs font-medium ${event.status === 'eligible' ? 'text-emerald-700' : event.status === 'deadline' ? 'text-destructive' : 'text-amber-700'}`}>
                                            {event.status === 'eligible' ? t('Ready') : event.status === 'deadline' ? t('Deadline passed') : t('Already registered')}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            {selectedEventsPreview.length > 6 && <p className="mt-2 text-xs text-muted-foreground">+{selectedEventsPreview.length - 6} {t('more')}</p>}
                        </div>
                    )}
                </div>
                <DialogFooter>
                    <Button variant="outline" onClick={reset}>{t('Cancel')}</Button>
                    <Button onClick={handleRegister} disabled={selectedEventIds.length === 0 || selectedEligibleCount === 0 || (!selectedParticipantId && !participantId)}><Plus className="mr-2 size-4" />{t('Register selected')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

type BatchRegistrationPreviewRow = {
    id: string;
    participantName: string;
    eventName: string;
    status: string;
};

function BatchStatusDialog({ open, action, rows, onClose, onConfirm }: {
    open: boolean;
    action: 'confirmed' | 'rejected';
    rows: BatchRegistrationPreviewRow[];
    onClose: () => void;
    onConfirm: (notes?: string) => void;
}) {
    const { t } = useI18n();
    const [notes, setNotes] = useState('');
    const isReject = action === 'rejected';

    useEffect(() => {
        if (open) setNotes('');
    }, [open]);

    return (
        <Dialog open={open} onOpenChange={(o) => { if (!o) onClose(); }}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{isReject ? t('Reject registrations?') : t('Approve registrations?')}</DialogTitle>
                    <DialogDescription>
                        {isReject ? t('Review the selected registrations and record a reason before rejecting them.') : t('Review the selected registrations before approving them.')}
                    </DialogDescription>
                </DialogHeader>
                <div className="space-y-4">
                    <div className="rounded-md border bg-muted/30 p-3">
                        <p className="text-sm font-medium">{rows.length} {t('selected')}</p>
                        <ul className="mt-2 space-y-1 text-sm text-muted-foreground">
                            {rows.slice(0, 6).map((row) => (
                                <li key={row.id} className="truncate">
                                    - {row.participantName} · {row.eventName} ({t(statusConfig[row.status]?.label ?? row.status)})
                                </li>
                            ))}
                        </ul>
                        {rows.length > 6 && <p className="mt-2 text-xs text-muted-foreground">+{rows.length - 6} {t('more')}</p>}
                    </div>
                    {isReject && (
                        <div className="grid gap-2">
                            <Label htmlFor="batch-status-notes">
                                {t('Reason')} <span className="text-destructive">*</span>
                            </Label>
                            <textarea id="batch-status-notes" value={notes} onChange={(e) => setNotes(e.target.value)} required
                                placeholder={t('e.g. Entry over quota / not eligible')}
                                className="flex min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1" />
                            <p className="text-xs text-muted-foreground">{t('This reason will be stored in the activity log.')}</p>
                        </div>
                    )}
                </div>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>{t('Cancel')}</Button>
                    <Button variant={isReject ? 'destructive' : 'default'} disabled={rows.length === 0 || (isReject && notes.trim().length < 5)} onClick={() => onConfirm(isReject ? notes.trim() : undefined)}>
                        {isReject ? <CircleX className="mr-2 size-4" /> : <Check className="mr-2 size-4" />}
                        {isReject ? t('Reject') : t('Approve')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function ImportDialog({ open, onClose, participantId, faculties }: {
    open: boolean; onClose: () => void; participantId: string; faculties?: ParticipantWithEvents[];
}) {
    const { t, locale } = useI18n();
    const { data, setData, post, reset, processing, errors } = useForm({
        participant_id: participantId,
        file: null as File | null,
    });
    const [transfer, setTransfer] = useState<TransferStatus | null>(null);
    const [queueError, setQueueError] = useState<string | null>(null);
    const [queueing, setQueueing] = useState(false);

    useEffect(() => {
        if (open) {
            setData({ participant_id: participantId, file: null });
            setTransfer(null);
            setQueueError(null);
        }
    }, [open, participantId]);

    useEffect(() => {
        if (!transfer || ['completed', 'completed_with_errors', 'failed'].includes(transfer.status)) {
            return;
        }

        const timer = window.setInterval(async () => {
            try {
                const response = await axios.get<{ data: TransferStatus }>(route('data-transfers.show', transfer.id));
                setTransfer(response.data.data);
            } catch {
                setQueueError(t('Unable to refresh import status.'));
                window.clearInterval(timer);
            }
        }, 2000);

        return () => window.clearInterval(timer);
    }, [transfer?.id, transfer?.status]);

    const handleFile = (e: ChangeEvent<HTMLInputElement>) => {
        setData('file', e.target.files?.[0] ?? null);
    };

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        if (!data.file || queueing) return;

        setQueueing(true);
        setQueueError(null);

        const form = new FormData();
        form.append('participant_id', data.participant_id);
        form.append('file', data.file);

        try {
            const response = await axios.post<{ data: TransferStatus }>(route('event-participants.import.queue'), form, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            setTransfer(response.data.data);
            reset();
        } catch (error) {
            const message = axios.isAxiosError(error)
                ? (error.response?.data?.message ?? t('Unable to queue import.'))
                : t('Unable to queue import.');
            setQueueError(message);
        } finally {
            setQueueing(false);
        }
    };

    const close = () => { reset(); setTransfer(null); setQueueError(null); onClose(); };

    return (
        <Dialog open={open} onOpenChange={(o) => { if (!o) close(); }}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('Import registrations')}</DialogTitle>
                    <DialogDescription>{t('Upload a CSV or Excel file listing the events to register for the selected faculty.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4 py-4">
                    {transfer && (
                        <div className="rounded-md border bg-muted/30 p-3">
                            <div className="flex items-center justify-between gap-3">
                                <div>
                                    <p className="text-sm font-medium">{t('Queued registration import')}</p>
                                    <p className="text-xs text-muted-foreground">
                                        {t(transfer.status)} · {transfer.progress}%
                                        {transfer.total !== null && ` · ${transfer.processed}/${transfer.total}`}
                                    </p>
                                </div>
                                {['completed', 'completed_with_errors', 'failed'].includes(transfer.status) && (
                                    <Button type="button" variant="outline" size="sm" onClick={() => router.reload({ only: ['registrations'] })}>
                                        {t('Refresh list')}
                                    </Button>
                                )}
                            </div>
                            <div className="mt-3 h-2 overflow-hidden rounded-full bg-background">
                                <div className="h-full rounded-full bg-primary transition-all" style={{ width: `${transfer.progress}%` }} />
                            </div>
                            {transfer.failure_report.length > 0 && (
                                <p className="mt-2 text-xs text-yellow-700">{transfer.failure_report.join(' ')}</p>
                            )}
                        </div>
                    )}
                    {queueError && <p className="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700">{queueError}</p>}
                    {faculties && (
                        <div className="grid gap-2">
                            <Label htmlFor="import-participant">{t('Faculty')}</Label>
                            <Select value={data.participant_id || 'none'} onValueChange={(v) => setData('participant_id', v === 'none' ? '' : v)}>
                                <SelectTrigger id="import-participant">
                                    <SelectValue placeholder={t('-- Select Faculty --')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">{t('-- Select Faculty --')}</SelectItem>
                                    {faculties.map((f) => <SelectItem key={f.id} value={f.id}>{facultyName(f, locale)}</SelectItem>)}
                                </SelectContent>
                            </Select>
                            {errors.participant_id && <p className="text-xs text-destructive">{errors.participant_id}</p>}
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label>{t('File')}</Label>
                        <label className={`flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed px-4 py-7 text-center transition ${data.file ? 'border-emerald-300 bg-emerald-50/60' : 'border-input hover:bg-muted/40'}`}>
                            <Upload className="size-6 text-muted-foreground" />
                            {data.file ? (
                                <span className="text-sm font-medium text-emerald-700">{data.file.name}</span>
                            ) : (
                                <>
                                    <span className="text-sm font-medium">{t('Click to choose a file')}</span>
                                    <span className="text-xs text-muted-foreground">{t('CSV, XLSX or XLS (max 2 MB)')}</span>
                                </>
                            )}
                            <input type="file" accept=".csv,.xlsx,.xls" className="sr-only" onChange={handleFile} />
                        </label>
                        {errors.file && <p className="text-xs text-destructive">{errors.file}</p>}
                        <Link href={route('event-participants.import.template')} target="_blank" rel="noopener noreferrer"
                            className="inline-flex items-center gap-1.5 text-xs text-primary underline underline-offset-2">
                            <Download className="size-3.5" /> {t('Download CSV template')}
                        </Link>
                    </div>
                    <DialogFooter className="pt-2">
                        <Button type="button" variant="outline" onClick={close}>{t('Cancel')}</Button>
                        <Button type="submit" disabled={processing || queueing || !data.file || !data.participant_id}>
                            <Upload className="mr-2 size-4" />{queueing ? t('Queueing...') : t('Import')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function conflictSummary(conflicts: ScheduleConflict[]): string {
    return conflicts.map((c) => `${c.date} · ${c.venue} (${c.time_a} & ${c.time_b})`).join('; ');
}

const SQUAD_ROLE_KEYS = ['manager', 'assistant_manager', 'coach', 'physio', 'athlete_male', 'athlete_female'] as SquadMember['role'][];

function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-1">
            <Label className="text-xs font-medium text-muted-foreground">{label}</Label>
            {children}
        </div>
    );
}

function SquadAddForm({ epId }: { epId: string }) {
    const { t } = useI18n();
    const [name, setName] = useState('');
    const [role, setRole] = useState<SquadMember['role']>('athlete_male');
    const [matrixNo, setMatrixNo] = useState('');
    const [identificationNo, setIdentificationNo] = useState('');
    const [phone, setPhone] = useState('');
    const [busy, setBusy] = useState(false);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        router.post(route('event-participants.squad.store', epId), {
            name, role, matrix_no: matrixNo, identification_no: identificationNo || null, phone: phone || null,
        }, {
            preserveScroll: true, preserveState: true,
            onSuccess: () => { setName(''); setMatrixNo(''); setIdentificationNo(''); setPhone(''); },
            onFinish: () => setBusy(false),
        });
    };

    return (
        <form onSubmit={submit} className="mt-4 rounded-lg border bg-muted/20 p-3">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-1">
                <div className="flex items-center gap-2 text-sm font-semibold">
                    <UserPlus className="size-4 text-primary" /> {t('Add Squad Member')}
                </div>
                <span className="text-xs text-muted-foreground">{t('Phone number is required for officials.')}</span>
            </div>
            <div className="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-6">
                <div className="sm:col-span-2"><Field label={t('Full Name')}><Input value={name} onChange={(e) => setName(e.target.value)} placeholder={t('e.g. Ali bin Ahmad')} required /></Field></div>
                <div><Field label={t('Role')}>
                    <Select value={role} onValueChange={(v) => setRole(v as SquadMember['role'])}>
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {SQUAD_ROLE_KEYS.map((k) => <SelectItem key={k} value={k}>{squadRoleConfig[k].label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </Field></div>
                <div><Field label={t('Matrix No.')}><Input value={matrixNo} onChange={(e) => setMatrixNo(e.target.value)} placeholder={t('e.g. B062310001')} required /></Field></div>
                <div><Field label={t('IC / Passport')}><Input value={identificationNo} onChange={(e) => setIdentificationNo(e.target.value)} placeholder={t('Optional')} /></Field></div>
                <div><Field label={t('Phone')}><Input value={phone} onChange={(e) => setPhone(e.target.value)} placeholder={t('e.g. 012-3456789')} /></Field></div>
            </div>
            <div className="mt-3 flex justify-end">
                <Button type="submit" disabled={busy}>
                    <Plus className="size-4 mr-1.5" /> {t('Add Member')}
                </Button>
            </div>
        </form>
    );
}

function SquadEditForm({ epId, member, onCancel }: { epId: string; member: SquadMember; onCancel: () => void }) {
    const { t } = useI18n();
    const [name, setName] = useState(member.name);
    const [role, setRole] = useState<SquadMember['role']>(member.role);
    const [matrixNo, setMatrixNo] = useState(member.matrix_no ?? '');
    const [identificationNo, setIdentificationNo] = useState(member.identification_no ?? '');
    const [phone, setPhone] = useState(member.phone ?? '');
    const [busy, setBusy] = useState(false);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        router.put(route('event-participants.squad.update', [epId, member.id]), {
            name, role, matrix_no: matrixNo, identification_no: identificationNo || null, phone: phone || null,
        }, {
            preserveScroll: true, preserveState: true,
            onSuccess: onCancel,
            onFinish: () => setBusy(false),
        });
    };

    return (
        <form onSubmit={submit} className="rounded-md border bg-background p-2.5">
            <div className="mb-2 flex items-center justify-between">
                <span className="text-xs font-semibold text-muted-foreground">{t('Edit Squad Member')}</span>
                <button type="button" onClick={onCancel} className="text-xs text-muted-foreground hover:text-foreground">{t('Cancel')}</button>
            </div>
            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-6">
                <div className="sm:col-span-2"><Field label={t('Full Name')}><Input value={name} onChange={(e) => setName(e.target.value)} required className="h-8 text-sm" /></Field></div>
                <div><Field label={t('Role')}>
                    <Select value={role} onValueChange={(v) => setRole(v as SquadMember['role'])}>
                        <SelectTrigger className="h-8">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {SQUAD_ROLE_KEYS.map((k) => <SelectItem key={k} value={k}>{squadRoleConfig[k].label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </Field></div>
                <div><Field label={t('Matrix No.')}><Input value={matrixNo} onChange={(e) => setMatrixNo(e.target.value)} required className="h-8 text-sm" /></Field></div>
                <div><Field label={t('IC / Passport')}><Input value={identificationNo} onChange={(e) => setIdentificationNo(e.target.value)} className="h-8 text-sm" /></Field></div>
                <div><Field label={t('Phone')}><Input value={phone} onChange={(e) => setPhone(e.target.value)} className="h-8 text-sm" /></Field></div>
            </div>
            <div className="mt-2.5 flex justify-end gap-2">
                <Button type="submit" size="sm" disabled={busy}><Check className="size-3.5 mr-1" /> {t('Save')}</Button>
            </div>
        </form>
    );
}

export default function EventParticipantsIndex({
    participants: participantsProp, events: eventsProp = [], faculties: facultiesProp = [],
    isFacultyRepresentative = false, statusCounts: statusCountsProp = {}, conflicts: conflictsProp = {}, eventRegistrationStartDate = null, eventRegistrationDeadline = null, squadRegistrationStartDate = null, squadRegistrationDeadline = null,
}: EventParticipantsIndexProps) {
    const { auth } = usePage().props;
    const { t, locale } = useI18n();
    const userRoles = auth?.user?.roles?.map((r) => r.name) ?? [];
    const canManageSquad = userRoles.includes('super-admin') || userRoles.includes('org-admin');
    const participantsList = Array.isArray(participantsProp) ? participantsProp : participantsProp?.data ?? [];
    const events = Array.isArray(eventsProp) ? eventsProp : eventsProp ?? [];
    const faculties = Array.isArray(facultiesProp) ? facultiesProp : [];
    const statusCounts = (statusCountsProp && typeof statusCountsProp === 'object' && !Array.isArray(statusCountsProp)) ? statusCountsProp : {};
    const conflicts = (conflictsProp && typeof conflictsProp === 'object' && !Array.isArray(conflictsProp)) ? conflictsProp : {};

    const defaultTab = isFacultyRepresentative ? 'events' : 'registrations';
    const [activeTab, setActiveTab] = useState<'registrations' | 'events'>(defaultTab);
    const [viewMode, setViewMode] = useState<'grid' | 'list' | 'table'>(isFacultyRepresentative ? 'list' : 'table');

    const searchTimerRef = useRef<ReturnType<typeof setTimeout>>();
    const filtersRef = useRef({ search: '', sport_id: '', category_id: '', participant_id: '', status: '' });
    const [searchInput, setSearchInput] = useState('');
    const [filterSportId, setFilterSportId] = useState('');
    const [filterCategoryId, setFilterCategoryId] = useState('');
    const [filterParticipantId, setFilterParticipantId] = useState('');
    const [filterStatus, setFilterStatus] = useState('');

    useEffect(() => {
        const p = new URLSearchParams(window.location.search);
        const initial = { search: p.get('search') ?? '', sport_id: p.get('sport_id') ?? '', category_id: p.get('category_id') ?? '', participant_id: p.get('participant_id') ?? '', status: p.get('status') ?? '' };
        filtersRef.current = initial;
        setSearchInput(initial.search); setFilterSportId(initial.sport_id); setFilterCategoryId(initial.category_id); setFilterParticipantId(initial.participant_id); setFilterStatus(initial.status);
    }, []);

    const doNavigate = () => {
        const params: Record<string, string> = {};
        const f = filtersRef.current;
        if (f.search) params.search = f.search;
        if (f.sport_id) params.sport_id = f.sport_id;
        if (f.category_id) params.category_id = f.category_id;
        if (f.participant_id) params.participant_id = f.participant_id;
        if (f.status) params.status = f.status;
        router.get(route('event-participants.index'), params, { preserveScroll: true, preserveState: true });
    };

    const handleSearchChange = (value: string) => {
        setSearchInput(value);
        filtersRef.current.search = value;
        if (searchTimerRef.current) clearTimeout(searchTimerRef.current);
        searchTimerRef.current = setTimeout(doNavigate, 300);
    };

    const handleSportChange = (value: string) => {
        if (searchTimerRef.current) clearTimeout(searchTimerRef.current);
        setFilterSportId(value); setFilterCategoryId('');
        filtersRef.current.sport_id = value; filtersRef.current.category_id = '';
        doNavigate();
    };

    const handleCategoryChange = (value: string) => {
        if (searchTimerRef.current) clearTimeout(searchTimerRef.current);
        setFilterCategoryId(value);
        filtersRef.current.category_id = value;
        doNavigate();
    };

    const handleParticipantChange = (value: string) => {
        if (searchTimerRef.current) clearTimeout(searchTimerRef.current);
        setFilterParticipantId(value);
        filtersRef.current.participant_id = value;
        doNavigate();
    };

    const handleStatusChange = (value: string) => {
        if (searchTimerRef.current) clearTimeout(searchTimerRef.current);
        setFilterStatus(value);
        filtersRef.current.status = value;
        doNavigate();
    };

    const handleClearFilters = () => {
        if (searchTimerRef.current) clearTimeout(searchTimerRef.current);
        setSearchInput(''); setFilterSportId(''); setFilterCategoryId(''); setFilterParticipantId(''); setFilterStatus('');
        filtersRef.current = { search: '', sport_id: '', category_id: '', participant_id: '', status: '' };
        router.get(route('event-participants.index'), {}, { preserveScroll: true, preserveState: true });
    };

    const sports = useMemo(() => {
        const map = new Map<string, { id: string; name: string }>();
        for (const e of events) if (e.sport?.id) map.set(e.sport.id, { id: e.sport.id, name: displayName(e.sport.name, locale) });
        return [...map.values()].sort((a, b) => a.name.localeCompare(b.name));
    }, [events]);

    const categories = useMemo(() => {
        const map = new Map<string, { id: string; name: string; sport_id: string }>();
        for (const e of events) {
            if (!e.sport_category) continue;
            if (filterSportId && e.sport_id !== filterSportId) continue;
            map.set(e.sport_category.id, { id: e.sport_category.id, name: displayName(e.sport_category.name, locale), sport_id: e.sport_id });
        }
        return [...map.values()].sort((a, b) => a.name.localeCompare(b.name));
    }, [events, filterSportId]);

    const registrationTotal = useMemo(() => Object.values(statusCounts).reduce((sum, count) => sum + Number(count || 0), 0), [statusCounts]);

            const statusCards = useMemo(() => {
        const cards: Array<{ key: string; label: string; count: number }> = [
            { key: '', label: t('All'), count: registrationTotal },
            { key: 'pending', label: t('Pending'), count: statusCounts.pending ?? 0 },
            { key: 'confirmed', label: t('Confirmed'), count: statusCounts.confirmed ?? 0 },
            { key: 'rejected', label: t('Rejected'), count: statusCounts.rejected ?? 0 },
        ];
        for (const k of ['withdrawn', 'disqualified']) {
            if ((statusCounts[k] ?? 0) > 0) cards.push({ key: k, label: statusConfig[k]?.label ?? k, count: statusCounts[k] ?? 0 });
        }
        return cards;
    }, [statusCounts, registrationTotal]);

    const [addTarget, setAddTarget] = useState<{ id: string; name: string } | null>(null);
    const [unregTarget, setUnregTarget] = useState<{ id: string; participantName: string; eventName: string } | null>(null);
    const [rejectTarget, setRejectTarget] = useState<{ epId: string; participantName: string; eventName: string } | null>(null);
    const [expandedEp, setExpandedEp] = useState<string | null>(null);
    const [editingMemberId, setEditingMemberId] = useState<string | null>(null);
    const [squadDeleteTarget, setSquadDeleteTarget] = useState<{ epId: string; memberId: string; memberName: string } | null>(null);
    const [selectedRegIds, setSelectedRegIds] = useState<string[]>([]);
    const [batchStatusAction, setBatchStatusAction] = useState<'confirmed' | 'rejected' | null>(null);
    const [importOpen, setImportOpen] = useState(false);

    const toggleSelect = (id: string) => {
        setSelectedRegIds((current) => current.includes(id)
            ? current.filter((i) => i !== id)
            : [...current, id]);
    };

    const toggleSelectAll = () => {
        setSelectedRegIds((current) => allSelected
            ? current.filter((id) => !batchSelectableIds.includes(id))
            : [...new Set([...current, ...batchSelectableIds])]);
    };

    const handleBatchStatus = (notes?: string) => {
        const status = batchStatusAction;
        if (! status) return;
        router.post(route('event-participants.batch-status'), { ids: selectedRegIds, status, notes }, {
            preserveScroll: true, preserveState: true,
            onSuccess: () => { setSelectedRegIds([]); setBatchStatusAction(null); },
        });
    };


    const withdrawRegistration = (epId: string) => {
        router.post(route('event-participants.withdraw', epId), {}, {
            preserveScroll: true,
        });
    };

    const handleUnregister = () => {
        if (!unregTarget) return;
        router.delete(route('event-participants.destroy', unregTarget.id), {
            preserveScroll: true, onSuccess: () => setUnregTarget(null),
        });
    };

    const approveRegistration = (epId: string) => {
        router.post(route('event-participants.status-post', epId), { status: 'confirmed' }, {
            preserveScroll: true,
        });
    };

    const rejectRegistration = () => {
        if (!rejectTarget) return;
        router.post(route('event-participants.status-post', rejectTarget.epId), { status: 'rejected' }, {
            preserveScroll: true, onSuccess: () => setRejectTarget(null),
        });
    };

    const handleSquadDelete = () => {
        if (!squadDeleteTarget) return;
        router.delete(route('event-participants.squad.destroy', [squadDeleteTarget.epId, squadDeleteTarget.memberId]), {
            preserveScroll: true, onSuccess: () => setSquadDeleteTarget(null),
        });
    };

    const quickRegister = (eventId: string) => {
        router.post(route('event-participants.store'), { event_id: eventId }, {
            onSuccess: () => router.reload({ only: ['participants'] }),
        });
    };

    const hasActiveFilters = searchInput || filterSportId || filterCategoryId || filterParticipantId || filterStatus;

    const registeredEventIds = useMemo(() => {
        const ids = new Set<string>();
        for (const p of participantsList) for (const ep of (p.event_participants ?? [])) ids.add(ep.event_id);
        return ids;
    }, [participantsList]);

    const eventRegistry = useMemo(() => {
        const map = new Map<string, { event: (typeof events)[number]; isRegistered: boolean; registrations: Array<{ participant: ParticipantWithEvents; ep: EventParticipantType }> }>();
        for (const evt of events) map.set(evt.id, { event: evt, isRegistered: false, registrations: [] });
        for (const p of participantsList) {
            for (const ep of (p.event_participants ?? [])) {
                const entry = map.get(ep.event_id);
                if (!entry) continue;
                entry.isRegistered = true;
                entry.registrations.push({ participant: p, ep });
            }
        }
        return [...map.values()].sort((a, b) => displayName(a.event.name, locale).localeCompare(displayName(b.event.name, locale)));
    }, [participantsList, events]);

    const registrationRows = useMemo(() => {
        const rows: Array<{ ep: EventParticipantType; participant: ParticipantWithEvents; event: (typeof events)[number] }> = [];
        for (const p of participantsList) {
            for (const ep of (p.event_participants ?? [])) {
                const evt = events.find(e => e.id === ep.event_id);
                if (!evt) continue;
                rows.push({ ep, participant: p, event: evt });
            }
        }
        return rows.sort((a, b) => displayName(a.event.name, locale).localeCompare(displayName(b.event.name, locale)));
    }, [participantsList, events]);

    const batchSelectableIds = useMemo(
        () => registrationRows.filter((r) => r.ep.status === 'pending' || r.ep.status === 'rejected').map((r) => r.ep.id),
        [registrationRows],
    );
    const selectedRegistrationRows = useMemo(
        () => registrationRows
            .filter((row) => selectedRegIds.includes(row.ep.id))
            .map((row) => ({
                id: row.ep.id,
                participantName: facultyName(row.participant, locale),
                eventName: displayName(row.event.name, locale),
                status: row.ep.status,
            })),
        [registrationRows, selectedRegIds],
    );
    const allSelected = batchSelectableIds.length > 0 && batchSelectableIds.every((id) => selectedRegIds.includes(id));

    const tabLabel = isFacultyRepresentative
        ? { registrations: t('My Registrations'), events: t('Available Events') }
        : { registrations: t('All Registrations'), events: t('All Events') };

    const formatEventDate = (date: string | null | undefined) => date
        ? new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(date))
        : t('Not set');
    const effectiveDeadline = (event: (typeof events)[number]) => isFacultyRepresentative ? eventRegistrationDeadline : event.registration_deadline;
    const effectiveStart = () => isFacultyRepresentative ? eventRegistrationStartDate : null;

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    title={t('Registrations & Squads')}
                    description={isFacultyRepresentative ? t('Manage your faculty\'s event participation') : t('Overview of every faculty\'s event participation')}
                    actions={
                        isFacultyRepresentative ? (
                            <Button onClick={() => setActiveTab('events')}>
                                <Plus className="size-4 mr-1.5" /> {t('Register to Event')}
                            </Button>
                        ) : (
                            <>
                                <Button variant="outline" onClick={() => setImportOpen(true)}>
                                    <Upload className="size-4 mr-1.5" /> {t('Import')}
                                </Button>
                                <Button onClick={() => setAddTarget({ id: '', name: '' })}>
                                    <UserPlus className="size-4 mr-1.5" /> {t('New Registration')}
                                </Button>
                            </>
                        )
                    }
                />
            }
        >
            <Head title={t('Registrations & Squads')} />

            {isFacultyRepresentative && (
                <section className="mb-6 overflow-hidden rounded-2xl border border-primary/15 bg-gradient-to-br from-primary/[0.08] via-card to-card shadow-sm">
                    <div className="flex flex-col gap-6 p-5 sm:p-6 lg:flex-row lg:items-center lg:justify-between">
                        <div className="max-w-2xl">
                            <div className="mb-3 inline-flex items-center gap-2 rounded-full bg-primary/10 px-3 py-1 text-xs font-semibold text-primary">
                                <ClipboardList className="size-3.5" /> {t('Faculty registration workspace')}
                            </div>
                            <h2 className="text-2xl font-bold tracking-tight">{t('Register your faculty for the competition')}</h2>
                            <p className="mt-2 text-sm leading-6 text-muted-foreground">{t('Choose an event first. After Dean approval, return here to complete your officials and athlete squad.')}</p>
                        </div>
                        <Button onClick={() => setActiveTab('events')} className="shrink-0">
                            <Plus className="mr-2 size-4" /> {t('Browse available events')}
                        </Button>
                    </div>
                    <div className="grid border-t bg-background/60 sm:grid-cols-3">
                        <div className="flex items-center gap-3 border-b p-4 sm:border-b-0 sm:border-r"><span className="flex size-9 items-center justify-center rounded-full bg-primary/10 text-primary"><CalendarDays className="size-4" /></span><div><p className="text-sm font-semibold">01 · {t('Choose event')}</p><p className="text-xs text-muted-foreground">{t('Select available events')}</p></div></div>
                        <div className="flex items-center gap-3 border-b p-4 sm:border-b-0 sm:border-r"><span className="flex size-9 items-center justify-center rounded-full bg-amber-100 text-amber-700"><Clock className="size-4" /></span><div><p className="text-sm font-semibold">02 · {t('Await approval')}</p><p className="text-xs text-muted-foreground">{t('Dean reviews your registration')}</p></div></div>
                        <div className="flex items-center gap-3 p-4"><span className="flex size-9 items-center justify-center rounded-full bg-emerald-100 text-emerald-700"><CheckCircle2 className="size-4" /></span><div><p className="text-sm font-semibold">03 · {t('Complete squad')}</p><p className="text-xs text-muted-foreground">{t('Add officials and athletes')}</p></div></div>
                    </div>
                </section>
            )}

            {isFacultyRepresentative && (
                <div className="mb-4 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-amber-950">
                    <Clock className="mt-0.5 size-4 shrink-0 text-amber-700" />
                    <div className="text-sm">
                        <p className="font-semibold">{t('Event registration')}: {eventRegistrationStartDate ? formatEventDate(eventRegistrationStartDate) : t('Now')} → {eventRegistrationDeadline ? formatEventDate(eventRegistrationDeadline) : t('Not configured')}</p>
                        <p className="mt-0.5 text-xs text-amber-800">{t('Officials and athletes')}: {squadRegistrationStartDate ? formatEventDate(squadRegistrationStartDate) : t('After event registration')} → {squadRegistrationDeadline ? formatEventDate(squadRegistrationDeadline) : t('Not configured')}</p>
                        <p className="mt-0.5 text-xs text-amber-800">{t('Dean approval is still required before squad registration opens.')}</p>
                    </div>
                </div>
            )}

            {/* Status stat cards */}
            <div className="mb-4 grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-6">
                {statusCards.map((card) => {
                    const isActive = filterStatus === card.key;
                    const cfg = statIcon[card.key] ?? statIcon[''];
                    const Icon = cfg.icon;
                    return (
                        <button key={card.key || 'all'} type="button" onClick={() => handleStatusChange(isActive ? '' : card.key)}
                            title={isActive ? t('Clear status filter') : `Filter by ${card.label.toLowerCase()}`}
                            className={`flex items-center gap-3 rounded-xl border bg-card px-3.5 py-3 text-left transition ${isActive ? 'border-primary bg-primary/[0.04] ring-1 ring-primary' : 'hover:border-primary/40 hover:bg-muted/40'}`}>
                            <span className={`flex size-9 shrink-0 items-center justify-center rounded-lg ${cfg.tint}`}>
                                <Icon className={`size-4 ${cfg.iconClass}`} />
                            </span>
                            <span className="min-w-0">
                                <span className="block text-xl font-semibold leading-none tabular-nums">{card.count}</span>
                                <span className="mt-1 block truncate text-xs font-medium text-muted-foreground">{card.label}</span>
                            </span>
                        </button>
                    );
                })}
                <div className="flex items-center gap-3 rounded-xl border bg-card px-3.5 py-3">
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-sky-100">
                        <CalendarDays className="size-4 text-sky-600" />
                    </span>
                    <span className="min-w-0">
                        <span className="block text-xl font-semibold leading-none tabular-nums">{events.length}</span>
                        <span className="mt-1 block truncate text-xs font-medium text-muted-foreground">{t('Events')}</span>
                    </span>
                </div>
            </div>

            {!isFacultyRepresentative && (
                <div className="mb-4 flex flex-col gap-3 rounded-xl border border-primary/15 bg-primary/[0.04] px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-start gap-3">
                        <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                            <UserPlus className="size-4" />
                        </span>
                        <div>
                            <p className="text-sm font-semibold">{t('Quick registration')}</p>
                            <p className="mt-0.5 text-xs text-muted-foreground">{t('Select a faculty, choose one or more available events, then submit once.')}</p>
                        </div>
                    </div>
                    <Button size="sm" onClick={() => setAddTarget({ id: '', name: '' })} className="shrink-0">
                        <Plus className="mr-1.5 size-3.5" /> {t('Start registration')}
                    </Button>
                </div>
            )}

            {/* Tabs + View toggle */}
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <div className="inline-flex items-center gap-0.5 rounded-lg border bg-muted/20 p-0.5">
                    <button onClick={() => setActiveTab('registrations')}
                        className={`inline-flex items-center gap-1.5 rounded-md px-3.5 py-2 text-sm font-medium transition ${activeTab === 'registrations' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'}`}>
                        {tabLabel.registrations}
                        <span className={`rounded-full px-1.5 py-0.5 text-xs font-semibold tabular-nums ${activeTab === 'registrations' ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground'}`}>
                            {registrationRows.length}
                        </span>
                    </button>
                    <button onClick={() => setActiveTab('events')}
                        className={`inline-flex items-center gap-1.5 rounded-md px-3.5 py-2 text-sm font-medium transition ${activeTab === 'events' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'}`}>
                        {tabLabel.events}
                        <span className={`rounded-full px-1.5 py-0.5 text-xs font-semibold tabular-nums ${activeTab === 'events' ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground'}`}>
                            {eventRegistry.length}
                        </span>
                    </button>
                </div>

                {activeTab === 'events' && (
                    <div className="inline-flex items-center gap-0.5 rounded-lg border bg-muted/20 p-0.5">
                        <button onClick={() => setViewMode('grid')}
                            className={`rounded-md p-1.5 transition ${viewMode === 'grid' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'}`}
                            title="Grid view"><LayoutGrid className="size-3.5" /></button>
                        {isFacultyRepresentative && (
                            <button onClick={() => setViewMode('list')}
                                className={`rounded-md p-1.5 transition ${viewMode === 'list' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'}`}
                                title={t('List view')}><List className="size-3.5" /></button>
                        )}
                        <button onClick={() => setViewMode('table')}
                            className={`rounded-md p-1.5 transition ${viewMode === 'table' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'}`}
                            title="Table view"><List className="size-3.5" /></button>
                    </div>
                )}
            </div>

            {/* Filters toolbar */}
            <div className="mb-4 flex flex-wrap items-center gap-2 rounded-xl border bg-card p-2.5">
                <span className="hidden items-center gap-1.5 pl-1 text-xs font-semibold uppercase tracking-wide text-muted-foreground md:inline-flex">
                    <Filter className="size-3.5" /> {t('Filters')}
                </span>
                <div className="relative min-w-52 flex-1">
                    <Search className="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input placeholder={t('Search event, sport, category...')} value={searchInput}
                        onChange={(e) => handleSearchChange(e.target.value)}
                        className="h-9 pl-9" />
                </div>

                <Select value={filterSportId || 'all'} onValueChange={(v) => handleSportChange(v === 'all' ? '' : v)}>
                    <SelectTrigger className="h-9 w-auto">
                        <SelectValue placeholder={t('All Sports')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('All Sports')}</SelectItem>
                        {sports.map((s) => <SelectItem key={s.id} value={s.id}>{s.name}</SelectItem>)}
                    </SelectContent>
                </Select>

                {categories.length > 0 && (
                    <Select value={filterCategoryId || 'all'} onValueChange={(v) => handleCategoryChange(v === 'all' ? '' : v)}>
                        <SelectTrigger className="h-9 w-auto">
                            <SelectValue placeholder={t('All Categories')} />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{t('All Categories')}</SelectItem>
                            {categories.map((c) => <SelectItem key={c.id} value={c.id}>{c.name}</SelectItem>)}
                        </SelectContent>
                    </Select>
                )}

                {!isFacultyRepresentative && faculties.length > 0 && (
                    <Select value={filterParticipantId || 'all'} onValueChange={(v) => handleParticipantChange(v === 'all' ? '' : v)}>
                        <SelectTrigger className="h-9 w-auto">
                            <SelectValue placeholder={t('All Faculties')} />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{t('All Faculties')}</SelectItem>
                            {faculties.map((f) => <SelectItem key={f.id} value={f.id}>{facultyName(f, locale)}</SelectItem>)}
                        </SelectContent>
                    </Select>
                )}

                <Select value={filterStatus || 'all'} onValueChange={(v) => handleStatusChange(v === 'all' ? '' : v)}>
                    <SelectTrigger className="h-9 w-auto">
                        <SelectValue placeholder={t('All Statuses')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('All Statuses')}</SelectItem>
                        {Object.entries(statusConfig).map(([key, cfg]) => (
                            <SelectItem key={key} value={key}>{cfg.label}</SelectItem>
                        ))}
                    </SelectContent>
                </Select>

                {hasActiveFilters && (
                    <Button variant="outline" size="sm" onClick={handleClearFilters} className="h-9 text-xs">
                        <RotateCcw className="size-3.5 mr-1" /> {t('Clear filters')}
                    </Button>
                )}
            </div>

            {/* === TAB: Registrations (Table) === */}
            {activeTab === 'registrations' && (
                registrationRows.length === 0 ? (
                    <EmptyState
                        icon={hasActiveFilters ? SearchX : Inbox}
                        title={hasActiveFilters ? t('No matching registrations') : t('No registrations yet')}
                        description={hasActiveFilters
                            ? t('Try adjusting your search or filters.')
                            : isFacultyRepresentative
                                ? t('Browse available events and register your faculty.')
                                : t('Register the first faculty to an event to get started.')}
                        action={hasActiveFilters ? (
                            <Button variant="outline" size="sm" onClick={handleClearFilters}>
                                <RotateCcw className="size-3.5 mr-1" /> {t('Clear filters')}
                            </Button>
                        ) : isFacultyRepresentative ? (
                            <Button size="sm" onClick={() => setActiveTab('events')}>
                                <Plus className="size-3.5 mr-1" /> {t('Browse Events')}
                            </Button>
                        ) : (
                            <Button size="sm" onClick={() => setAddTarget({ id: '', name: '' })}>
                                <UserPlus className="size-3.5 mr-1" /> {t('New Registration')}
                            </Button>
                        )}
                    />
                ) : (
                    <div>
                        {selectedRegIds.length > 0 && (
                            <div className="mb-3 flex flex-wrap items-center gap-2 rounded-lg border border-primary/20 bg-primary/[0.04] px-3 py-2">
                                <span className="text-sm font-medium tabular-nums">{selectedRegIds.length} {t('selected')}</span>
                                <div className="ml-auto flex items-center gap-2">
                                    <Button size="sm" className="h-8" onClick={() => setBatchStatusAction('confirmed')}>
                                        <Check className="size-3.5 mr-1" /> {t('Approve selected')}
                                    </Button>
                                    <Button size="sm" variant="outline" className="h-8 text-destructive" onClick={() => setBatchStatusAction('rejected')}>
                                        <CircleX className="size-3.5 mr-1" /> {t('Reject selected')}
                                    </Button>
                                    <Button size="sm" variant="ghost" className="h-8" onClick={() => setSelectedRegIds([])}>
                                        <X className="size-3.5" /> {t('Clear')}
                                    </Button>
                                </div>
                            </div>
                        )}
                        <Card>
                        <CardContent className="p-0">
                            <Table>
                                <TableHeader>
                                    <TableRow className="hover:bg-transparent">
                                        <TableHead className="w-10">
                                            <input type="checkbox" className="size-4 rounded border-input"
                                                aria-label={t('Select all registrations')}
                                                checked={allSelected} disabled={batchSelectableIds.length === 0}
                                                onChange={toggleSelectAll} />
                                        </TableHead>
                                        <TableHead>{t('Event')}</TableHead>
                                        {!isFacultyRepresentative && <TableHead>{t('Faculty')}</TableHead>}
                                        {!isFacultyRepresentative && <TableHead className="w-24">{t('Squad')}</TableHead>}
                                        <TableHead>{t('Status')}</TableHead>
                                        <TableHead className="w-44 text-right">{t('Actions')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {registrationRows.map(({ ep, participant, event: evt }) => {
                                        const cfg = statusConfig[ep.status] ?? statusConfig.pending;
                                        const members: SquadMember[] = Array.isArray(ep.squad_members) ? ep.squad_members : [];
                                        const maleCount = members.filter((m) => m.role === 'athlete_male').length;
                                        const femaleCount = members.filter((m) => m.role === 'athlete_female').length;
                                        const officialCount = members.filter((m) => m.role !== 'athlete_male' && m.role !== 'athlete_female').length;
                                        const isExpanded = expandedEp === ep.id;
                                        const isConfirmed = ep.status === 'confirmed';
                                        const canManageThisSquad = canManageSquad && isConfirmed;
                                        return (
                                            <Fragment key={ep.id}>
                                                <TableRow className={isExpanded ? 'bg-muted/40' : undefined}>
                                                    <TableCell>
                                                        <input type="checkbox" className="size-4 rounded border-input"
                                                    aria-label={`Select ${facultyName(participant, locale)} - ${displayName(evt.name, locale)}`}
                                                            checked={selectedRegIds.includes(ep.id)}
                                                            disabled={ep.status !== 'pending' && ep.status !== 'rejected'}
                                                            onChange={() => toggleSelect(ep.id)} />
                                                    </TableCell>
                                                    <TableCell>
                                                        <div className="flex items-center gap-2.5">
                                                            <SportMark sport={evt.sport} size="sm" />
                                                            <div className="min-w-0">
                                                                <div className="truncate text-sm font-medium">{displayName(evt.name, locale)}</div>
                                                                <div className="truncate text-xs text-muted-foreground">
                                                                    {displayName(evt.sport?.name, locale)}{evt.sport_category?.name ? ` · ${displayName(evt.sport_category.name, locale)}` : ''}{evt.tournament?.name ? ` · ${displayName(evt.tournament.name, locale)}` : ''}
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </TableCell>
                                                    {!isFacultyRepresentative && (
                                                        <TableCell>
                                                            <div className="flex items-center gap-2">
                                                                <FacultyMark participant={participant} locale={locale} />
                                                                <span className="truncate text-sm">{facultyName(participant, locale)}</span>
                                                            </div>
                                                        </TableCell>
                                                    )}
                                                    {!isFacultyRepresentative && (
                                                        <TableCell>
                                                            {(members.length > 0 || canManageThisSquad) ? (
                                                                <button
                                                                    onClick={() => { setExpandedEp(isExpanded ? null : ep.id); setEditingMemberId(null); }}
                                                                    className={`inline-flex items-center gap-1.5 rounded-md border px-2 py-1 text-xs font-medium transition ${isExpanded ? 'border-primary bg-primary/5 text-primary' : 'text-muted-foreground hover:bg-muted hover:text-foreground'}`}
                                                                    title={canManageThisSquad ? t('Manage squad members') : t('View squad members')}
                                                                >
                                                                    <Users className="size-3.5" />
                                                                    {members.length}
                                                                    <ChevronDown className={`size-3 transition-transform ${isExpanded ? 'rotate-180' : ''}`} />
                                                                </button>
                                                            ) : (
                                                                <span className="text-xs text-muted-foreground">—</span>
                                                            )}
                                                        </TableCell>
                                                    )}
                                                    <TableCell>
                                                        <div className="flex flex-col items-start gap-1">
                                                            <Badge variant={cfg.variant} className="gap-1.5 px-2 py-0.5 text-xs font-medium">
                                                                <span className={`size-1.5 rounded-full ${statusDot[ep.status] ?? 'bg-muted-foreground'}`} />
                                                                {cfg.label}
                                                            </Badge>
                                                            {conflicts[ep.id]?.length > 0 && (
                                                                <span title={conflictSummary(conflicts[ep.id])}
                                                                    className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700">
                                                                    <AlertTriangle className="size-3" />
                                                                    {conflicts[ep.id].length} clash{conflicts[ep.id].length !== 1 ? 'es' : ''}
                                                                </span>
                                                            )}
                                                        </div>
                                                    </TableCell>
                                                    <TableCell>
                                                        <div className="flex items-center justify-end gap-1">
                                                            <Link
                                                                href={route('event-participants.team-form', ep.id)}
                                                                className="inline-flex size-8 items-center justify-center rounded-md border border-input text-muted-foreground transition hover:bg-primary hover:text-primary-foreground"
                                                                 title={t('Team registration form')}
                                                                aria-label={`View team form for ${facultyName(participant, locale)} - ${displayName(evt.name, locale)}`}
                                                            >
                                                                <FileText className="size-3.5" />
                                                            </Link>
                                                            {!isFacultyRepresentative && ep.status === 'pending' && (
                                                                <>
                                                                    <button onClick={() => approveRegistration(ep.id)}
                                                                        className="inline-flex size-8 items-center justify-center rounded-md border border-emerald-200 text-emerald-600 transition hover:bg-emerald-600 hover:text-white"                                                                          title={t('Approve')}>
                                                                        <Check className="size-3.5" />
                                                                    </button>
                                                                    <button onClick={() => setRejectTarget({ epId: ep.id, participantName: facultyName(participant, locale), eventName: displayName(evt.name, locale) })}
                                                                        className="inline-flex size-8 items-center justify-center rounded-md border border-rose-200 text-rose-600 transition hover:bg-rose-600 hover:text-white"                                                                          title={t('Reject')}>
                                                                        <CircleX className="size-3.5" />
                                                                    </button>
                                                                </>
                                                            )}
                                                             {(ep.status === 'pending' || ep.status === 'confirmed' || ep.status === 'rejected') && (
                                                                <button onClick={() => withdrawRegistration(ep.id)}
                                                                    className="inline-flex size-8 items-center justify-center rounded-md border border-input text-muted-foreground transition hover:bg-muted hover:text-foreground" title={t('Withdraw')}>
                                                                    <LogOut className="size-3.5" />
                                                                </button>
                                                            )}
                                                             <button onClick={() => setUnregTarget({ id: ep.id, participantName: facultyName(participant, locale), eventName: displayName(evt.name, locale) })}
                                                                 className="inline-flex size-8 items-center justify-center rounded-md border border-input text-muted-foreground transition hover:bg-destructive hover:text-destructive-foreground" title={t('Unregister')}>
                                                                <X className="size-3.5" />
                                                            </button>
                                                        </div>
                                                    </TableCell>
                                                </TableRow>
                                                {isExpanded && (
                                                    <TableRow className="bg-muted/20">
                                                        <TableCell colSpan={isFacultyRepresentative ? 4 : 6} className="p-0">
                                                            <div className="px-4 py-4">
                                                                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                                                    <div className="flex items-center gap-2">
                                                                        <Users className="size-4 text-primary" />
                                                                        <span className="text-sm font-semibold">{t('Squad Members')}</span>
                                                                        <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary tabular-nums">{members.length}</span>
                                                                    </div>
                                                                    <div className="flex items-center gap-1.5 text-xs font-medium">
                                                                        <span className="rounded-full bg-blue-100 px-2 py-0.5 text-blue-700">{maleCount} Male</span>
                                                                        <span className="rounded-full bg-pink-100 px-2 py-0.5 text-pink-700">{femaleCount} Female</span>
                                                                        <span className="rounded-full bg-purple-100 px-2 py-0.5 text-purple-700">{officialCount} Official{officialCount !== 1 ? 's' : ''}</span>
                                                                    </div>
                                                                </div>
                                                                {members.length > 0 ? (
                                                                    <div className="divide-y overflow-hidden rounded-lg border bg-background">
                                                                        {members.map((m) => {
                                                                            const rc = squadRoleConfig[m.role] ?? { label: m.role, class: 'bg-gray-100 text-gray-600' };
                                                                            if (editingMemberId === m.id) {
                                                                                return (
                                                                                    <div key={m.id} className="px-3 py-2">
                                                                                        <SquadEditForm epId={ep.id} member={m}
                                                                                            onCancel={() => setEditingMemberId(null)} />
                                                                                    </div>
                                                                                );
                                                                            }
                                                                            return (
                                                                                <div key={m.id} className="group flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2">
                                                                                    <span className={`w-28 shrink-0 rounded-full px-2 py-0.5 text-center text-xs font-semibold ${rc.class}`}>{rc.label}</span>
                                                                                    <span className="text-sm font-medium">{formatPersonName(m.name, locale)}</span>
                                                                                    {m.matrix_no && <span className="tabular-nums text-xs text-muted-foreground">{m.matrix_no}</span>}
                                                                                    {m.phone && <span className="inline-flex items-center gap-1 text-xs text-muted-foreground"><Phone className="size-3" />{m.phone}</span>}
                                                                                    {canManageThisSquad && (
                                                                                        <span className="ml-auto flex items-center gap-1 opacity-100 transition sm:opacity-0 sm:group-hover:opacity-100">
                                                                                            <Button variant="outline" size="sm" className="h-7 px-2 text-xs" onClick={() => setEditingMemberId(m.id)}>
                                                                                             <Pencil className="size-3 mr-1" /> {t('Edit')}
                                                                                             </Button>
                                                                                             <Button variant="outline" size="sm" className="h-7 px-2 text-xs text-destructive hover:bg-destructive hover:text-destructive-foreground"
                                                                                                 onClick={() => setSquadDeleteTarget({ epId: ep.id, memberId: m.id, memberName: m.name })}>
                                                                                                 <Trash2 className="size-3 mr-1" /> {t('Remove')}
                                                                                            </Button>
                                                                                        </span>
                                                                                    )}
                                                                                </div>
                                                                            );
                                                                        })}
                                                                    </div>
                                                                ) : (
                                                                    <div className="rounded-lg border border-dashed bg-background px-4 py-6 text-center">
                                                                        <p className="text-sm font-medium text-muted-foreground">{t('No squad members yet')}</p>
                                                                        <p className="mt-0.5 text-xs text-muted-foreground/70">{t('Officials should be added first, followed by athletes.')}</p>
                                                                    </div>
                                                                )}
                                                                {!isConfirmed && canManageSquad && (
                                                                    <p className="mt-3 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                                                        <Clock className="mt-0.5 size-3.5 shrink-0" />
                                                                        <span><strong>{t('Pending approval.')}</strong> {t('Squad members can only be added after this registration is confirmed.')}</span>
                                                                    </p>
                                                                )}
                                                                {canManageThisSquad && <SquadAddForm epId={ep.id} />}
                                                            </div>
                                                        </TableCell>
                                                    </TableRow>
                                                )}
                                            </Fragment>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                    </div>
                )
            )}

            {/* === TAB: Events (Grid or Table) === */}
            {activeTab === 'events' && (
                events.length === 0 ? (
                    <EmptyState
                        icon={CalendarDays}
                        title="No events available"
                        description="Events will appear here once they are created."
                    />
                ) : viewMode === 'table' ? (
                    <Card>
                        <CardContent className="p-0">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Event')}</TableHead>
                                        <TableHead>{t('Sport / Category')}</TableHead>
                                        <TableHead>{t('Tournament')}</TableHead>
                                        <TableHead>{t('Registered')}</TableHead>
                                        <TableHead className="w-24" />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {events.map((evt) => {
                                        const regEntry = eventRegistry.find(e => e.event.id === evt.id);
                                        const isRegistered = regEntry?.isRegistered ?? false;
                                        const registrations = regEntry?.registrations ?? [];
                                        const deadline = effectiveDeadline(evt);
                                        const deadlinePassed = deadline && new Date(deadline) < new Date();
                                        const registrationNotOpen = effectiveStart() && new Date(effectiveStart() as string) > new Date();
                                        return (
                                            <TableRow key={evt.id}>
                                                <TableCell className="text-sm font-medium">{displayName(evt.name, locale)}</TableCell>
                                                <TableCell className="text-xs text-muted-foreground">{displayName(evt.sport?.name, locale)}{evt.sport_category?.name ? ` / ${displayName(evt.sport_category.name, locale)}` : ''}</TableCell>
                                                <TableCell className="text-xs text-muted-foreground">{displayName(evt.tournament?.name, locale) || '-'}</TableCell>
                                                <TableCell className="text-xs">{isRegistered ? `${registrations.length} faculty` : '-'}</TableCell>
                                                <TableCell>
                                                    {isFacultyRepresentative ? (
                                                         isRegistered ? <span className="text-xs font-medium text-emerald-600">{t('Registered')}</span> : registrationNotOpen
                                                             ? <span className="text-xs text-amber-700">Opens {formatEventDate(effectiveStart())}</span> : deadlinePassed
                                                             ? <span className="text-xs text-destructive">{t('Deadline passed')}</span>
                                                             : <Button variant="outline" size="sm" onClick={() => quickRegister(evt.id)} className="h-7 text-xs">{t('Register')}</Button>
                                                    ) : (
                                                         <Button variant="outline" size="sm" onClick={() => setAddTarget({ id: '', name: displayName(evt.name, locale) })} className="h-7 text-xs">
                                                             <Plus className="size-3 mr-1" /> {t('Add')}
                                                         </Button>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                ) : viewMode === 'list' ? (
                    <div className="space-y-2">
                        {events.map((evt) => {
                            const regEntry = eventRegistry.find((entry) => entry.event.id === evt.id);
                            const isRegistered = regEntry?.isRegistered ?? false;
                            const registration = regEntry?.registrations[0]?.ep;
                            const deadline = effectiveDeadline(evt);
                            const deadlinePassed = Boolean(deadline && new Date(deadline) < new Date());
                            const registrationNotOpen = Boolean(effectiveStart() && new Date(effectiveStart() as string) > new Date());
                            const cfg = registration ? (statusConfig[registration.status] ?? statusConfig.pending) : null;

                            return (
                                <div key={evt.id} className="flex flex-col gap-3 rounded-xl border bg-card p-3 shadow-sm transition hover:border-primary/30 hover:shadow-md sm:flex-row sm:items-center sm:p-4">
                                    <SportMark sport={evt.sport} />
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h3 className="truncate text-sm font-semibold">{displayName(evt.name, locale)}</h3>
                                            {cfg && <Badge variant={cfg.variant} className="gap-1.5 text-xs"><span className={`size-1.5 rounded-full ${statusDot[registration?.status ?? ''] ?? 'bg-muted-foreground'}`} />{cfg.label}</Badge>}
                                        </div>
                                        <p className="mt-1 truncate text-xs text-muted-foreground">{displayName(evt.sport?.name, locale)}{evt.sport_category?.name ? ` · ${displayName(evt.sport_category.name, locale)}` : ''} · {displayName(evt.tournament?.name, locale) || t('Tournament')}</p>
                                        <p className={`mt-1 flex items-center gap-1 text-xs ${deadlinePassed ? 'font-medium text-rose-600' : registrationNotOpen ? 'font-medium text-amber-700' : 'text-muted-foreground'}`}>
                                            <Clock className="size-3.5" />
                                            {registrationNotOpen ? `${t('Registration opens')} ${formatEventDate(effectiveStart())}` : deadline ? `${t('Registration closes')} ${formatEventDate(deadline)}` : t('No registration deadline set')}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2 sm:ml-auto">
                                        {isRegistered ? (
                                            <span className="text-xs font-medium text-emerald-700">{t('Registered')}</span>
                                        ) : registrationNotOpen ? (
                                            <span className="text-xs font-medium text-amber-700">{t('Not open yet')}</span>
                                        ) : deadlinePassed ? (
                                            <span className="text-xs font-medium text-rose-600">{t('Deadline passed')}</span>
                                        ) : (
                                            <Button variant="outline" size="sm" onClick={() => quickRegister(evt.id)}><Plus className="mr-1.5 size-3.5" />{t('Register')}</Button>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                ) : (
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
                        {events.map((evt) => {
                            const regEntry = eventRegistry.find(e => e.event.id === evt.id);
                            const isRegistered = regEntry?.isRegistered ?? false;
                            const registrations = regEntry?.registrations ?? [];
                            const deadline = effectiveDeadline(evt);
                            const deadlinePassed = deadline && new Date(deadline) < new Date();
                            const registrationNotOpen = Boolean(effectiveStart() && new Date(effectiveStart() as string) > new Date());

                            return (
                                <div key={evt.id} className={`rounded-lg border bg-card text-card-foreground shadow-xs overflow-hidden ${getSportBorder(displayName(evt.sport?.name, locale))} border-l-4`}>
                                    <div className="px-3 py-2.5 flex items-center gap-2">
                                        <SportMark sport={evt.sport} />
                                        <div className="min-w-0 flex-1 leading-tight">
                                            <div className="text-sm font-semibold truncate">{displayName(evt.name, locale)}</div>
                                            <div className="text-xs text-muted-foreground truncate">{displayName(evt.sport?.name, locale)}{evt.sport_category?.name ? ` · ${displayName(evt.sport_category.name, locale)}` : ''}</div>
                                            <div className="mt-1 truncate text-[11px] text-muted-foreground/80">
                                                {displayName(evt.tournament?.name, locale) || t('Tournament')}
                                                {deadline && ` · ${t('Closes')} ${formatEventDate(deadline)}`}
                                            </div>
                                        </div>
                                        {isFacultyRepresentative ? (
                                            !isRegistered && !deadlinePassed && !registrationNotOpen && (
                                                <Button variant="outline" size="sm" onClick={() => quickRegister(evt.id)} className="h-7 text-xs px-2.5 shrink-0">
                                                    <Plus className="size-3 mr-0.5" />{t('Register')}
                                                </Button>
                                            )
                                        ) : (
                                            <Button variant="outline" size="sm" onClick={() => setAddTarget({ id: '', name: displayName(evt.name, locale) })} className="h-7 text-xs px-2.5 shrink-0">
                                                <Plus className="size-3 mr-0.5" />{t('Add')}
                                            </Button>
                                        )}
                                    </div>
                                    {isRegistered && (
                                        <div className="border-t px-3 py-1.5 bg-muted/20">
                                            {registrations.map(({ participant: p, ep }) => {
                                                const cfg = statusConfig[ep.status] ?? statusConfig.pending;
                                                return (
                                                    <div key={ep.id} className="flex items-center gap-2 py-1 text-xs group">
                                                        <span className="truncate flex-1 min-w-0 font-medium">{facultyName(p, locale)}</span>
                                                        <Badge variant={cfg.variant} className="gap-1 h-4 text-xs px-1 shrink-0">
                                                            <span className={`size-1 rounded-full ${statusDot[ep.status] ?? 'bg-muted-foreground'}`} />
                                                            {cfg.label}
                                                        </Badge>
                                                        <button onClick={() => setUnregTarget({ id: ep.id, participantName: facultyName(p, locale), eventName: displayName(evt.name, locale) })}
                                                            className="inline-flex size-4 items-center justify-center rounded-full text-muted-foreground opacity-0 group-hover:opacity-100 hover:bg-destructive hover:text-destructive-foreground shrink-0" title="Unregister">
                                                            <X className="size-2.5" />
                                                        </button>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                    {!isRegistered && deadlinePassed && (
                                        <div className="border-t bg-rose-50/70 px-3 py-2 text-xs font-medium text-rose-700">{t('Registration deadline passed')}</div>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                )
            )}

            <div className="mt-4">
                <Pagination paginator={participantsProp} />
            </div>

            <AddEventDialog open={!!addTarget} onClose={() => setAddTarget(null)}
                participantId={addTarget?.id ?? ''} participantName={addTarget?.name ?? ''}
                events={events}
                participants={isFacultyRepresentative ? undefined : faculties} />

            <ConfirmDialog
                open={!!unregTarget}
                onOpenChange={(open) => { if (!open) setUnregTarget(null); }}
                title={`${t('Unregister')} ${unregTarget?.participantName ?? ''}?`}
                description={<>{t('Remove')} <strong>{unregTarget?.participantName ?? ''}</strong> {t('from')} <strong>{unregTarget?.eventName ?? ''}</strong>? {t('This action cannot be undone.')}</>}
                confirmLabel={t('Yes, Unregister')}
                cancelLabel={t('Cancel')}
                destructive
                onConfirm={handleUnregister}
            />

            <ConfirmDialog
                open={!!rejectTarget}
                onOpenChange={(open) => { if (!open) setRejectTarget(null); }}
                title={t('Reject registration?')}
                description={<>{t('Reject')} <strong>{rejectTarget?.participantName ?? ''}</strong> {t('from')} <strong>{rejectTarget?.eventName ?? ''}</strong>? {t('The faculty representative will be notified.')}</>}
                confirmLabel={t('Yes, Reject')}
                cancelLabel={t('Cancel')}
                destructive
                onConfirm={rejectRegistration}
            />

            <BatchStatusDialog open={batchStatusAction !== null} action={batchStatusAction ?? 'confirmed'}
                rows={selectedRegistrationRows} onClose={() => setBatchStatusAction(null)} onConfirm={handleBatchStatus} />

            <ImportDialog open={importOpen} onClose={() => setImportOpen(false)}
                participantId={isFacultyRepresentative ? (auth?.user?.participant_id ?? '') : ''}
                faculties={isFacultyRepresentative ? undefined : faculties} />

            <ConfirmDialog
                open={!!squadDeleteTarget}
                onOpenChange={(open) => { if (!open) setSquadDeleteTarget(null); }}
                title={t('Remove squad member?')}
                description={<>{t('Remove')} <strong>{squadDeleteTarget?.memberName ?? ''}</strong> {t('from the squad?')} {t('This action cannot be undone.')}</>}
                confirmLabel={t('Yes, Remove')}
                cancelLabel={t('Cancel')}
                destructive
                onConfirm={handleSquadDelete}
            />
        </AuthenticatedLayout>
    );
}
