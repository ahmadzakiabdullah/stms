import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PageHeader } from '@/components/PageHeader';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useI18n } from '@/lib/i18n';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Download, Eye, FileBadge, Save } from 'lucide-react';
import { type FormEvent } from 'react';

type Readiness = { ready: boolean; reason: 'performances_not_approved' | 'results_pending' | 'no_final_placings' | null; pending: number };
type EventRow = {
    id: string;
    name: string;
    name_ms: string | null;
    sport: string | null;
    sport_ms: string | null;
    category: string | null;
    category_ms: string | null;
    counts: { participation: number; achievement: number; revoked: number };
    readiness: Readiness | null;
};
type Template = {
    serial_prefix: string;
    achievement_ranks: number[];
    signatory_name: string | null;
    signatory_title: string | null;
    has_background: boolean;
    has_signature: boolean;
    public_lookup_enabled: boolean;
    available_ranks: number[];
};
type FacultyRow = { id: string; name: string; name_ms: string | null; count: number };
type Props = {
    sessions: { id: string; name: string }[];
    filters: { session_id: string };
    isFaculty: boolean;
    canManageTemplate: boolean;
    template: Template | null;
    events: EventRow[];
    faculties: FacultyRow[];
    maxPerPdf: number;
};

export default function CertificatesIndex({ sessions, filters, isFaculty, canManageTemplate, template, events, faculties, maxPerPdf }: Props) {
    const { t, locale } = useI18n();
    const localized = (value: string | null, ms: string | null) => (locale === 'ms' ? ms || value : value) || '';

    return (
        <AuthenticatedLayout>
            <Head title={t('Certificates')} />
            <div className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">
                <PageHeader
                    title={t('Certificates')}
                    description={isFaculty ? t('Download the certificates of your faculty, all at once or event by event.') : t('Issue participation and achievement certificates once the results of an event are official.')}
                    actions={sessions.length > 1 ? (
                        <Select value={filters.session_id} onValueChange={(value) => router.get(route('certificates.index'), { session_id: value }, { preserveState: true, replace: true })}>
                            <SelectTrigger className="h-10 w-64 text-sm"><SelectValue /></SelectTrigger>
                            <SelectContent>{sessions.map((session) => <SelectItem key={session.id} value={session.id}>{session.name}</SelectItem>)}</SelectContent>
                        </Select>
                    ) : null}
                />

                {canManageTemplate && template && <TemplateForm sessionId={filters.session_id} template={template} />}

                {faculties.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('Certificates by faculty')}</CardTitle>
                            <CardDescription>{t('Every valid certificate of a faculty in this session, across all sports, ordered by sport and event.')}</CardDescription>
                        </CardHeader>
                        <CardContent className="p-0">
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('Faculty')}</TableHead>
                                            <TableHead className="text-right">{t('Certificates')}</TableHead>
                                            <TableHead className="text-right">{t('Download PDF')}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {faculties.map((faculty) => {
                                            const parts = Math.ceil(faculty.count / maxPerPdf);
                                            return (
                                                <TableRow key={faculty.id}>
                                                    <TableCell className="font-medium">{localized(faculty.name, faculty.name_ms)}</TableCell>
                                                    <TableCell className="text-right tabular-nums">{faculty.count}</TableCell>
                                                    <TableCell>
                                                        <div className="flex flex-wrap justify-end gap-2">
                                                            {Array.from({ length: parts }, (_, index) => (
                                                                <Button key={index} size="sm" variant="outline" asChild>
                                                                    <a href={route('certificates.faculties.pdf', { session: filters.session_id, participant: faculty.id, part: index + 1 })}>
                                                                        <Download className="mr-1.5 size-4" />{parts > 1 ? `${t('PDF')} ${index + 1}/${parts}` : t('PDF')}
                                                                    </a>
                                                                </Button>
                                                            ))}
                                                        </div>
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        })}
                                    </TableBody>
                                </Table>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader><CardTitle className="text-base">{t('Events')}</CardTitle></CardHeader>
                    <CardContent className="p-0">
                        {events.length === 0 ? (
                            <p className="p-6 text-sm text-muted-foreground">{isFaculty ? t('No certificates have been issued to your faculty yet.') : t('No events in this session.')}</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{t('Event')}</TableHead>
                                            {!isFaculty && <TableHead>{t('Status')}</TableHead>}
                                            <TableHead className="text-right">{t('Participation')}</TableHead>
                                            <TableHead className="text-right">{t('Achievement')}</TableHead>
                                            <TableHead className="text-right">{t('Actions')}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {events.map((event) => {
                                            const total = event.counts.participation + event.counts.achievement;
                                            const parts = Math.ceil(total / maxPerPdf);
                                            return (
                                                <TableRow key={event.id}>
                                                    <TableCell>
                                                        <div className="font-medium">{localized(event.name, event.name_ms)}</div>
                                                        <div className="text-xs text-muted-foreground">{[localized(event.sport, event.sport_ms), localized(event.category, event.category_ms)].filter(Boolean).join(' · ')}</div>
                                                    </TableCell>
                                                    {!isFaculty && <TableCell><StatusBadge readiness={event.readiness} issued={total} /></TableCell>}
                                                    <TableCell className="text-right tabular-nums">{event.counts.participation}</TableCell>
                                                    <TableCell className="text-right tabular-nums">{event.counts.achievement}</TableCell>
                                                    <TableCell>
                                                        <div className="flex flex-wrap justify-end gap-2">
                                                            {!isFaculty && event.readiness?.ready && (
                                                                <Button size="sm" onClick={() => router.post(route('certificates.events.issue', event.id), {}, { preserveScroll: true })}>
                                                                    <FileBadge className="mr-1.5 size-4" />{total > 0 ? t('Issue missing') : t('Issue')}
                                                                </Button>
                                                            )}
                                                            {total > 0 && Array.from({ length: parts }, (_, index) => (
                                                                <Button key={index} size="sm" variant="outline" asChild>
                                                                    <a href={route('certificates.events.pdf', { event: event.id, part: index + 1 })}><Download className="mr-1.5 size-4" />{parts > 1 ? `${t('PDF')} ${index + 1}/${parts}` : t('PDF')}</a>
                                                                </Button>
                                                            ))}
                                                            {(total > 0 || event.counts.revoked > 0) && (
                                                                <Button size="sm" variant="ghost" asChild>
                                                                    <Link href={route('certificates.events.show', event.id)}><Eye className="mr-1.5 size-4" />{t('View')}</Link>
                                                                </Button>
                                                            )}
                                                        </div>
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        })}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}

function StatusBadge({ readiness, issued }: { readiness: Readiness | null; issued: number }) {
    const { t } = useI18n();
    if (issued > 0) return <Badge>{t('Issued')}</Badge>;
    if (!readiness) return null;
    if (readiness.ready) return <Badge variant="secondary">{t('Ready to issue')}</Badge>;
    if (readiness.reason === 'results_pending') return <Badge variant="outline">{t('Results pending')} ({readiness.pending})</Badge>;
    if (readiness.reason === 'performances_not_approved') return <Badge variant="outline">{t('Performances not approved')}</Badge>;
    return <Badge variant="outline">{t('No final placings')}</Badge>;
}

function TemplateForm({ sessionId, template }: { sessionId: string; template: Template }) {
    const { t } = useI18n();
    const form = useForm<{
        session_id: string;
        serial_prefix: string;
        achievement_ranks: number[];
        signatory_name: string;
        signatory_title: string;
        public_lookup_enabled: boolean;
        background: File | null;
        signature: File | null;
        remove_background: boolean;
        remove_signature: boolean;
    }>({
        session_id: sessionId,
        serial_prefix: template.serial_prefix,
        achievement_ranks: template.achievement_ranks,
        signatory_name: template.signatory_name ?? '',
        signatory_title: template.signatory_title ?? '',
        public_lookup_enabled: template.public_lookup_enabled,
        background: null,
        signature: null,
        remove_background: false,
        remove_signature: false,
    });

    const toggleRank = (rank: number) => form.setData('achievement_ranks', form.data.achievement_ranks.includes(rank) ? form.data.achievement_ranks.filter((value) => value !== rank) : [...form.data.achievement_ranks, rank].sort());

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('certificates.template.update'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.setData((data) => ({ ...data, background: null, signature: null, remove_background: false, remove_signature: false })),
        });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-base">{t('Certificate template')}</CardTitle>
                <CardDescription>{t('One design for every sport in this session. Without a background image the certificate uses a plain placeholder frame.')}</CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="grid gap-5 md:grid-cols-2">
                    <Field id="serial_prefix" label={t('Serial number prefix')} error={form.errors.serial_prefix}>
                        <Input id="serial_prefix" value={form.data.serial_prefix} onChange={(event) => form.setData('serial_prefix', event.target.value.toUpperCase())} maxLength={30} className="h-10" />
                    </Field>
                    <fieldset className="space-y-1.5">
                        <legend className="text-sm font-medium">{t('Places that get an achievement certificate')}</legend>
                        <div className="flex flex-wrap gap-4 pt-2">
                            {template.available_ranks.map((rank) => (
                                <label key={rank} className="inline-flex items-center gap-2 text-sm">
                                    <input type="checkbox" className="size-4 accent-primary" checked={form.data.achievement_ranks.includes(rank)} onChange={() => toggleRank(rank)} />
                                    {t('Place')} {rank}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                    <Field id="signatory_name" label={t('Signatory name')} error={form.errors.signatory_name}>
                        <Input id="signatory_name" value={form.data.signatory_name} onChange={(event) => form.setData('signatory_name', event.target.value)} maxLength={255} className="h-10" />
                    </Field>
                    <Field id="signatory_title" label={t('Signatory title')} error={form.errors.signatory_title}>
                        <Input id="signatory_title" value={form.data.signatory_title} onChange={(event) => form.setData('signatory_title', event.target.value)} maxLength={255} className="h-10" />
                    </Field>
                    <Field id="background" label={t('Background image (A4 landscape, PNG or JPEG)')} error={form.errors.background}>
                        <Input id="background" type="file" accept="image/png,image/jpeg" onChange={(event) => form.setData('background', event.target.files?.[0] ?? null)} className="h-10" />
                        {template.has_background && (
                            <label className="mt-2 inline-flex items-center gap-2 text-xs text-muted-foreground">
                                <input type="checkbox" className="size-4" checked={form.data.remove_background} onChange={(event) => form.setData('remove_background', event.target.checked)} />{t('Remove the current background')}
                            </label>
                        )}
                    </Field>
                    <Field id="signature" label={t('Signature image (PNG or JPEG)')} error={form.errors.signature}>
                        <Input id="signature" type="file" accept="image/png,image/jpeg" onChange={(event) => form.setData('signature', event.target.files?.[0] ?? null)} className="h-10" />
                        {template.has_signature && (
                            <label className="mt-2 inline-flex items-center gap-2 text-xs text-muted-foreground">
                                <input type="checkbox" className="size-4" checked={form.data.remove_signature} onChange={(event) => form.setData('remove_signature', event.target.checked)} />{t('Remove the current signature')}
                            </label>
                        )}
                    </Field>
                    <label className="inline-flex items-start gap-2 text-sm md:col-span-2">
                        <input type="checkbox" className="mt-0.5 size-4" checked={form.data.public_lookup_enabled} onChange={(event) => form.setData('public_lookup_enabled', event.target.checked)} />
                        <span><span className="font-medium">{t('Open the public certificate lookup')}</span><span className="block text-xs text-muted-foreground">{t('Athletes can then download their own certificates with their matrix and IC number.')}</span></span>
                    </label>
                    <div className="md:col-span-2">
                        <Button type="submit" disabled={form.processing}><Save className="mr-2 size-4" />{t('Save template')}</Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

function Field({ id, label, error, children }: { id: string; label: string; error?: string; children: React.ReactNode }) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {error && <p className="text-xs font-medium text-destructive">{error}</p>}
        </div>
    );
}
