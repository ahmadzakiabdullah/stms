import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PageHeader } from '@/components/PageHeader';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useI18n } from '@/lib/i18n';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Ban, Download } from 'lucide-react';
import { type FormEvent, useState } from 'react';

type CertificateRow = {
    id: string;
    serial_no: string;
    type: 'participation' | 'achievement';
    rank_label: string | null;
    recipient_name: string;
    recipient_matrix_no: string | null;
    role_label: string | null;
    faculty_name: string;
    faculty_name_ms: string | null;
    issued_at: string;
    revoked_at: string | null;
    revoked_reason: string | null;
    verification_code: string;
};
type Props = {
    event: { id: string; name: string; name_ms: string | null; sport: string | null; sport_ms: string | null };
    canIssue: boolean;
    certificates: CertificateRow[];
    maxPerPdf: number;
};
type RevokeTarget = { kind: 'event' } | { kind: 'certificate'; row: CertificateRow } | null;

export default function CertificatesEvent({ event, canIssue, certificates, maxPerPdf }: Props) {
    const { t, locale } = useI18n();
    const localized = (value: string | null, ms: string | null) => (locale === 'ms' ? ms || value : value) || '';
    const [target, setTarget] = useState<RevokeTarget>(null);
    const valid = certificates.filter((row) => !row.revoked_at).length;
    const parts = Math.ceil(valid / maxPerPdf);

    return (
        <AuthenticatedLayout>
            <Head title={`${t('Certificates')} · ${localized(event.name, event.name_ms)}`} />
            <div className="mx-auto max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">
                <Link href={route('certificates.index')} className="inline-flex items-center gap-2 text-sm font-medium text-primary hover:underline"><ArrowLeft className="size-4" />{t('Back to certificates')}</Link>
                <PageHeader
                    title={localized(event.name, event.name_ms)}
                    description={localized(event.sport, event.sport_ms)}
                    actions={<>
                        {Array.from({ length: parts }, (_, index) => (
                            <Button key={index} variant="outline" asChild>
                                <a href={route('certificates.events.pdf', { event: event.id, part: index + 1 })}><Download className="mr-2 size-4" />{parts > 1 ? `${t('Download all')} ${index + 1}/${parts}` : t('Download all')}</a>
                            </Button>
                        ))}
                        {canIssue && valid > 0 && <Button variant="destructive" onClick={() => setTarget({ kind: 'event' })}><Ban className="mr-2 size-4" />{t('Revoke all')}</Button>}
                    </>}
                />

                <Card>
                    <CardContent className="p-0">
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Serial no.')}</TableHead>
                                        <TableHead>{t('Name')}</TableHead>
                                        <TableHead>{t('Faculty')}</TableHead>
                                        <TableHead>{t('Certificate')}</TableHead>
                                        <TableHead>{t('Status')}</TableHead>
                                        <TableHead className="text-right">{t('Actions')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {certificates.map((row) => (
                                        <TableRow key={row.id} className={row.revoked_at ? 'opacity-60' : undefined}>
                                            <TableCell className="font-mono text-xs">{row.serial_no}</TableCell>
                                            <TableCell>
                                                <div className="font-medium">{row.recipient_name}</div>
                                                <div className="text-xs text-muted-foreground">{[row.recipient_matrix_no, row.role_label].filter(Boolean).join(' · ')}</div>
                                            </TableCell>
                                            <TableCell>{localized(row.faculty_name, row.faculty_name_ms)}</TableCell>
                                            <TableCell>{row.type === 'achievement' ? `${t('Achievement')} · ${row.rank_label ?? ''}` : t('Participation')}</TableCell>
                                            <TableCell>{row.revoked_at ? <Badge variant="destructive" title={row.revoked_reason ?? undefined}>{t('Revoked')}</Badge> : <Badge variant="secondary">{t('Valid')}</Badge>}</TableCell>
                                            <TableCell>
                                                {!row.revoked_at && (
                                                    <div className="flex justify-end gap-2">
                                                        <Button size="sm" variant="outline" asChild><a href={route('certificates.pdf', row.id)} aria-label={`${t('Download PDF')} ${row.serial_no}`}><Download className="size-4" /></a></Button>
                                                        {canIssue && <Button size="sm" variant="ghost" onClick={() => setTarget({ kind: 'certificate', row })} aria-label={`${t('Revoke')} ${row.serial_no}`}><Ban className="size-4" /></Button>}
                                                    </div>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </CardContent>
                </Card>
            </div>
            <RevokeDialog eventId={event.id} target={target} onClose={() => setTarget(null)} />
        </AuthenticatedLayout>
    );
}

function RevokeDialog({ eventId, target, onClose }: { eventId: string; target: RevokeTarget; onClose: () => void }) {
    const { t } = useI18n();
    const form = useForm({ reason: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!target) return;
        const url = target.kind === 'event' ? route('certificates.events.revoke', eventId) : route('certificates.revoke', target.row.id);
        form.post(url, { preserveScroll: true, onSuccess: () => { form.reset(); onClose(); } });
    };

    return (
        <Dialog open={target !== null} onOpenChange={(open) => { if (!open) { form.reset(); form.clearErrors(); onClose(); } }}>
            <DialogContent>
                <form onSubmit={submit}>
                    <DialogHeader>
                        <DialogTitle>{target?.kind === 'event' ? t('Revoke every certificate of this event?') : t('Revoke this certificate?')}</DialogTitle>
                        <DialogDescription>
                            {target?.kind === 'certificate' ? `${target.row.serial_no} · ${target.row.recipient_name}. ` : ''}
                            {t('A revoked certificate shows as not valid on the verification page. Issue again to give out a corrected one.')}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="my-4 space-y-1.5">
                        <Label htmlFor="reason">{t('Reason')}</Label>
                        <Input id="reason" value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} maxLength={255} required className="h-10" />
                        {form.errors.reason && <p className="text-xs font-medium text-destructive">{form.errors.reason}</p>}
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>{t('Cancel')}</Button>
                        <Button type="submit" variant="destructive" disabled={form.processing}>{t('Revoke')}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
