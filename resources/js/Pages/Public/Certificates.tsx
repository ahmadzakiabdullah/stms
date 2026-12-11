import PublicEmptyState from '@/components/PublicEmptyState';
import PublicLayout from '@/Layouts/PublicLayout';
import PublicPageHero from '@/components/PublicPageHero';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/lib/i18n';
import { Link, useForm } from '@inertiajs/react';
import { Award, Download, FileBadge, Search, ShieldCheck } from 'lucide-react';
import { type FormEvent } from 'react';

type Result = {
    id: string;
    type: 'participation' | 'achievement';
    title: string;
    rank_label: string | null;
    event: string;
    event_ms: string | null;
    sport: string | null;
    sport_ms: string | null;
    serial_no: string;
    download_url: string;
};

type Props = {
    app_name: string;
    competition: { name: string; organization: string | null } | null;
    open: boolean;
    searched: boolean;
    results: Result[];
};

export default function PublicCertificates({ app_name, competition, open, searched, results }: Props) {
    const { t, locale } = useI18n();
    const form = useForm({ matrix_no: '', identification_no: '' });
    const localized = (value: string | null, ms: string | null) => (locale === 'ms' ? ms || value : value) || '';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('public.certificates.lookup'), { preserveScroll: true, onSuccess: () => form.reset('identification_no') });
    };

    return (
        <PublicLayout title={`${t('Certificates')} | ${competition?.name || app_name}`} appName={app_name} current="certificates" description={t('Download your official participation and achievement certificates.')} canonical={route('public.certificates.index')}>
            <main>
                <PublicPageHero eyebrow={competition?.organization || t('Official competition')} title={t('Certificates')} intro={t('Download your official participation and achievement certificates.')} icon={<FileBadge className="size-4" />} />
                <div className="mx-auto max-w-3xl px-4 py-10 sm:px-6 sm:py-14">
                    {!open ? (
                        <PublicEmptyState text={t('Certificates are not available yet. Please check again after the results are announced.')} />
                    ) : (
                        <>
                            <section className="public-card p-6 sm:p-8">
                                <h2 className="text-lg font-black">{t('Find my certificates')}</h2>
                                <p className="mt-1 text-sm text-[var(--public-dark-faint)]">{t('Enter the matrix number and IC or passport number registered by your faculty.')}</p>
                                <form onSubmit={submit} className="mt-6 grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="matrix_no">{t('Matrix number')}</Label>
                                        <Input id="matrix_no" value={form.data.matrix_no} onChange={(event) => form.setData('matrix_no', event.target.value)} autoComplete="off" required maxLength={20} className="h-11" aria-invalid={!!form.errors.matrix_no} />
                                        {form.errors.matrix_no && <p className="text-xs font-semibold text-rose-600">{form.errors.matrix_no}</p>}
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="identification_no">{t('IC / passport number')}</Label>
                                        <Input id="identification_no" type="password" value={form.data.identification_no} onChange={(event) => form.setData('identification_no', event.target.value)} autoComplete="off" required maxLength={20} className="h-11" aria-invalid={!!form.errors.identification_no} />
                                        {form.errors.identification_no && <p className="text-xs font-semibold text-rose-600">{form.errors.identification_no}</p>}
                                    </div>
                                    <div className="sm:col-span-2">
                                        <Button type="submit" disabled={form.processing} className="h-11 w-full sm:w-auto"><Search className="mr-2 size-4" />{t('Search')}</Button>
                                    </div>
                                </form>
                                <p className="mt-4 text-xs text-[var(--public-dark-faint)]">{t('No IC number registered? Ask your faculty representative for your certificate.')}</p>
                            </section>

                            {searched && (
                                <section className="mt-8" aria-live="polite">
                                    {results.length === 0 ? (
                                        <PublicEmptyState text={t('No certificates found for these details.')} />
                                    ) : (
                                        <ul className="space-y-3">
                                            {results.map((result) => (
                                                <li key={result.id} className="public-card flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between">
                                                    <div className="relative z-10 min-w-0">
                                                        <p className="inline-flex items-center gap-1.5 text-xs font-black uppercase tracking-[.12em] text-[var(--public-primary)]">{result.type === 'achievement' ? <Award className="size-3.5" /> : <FileBadge className="size-3.5" />}{result.title}{result.rank_label ? ` · ${result.rank_label}` : ''}</p>
                                                        <h3 className="mt-1 text-sm font-black">{localized(result.sport, result.sport_ms)}{result.sport ? ' — ' : ''}{localized(result.event, result.event_ms)}</h3>
                                                        <p className="mt-1 text-xs font-semibold text-[var(--public-dark-faint)]">{t('Serial no.')} {result.serial_no}</p>
                                                    </div>
                                                    <Button asChild variant="outline" className="relative z-10 h-10 shrink-0"><a href={result.download_url}><Download className="mr-2 size-4" />{t('Download PDF')}</a></Button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </section>
                            )}
                        </>
                    )}

                    <p className="mt-10 text-sm text-[var(--public-dark-faint)]">
                        <ShieldCheck className="mr-1 inline size-4 align-text-bottom text-[var(--public-primary)]" />
                        {t('Checking a certificate someone gave you?')}{' '}
                        <Link href={route('public.certificates.verify')} className="font-black text-[var(--public-primary)] hover:underline">{t('Verify a certificate')}</Link>
                    </p>
                </div>
            </main>
        </PublicLayout>
    );
}
