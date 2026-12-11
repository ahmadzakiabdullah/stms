import PublicLayout from '@/Layouts/PublicLayout';
import PublicPageHero from '@/components/PublicPageHero';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { CheckCircle2, SearchCheck, ShieldCheck, XCircle } from 'lucide-react';
import { type FormEvent, useState } from 'react';

type Verified = {
    valid: boolean;
    serial_no: string;
    code: string;
    title: string;
    recipient_name: string;
    faculty: string;
    faculty_ms: string | null;
    event: string;
    event_ms: string | null;
    sport: string | null;
    sport_ms: string | null;
    rank_label: string | null;
    session: string;
    issued_at: string;
    revoked_at: string | null;
};

type Props = {
    app_name: string;
    competition: { name: string; organization: string | null } | null;
    code: string | null;
    certificate: Verified | null;
};

export default function CertificateVerify({ app_name, competition, code, certificate }: Props) {
    const { t, locale } = useI18n();
    const [value, setValue] = useState(code ?? '');
    const localized = (text: string | null, ms: string | null) => (locale === 'ms' ? ms || text : text) || '';
    const date = (iso: string) => new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Kuala_Lumpur' }).format(new Date(iso));

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const cleaned = value.trim().replace(/[^A-Za-z0-9]/g, '');
        if (cleaned) router.get(route('public.certificates.verify', cleaned));
    };

    return (
        <PublicLayout title={`${t('Verify a certificate')} | ${competition?.name || app_name}`} appName={app_name} current="certificates" description={t('Check that a certificate was issued by the organiser and is still valid.')} canonical={route('public.certificates.verify')}>
            <main>
                <PublicPageHero eyebrow={competition?.organization || t('Official competition')} title={t('Verify a certificate')} breadcrumbParent={{ href: route('public.certificates.index'), label: t('Certificates') }} intro={t('Check that a certificate was issued by the organiser and is still valid.')} icon={<ShieldCheck className="size-4" />} />
                <div className="mx-auto max-w-3xl px-4 py-10 sm:px-6 sm:py-14">
                    <section className="public-card p-6 sm:p-8">
                        <form onSubmit={submit} className="flex flex-col gap-3 sm:flex-row sm:items-end">
                            <div className="flex-1 space-y-1.5">
                                <Label htmlFor="code">{t('Verification code')}</Label>
                                <Input id="code" value={value} onChange={(event) => setValue(event.target.value)} autoComplete="off" maxLength={40} className="h-11 uppercase tracking-widest" />
                            </div>
                            <Button type="submit" className="h-11"><SearchCheck className="mr-2 size-4" />{t('Verify')}</Button>
                        </form>
                    </section>

                    {code && (
                        <section className="mt-8" aria-live="polite">
                            {!certificate ? (
                                <div className="public-card flex items-start gap-3 p-6"><XCircle className="relative z-10 mt-0.5 size-6 shrink-0 text-rose-600" /><div className="relative z-10"><h2 className="font-black">{t('Certificate not found')}</h2><p className="mt-1 text-sm text-[var(--public-dark-faint)]">{t('No certificate has this code. Check the code printed at the bottom of the certificate.')}</p></div></div>
                            ) : (
                                <div className="public-card p-6 sm:p-8">
                                    <div className="relative z-10">
                                        {certificate.valid ? (
                                            <p className="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1 text-sm font-black text-emerald-700"><CheckCircle2 className="size-4" />{t('Valid certificate')}</p>
                                        ) : (
                                            <p className="inline-flex items-center gap-2 rounded-full bg-rose-50 px-3 py-1 text-sm font-black text-rose-700"><XCircle className="size-4" />{t('Revoked certificate')}{certificate.revoked_at ? ` · ${date(certificate.revoked_at)}` : ''}</p>
                                        )}
                                        <dl className="mt-6 grid gap-4 text-sm sm:grid-cols-2">
                                            <Detail label={t('Certificate')} value={`${certificate.title}${certificate.rank_label ? ` · ${certificate.rank_label}` : ''}`} />
                                            <Detail label={t('Name')} value={certificate.recipient_name} />
                                            <Detail label={t('Faculty')} value={localized(certificate.faculty, certificate.faculty_ms)} />
                                            <Detail label={t('Event')} value={`${localized(certificate.sport, certificate.sport_ms)}${certificate.sport ? ' — ' : ''}${localized(certificate.event, certificate.event_ms)}`} />
                                            <Detail label={t('Competition')} value={certificate.session} />
                                            <Detail label={t('Issued on')} value={date(certificate.issued_at)} />
                                            <Detail label={t('Serial no.')} value={certificate.serial_no} />
                                            <Detail label={t('Verification code')} value={certificate.code} />
                                        </dl>
                                    </div>
                                </div>
                            )}
                        </section>
                    )}
                </div>
            </main>
        </PublicLayout>
    );
}

function Detail({ label, value }: { label: string; value: string }) {
    return <div><dt className="text-xs font-black uppercase tracking-[.12em] text-[var(--public-dark-faint)]">{label}</dt><dd className="mt-1 font-bold text-[var(--public-text)]">{value}</dd></div>;
}
