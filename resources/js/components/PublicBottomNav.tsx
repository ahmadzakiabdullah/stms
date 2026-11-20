import { type PublicHeaderCurrent } from '@/components/PublicHeader';
import { useI18n } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { CalendarDays, Home, Medal, Trophy } from 'lucide-react';
import { type ComponentType } from 'react';

type Item = { href: string; label: string; icon: ComponentType<{ className?: string }>; current: boolean };

/**
 * Thumb-reach navigation for phones: the four places spectators open most
 * during the competition. Hidden on desktop, where the header nav is visible.
 */
export default function PublicBottomNav({ current }: { current?: PublicHeaderCurrent }) {
    const { t } = useI18n();
    const items: Item[] = [
        { href: route('public.index'), label: t('Public Home'), icon: Home, current: current === 'home' },
        { href: route('public.schedule'), label: t('Schedule'), icon: CalendarDays, current: current === 'schedule' },
        { href: route('public.medals'), label: t('Medals'), icon: Medal, current: current === 'medals' },
        { href: route('public.sports'), label: t('Sports'), icon: Trophy, current: current === 'sports' },
    ];

    return (
        <nav aria-label={t('Quick navigation')} className="fixed inset-x-0 bottom-0 z-40 border-t border-white/10 bg-[var(--public-dark)] pb-[env(safe-area-inset-bottom)] text-white shadow-[0_-8px_24px_-12px_rgb(0_0_0/.5)] xl:hidden">
            <ul className="mx-auto grid max-w-lg grid-cols-4">
                {items.map(({ href, label, icon: Icon, current: active }) => (
                    <li key={href}>
                        <Link
                            href={href}
                            aria-current={active ? 'page' : undefined}
                            className={`flex min-h-16 flex-col items-center justify-center gap-1 px-1 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[var(--public-highlight)] ${active ? 'text-[var(--public-highlight)]' : 'text-white/80 hover:text-white'}`}
                        >
                            <Icon className="size-5" aria-hidden="true" />
                            <span className="truncate">{label}</span>
                        </Link>
                    </li>
                ))}
            </ul>
        </nav>
    );
}
