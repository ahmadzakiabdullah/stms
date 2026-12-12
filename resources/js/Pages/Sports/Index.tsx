import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { EmptyState } from '@/components/EmptyState';
import SafeImage from '@/components/SafeImage';
import { PageHeader } from '@/components/PageHeader';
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
import { Head, router, usePage } from '@inertiajs/react';
import { Controller, useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { ChevronDown, ChevronRight, Pencil, Plus, Save, Search, Trash2, X, FileText, Upload, ExternalLink } from 'lucide-react';
import { Fragment, FormEvent, useEffect, useRef, useState } from 'react';
import Pagination from '@/components/Pagination';
import { SportIcon } from '@/lib/sportIcons';
import type { Paginated, Sport, SportCategory, SportDocument, Session } from '@/types';
import { useI18n } from '@/lib/i18n';

// League (round robin) rules, stored on the sport's scoring_profile and read by
// App\Support\LeagueRules. Keys match LeagueRules::TIEBREAKERS.
const TIEBREAKER_OPTIONS = [
    { value: 'goal_difference', label: 'Score difference' },
    { value: 'goals_for', label: 'Total score for' },
    { value: 'head_to_head', label: 'Head-to-head' },
    { value: 'wins', label: 'Most wins' },
    { value: 'sonneborn_berger', label: 'Sonneborn-Berger' },
] as const;
const TIEBREAKER_SLOTS = 4;
const DEFAULT_TIEBREAKERS = ['goal_difference', 'goals_for'];
const padTiebreakers = (values: string[]) => [...values, ...Array(TIEBREAKER_SLOTS).fill('')].slice(0, TIEBREAKER_SLOTS);
const leaguePoints = z.preprocess(
    (v) => (v === '' || v === null || v === undefined ? NaN : Number(v)),
    z.number({ message: 'Enter a number' }).min(-100).max(100).multipleOf(0.5, 'Use whole or half points'),
);
// Max Score as a limit, or null for none. Older sports stored 0 (or "0") for
// "no limit"; loading that into the form as-is failed its min-1 check on save.
const scoreLimit = (value: unknown): number | null => {
    const limit = Number(value);
    return Number.isInteger(limit) && limit > 0 ? limit : null;
};

const defaultLeague = { score_step: '1' as const, win_points: 3, draw_points: 1, loss_points: 0, tiebreakers: padTiebreakers(DEFAULT_TIEBREAKERS) };

const sportSchema = z.object({
    name: z.string().min(1, 'Name is required').max(255),
    name_ms: z.string().max(255).optional().default(''),
    slug: z.string().min(1, 'Slug is required').regex(/^[a-zA-Z0-9_-]+$/, 'Slug must be alpha-numeric with dashes or underscores'),
    icon: z.string().optional().default(''),
    scoring_mode: z.enum(['none', 'individual']).default('none'),
    score_unit: z.string().optional().default('points'),
    // An empty field means "no limit" and must stay null: z.coerce.number() turns '' into 0.
    max_score: z.preprocess(
        (v) => (v === '' || v === null || v === undefined || Number.isNaN(v) ? null : Number(v)),
        z.number().int().min(1).max(999).nullable(),
    ),
    allow_draw: z.boolean().default(true),
    scoring_event_types: z.string().optional().default('goal'),
    score_step: z.enum(['1', '0.5']).default('1'),
    win_points: leaguePoints,
    draw_points: leaguePoints,
    loss_points: leaguePoints,
    tiebreakers: z.array(z.string()).length(TIEBREAKER_SLOTS),
    is_active: z.boolean(),
});

type SportForm = z.infer<typeof sportSchema>;

const categorySchema = z.object({
    name: z.string().min(1, 'Name is required').max(255),
    name_ms: z.string().max(255).optional().default(''),
    slug: z.string().regex(/^[a-zA-Z0-9_-]+$/, 'Slug must be alpha-numeric with dashes or underscores').optional().default(''),
    quota_mode: z.enum(['gender_based', 'open_total', 'mixed_total']).default('gender_based'),
    max_athletes_total: z.union([z.coerce.number().int().min(0), z.literal(''), z.literal(undefined)]).optional().transform(v => v === '' || v === undefined ? null : v),
    max_male_athletes: z.union([z.coerce.number().int().min(0), z.literal(''), z.literal(undefined)]).optional().transform(v => v === '' || v === undefined ? null : v),
    max_female_athletes: z.union([z.coerce.number().int().min(0), z.literal(''), z.literal(undefined)]).optional().transform(v => v === '' || v === undefined ? null : v),
    min_male_athletes: z.union([z.coerce.number().int().min(0), z.literal(''), z.literal(undefined)]).optional().transform(v => v === '' || v === undefined ? null : v),
    min_female_athletes: z.union([z.coerce.number().int().min(0), z.literal(''), z.literal(undefined)]).optional().transform(v => v === '' || v === undefined ? null : v),
    max_officials: z.union([z.coerce.number().int().min(0), z.literal(''), z.literal(undefined)]).optional().transform(v => v === '' || v === undefined ? null : v),
});

type CategoryForm = z.infer<typeof categorySchema>;

interface SportsIndexProps {
    sports: Paginated<Sport> | Sport[];
    sessions?: Session[];
}

export default function SportsIndex({ sports: sportsProp, sessions = [] }: SportsIndexProps) {
    const { isSuperAdmin = false } = usePage().props;
    const { t } = useI18n();
    const [open, setOpen] = useState(false);
    const [editingSport, setEditingSport] = useState<Sport | null>(null);
    const [deleteSport, setDeleteSport] = useState<Sport | null>(null);
    const [expandedId, setExpandedId] = useState<string | null>(null);
    const [serverError, setServerError] = useState<string | null>(null);
    const [search, setSearch] = useState(() => new URLSearchParams(window.location.search).get('search') ?? '');
    const [iconFile, setIconFile] = useState<File | null>(null);
    const [documentSport, setDocumentSport] = useState<Sport | null>(null);
    const [documentTitle, setDocumentTitle] = useState('');
    const [documentSession, setDocumentSession] = useState('');
    const [documentFile, setDocumentFile] = useState<File | null>(null);
    const [deleteDocumentTarget, setDeleteDocumentTarget] = useState<SportDocument | null>(null);

    // ── Category dialog state ──
    const [catOpen, setCatOpen] = useState(false);
    const [editingCat, setEditingCat] = useState<SportCategory | null>(null);
    const [deleteCat, setDeleteCat] = useState<SportCategory | null>(null);
    const [catSportId, setCatSportId] = useState<string>('');
    const [catServerError, setCatServerError] = useState<string | null>(null);

    const sports = Array.isArray(sportsProp) ? sportsProp : (sportsProp?.data ?? []);

    const applySearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(route('sports.index'), search.trim() ? { search: search.trim() } : {}, { preserveState: true, preserveScroll: true, replace: true });
    };
    const clearSearch = () => { setSearch(''); router.get(route('sports.index'), {}, { preserveState: true, preserveScroll: true, replace: true }); };

    // ── Sport form ──
    const autoSlugRef = useRef(true);
    const slugify = (val: string) =>
        val.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');

    const sportForm = useForm<z.input<typeof sportSchema>, unknown, SportForm>({
        resolver: zodResolver(sportSchema),
        defaultValues: { name: '', name_ms: '', slug: '', icon: '', scoring_mode: 'none', score_unit: 'points', max_score: null, allow_draw: true, scoring_event_types: 'goal', ...defaultLeague, is_active: true },
    });
    const { register, control, handleSubmit, reset, watch, setValue, formState: { errors, isSubmitting } } = sportForm;
    const name = watch('name');
    const iconValue = watch('icon');
    const iconPreview = iconFile ? URL.createObjectURL(iconFile) : iconValue;

    useEffect(() => {
        if (!editingSport && autoSlugRef.current && name) {
            setValue('slug', slugify(name));
        }
    }, [name, editingSport, setValue]);

    const openCreate = () => {
        setEditingSport(null);
        setServerError(null);
        setIconFile(null);
        autoSlugRef.current = true;
        reset({ name: '', name_ms: '', slug: '', icon: '', scoring_mode: 'none', score_unit: 'points', max_score: null, allow_draw: true, scoring_event_types: 'goal', ...defaultLeague, is_active: true });
        setOpen(true);
    };

    const openEdit = (sport: Sport) => {
        setEditingSport(sport);
        setServerError(null);
        setIconFile(null);
        autoSlugRef.current = false;
        reset({
            name: sport.name,
            name_ms: sport.name_ms || '',
            slug: sport.slug,
            icon: sport.icon || '',
            scoring_mode: sport.scoring_mode === 'individual' ? 'individual' : 'none',
            score_unit: sport.scoring_profile?.score_unit ?? 'points',
            max_score: scoreLimit(sport.scoring_profile?.max_score),
            allow_draw: sport.scoring_profile?.allow_draw ?? true,
            scoring_event_types: sport.scoring_profile?.scoring_event_types?.join(', ') ?? 'goal',
            score_step: Number(sport.scoring_profile?.score_step) === 0.5 ? '0.5' : '1',
            win_points: sport.scoring_profile?.league?.win_points ?? 3,
            draw_points: sport.scoring_profile?.league?.draw_points ?? 1,
            loss_points: sport.scoring_profile?.league?.loss_points ?? 0,
            tiebreakers: padTiebreakers(sport.scoring_profile?.league?.tiebreakers ?? DEFAULT_TIEBREAKERS),
            is_active: sport.is_active,
        });
        setOpen(true);
    };

    const closeDialog = () => {
        setOpen(false);
        setEditingSport(null);
        setServerError(null);
        setIconFile(null);
        reset();
    };

    const onSubmit = (formData: SportForm) => {
        setServerError(null);

        const fd = new FormData();
        fd.append('name', formData.name);
        fd.append('name_ms', formData.name_ms || '');
        fd.append('slug', formData.slug);
        fd.append('icon', formData.icon ?? '');
        fd.append('scoring_mode', formData.scoring_mode);
        fd.append('scoring_profile[score_unit]', formData.score_unit || 'points');
        if (formData.max_score !== null && formData.max_score !== undefined) {
            fd.append('scoring_profile[max_score]', String(formData.max_score));
        }
        fd.append('scoring_profile[allow_draw]', formData.allow_draw ? '1' : '0');
        formData.scoring_event_types
            .split(',')
            .map((value) => value.trim())
            .filter(Boolean)
            .forEach((value, index) => fd.append(`scoring_profile[scoring_event_types][${index}]`, value));
        fd.append('scoring_profile[score_step]', formData.score_step);
        fd.append('scoring_profile[league][win_points]', String(formData.win_points));
        fd.append('scoring_profile[league][draw_points]', String(formData.draw_points));
        fd.append('scoring_profile[league][loss_points]', String(formData.loss_points));
        [...new Set(formData.tiebreakers.filter(Boolean))]
            .forEach((value, index) => fd.append(`scoring_profile[league][tiebreakers][${index}]`, value));
        fd.append('is_active', formData.is_active ? '1' : '0');
        if (iconFile) {
            fd.append('icon_file', iconFile);
        }
        if (editingSport) {
            fd.append('_method', 'put');
        }

        const cb = {
            onSuccess: () => closeDialog(),
            onError: (err: Record<string, string>) => setServerError(Object.values(err).join(', ')),
        };
        if (editingSport) {
            router.post(route('sports.update', editingSport.slug), fd, cb);
        } else {
            router.post(route('sports.store'), fd, cb);
        }
    };

    const handleDelete = () => {
        if (!deleteSport) return;
        router.delete(route('sports.destroy', deleteSport.slug), {
            preserveScroll: true,
            onSuccess: () => setDeleteSport(null),
        });
    };

    // ── Category form ──
    const catForm = useForm<z.input<typeof categorySchema>, unknown, CategoryForm>({
        resolver: zodResolver(categorySchema),
        defaultValues: {
            name: '',
            name_ms: '',
            slug: '',
            quota_mode: 'gender_based',
            max_athletes_total: null,
            max_male_athletes: null,
            max_female_athletes: null,
            min_male_athletes: null,
            min_female_athletes: null,
            max_officials: null,
        },
    });
    const { register: catReg, control: catControl, handleSubmit: catSubmit, reset: catReset, setValue: catSetValue, watch: catWatch, formState: { errors: catErrors, isSubmitting: catSubmitting } } = catForm;
    const catName = catWatch('name');
    const catQuotaMode = catWatch('quota_mode');

    const categoryQuotaSummary = (category: SportCategory) => {
        if (category.quota_mode !== 'gender_based' && category.max_athletes_total !== null) {
            const minimums = category.min_male_athletes || category.min_female_athletes
                ? `, min M ${category.min_male_athletes ?? 0}, min F ${category.min_female_athletes ?? 0}`
                : '';

            return `${category.max_athletes_total} total${minimums}`;
        }

        return `M ${category.max_male_athletes ?? '-'} / F ${category.max_female_athletes ?? '-'}`;
    };

    useEffect(() => {
        if (!editingCat && catName) {
            catSetValue('slug', slugify(catName));
        }
    }, [catName, editingCat, catSetValue]);

    const openCatCreate = (sportId: string) => {
        setCatSportId(sportId);
        setEditingCat(null);
        setCatServerError(null);
        catReset({
            name: '',
            slug: '',
            quota_mode: 'gender_based',
            max_athletes_total: null,
            max_male_athletes: null,
            max_female_athletes: null,
            min_male_athletes: null,
            min_female_athletes: null,
            max_officials: null,
        });
        setCatOpen(true);
    };

    const openCatEdit = (cat: SportCategory) => {
        setCatSportId(cat.sport_id);
        setEditingCat(cat);
        setCatServerError(null);
        catReset({
            name: cat.name,
            name_ms: cat.name_ms || '',
            slug: cat.slug,
            quota_mode: cat.quota_mode ?? 'gender_based',
            max_athletes_total: cat.max_athletes_total,
            max_male_athletes: cat.max_male_athletes,
            max_female_athletes: cat.max_female_athletes,
            min_male_athletes: cat.min_male_athletes,
            min_female_athletes: cat.min_female_athletes,
            max_officials: cat.max_officials,
        });
        setCatOpen(true);
    };

    const closeCatDialog = () => {
        setCatOpen(false);
        setEditingCat(null);
        setCatServerError(null);
        catReset();
    };

    const onCatSubmit = (formData: CategoryForm) => {
        setCatServerError(null);
        const cb = {
            onSuccess: () => { closeCatDialog(); router.reload({ only: ['sports'] }); },
            onError: (err: Record<string, string>) => setCatServerError(Object.values(err).join(', ')),
        };
        if (editingCat) {
            router.put(route('sport-categories.update', editingCat.id), { ...formData, sport_id: catSportId }, cb);
        } else {
            router.post(route('sport-categories.store'), { ...formData, sport_id: catSportId }, cb);
        }
    };

    const handleCatDelete = () => {
        if (!deleteCat) return;
        router.delete(route('sport-categories.destroy', deleteCat.id), {
            preserveScroll: true,
            onSuccess: () => { setDeleteCat(null); router.reload({ only: ['sports'] }); },
        });
    };

    const toggleExpand = (id: string) => {
        setExpandedId(expandedId === id ? null : id);
    };
    const scoringSummary = (sport: Sport) => {
        const unit = sport.scoring_profile?.score_unit ?? 'points';
        const max = scoreLimit(sport.scoring_profile?.max_score);
        const draw = sport.scoring_profile?.allow_draw === false ? 'no draws' : 'draws ok';
        const events = sport.scoring_profile?.scoring_event_types?.length ? sport.scoring_profile.scoring_event_types.join(', ') : 'goal';

        const league = sport.scoring_profile?.league;
        const step = Number(sport.scoring_profile?.score_step) === 0.5 ? '; half points' : '';
        const table = `; league ${league?.win_points ?? 3}/${league?.draw_points ?? 1}/${league?.loss_points ?? 0}`;

        return sport.scoring_mode === 'individual'
            ? `Individual ${unit}; events: ${events}${max !== null && max !== undefined ? `; max ${max}` : ''}; ${draw}${step}${table}`
            : `Team ${unit}${max !== null && max !== undefined ? `; max ${max}` : ''}; ${draw}${step}${table}`;
    };
    const uploadDocument = (event: FormEvent) => { event.preventDefault(); if (!documentSport || !documentFile) return; const fd = new FormData(); fd.append('title', documentTitle); fd.append('session_id', documentSession); fd.append('document', documentFile); fd.append('is_published', '1'); router.post(route('sports.documents.store', documentSport.slug), fd, { forceFormData: true, onSuccess: () => { setDocumentSport(null); router.reload({ only: ['sports'] }); } }); };
    const deleteDocument = (document: SportDocument) => setDeleteDocumentTarget(document);
    const confirmDeleteDocument = () => { if (!deleteDocumentTarget) return; router.delete(route('sports.documents.destroy', deleteDocumentTarget.id), { preserveScroll: true, onFinish: () => setDeleteDocumentTarget(null) }); };

    return (
        <AuthenticatedLayout
            header={
                <PageHeader
                    title={t('Sports')}
                    description={t('Manage sports and their categories')}
                    actions={isSuperAdmin && (
                        <Button onClick={openCreate}>
                            <Plus className="mr-2 size-4" />
                            {t('Add Sport')}
                        </Button>
                    )}
                />
            }
        >
            <Head title={t('Sports')} />

            <Card>
                <CardHeader>
                    <CardTitle>{t('Sports List')}</CardTitle>
                    <CardDescription>
                        {t('Click a sport to view...')}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form onSubmit={applySearch} className="mb-4 flex gap-2">
                        <div className="relative flex-1"><Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" /><Input value={search} onChange={(event) => setSearch(event.target.value)} placeholder={t('Search sports...')} className="pl-9 pr-9" aria-label={t('Search sports')} />{search && <button type="button" onClick={clearSearch} className="absolute right-2 top-1/2 -translate-y-1/2" aria-label={t('Clear search')}><X className="size-4" /></button>}</div>
                        <Button type="submit" variant="secondary">{t('Search')}</Button>
                    </form>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="w-8" />
                                <TableHead>{t('Name')}</TableHead>
                                <TableHead>{t('Slug')}</TableHead>
                                <TableHead>{t('Scoring')}</TableHead>
                                <TableHead>{t('Categories')}</TableHead>
                                <TableHead>{t('Status')}</TableHead>
                                {isSuperAdmin && <TableHead className="text-right">{t('Actions')}</TableHead>}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {sports.length === 0 && (
                                <TableRow>
                                    <TableCell colSpan={isSuperAdmin ? 7 : 6} className="text-center text-muted-foreground">
                                        <EmptyState title={search ? t('No sports match your search.') : t('No sports yet.')} />
                                    </TableCell>
                                </TableRow>
                            )}
                            {sports.map((sport) => (
                                <Fragment key={sport.id}>
                                    <TableRow className="cursor-pointer" onClick={() => toggleExpand(sport.id)}>
                                        <TableCell>
                                            {expandedId === sport.id
                                                ? <ChevronDown className="size-4 text-muted-foreground" />
                                                : <ChevronRight className="size-4 text-muted-foreground" />}
                                        </TableCell>
                                        <TableCell className="font-medium">
                                            <span className="flex items-center gap-2">
                                                <SafeImage
                                                    src={sport.icon}
                                                    alt=""
                                                    className="size-5 rounded object-contain"
                                                    fallback={<span data-sport-fallback className="flex size-6 items-center justify-center rounded-md bg-muted text-muted-foreground"><SportIcon name={sport.name} className="text-sm leading-none" /></span>}
                                                />
                                                {sport.name}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            <code className="rounded bg-muted px-1.5 py-0.5 text-xs">{sport.slug}</code>
                                        </TableCell>
                                        <TableCell className="max-w-64 text-xs text-muted-foreground">
                                            {scoringSummary(sport)}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="secondary" className="text-xs">
                                                {(sport.categories?.length ?? 0)} {t('categories')}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            <span
                                                className={
                                                    sport.is_active
                                                        ? 'rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-700'
                                                        : 'rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600'
                                                }
                                            >
                                                {sport.is_active ? t('Active') : t('Inactive')}
                                            </span>
                                        </TableCell>
                                        {isSuperAdmin && (
                                        <TableCell className="text-right space-x-2">
                                            <Button variant="outline" size="sm" onClick={(e) => { e.stopPropagation(); openEdit(sport); }}>
                                                <Pencil className="mr-1 size-3" /> {t('Edit')}
                                            </Button>
                                            <Button variant="destructive" size="sm" onClick={(e) => { e.stopPropagation(); setDeleteSport(sport); }}>
                                                <Trash2 className="mr-1 size-3" /> {t('Delete')}
                                            </Button>
                                        </TableCell>
                                        )}
                                    </TableRow>
                                    {expandedId === sport.id && (
                                        <TableRow>
                                            <TableCell colSpan={isSuperAdmin ? 7 : 6} className="bg-muted/30 p-0">
                                                <div className="px-6 py-4">
                                                    <div className="flex items-center justify-between mb-3">
                                                         <h4 className="text-sm font-medium">{t('Categories')}</h4>
                                                        {isSuperAdmin && (
                                                         <Button size="sm" variant="outline" onClick={() => openCatCreate(sport.id)}>
                                                             <Plus className="mr-1 size-3" /> {t('Add Category')}
                                                         </Button>
                                                        )}
                                                    </div>
                                                    <div className="mb-4 rounded-lg border bg-background p-3">
                                                        <div className="mb-2 flex items-center justify-between"><h5 className="flex items-center gap-2 text-sm font-medium"><FileText className="size-4" /> {t('Documents')}</h5>{isSuperAdmin && <Button size="sm" variant="outline" onClick={() => setDocumentSport(sport)}><Upload className="mr-1 size-3" /> {t('Upload')}</Button>}</div>
                                                        {(sport.documents?.length ?? 0) === 0 ? <p className="text-sm text-muted-foreground">{t('No documents yet.')}</p> : sport.documents?.map((doc) => <div key={doc.id} className="flex items-center justify-between border-t py-2 text-sm"><span><span className="font-medium">{doc.title}</span><span className="ml-2 text-xs text-muted-foreground">{doc.file_name}</span></span><span className="flex gap-1"><a href={doc.url} target="_blank" rel="noopener noreferrer"><Button type="button" size="sm" variant="ghost"><ExternalLink className="mr-1 size-3" />{t('View')}</Button></a>{isSuperAdmin && <Button type="button" size="sm" variant="ghost" className="text-destructive" onClick={() => deleteDocument(doc)}><Trash2 className="size-3" /></Button>}</span></div>)}
                                                    </div>
                                                    {(sport.categories?.length ?? 0) === 0 ? (
                                                        <p className="text-sm text-muted-foreground">{t('No categories yet for this sport.')}</p>
                                                    ) : (
                                                        <div className="space-y-1">
                                                            {sport.categories?.map((cat) => (
                                                                <div key={cat.id} className="flex items-center justify-between rounded border bg-background px-3 py-2 text-sm">
                                                                    <div>
                                                                        <span className="font-medium">{cat.name}</span>
                                                                        <code className="ml-2 rounded bg-muted px-1.5 py-0.5 text-xs">{cat.slug}</code>
                                                                        <span className="ml-2 text-xs text-muted-foreground">
                                                                            {categoryQuotaSummary(cat)}
                                                                        </span>
                                                                    </div>
                                                                    {isSuperAdmin && (
                                                                    <div className="space-x-1">
                                                                        <Button variant="ghost" size="sm" onClick={() => openCatEdit(cat)}>
                                                                            <Pencil className="size-3" />
                                                                        </Button>
                                                                        <Button variant="ghost" size="sm" className="text-destructive" onClick={() => setDeleteCat(cat)}>
                                                                            <Trash2 className="size-3" />
                                                                        </Button>
                                                                    </div>
                                                                    )}
                                                                </div>
                                                            ))}
                                                        </div>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    )}
                                </Fragment>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>

                <Pagination paginator={sportsProp} />
            </Card>

            {isSuperAdmin && (
                <>
            <Dialog open={!!documentSport} onOpenChange={(open) => !open && setDocumentSport(null)}>
                <DialogContent><form onSubmit={uploadDocument}><DialogHeader><DialogTitle>{t('Upload Sport Document')}</DialogTitle><DialogDescription>{documentSport?.name}</DialogDescription></DialogHeader><div className="grid gap-4 py-4"><div className="grid gap-2"><Label htmlFor="document-title">{t('Title')}</Label><Input id="document-title" value={documentTitle} onChange={(e) => setDocumentTitle(e.target.value)} required /></div><div className="grid gap-2"><Label>{t('Session')}</Label><Select value={documentSession} onValueChange={setDocumentSession}><SelectTrigger><SelectValue placeholder={t('Select session')} /></SelectTrigger><SelectContent>{sessions.map((session) => <SelectItem key={session.id} value={session.id}>{session.name}</SelectItem>)}</SelectContent></Select></div><div className="grid gap-2"><Label htmlFor="document-file">{t('PDF or Markdown file')}</Label><Input id="document-file" type="file" accept=".pdf,.md,.markdown,application/pdf,text/markdown" onChange={(e) => setDocumentFile(e.target.files?.[0] ?? null)} required /><p className="text-xs text-muted-foreground">{t('Maximum 10 MB.')}</p></div></div><DialogFooter><Button type="button" variant="outline" onClick={() => setDocumentSport(null)}>{t('Cancel')}</Button><Button type="submit" disabled={!documentFile || !documentTitle || !documentSession}><Upload className="mr-2 size-4" />{t('Upload')}</Button></DialogFooter></form></DialogContent>
            </Dialog>
            {/* ── Sport CRUD dialogs ── */}
            <Dialog open={open} onOpenChange={(isOpen) => { if (!isOpen) closeDialog(); }}>
                <DialogContent>
                    <form onSubmit={handleSubmit(onSubmit)}>
                        <DialogHeader>
                            <DialogTitle>{editingSport ? t('Edit Sport') : t('Create New Sport')}</DialogTitle>
                            <DialogDescription>
                                {editingSport ? t('Update sport information.') : t('Sports are the foundation for categories and events.')}
                            </DialogDescription>
                        </DialogHeader>

                        {serverError && (
                            <div className="mt-4 rounded-md bg-red-50 p-3 text-sm text-red-700">
                                {serverError}
                            </div>
                        )}

                        <div className="grid gap-4 py-4">
                            <div className="grid gap-2">
                                <Label htmlFor="name">{t('Sport Name')}</Label>
                                <Input id="name" {...register('name')} placeholder={t('e.g. Badminton')} required />
                                {errors.name && <p className="text-sm text-destructive">{errors.name.message}</p>}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="name_ms">{t('Sport Name (Bahasa Malaysia)')}</Label>
                                <Input id="name_ms" {...register('name_ms')} placeholder={t('Optional Malay name')} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="slug">{t('Slug (unique)')}</Label>
                                <Input
                                    id="slug" {...register('slug')} placeholder={t('badminton')} required
                                    onChange={(e) => { autoSlugRef.current = false; register('slug').onChange(e); }}
                                />
                                {errors.slug && <p className="text-sm text-destructive">{errors.slug.message}</p>}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="icon">{t('Icon URL (optional)')}</Label>
                                <Input id="icon" {...register('icon')} placeholder="https://cdn.simpleicons.org/badminton or any image URL" />
                                <p className="text-xs text-muted-foreground">
                                    Paste an image link from any icon provider (Simple Icons, Font Awesome CDN, emoji CDN, etc.).
                                </p>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="icon-file">{t('Or upload an icon image')}</Label>
                                <Input
                                    id="icon-file"
                                    type="file"
                                    accept="image/png,image/jpeg,image/svg+xml,image/webp"
                                    onChange={(e) => setIconFile(e.target.files?.[0] ?? null)}
                                />
                                {iconPreview && (
                                    <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                        <img src={iconPreview} alt="Icon preview" className="size-6 rounded border object-contain" />
                                        {t('Preview')}
                                    </div>
                                )}
                            </div>
                            <div className="border-t pt-4">
                                <h4 className="mb-3 text-sm font-medium">{t('Scoring Profile')}</h4>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="scoring_mode">{t('Scoring Mode')}</Label>
                                        <Controller
                                            control={control}
                                            name="scoring_mode"
                                            render={({ field }) => (
                                                <Select value={field.value} onValueChange={field.onChange}>
                                                    <SelectTrigger id="scoring_mode" className="h-9 w-full">
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="none">{t('Team score only')}</SelectItem>
                                                        <SelectItem value="individual">{t('Track individual scorers')}</SelectItem>
                                                    </SelectContent>
                                                </Select>
                                            )}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="score_unit">{t('Score Unit')}</Label>
                                        <Input id="score_unit" {...register('score_unit')} placeholder="points" />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="max_score">{t('Max Score')}</Label>
                                        <Input id="max_score" type="number" min="0" max="999" {...register('max_score')} placeholder={t('No limit')} />
                                        {errors.max_score && <p className="text-sm text-destructive">{String(errors.max_score.message ?? '')}</p>}
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="scoring_event_types">{t('Scoring Event Types')}</Label>
                                        <Input id="scoring_event_types" {...register('scoring_event_types')} placeholder="goal, penalty" />
                                        <p className="text-xs text-muted-foreground">{t('Comma-separated keys for individual scoring events.')}</p>
                                    </div>
                                </div>
                                <label className="mt-3 flex items-center gap-2 text-sm">
                                    <input type="checkbox" {...register('allow_draw')} /> {t('Allow draw results')}
                                </label>
                                <div className="mt-4 grid gap-3 border-t pt-4">
                                    <div>
                                        <p className="text-sm font-medium">{t('League table')}</p>
                                        <p className="text-xs text-muted-foreground">{t('Points per match result and the order of tiebreakers when points are level.')}</p>
                                    </div>
                                    <div className="grid gap-2 sm:max-w-xs">
                                        <Label htmlFor="score_step">{t('Score step')}</Label>
                                        <select id="score_step" {...register('score_step')} className="h-9 rounded-md border border-input bg-background px-3 text-sm">
                                            <option value="1">{t('Whole numbers (1, 2, 3)')}</option>
                                            <option value="0.5">{t('Half points (0.5, 1, 1.5), e.g. chess')}</option>
                                        </select>
                                    </div>
                                    <div className="grid grid-cols-3 gap-3">
                                        {(['win_points', 'draw_points', 'loss_points'] as const).map((field) => (
                                            <div key={field} className="grid gap-2">
                                                <Label htmlFor={field}>{t({ win_points: 'Win points', draw_points: 'Draw points', loss_points: 'Loss points' }[field])}</Label>
                                                <Input id={field} type="number" step="0.5" min="-100" max="100" {...register(field)} />
                                                {errors[field] && <p className="text-sm text-destructive">{t(String(errors[field]?.message ?? ''))}</p>}
                                            </div>
                                        ))}
                                    </div>
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {Array.from({ length: TIEBREAKER_SLOTS }, (_, index) => (
                                            <div key={index} className="grid gap-2">
                                                <Label htmlFor={`tiebreaker_${index}`}>{t('Tiebreaker')} {index + 1}</Label>
                                                <select id={`tiebreaker_${index}`} {...register(`tiebreakers.${index}` as const)} className="h-9 rounded-md border border-input bg-background px-3 text-sm">
                                                    <option value="">{t('None')}</option>
                                                    {TIEBREAKER_OPTIONS.map((option) => <option key={option.value} value={option.value}>{t(option.label)}</option>)}
                                                </select>
                                            </div>
                                        ))}
                                    </div>
                                    <p className="text-xs text-muted-foreground">{t('Chess: win 1, draw 0.5, loss 0; tiebreakers total score for (board points), head-to-head, Sonneborn-Berger.')}</p>
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="is_active">{t('Status')}</Label>
                                <label className="flex items-center gap-2 text-sm">
                                    <input type="checkbox" {...register('is_active')} /> {t('Active')}
                                </label>
                            </div>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={closeDialog}>{t('Cancel')}</Button>
                            <Button type="submit" disabled={isSubmitting}>
                                <Save className="mr-2 size-4" /> {editingSport ? t('Update') : t('Save')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={!!deleteSport}
                onOpenChange={(open) => !open && setDeleteSport(null)}
                title={t('Delete Sport?')}
                description={<>{t('Are you sure you want to delete')} <strong>{deleteSport?.name}</strong>? {t('This action cannot be undone.')}</>}
                confirmLabel={t('Yes, Delete')}
                cancelLabel={t('Cancel')}
                destructive
                processing={isSubmitting}
                onConfirm={handleDelete}
            />

            <ConfirmDialog
                open={!!deleteDocumentTarget}
                onOpenChange={(open) => !open && setDeleteDocumentTarget(null)}
                title={t('Delete Document?')}
                description={<>{t('Are you sure you want to delete')} <strong>{deleteDocumentTarget?.title}</strong>? {t('This action cannot be undone.')}</>}
                confirmLabel={t('Yes, Delete')}
                cancelLabel={t('Cancel')}
                destructive
                onConfirm={confirmDeleteDocument}
            />

            {/* ── Category CRUD dialogs ── */}
            <Dialog open={catOpen} onOpenChange={(isOpen) => { if (!isOpen) closeCatDialog(); }}>
                <DialogContent className="max-h-[90vh] overflow-y-auto">
                    <form onSubmit={catSubmit(onCatSubmit)}>
                        <DialogHeader>
                            <DialogTitle>{editingCat ? t('Edit Category') : t('Add Category')}</DialogTitle>
                            <DialogDescription>
                                {sports.find(s => s.id === catSportId)?.name
                                    ? `${t('Category for')} ${sports.find(s => s.id === catSportId)!.name}`
                                    : t('Create a new category under this sport')}
                            </DialogDescription>
                        </DialogHeader>

                        {catServerError && (
                            <div className="mt-4 rounded-md bg-red-50 p-3 text-sm text-red-700">
                                {catServerError}
                            </div>
                        )}

                        <div className="grid gap-4 py-4">
                            <div className="grid gap-2">
                                <Label htmlFor="cat-name">{t('Category Name')}</Label>
                                <Input id="cat-name" {...catReg('name')} placeholder={t("e.g. Men's Singles")} required />
                                {catErrors.name && <p className="text-sm text-destructive">{catErrors.name.message}</p>}
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="cat-name-ms">{t('Category Name (Bahasa Malaysia)')}</Label>
                                <Input id="cat-name-ms" {...catReg('name_ms')} placeholder={t('Optional Malay name')} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="cat-slug">{t('Slug (unique per sport)')}</Label>
                                <Input id="cat-slug" {...catReg('slug')} placeholder={t('mens-singles')} />
                                {catErrors.slug && <p className="text-sm text-destructive">{catErrors.slug.message}</p>}
                            </div>

                            <div className="border-t pt-4">
                                <h4 className="mb-3 text-sm font-medium">{t('Quota / Participant Limits')}</h4>
                                <div className="mb-3 grid gap-2">
                                    <Label htmlFor="cat-quota-mode">{t('Quota Mode')}</Label>
                                    <Controller
                                        control={catControl}
                                        name="quota_mode"
                                        render={({ field }) => (
                                            <Select value={field.value} onValueChange={field.onChange}>
                                                <SelectTrigger id="cat-quota-mode" className="h-9 w-full">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="gender_based">{t('Gender based')}</SelectItem>
                                                    <SelectItem value="open_total">{t('Open total')}</SelectItem>
                                                    <SelectItem value="mixed_total">{t('Mixed total with minimums')}</SelectItem>
                                                </SelectContent>
                                            </Select>
                                        )}
                                    />
                                </div>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    {catQuotaMode !== 'gender_based' && (
                                    <div className="grid gap-2">
                                        <Label htmlFor="cat-max-total">{t('Max Total Athletes')}</Label>
                                        <Input
                                            id="cat-max-total"
                                            type="number"
                                            min="0"
                                            {...catReg('max_athletes_total')}
                                            placeholder="e.g. 6"
                                        />
                                        {catErrors.max_athletes_total && <p className="text-sm text-destructive">{String(catErrors.max_athletes_total.message ?? '')}</p>}
                                    </div>
                                    )}
                                    <div className="grid gap-2">
                                        <Label htmlFor="cat-max-male">{t('Max Male Athletes')}</Label>
                                        <Input id="cat-max-male" type="number" min="0" {...catReg('max_male_athletes')} placeholder="e.g. 12" />
                                        {catErrors.max_male_athletes && <p className="text-sm text-destructive">{String(catErrors.max_male_athletes.message ?? '')}</p>}
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="cat-max-female">{t('Max Female Athletes')}</Label>
                                        <Input id="cat-max-female" type="number" min="0" {...catReg('max_female_athletes')} placeholder="e.g. 12" />
                                        {catErrors.max_female_athletes && <p className="text-sm text-destructive">{String(catErrors.max_female_athletes.message ?? '')}</p>}
                                    </div>
                                    {catQuotaMode === 'mixed_total' && (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="cat-min-male">{t('Min Male Athletes')}</Label>
                                            <Input
                                                id="cat-min-male"
                                                type="number"
                                                min="0"
                                                {...catReg('min_male_athletes')}
                                                placeholder="e.g. 2"
                                            />
                                            {catErrors.min_male_athletes && <p className="text-sm text-destructive">{String(catErrors.min_male_athletes.message ?? '')}</p>}
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="cat-min-female">{t('Min Female Athletes')}</Label>
                                            <Input
                                                id="cat-min-female"
                                                type="number"
                                                min="0"
                                                {...catReg('min_female_athletes')}
                                                placeholder="e.g. 2"
                                            />
                                            {catErrors.min_female_athletes && <p className="text-sm text-destructive">{String(catErrors.min_female_athletes.message ?? '')}</p>}
                                        </div>
                                    </>
                                    )}
                                    <div className="grid gap-2">
                                        <Label htmlFor="cat-max-officials">{t('Max Officials')}</Label>
                                        <Input id="cat-max-officials" type="number" min="0" {...catReg('max_officials')} placeholder="e.g. 5" />
                                        {catErrors.max_officials && <p className="text-sm text-destructive">{String(catErrors.max_officials.message ?? '')}</p>}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={closeCatDialog}>{t('Cancel')}</Button>
                            <Button type="submit" disabled={catSubmitting}>
                                <Save className="mr-2 size-4" /> {editingCat ? t('Update') : t('Save')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={!!deleteCat} onOpenChange={(isOpen) => !isOpen && setDeleteCat(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('Delete Category?')}</DialogTitle>
                        <DialogDescription>
                            Are you sure you want to delete <strong>{deleteCat?.name}</strong>? This action cannot be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDeleteCat(null)}>{t('Cancel')}</Button>
                        <Button variant="destructive" onClick={handleCatDelete} disabled={catSubmitting}>{t('Yes, Delete Category')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            </>
            )}

            <div className="mt-6 text-xs text-muted-foreground">
                M2: Sports with inline category management. Use the Categories menu for full category listing.
            </div>
        </AuthenticatedLayout>
    );
}
