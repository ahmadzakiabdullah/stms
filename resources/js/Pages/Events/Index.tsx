import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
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
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Controller, useFieldArray, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Eye, Pencil, Plus, RefreshCw, RotateCcw, Save, Search, Target, Timer, Trash2, Trash, X } from 'lucide-react';
import { useState } from 'react';
import Pagination from '@/components/Pagination';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { EmptyState } from '@/components/EmptyState';
import { PageHeader } from '@/components/PageHeader';
import { matchProgress } from '@/lib/matchProgress';
import { useI18n } from '@/lib/i18n';
import type { Event, Tournament, Sport, SportCategory, Paginated } from '@/types';

const eventSchema = z.object({
    tournament_id: z.string().min(1, 'Tournament is required'),
    sport_id: z.string().min(1, 'Sport is required'),
    sport_category_id: z.string().min(1, 'Category is required'),
    name: z.string().min(1, 'Name is required'),
    name_ms: z.string().max(255).optional().default(''),
    slug: z.string().optional().default(''),
    description: z.string().optional().default(''),
    venues: z.array(z.object({ value: z.string() })).optional().default([]),
    venue_units: z.array(z.object({ value: z.string() })).optional().default([]),
    match_duration_minutes: z.string().regex(/^\d*$/, 'Enter whole minutes').optional().default(''),
    start_date: z.string().min(1, 'Start date is required'),
    end_date: z.string().optional().default(''),
    is_active: z.boolean(),
    format: z.string().optional().default(''),
    pool_size: z.coerce.number().min(2).max(32).optional().default(4),
    qualifiers_per_pool: z.coerce.number().min(1).max(16).optional().default(2),
    performance_order: z.string().optional().default(''),
});

type EventForm = z.infer<typeof eventSchema>;

interface EventRow extends Omit<Event, 'tournament' | 'sport' | 'sport_category'> {
    tournament?: { name: string } | null;
    sport?: { name: string } | null;
    sport_category?: { name: string; name_ms?: string | null } | null;
}

interface EventsIndexProps {
    events: Paginated<EventRow> | EventRow[];
    tournaments?: Tournament[];
    sports?: Sport[];
    categories?: SportCategory[];
    usedCategoryIds?: Record<string, string[]>;
}

export default function EventsIndex({ events: eventsProp, tournaments: tournamentsProp = [], sports: sportsProp = [], categories: categoriesProp = [], usedCategoryIds = {} }: EventsIndexProps) {
    const { isSuperAdmin = false } = usePage().props;
    const { locale, t } = useI18n();
    const [open, setOpen] = useState(false);
    const [editingEvent, setEditingEvent] = useState<EventRow | null>(null);
    const [deleteEvent, setDeleteEvent] = useState<EventRow | null>(null);
    const [selectedIds, setSelectedIds] = useState<Set<string>>(new Set());
    const [batchDelete, setBatchDelete] = useState(false);
    const [batchDeleteReason, setBatchDeleteReason] = useState('');
    const [drawEvent, setDrawEvent] = useState<EventRow | null>(null);
    const [redrawEvent, setRedrawEvent] = useState<EventRow | null>(null);
    const [resetDrawEvent, setResetDrawEvent] = useState<EventRow | null>(null);
    const [drawFormat, setDrawFormat] = useState('group_knockout');
    const [search, setSearch] = useState(() => new URLSearchParams(window.location.search).get('search') ?? '');

    const events = Array.isArray(eventsProp) ? eventsProp : (eventsProp?.data ?? []);
    const tournaments = Array.isArray(tournamentsProp) ? tournamentsProp : (tournamentsProp ?? []);
    const sports = Array.isArray(sportsProp) ? sportsProp : (sportsProp ?? []);
    const categories = Array.isArray(categoriesProp) ? categoriesProp : (categoriesProp ?? []);
    const selectedEvents = events.filter((event) => selectedIds.has(event.id));

    const applySearch = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(route('events.index'), search.trim() ? { search: search.trim() } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const clearSearch = () => {
        setSearch('');
        router.get(route('events.index'), {}, { preserveState: true, preserveScroll: true, replace: true });
    };

    const { register, handleSubmit, reset, watch, setValue, control, formState: { errors, isSubmitting } } = useForm<z.input<typeof eventSchema>, unknown, EventForm>({
        resolver: zodResolver(eventSchema),
        defaultValues: {
            tournament_id: '',
            sport_id: '',
            sport_category_id: '',
            name: '',
            name_ms: '',
            slug: '',
            description: '',
            venues: [],
            venue_units: [],
            match_duration_minutes: '',
            start_date: '',
            end_date: '',
            is_active: true,
            format: '',
            pool_size: 4,
            qualifiers_per_pool: 2,
            performance_order: '',
        },
    });

    const { fields: venueFields, append: appendVenue, remove: removeVenue } = useFieldArray({ control, name: 'venues' });
    const { fields: unitFields, append: appendUnit, remove: removeUnit } = useFieldArray({ control, name: 'venue_units' });
    const [serverErrors, setServerErrors] = useState<Record<string, string>>({});

    const selectedTournamentId = watch('tournament_id');
    const selectedSportId = watch('sport_id');
    const selectedFormat = watch('format');

    const formatLabel = (format?: string | null) => {
        const map: Record<string, string> = {
            group_knockout: t('Group Knockout'),
            league: t('League'),
            knockout: t('Knockout'),
            timed: t('Timed (fastest wins)'),
            scored: t('Scored (highest wins)'),
            placings: t('Place count (1st to 4th)'),
            race_points: t('Race points (most points wins)'),
        };
        return format ? map[format] || format : t('Not set');
    };

    const formatDetail = (event: EventRow) => {
        const format = (event as any).format;

        if (!format) {
            return t('No draw config');
        }

        if (format === 'group_knockout') {
            return `${event.pool_size ?? 4}/pool, ${event.qualifiers_per_pool ?? 2} qualify`;
        }

        if (format === 'league') {
            return `${event.pool_size ?? 4}/pool`;
        }

        if (format === 'timed') {
            return (event as any).performance_order === 'desc' ? t('Highest value ranks first') : t('Fastest time ranks first');
        }

        if (format === 'scored') {
            return t('Highest score ranks first');
        }

        if (format === 'placings') {
            return t('Most 1st places ranks first, then 2nd, 3rd and 4th');
        }

        if (format === 'race_points') {
            return t('Most points ranks first');
        }

        if (format === 'seeded_knockout') {
            return t('Qualification score, then seeded knockout');
        }

        return t('Direct elimination');
    };

const formatForDateInput = (dateStr: string | null | undefined) => {
        if (!dateStr) return '';
        return dateStr.split('T')[0];
    };

    const selectedTournament = tournaments.find(t => t.id === selectedTournamentId);

    const filteredSports = selectedTournament?.sports?.length
        ? sports.filter(s => selectedTournament.sports!.some(ts => ts.id === s.id))
        : sports;

    const usedCatIds = selectedTournamentId && selectedSportId
        ? (usedCategoryIds[`${selectedTournamentId}:${selectedSportId}`] ?? [])
        : [];

    const filteredCategories = categories.filter(
        (c) => (!selectedSportId || c.sport_id === selectedSportId)
            && (!usedCatIds.includes(c.id) || editingEvent?.sport_category_id === c.id)
    );

    const onTournamentChange = (value: string) => {
        const tid = value === 'none' ? '' : value;
        setValue('tournament_id', tid);
        setValue('sport_id', '');
        setValue('sport_category_id', '');
        const t = tournaments.find(t => t.id === tid);
        if (t) {
            setValue('start_date', formatForDateInput(t.start_date));
            setValue('end_date', formatForDateInput(t.end_date));
        }
    };

    const openCreate = () => {
        setEditingEvent(null);
        reset({
            tournament_id: '',
            sport_id: '',
            sport_category_id: '',
            name: '',
            name_ms: '',
            slug: '',
            description: '',
            venues: [],
            venue_units: [],
            match_duration_minutes: '',
            start_date: '',
            end_date: '',
            is_active: true,
            format: '',
            pool_size: 4,
            qualifiers_per_pool: 2,
            performance_order: '',
        });
        setOpen(true);
    };

    const openEdit = (event: EventRow) => {
        setEditingEvent(event);

        reset({
            tournament_id: event.tournament_id,
            sport_id: event.sport_id,
            sport_category_id: event.sport_category_id,
            name: event.name,
            name_ms: event.name_ms || '',
            slug: event.slug,
            description: event.description || '',
            venues: (event.venues ?? []).map((value) => ({ value })),
            venue_units: (event.venue_units ?? []).map((value) => ({ value })),
            match_duration_minutes: event.match_duration_minutes ? String(event.match_duration_minutes) : '',
            start_date: formatForDateInput(event.start_date),
            end_date: formatForDateInput(event.end_date),
            is_active: event.is_active,
            format: (event as any).format || '',
            pool_size: (event as any).pool_size ?? 4,
            qualifiers_per_pool: (event as any).qualifiers_per_pool ?? 2,
            performance_order: (event as any).performance_order || '',
        });
        setOpen(true);
    };

    const closeDialog = () => {
        setOpen(false);
        setEditingEvent(null);
        setServerErrors({});
        reset();
    };

    const onSubmit = (formData: EventForm) => {
        const duration = formData.match_duration_minutes.trim();
        const payload = {
            ...formData,
            venues: formData.venues.map((item) => item.value),
            venue_units: formData.venue_units.map((item) => item.value),
            match_duration_minutes: duration === '' ? null : Number(duration),
        };
        const options = {
            onSuccess: () => closeDialog(),
            onError: (errs: Record<string, string>) => setServerErrors(errs),
        };
        setServerErrors({});
        if (editingEvent) {
            router.put(route('events.update', editingEvent.slug), payload, options);
        } else {
            router.post(route('events.store'), payload, options);
        }
    };

    const handleDelete = () => {
        if (!deleteEvent) return;
        router.delete(route('events.destroy', deleteEvent.slug), {
            preserveScroll: true,
            onSuccess: () => setDeleteEvent(null),
        });
    };

    const toggleSelect = (id: string) => {
        setSelectedIds(prev => {
            const next = new Set(prev);
            if (next.has(id)) next.delete(id); else next.add(id);
            return next;
        });
    };

    const toggleSelectAll = () => {
        if (selectedIds.size === events.length) {
            setSelectedIds(new Set());
        } else {
            setSelectedIds(new Set(events.map(e => e.id)));
        }
    };

    const resolveFormat = (event: EventRow) => {
        const existing = ['league', 'group_knockout', 'knockout'].includes((event as any).format)
            ? (event as any).format
            : 'group_knockout';
        return existing;
    };

    const handleDraw = (event: EventRow) => {
        setDrawFormat(resolveFormat(event));
        setDrawEvent(event);
    };

    const submitRedraw = () => {
        const e = redrawEvent;
        setRedrawEvent(null);
        if (e) router.post(route('events.draw', e.slug), { format: resolveFormat(e) }, { preserveScroll: true });
    };

    const submitResetDraw = () => {
        const e = resetDrawEvent;
        setResetDrawEvent(null);
        if (e) router.post(route('events.reset-draw', e.slug), {}, { preserveScroll: true });
    };

    const handleBatchDelete = () => {
        router.post(route('events.batch-destroy'), { ids: Array.from(selectedIds), reason: batchDeleteReason.trim() }, {
            preserveScroll: true,
            onSuccess: () => { setSelectedIds(new Set()); setBatchDeleteReason(''); setBatchDelete(false); },
        });
    };

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    title={t('Events')}
                    description={t('Specific competitions within tournaments (Sport + Category)')}
                    actions={
                    <Dialog open={open} onOpenChange={(isOpen) => {
                        if (!isOpen) closeDialog();
                        else setOpen(true);
                    }}>
                        {isSuperAdmin && (
                        <DialogTrigger asChild>
                            <Button onClick={openCreate} disabled={tournaments.length === 0}>
                                <Plus className="mr-2 size-4" />
                                {t('Add Event')}
                            </Button>
                        </DialogTrigger>
                        )}
                        <DialogContent className="max-h-[90vh] sm:max-w-lg overflow-y-auto">
                            <form onSubmit={handleSubmit(onSubmit)}>
                                <DialogHeader>
                                    <DialogTitle>{editingEvent ? t('Edit Event') : t('Create New Event')}</DialogTitle>
                                    <DialogDescription>
                                        {t('Events tie a tournament to a specific sport and category.')}
                                    </DialogDescription>
                                </DialogHeader>

                                <div className="grid gap-4 py-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="tournament_id">{t('Tournament')}</Label>
                                        <Select
                                            value={selectedTournamentId || 'none'}
                                            onValueChange={onTournamentChange}
                                            disabled={!!editingEvent}
                                        >
                                            <SelectTrigger id="tournament_id" className="h-9 w-full">
                                                <SelectValue placeholder={t('Select Tournament')} />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="none">{t('Select Tournament')}</SelectItem>
                                                {tournaments.map((t) => (
                                                    <SelectItem key={t.id} value={t.id}>{t.name}</SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        {errors.tournament_id && <p className="text-sm text-destructive">{errors.tournament_id.message}</p>}
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="sport_id">{t('Sport')}</Label>
                                        <Select
                                            value={selectedSportId || 'none'}
                                            onValueChange={(value) => { setValue('sport_id', value === 'none' ? '' : value); setValue('sport_category_id', ''); }}
                                        >
                                            <SelectTrigger id="sport_id" className="h-9 w-full">
                                                <SelectValue placeholder={t('Select Sport')} />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="none">{t('Select Sport')}</SelectItem>
                                                {filteredSports.map((s) => (
                                                    <SelectItem key={s.id} value={s.id}>{s.name}</SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        {filteredSports.length === 0 && selectedTournamentId && (
                                            <p className="text-xs text-amber-600">{t('No sports assigned')}</p>
                                        )}
                                        {errors.sport_id && <p className="text-sm text-destructive">{errors.sport_id.message}</p>}
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="sport_category_id">{t('Category')}</Label>
                                        <Controller
                                            control={control}
                                            name="sport_category_id"
                                            render={({ field }) => (
                                                <Select value={field.value || 'none'} onValueChange={(v) => field.onChange(v === 'none' ? '' : v)}>
                                                    <SelectTrigger id="sport_category_id" className="h-9 w-full">
                                                        <SelectValue placeholder={t('Select Category')} />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="none">{t('Select Category')}</SelectItem>
                                                        {filteredCategories.map((c) => (
                                                            <SelectItem key={c.id} value={c.id}>{c.name}</SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                            )}
                                        />
                                        {filteredCategories.length === 0 && selectedSportId && !editingEvent && (
                                            <p className="text-xs text-amber-600">{t('Categories already used')}</p>
                                        )}
                                        {errors.sport_category_id && <p className="text-sm text-destructive">{errors.sport_category_id.message}</p>}
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="name">{t('Event Name')}</Label>
                                        <Input
                                            id="name"
                                            {...register('name')}
                                            placeholder="e.g. Men's Football - Group A"
                                            required
                                        />
                                        <Label htmlFor="name_ms">{t('Event Name (Bahasa Malaysia)')}</Label>
                                        <Input id="name_ms" {...register('name_ms')} placeholder={t('Optional Malay name')} />
                                        {errors.name && <p className="text-sm text-destructive">{errors.name.message}</p>}
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="slug">{t('Slug')}</Label>
                                        <Input
                                            id="slug"
                                            {...register('slug')}
                                            placeholder="mens-football-group-a"
                                        />
                                        {errors.slug && <p className="text-sm text-destructive">{errors.slug.message}</p>}
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="description">{t('Description')}</Label>
                                        <textarea
                                            id="description"
                                            className="flex min-h-[60px] w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                                            {...register('description')}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label>{t('Venues')}</Label>
                                        <div className="space-y-2">
                                            {venueFields.map((field, index) => (
                                                <div key={field.id} className="flex items-center gap-2">
                                                    <Input placeholder={index === 0 ? t('Main Stadium') : t('Alternative venue')} {...register(`venues.${index}.value`)} />
                                                    <Button type="button" variant="ghost" size="icon" onClick={() => removeVenue(index)} aria-label={t('Remove venue')}>
                                                        <X className="size-4" />
                                                    </Button>
                                                </div>
                                            ))}
                                        </div>
                                        <Button type="button" variant="outline" onClick={() => appendVenue({ value: '' })} className="w-fit">
                                            <Plus className="mr-2 size-4" />
                                            {t('Add venue')}
                                        </Button>
                                        {Object.entries(serverErrors).filter(([key]) => key === 'venues' || key.startsWith('venues.')).map(([key, message]) => <p key={key} className="text-sm text-destructive">{message}</p>)}
                                    </div>

                                    <div className="grid gap-2">
                                        <Label>{t('Courts / tables')}</Label>
                                        <p className="text-xs text-muted-foreground">{t('Courts, tables, boards or lanes inside the venue. Matches on different courts can run at the same time.')}</p>
                                        <div className="space-y-2">
                                            {unitFields.map((field, index) => (
                                                <div key={field.id} className="flex items-center gap-2">
                                                    <Input placeholder={t('e.g. Court 1')} maxLength={100} {...register(`venue_units.${index}.value`)} />
                                                    <Button type="button" variant="ghost" size="icon" onClick={() => removeUnit(index)} aria-label={t('Remove court / table')}>
                                                        <X className="size-4" />
                                                    </Button>
                                                </div>
                                            ))}
                                        </div>
                                        <Button type="button" variant="outline" onClick={() => appendUnit({ value: '' })} className="w-fit">
                                            <Plus className="mr-2 size-4" />
                                            {t('Add court / table')}
                                        </Button>
                                        {Object.entries(serverErrors).filter(([key]) => key === 'venue_units' || key.startsWith('venue_units.')).map(([key, message]) => <p key={key} className="text-sm text-destructive">{message}</p>)}
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="match_duration_minutes">{t('Match duration (minutes)')}</Label>
                                        <Input id="match_duration_minutes" type="number" min={5} max={600} step={1} inputMode="numeric" placeholder="120" {...register('match_duration_minutes')} />
                                        <p className="text-xs text-muted-foreground">{t('Used to detect schedule clashes on the same court or for the same team. Leave empty to use 120 minutes.')}</p>
                                        {errors.match_duration_minutes && <p className="text-sm text-destructive">{errors.match_duration_minutes.message}</p>}
                                        {serverErrors.match_duration_minutes && <p className="text-sm text-destructive">{serverErrors.match_duration_minutes}</p>}
                                    </div>

                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label htmlFor="start_date">{t('Start Date')}</Label>
                                            <Input
                                                id="start_date"
                                                type="date"
                                                value={watch('start_date')}
                                                onChange={(event) => setValue('start_date', event.target.value, { shouldValidate: true })}
                                                required
                                            />
                                            {errors.start_date && <p className="text-sm text-destructive">{errors.start_date.message}</p>}
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="end_date">{t('End Date')}</Label>
                                            <Input
                                                id="end_date"
                                                type="date"
                                                value={watch('end_date')}
                                                onChange={(event) => setValue('end_date', event.target.value, { shouldValidate: true })}
                                            />
                                            {errors.end_date && <p className="text-sm text-destructive">{errors.end_date.message}</p>}
                                        </div>
                                    </div>
                                    <div className="grid gap-4 sm:grid-cols-3">
                                        <div className="grid gap-2">
                                            <Label htmlFor="format">{t('Format')}</Label>
                                            <Controller
                                                control={control}
                                                name="format"
                                                render={({ field }) => (
                                                    <Select value={field.value || 'none'} onValueChange={(v) => field.onChange(v === 'none' ? '' : v)}>
                                                        <SelectTrigger id="format" className="h-9 w-full">
                                                            <SelectValue placeholder={t('No format')} />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="none">{t('No format')}</SelectItem>
                                                            <SelectItem value="league">{t('League (Round Robin)')}</SelectItem>
                                                            <SelectItem value="group_knockout">{t('Group + Knockout')}</SelectItem>
                                                            <SelectItem value="knockout">{t('Knockout')}</SelectItem>
                                                            <SelectItem value="timed">{t('Timed (fastest wins)')}</SelectItem>
                                                            <SelectItem value="scored">{t('Scored (highest wins)')}</SelectItem>
                                                            <SelectItem value="placings">{t('Place count (1st to 4th)')}</SelectItem>
                                                            <SelectItem value="race_points">{t('Race points (most points wins)')}</SelectItem>
                                                            <SelectItem value="seeded_knockout">{t('Qualification + seeded knockout')}</SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                )}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="pool_size">{t('Pool Size')}</Label>
                                            <Input id="pool_size" type="number" min={2} max={32} disabled={selectedFormat === 'timed' || selectedFormat === 'scored' || selectedFormat === 'placings' || selectedFormat === 'race_points' || selectedFormat === 'seeded_knockout'} {...register('pool_size', { valueAsNumber: true })} />
                                            {errors.pool_size && <p className="text-sm text-destructive">{errors.pool_size.message}</p>}
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="qualifiers_per_pool">{t('Qualifiers / Pool')}</Label>
                                            <Input
                                                id="qualifiers_per_pool"
                                                type="number"
                                                min={1}
                                                max={16}
                                                disabled={selectedFormat !== 'group_knockout'}
                                                {...register('qualifiers_per_pool', { valueAsNumber: true })}
                                            />
                                            {errors.qualifiers_per_pool && <p className="text-sm text-destructive">{errors.qualifiers_per_pool.message}</p>}
                                        </div>
                                        {selectedFormat === 'seeded_knockout' && (
                                            <p className="text-xs text-muted-foreground sm:col-span-3">
                                                {t('Record the qualification score of each entry (highest ranks first) under Timed Results. Once approved, generate the bracket on the Matches page: the top 8 play 1v8, 4v5, 2v7 and 3v6, or the top 4 play 1v4 and 2v3. Medals come from the final and 3rd place match.')}
                                            </p>
                                        )}
                                        {selectedFormat === 'scored' && (
                                            <p className="text-xs text-muted-foreground sm:col-span-3">
                                                {t('Record each entry\'s total score (e.g. total pinfall) under Scores. The highest score ranks first, and once approved the top three get the medals. Use the notes for a breakdown such as the score of each game.')}
                                            </p>
                                        )}
                                        {selectedFormat === 'placings' && (
                                            <p className="text-xs text-muted-foreground sm:col-span-3">
                                                {t("For an event decided over several races (e.g. indoor rowing): under Place counts, pick the top four of each race (or type each entry's counts, e.g. 2-0-1-0). Most 1st places ranks first, then 2nd, 3rd and 4th; once approved the top three get the medals.")}
                                            </p>
                                        )}
                                        {selectedFormat === 'race_points' && (
                                            <p className="text-xs text-muted-foreground sm:col-span-3">
                                                {t('For an event decided over several races with points per place (e.g. kayak): under Race points, set each race\'s points for 1st to 4th place, tick the race that breaks a tie, and pick the top four of each race. Most points ranks first; once approved the top three get the medals.')}
                                            </p>
                                        )}
                                        {selectedFormat === 'timed' && (
                                            <div className="grid gap-2 sm:col-span-3">
                                                <Label htmlFor="performance_order">{t('Ranking order')}</Label>
                                                <Controller
                                                    control={control}
                                                    name="performance_order"
                                                    render={({ field }) => (
                                                        <Select value={field.value || 'asc'} onValueChange={field.onChange}>
                                                            <SelectTrigger id="performance_order" className="h-9 w-full">
                                                                <SelectValue />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                <SelectItem value="asc">{t('Fastest time ranks first')}</SelectItem>
                                                                <SelectItem value="desc">{t('Highest value ranks first')}</SelectItem>
                                                            </SelectContent>
                                                        </Select>
                                                    )}
                                                />
                                            </div>
                                        )}
                                    </div>
                                </div>

                                <DialogFooter>
                                    <Button type="button" variant="outline" onClick={closeDialog}>
                                        {t('Cancel')}
                                    </Button>
                                    <Button type="submit" disabled={isSubmitting}>
                                        <Save className="mr-2 size-4" />
                                        {editingEvent ? t('Update') : t('Save')}
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                    }
                />
            }
        >
            <Head title={t('Events')} />

            <Card>
                <CardHeader>
                    <CardTitle>{t('Events List')}</CardTitle>
                    <CardDescription>
                        {t('Events are the concrete matches/competitions under a tournament, sport and category.')}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form onSubmit={applySearch} className="mb-4 flex flex-wrap gap-2">
                        <div className="relative min-w-[240px] flex-1">
                            <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input value={search} onChange={(event) => setSearch(event.target.value)} placeholder={t('Search event, tournament or sport...')} className="pl-9 pr-9" aria-label={t('Search events')} />
                            {search && <button type="button" onClick={clearSearch} className="absolute right-2 top-1/2 -translate-y-1/2 text-muted-foreground" aria-label={t('Clear search')}><X className="size-4" /></button>}
                        </div>
                        <Button type="submit" variant="secondary">{t('Search')}</Button>
                    </form>
                    {isSuperAdmin && selectedIds.size > 0 && (
                        <div className="mb-4 flex items-center gap-2">
                            <span className="text-sm text-muted-foreground">{selectedIds.size} {t('selected')}</span>
                            <Button variant="destructive" size="sm" onClick={() => { setBatchDeleteReason(''); setBatchDelete(true); }}>
                                <Trash className="mr-1 size-3" /> {t('Delete Selected')}
                            </Button>
                        </div>
                    )}
                    <Table>
                        <TableHeader>
                            <TableRow>
                                {isSuperAdmin && <TableHead className="w-10">
                                    <input
                                        type="checkbox"
                                        className="size-4"
                                        checked={events.length > 0 && selectedIds.size === events.length}
                                        onChange={toggleSelectAll}
                                    />
                                </TableHead>}
                                <TableHead>{t('Name')}</TableHead>
                                <TableHead>{t('Tournament')}</TableHead>
                                <TableHead>{t('Sport / Category')}</TableHead>
                                <TableHead>{t('Dates')}</TableHead>
                                <TableHead>{t('Format')}</TableHead>
                                <TableHead>{t('Participation')}</TableHead>
                                <TableHead>{t('Status')}</TableHead>
                                {isSuperAdmin && <TableHead className="text-right">{t('Actions')}</TableHead>}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {events.length === 0 && (
                                <TableRow>
                                    <TableCell colSpan={isSuperAdmin ? 9 : 8} className="text-center text-muted-foreground">
                                        <EmptyState title={search ? t('No events match your search.') : t('No events yet.')} />
                                    </TableCell>
                                </TableRow>
                            )}
                            {events.map((event) => {
                                const ep = matchProgress(event.matches_count ?? 0, event.completed_matches_count ?? 0);

                                return (
                                <TableRow key={event.id}>
                                    {isSuperAdmin && (
                                    <TableCell>
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={selectedIds.has(event.id)}
                                            onChange={() => toggleSelect(event.id)}
                                        />
                                    </TableCell>
                                    )}
                                    <TableCell className="font-medium">{event.name}</TableCell>
                                    <TableCell>{event.tournament?.name || '-'}</TableCell>
                                    <TableCell>
                                        {event.sport?.name} / {event.sport_category?.name}
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {new Date(event.start_date).toLocaleDateString('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric' })} {event.end_date ? `→ ${new Date(event.end_date).toLocaleDateString('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric' })}` : ''}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-col gap-1">
                                            <span className="text-xs font-medium">{formatLabel((event as any).format)}</span>
                                            <span className="text-xs text-muted-foreground">{formatDetail(event)}</span>
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-col gap-1">
                                            <span
                                                className={`inline-flex w-fit items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums ${
                                                    (event.registrations_count ?? 0) === 0
                                                        ? 'bg-red-100 text-red-700'
                                                        : (event.pending_participants_count ?? 0) > 0
                                                            ? 'bg-amber-100 text-amber-700'
                                                            : 'bg-emerald-100 text-emerald-700'
                                                }`}
                                                title={`${event.confirmed_participants_count ?? 0} disahkan${(event.pending_participants_count ?? 0) > 0 ? `, ${event.pending_participants_count} menunggu` : ''}`}
                                            >
                                                {event.registrations_count ?? 0}/{event.participants_count ?? 0}
                                            </span>
                                            {(event.pending_participants_count ?? 0) > 0 && (
                                                <span className="text-xs text-muted-foreground">{event.pending_participants_count} menunggu pengesahan</span>
                                            )}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-col gap-1">
                                            <span className={event.is_active ? 'rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-700' : 'rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600'}>
                                                {event.is_active ? t('Active') : t('Inactive')}
                                            </span>
                                            <span className={`inline-flex w-fit rounded-full px-2 py-0.5 text-xs ${ep.badge}`}>
                                                {ep.label}
                                            </span>
                                            {(event.matches_count ?? 0) > 0 && (
                                                <div className="flex items-center gap-1">
                                                    <div className="h-1 w-16 overflow-hidden rounded-full bg-gray-200">
                                                        <div
                                                            className={`h-full ${ep.bar}`}
                                                            style={{ width: `${ep.pct}%` }}
                                                        />
                                                    </div>
                                                    <span className="text-xs tabular-nums text-muted-foreground">
                                                        {event.completed_matches_count ?? 0}/{event.matches_count ?? 0}
                                                    </span>
                                                </div>
                                            )}
                                        </div>
                                    </TableCell>
                                    {isSuperAdmin && (
                                    <TableCell className="text-right space-x-2">
                                        {(event as any).format === 'timed' ? (
                                            <Link href={route('events.performances', event.slug)}>
                                                <Button variant="secondary" size="sm" title={t('Record and approve times')}>
                                                    <Timer className="mr-1 size-3" /> {t('Timed Results')}
                                                </Button>
                                            </Link>
                                        ) : (event as any).format === 'placings' ? (
                                            <Link href={route('events.performances', event.slug)}>
                                                <Button variant="secondary" size="sm" title={t('Record and approve place counts')}>
                                                    <Timer className="mr-1 size-3" /> {t('Place counts')}
                                                </Button>
                                            </Link>
                                        ) : (event as any).format === 'race_points' ? (
                                            <Link href={route('events.performances', event.slug)}>
                                                <Button variant="secondary" size="sm" title={t('Record and approve the results by race')}>
                                                    <Timer className="mr-1 size-3" /> {t('Race points')}
                                                </Button>
                                            </Link>
                                        ) : (event as any).format === 'scored' ? (
                                            <Link href={route('events.performances', event.slug)}>
                                                <Button variant="secondary" size="sm" title={t('Record and approve scores')}>
                                                    <Timer className="mr-1 size-3" /> {t('Scores')}
                                                </Button>
                                            </Link>
                                        ) : (event as any).format === 'seeded_knockout' ? (<>
                                            <Link href={route('events.performances', event.slug)}>
                                                <Button variant="secondary" size="sm" title={t('Record and approve the qualification scores')}>
                                                    <Timer className="mr-1 size-3" /> {t('Qualification scores')}
                                                </Button>
                                            </Link>
                                            <Link href={route('matches.index', { event: event.slug })}>
                                                <Button variant="outline" size="sm" title={t('Generate and manage the seeded bracket')}>
                                                    <Target className="mr-1 size-3" /> {t('Bracket')}
                                                </Button>
                                            </Link>
                                        </>) : (<>
                                        {(event.pools_count ?? 0) > 0 && (
                                            <Link href={route('events.draw-result', event.slug)}>
                                                <Button variant="secondary" size="sm" title={t('View draw result')}>
                                                    <Eye className="mr-1 size-3" /> {t('View Draw')}
                                                </Button>
                                            </Link>
                                        )}
                                        {(event.pools_count ?? 0) === 0 ? (
                                            <Button variant="outline" size="sm" onClick={() => handleDraw(event)} title={t('Randomly assign participants into groups')}>
                                                <Target className="mr-1 size-3" /> {t('Draw')}
                                            </Button>
                                        ) : (event.matches_count ?? 0) === 0 ? (
                                            <Button variant="outline" size="sm" onClick={() => setRedrawEvent(event)} title={t('Discard the current grouping and draw again')}>
                                                <RefreshCw className="mr-1 size-3" /> {t('Re-draw')}
                                            </Button>
                                        ) : (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="text-red-600 hover:text-red-700"
                                                onClick={() => setResetDrawEvent(event)}
                                                title={t('Delete all groups and fixtures and restart the draw')}
                                            >
                                                <RotateCcw className="mr-1 size-3" /> {t('Reset Draw')}
                                            </Button>
                                        )}
                                        </>)}
                                        <Button variant="outline" size="sm" onClick={() => openEdit(event)}>
                                            <Pencil className="mr-1 size-3" /> {t('Edit')}
                                        </Button>
                                        <Button variant="destructive" size="sm" onClick={() => setDeleteEvent(event)}>
                                            <Trash2 className="mr-1 size-3" /> {t('Delete')}
                                        </Button>
                                    </TableCell>
                                    )}
                                </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                </CardContent>

                <Pagination paginator={eventsProp} />
            </Card>

            {isSuperAdmin && (
                <Dialog open={batchDelete} onOpenChange={(isOpen) => {
                    if (!isOpen) {
                        setBatchDelete(false);
                        setBatchDeleteReason('');
                    }
                }}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('Delete Events')}?</DialogTitle>
                            <DialogDescription>
                                {t('Review the selected events and record a reason before deleting them.')}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="space-y-4 py-2">
                            <div className="rounded-md border bg-muted/30 p-3">
                                <p className="text-sm font-medium">{selectedEvents.length} {t('selected')}</p>
                                <ul className="mt-2 space-y-1 text-sm text-muted-foreground">
                                    {selectedEvents.slice(0, 6).map((event) => (
                                        <li key={event.id} className="truncate">- {event.name}</li>
                                    ))}
                                </ul>
                                {selectedEvents.length > 6 && (
                                    <p className="mt-2 text-xs text-muted-foreground">+{selectedEvents.length - 6} {t('more')}</p>
                                )}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="batch-delete-reason">{t('Reason')}</Label>
                                <textarea
                                    id="batch-delete-reason"
                                    value={batchDeleteReason}
                                    onChange={(event) => setBatchDeleteReason(event.target.value)}
                                    className="min-h-24 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    maxLength={500}
                                    placeholder={t('Example: Duplicate events created during setup review.')}
                                />
                                <p className="text-xs text-muted-foreground">{t('This reason will be stored in the activity log.')}</p>
                            </div>
                        </div>
                        <DialogFooter>
                            <Button variant="outline" onClick={() => setBatchDelete(false)}>
                                {t('Cancel')}
                            </Button>
                            <Button variant="destructive" onClick={handleBatchDelete} disabled={selectedEvents.length === 0 || batchDeleteReason.trim().length < 5}>
                                {t('Yes, Delete All')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}

            {isSuperAdmin && (
            <Dialog open={!!drawEvent} onOpenChange={(o) => { if (!o) setDrawEvent(null); }}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('Draw Groups?')}</DialogTitle>
                        <DialogDescription>
                            Randomly assign confirmed participants into groups for <strong>{drawEvent?.name}</strong>.
                            You can review and adjust the groups before generating fixtures. Any existing grouping will be replaced.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2 py-2">
                        <Label htmlFor="draw_format">{t('Format')}</Label>
                        <Select value={drawFormat} onValueChange={setDrawFormat}>
                            <SelectTrigger id="draw_format" className="h-9 w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="group_knockout">{t('Group + Knockout')}</SelectItem>
                                <SelectItem value="league">{t('League (Round Robin)')}</SelectItem>
                                <SelectItem value="knockout">{t('Knockout')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDrawEvent(null)}>{t('Cancel')}</Button>
                        <Button onClick={() => {
                            const e = drawEvent;
                            setDrawEvent(null);
                            if (e) router.post(route('events.draw', e.slug), { format: drawFormat }, { preserveScroll: true });
                        }}>{t('Yes, Draw')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            )}

            {isSuperAdmin && (
            <Dialog open={!!redrawEvent} onOpenChange={(o) => { if (!o) setRedrawEvent(null); }}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('Re-draw Groups?')}</DialogTitle>
                        <DialogDescription>
                            This will discard the current grouping for <strong>{redrawEvent?.name}</strong> and randomly
                            assign participants into new groups. No fixtures exist yet.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setRedrawEvent(null)}>{t('Cancel')}</Button>
                        <Button onClick={submitRedraw}>{t('Yes, Re-draw')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            )}

            {isSuperAdmin && (
            <Dialog open={!!resetDrawEvent} onOpenChange={(o) => { if (!o) setResetDrawEvent(null); }}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('Reset Draw?')}</DialogTitle>
                        <DialogDescription>
                            Delete all groups and fixtures for <strong>{resetDrawEvent?.name}</strong> and restart the
                            draw from scratch. This cannot be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setResetDrawEvent(null)}>{t('Cancel')}</Button>
                        <Button variant="destructive" onClick={submitResetDraw}>{t('Yes, Reset Draw')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            )}

            {isSuperAdmin && (
            <ConfirmDialog
                open={!!deleteEvent}
                onOpenChange={(open) => !open && setDeleteEvent(null)}
                title={t('Delete Event?')}
                description={<>{t('Are you sure you want to delete')} <strong>{deleteEvent?.name}</strong>? {t('This action cannot be undone.')}</>}
                confirmLabel={t('Yes, Delete')}
                cancelLabel={t('Cancel')}
                destructive
                processing={isSubmitting}
                onConfirm={handleDelete}
            />
            )}

            <div className="mt-6 text-xs text-muted-foreground">
                M2: Event module complete (CRUD + scoped selectors + relations). Part of the core Organization → Session → Tournament → Sport → Event hierarchy.
            </div>
        </AuthenticatedLayout>
    );
}
