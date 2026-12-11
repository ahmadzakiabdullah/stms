import { Head, Link, router, usePage } from '@inertiajs/react';
import { Clock, LogIn, LogOut, RefreshCw, Wrench } from 'lucide-react';
import LocaleSwitcher from '@/components/LocaleSwitcher';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { publicThemeStyle, type PublicThemeSettings } from '@/lib/publicTheme';
import { type PageProps } from '@/types';

interface Props {
    scope: 'public_closed' | 'system_closed';
    message: string;
    reopenAt: string | null;
    signedIn: boolean;
}

export default function Maintenance({ scope, message, reopenAt, signedIn }: Props) {
    const { t, locale } = useI18n();
    const { settings = {}, app } = usePage<PageProps & { settings?: PublicThemeSettings & { inverse_logo_url?: string | null; logo_url?: string | null } }>().props;
    const appName = app?.name ?? 'STMS';
    const logo = settings.inverse_logo_url || settings.logo_url;
    const reopenLabel = reopenAt
        ? new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', { dateStyle: 'full', timeStyle: 'short', timeZone: 'Asia/Kuala_Lumpur' }).format(new Date(reopenAt))
        : null;

    return (
        <>
            <Head title={`${t('Under maintenance')} - ${appName}`}>
                <meta head-key="robots" name="robots" content="noindex, nofollow" />
            </Head>
            <main
                className="public-site flex min-h-screen flex-col items-center justify-center bg-[var(--public-dark)] px-4 py-12 text-white"
                style={publicThemeStyle(settings)}
            >
                <div className="absolute right-4 top-4">
                    <LocaleSwitcher compact showLabel={false} />
                </div>
                <div className="w-full max-w-lg text-center">
                    {logo && <img src={logo} alt={appName} className="mx-auto mb-8 h-16 w-auto object-contain" />}
                    <span className="mx-auto flex size-14 items-center justify-center rounded-2xl bg-[var(--public-highlight)] text-[var(--public-dark)]">
                        <Wrench className="size-7" aria-hidden="true" />
                    </span>
                    <h1 className="mt-6 text-3xl font-black">{t('Under maintenance')}</h1>
                    <p className="mt-3 text-base text-white/80">
                        {message || t(scope === 'system_closed'
                            ? 'The system is closed for maintenance. Please try again later.'
                            : 'The portal is closed for maintenance. Please try again later.')}
                    </p>
                    {reopenLabel && (
                        <p className="mt-5 inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-2 text-sm font-semibold">
                            <Clock className="size-4" aria-hidden="true" />
                            {t('Expected to reopen')}: {reopenLabel}
                        </p>
                    )}
                    <div className="mt-8 flex flex-wrap justify-center gap-3">
                        <Button type="button" variant="outline" className="border-white/30 bg-transparent text-white hover:bg-white/10 hover:text-white" onClick={() => router.reload()}>
                            <RefreshCw className="size-4" aria-hidden="true" />
                            {t('Try again')}
                        </Button>
                        {signedIn ? (
                            <Button asChild variant="outline" className="border-white/30 bg-transparent text-white hover:bg-white/10 hover:text-white">
                                <Link href={route('logout')} method="post" as="button">
                                    <LogOut className="size-4" aria-hidden="true" />
                                    {t('Log Out')}
                                </Link>
                            </Button>
                        ) : (
                            <Button asChild variant="outline" className="border-white/30 bg-transparent text-white hover:bg-white/10 hover:text-white">
                                <a href={route('login')}>
                                    <LogIn className="size-4" aria-hidden="true" />
                                    {t('Staff login')}
                                </a>
                            </Button>
                        )}
                    </div>
                </div>
            </main>
        </>
    );
}
