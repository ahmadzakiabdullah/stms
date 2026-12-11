import { Link, usePage } from '@inertiajs/react';
import { Wrench } from 'lucide-react';
import { useI18n } from '@/lib/i18n';
import { type PageProps } from '@/types';

/**
 * Reminds signed-in users that the portal is closed for maintenance, so nobody
 * forgets to open it again. Renders nothing for guests or when the portal is open.
 */
export function PortalStatusBanner({ className = '' }: { className?: string }) {
    const { t } = useI18n();
    const { portalStatus, auth } = usePage<PageProps>().props;

    if (!auth?.user || !portalStatus || portalStatus.mode === 'normal') {
        return null;
    }

    return (
        <div role="status" className={`flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-destructive px-4 py-2 text-center text-sm font-medium text-white ${className}`}>
            <Wrench className="size-4 shrink-0" aria-hidden="true" />
            <span>
                {t(portalStatus.mode === 'system_closed'
                    ? 'Maintenance mode: the whole system is closed to users who do not manage settings.'
                    : 'Maintenance mode: the public portal is closed to visitors.')}
            </span>
            <Link href={route('settings.index')} className="font-semibold underline underline-offset-2">
                {t('Change in Settings')}
            </Link>
        </div>
    );
}
