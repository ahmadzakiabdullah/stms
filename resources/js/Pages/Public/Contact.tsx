import PublicLayout from '@/Layouts/PublicLayout';
import PublicErrorState from '@/components/PublicErrorState';
import PublicPageHero from '@/components/PublicPageHero';
import PublicStaleDataNotice from '@/components/PublicStaleDataNotice';
import SafeImage from '@/components/SafeImage';
import {
    hasStaffCoordinator,
    localizeSecretariatName,
    localizeSecretariatRole,
    secretariatGames,
    sportIconName,
    telHref,
    type SecretariatGame,
} from '@/data/secretariatGames';
import { useI18n } from '@/lib/i18n';
import { SportIcon } from '@/lib/sportIcons';
import { router } from '@inertiajs/react';
import { Check, Clock, Copy, ExternalLink, Mail, MapPin, MessageCircle, Phone, Search, Share2, UserRound, Users, X } from 'lucide-react';
import { useEffect, useMemo, useState, type ReactNode } from 'react';

type Props = {
    app_name: string;
    contact: {
        address: string | null;
        email: string | null;
        phone: string | null;
        social: {
            facebook: string | null;
            instagram: string | null;
            tiktok: string | null;
            youtube: string | null;
        };
    };
    updated_at?: string;
    error?: string | null;
};

type Translate = (key: string) => string;

/** Office hours of UTeM Sports Centre, evaluated in Malaysia time. */
const OFFICE_TIMEZONE = 'Asia/Kuala_Lumpur';
const OFFICE_OPEN_MINUTES = 8 * 60;
const OFFICE_CLOSE_MINUTES = 17 * 60;

export default function PublicContact({ app_name, contact, updated_at, error = null }: Props) {
    const { t, locale } = useI18n();
    const hasChannels = Boolean(contact.email || contact.phone || contact.address);
    const socialLinks = [
        { label: 'Facebook', href: contact.social.facebook },
        { label: 'Instagram', href: contact.social.instagram },
        { label: 'TikTok', href: contact.social.tiktok },
        { label: 'YouTube', href: contact.social.youtube },
    ].filter((link): link is { label: string; href: string } => Boolean(link.href));

    return (
        <PublicLayout title={t('Contact Us')} appName={app_name} current="contact" description={t('Contact the official sports competition secretariat for schedules, participation and venue enquiries.')} canonical={route('public.contact')}>
            <main aria-label={t('Contact Us')}>
                {error && <div className="mx-auto max-w-7xl px-4 pt-8 sm:px-6"><PublicErrorState title={t('Contact information unavailable')} description={error} onRetry={() => router.reload()} /></div>}

                <PublicPageHero
                    eyebrow={t('Official sports information portal')}
                    title={t('Contact Us')}
                    intro={t('For competition, schedule and participation enquiries, please contact the secretariat through UTeM Sports Centre.')}
                    icon={<MessageCircle className="size-4" />}
                >
                    <div className="mt-7 flex flex-wrap gap-3">
                        {contact.email && (
                            <a href={`mailto:${contact.email}`} className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-[var(--public-highlight)] px-5 text-sm font-black text-[var(--public-dark)] transition hover:-translate-y-0.5 hover:brightness-105">
                                <Mail className="size-4" />{t('Email the secretariat')}
                            </a>
                        )}
                        {contact.phone && (
                            <a href={telHref(contact.phone)} className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/20 bg-white/5 px-5 text-sm font-bold text-white transition hover:bg-white/10">
                                <Phone className="size-4" />{t('Call the secretariat')}
                            </a>
                        )}
                        <a href="#secretariat-games" className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/20 bg-white/5 px-5 text-sm font-bold text-white transition hover:bg-white/10">
                            <Users className="size-4" />{t('Find an event contact')}
                        </a>
                    </div>
                </PublicPageHero>

                <div className="mx-auto flex max-w-7xl justify-end px-4 pt-8 sm:px-6"><PublicStaleDataNotice updatedAt={updated_at} /></div>

                {/* Primary channels */}
                <section aria-labelledby="contact-channels" className="mx-auto max-w-7xl px-4 pt-8 sm:px-6">
                    <SectionHeading id="contact-channels" eyebrow={t('Secretariat')} title={t('SAF UTeM Secretariat')} intro={t('Official channels for competition, schedule and contingent management enquiries.')} />

                    {hasChannels ? (
                        <div className="grid gap-4 md:grid-cols-3">
                            {contact.email && (
                                <ChannelCard icon={<Mail className="size-5" />} label={t('Email')} value={contact.email} copyValue={contact.email} t={t}
                                    action={{ href: `mailto:${contact.email}`, label: t('Send email') }} />
                            )}
                            {contact.phone && (
                                <ChannelCard icon={<Phone className="size-5" />} label={t('Phone')} value={contact.phone} copyValue={contact.phone} t={t}
                                    action={{ href: telHref(contact.phone), label: t('Call now') }} />
                            )}
                            {contact.address && (
                                <ChannelCard icon={<MapPin className="size-5" />} label={t('Address')} value={contact.address} copyValue={contact.address} t={t} multiline
                                    action={{ href: `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(contact.address.replace(/\s+/g, ' '))}`, label: t('Open in Google Maps'), external: true }} />
                            )}
                        </div>
                    ) : (
                        <p className="rounded-2xl border border-dashed border-[var(--public-dark-border)] px-5 py-8 text-center text-sm font-semibold text-[var(--public-dark-faint)]">{t('Contact details will be updated by the secretariat.')}</p>
                    )}
                </section>

                {/* Office hours + institution */}
                <section aria-label={t('Office Hours')} className="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:py-12">
                    <div className="grid gap-4 lg:grid-cols-[.9fr_1.1fr]">
                        <OfficeHoursCard t={t} />

                        <div className="relative overflow-hidden rounded-[2rem] bg-[var(--public-dark)] p-7 text-white shadow-xl sm:p-8">
                            <div aria-hidden="true" className="absolute -right-16 -top-16 size-48 rounded-full bg-[var(--public-accent-soft)] blur-3xl" />
                            <div className="relative grid items-center gap-6 sm:grid-cols-[1fr_auto]">
                                <div>
                                    <p className="text-[10px] font-black uppercase tracking-[.22em] text-[var(--public-highlight)]">{t('UTeM Sports Centre')}</p>
                                    <h2 className="mt-3 text-xl font-black leading-snug">{t('Universiti Teknikal Malaysia Melaka')}</h2>
                                    <a href="https://www.utem.edu.my/" target="_blank" rel="noopener noreferrer" className="mt-5 inline-flex min-h-11 items-center gap-2 rounded-xl bg-[var(--public-highlight)] px-4 text-sm font-black text-[var(--public-dark)] transition hover:-translate-y-0.5 hover:brightness-105">
                                        {t('Visit UTeM website')}<ExternalLink className="size-4" />
                                    </a>
                                    {socialLinks.length > 0 && (
                                        <div className="mt-6 border-t border-white/10 pt-5">
                                            <p className="flex items-center gap-2 text-[11px] font-black uppercase tracking-wider text-white/75"><Share2 className="size-3.5 text-[var(--public-highlight)]" />{t('Official social media')}</p>
                                            <ul className="mt-3 flex flex-wrap gap-2">
                                                {socialLinks.map(link => (
                                                    <li key={link.label}>
                                                        <a href={link.href} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-white/15 bg-white/5 px-3 text-xs font-bold text-white transition hover:bg-white/10">
                                                            {link.label}<ExternalLink className="size-3" />
                                                        </a>
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}
                                </div>
                                <SafeImage src="/images/mascots/pose-good.webp" alt={locale === 'ms' ? 'Maskot SAF 20 menunjukkan tanda bagus' : 'SAF 20 mascot giving a thumbs up'} loading="lazy" decoding="async" className="mx-auto hidden max-h-52 w-auto object-contain drop-shadow-xl sm:block" />
                            </div>
                        </div>
                    </div>
                </section>

                <CoordinatorDirectory t={t} locale={locale} />
            </main>
        </PublicLayout>
    );
}

function SectionHeading({ id, eyebrow, title, intro, children }: { id: string; eyebrow: string; title: string; intro?: string; children?: ReactNode }) {
    return (
        <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p className="text-[10px] font-black uppercase tracking-[.22em] text-[var(--public-primary)]">{eyebrow}</p>
                <h2 id={id} className="mt-2 text-2xl font-black tracking-[-.02em] text-[var(--public-text)]">{title}</h2>
                {intro && <p className="mt-2 max-w-xl text-sm leading-6 text-[var(--public-dark-faint)]">{intro}</p>}
            </div>
            {children}
        </div>
    );
}

function ChannelCard({ icon, label, value, copyValue, action, multiline = false, t }: {
    icon: ReactNode;
    label: string;
    value: string;
    copyValue: string;
    action: { href: string; label: string; external?: boolean };
    multiline?: boolean;
    t: Translate;
}) {
    return (
        <article className="public-card flex flex-col p-6">
            <div className="flex items-start justify-between gap-3">
                <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[var(--public-primary-soft)] text-[var(--public-primary)]">{icon}</span>
                <CopyButton value={copyValue} label={label} t={t} />
            </div>
            <h3 className="mt-5 text-[11px] font-black uppercase tracking-wider text-[var(--public-dark-faint)]">{label}</h3>
            <p className={`mt-1 text-base font-bold leading-6 text-[var(--public-text)] ${multiline ? 'whitespace-pre-line' : 'break-all'}`}>{value}</p>
            <a
                href={action.href}
                {...(action.external ? { target: '_blank', rel: 'noopener noreferrer' } : {})}
                className="mt-auto inline-flex min-h-11 items-center gap-2 self-start pt-5 text-sm font-black text-[var(--public-primary)] underline-offset-4 hover:underline"
            >
                {action.label}{action.external && <ExternalLink className="size-3.5" />}
            </a>
        </article>
    );
}

function CopyButton({ value, label, t }: { value: string; label: string; t: Translate }) {
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        if (!copied) return;
        const timer = window.setTimeout(() => setCopied(false), 2000);

        return () => window.clearTimeout(timer);
    }, [copied]);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(value);
            setCopied(true);
        } catch {
            setCopied(false);
        }
    };

    return (
        <button
            type="button"
            onClick={copy}
            aria-label={`${t('Copy')} ${label}`}
            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-[var(--public-dark-border)] px-2.5 text-xs font-bold text-[var(--public-dark-faint)] transition hover:border-[var(--public-primary-border)] hover:text-[var(--public-primary)]"
        >
            {copied ? <Check className="size-3.5 text-emerald-600" /> : <Copy className="size-3.5" />}
            <span aria-live="polite">{copied ? t('Copied') : t('Copy')}</span>
        </button>
    );
}

function OfficeHoursCard({ t }: { t: Translate }) {
    // Computed after mount so the status always reflects the visitor's current moment.
    const [isOpen, setIsOpen] = useState<boolean | null>(null);

    useEffect(() => {
        const update = () => setIsOpen(isOfficeOpen(new Date()));
        update();
        const timer = window.setInterval(update, 60_000);

        return () => window.clearInterval(timer);
    }, []);

    return (
        <div className="public-card p-7 sm:p-8">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    <span className="flex size-10 items-center justify-center rounded-xl bg-[var(--public-primary-soft)] text-[var(--public-primary)]"><Clock className="size-5" /></span>
                    <h2 className="text-base font-black text-[var(--public-text)]">{t('Office Hours')}</h2>
                </div>
                {isOpen !== null && (
                    <span className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-black ${isOpen ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}>
                        <span aria-hidden="true" className={`size-2 rounded-full ${isOpen ? 'bg-emerald-500' : 'bg-slate-400'}`} />
                        {isOpen ? t('Open now') : t('Closed now')}
                    </span>
                )}
            </div>
            <dl className="mt-6 divide-y divide-[var(--public-dark-border)] text-sm">
                <div className="flex items-center justify-between gap-4 py-3"><dt className="text-[var(--public-dark-faint)]">{t('Monday - Friday')}</dt><dd className="font-bold tabular-nums text-[var(--public-text)]">8:00 AM - 5:00 PM</dd></div>
                <div className="flex items-center justify-between gap-4 py-3"><dt className="text-[var(--public-dark-faint)]">{t('Saturday & Sunday')}</dt><dd className="font-bold text-[var(--public-text)]">{t('Closed')}</dd></div>
            </dl>
            <p className="mt-2 text-xs text-[var(--public-dark-faint)]">{t('Closed on public holidays')} · {t('Malaysia time (GMT+8)')}</p>
        </div>
    );
}

function isOfficeOpen(now: Date): boolean {
    const parts = new Intl.DateTimeFormat('en-GB', { timeZone: OFFICE_TIMEZONE, weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(now);
    const get = (type: string) => parts.find(part => part.type === type)?.value ?? '';
    const weekday = get('weekday');
    const minutes = Number(get('hour')) * 60 + Number(get('minute'));

    return !['Sat', 'Sun'].includes(weekday) && minutes >= OFFICE_OPEN_MINUTES && minutes < OFFICE_CLOSE_MINUTES;
}

function CoordinatorDirectory({ t, locale }: { t: Translate; locale: string }) {
    const [query, setQuery] = useState('');
    const normalizedQuery = query.trim().toLowerCase();
    const digitsQuery = normalizedQuery.replace(/\D/g, '');

    const visibleGames = useMemo(() => {
        if (!normalizedQuery) return secretariatGames;

        return secretariatGames.filter(game => {
            const text = [game.event, game.staffName, localizeSecretariatName(game.staffName, locale), game.chairperson, game.chairRole, localizeSecretariatRole(game.chairRole, locale)].join(' ').toLowerCase();
            const phones = `${game.staffPhone ?? ''} ${game.chairPhone}`.replace(/\D/g, '');

            return text.includes(normalizedQuery) || (digitsQuery.length >= 3 && phones.includes(digitsQuery));
        });
    }, [normalizedQuery, digitsQuery, locale]);

    return (
        <section aria-labelledby="secretariat-games" className="scroll-mt-24 border-t border-[var(--public-dark-border)] bg-[var(--public-background)]">
            <div className="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:py-16">
                <SectionHeading id="secretariat-games" eyebrow={t('Event contacts')} title={t('Coordinators & Game Chairpersons')} intro={t('Contact the coordinator or chairperson directly for questions about a specific event.')}>
                    <div className="relative w-full sm:w-80">
                        <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-[var(--public-dark-faint)]" />
                        <input
                            type="search"
                            value={query}
                            onChange={event => setQuery(event.target.value)}
                            placeholder={t('Search event, name or phone...')}
                            aria-label={t('Search event, name or phone...')}
                            className="h-11 w-full rounded-xl border border-[var(--public-dark-border)] bg-white pl-10 pr-10 text-sm font-semibold text-[var(--public-text)] outline-none transition focus:border-[var(--public-primary)] focus:ring-2 focus:ring-[var(--public-primary)]/20 [&::-webkit-search-cancel-button]:hidden"
                        />
                        {query && (
                            <button type="button" onClick={() => setQuery('')} aria-label={t('Clear search')} className="absolute right-1.5 top-1/2 flex size-8 -translate-y-1/2 items-center justify-center rounded-lg text-[var(--public-dark-faint)] hover:bg-[var(--public-primary-soft)] hover:text-[var(--public-primary)]">
                                <X className="size-4" />
                            </button>
                        )}
                    </div>
                </SectionHeading>

                <p role="status" aria-live="polite" className="mb-4 text-xs font-bold uppercase tracking-wider text-[var(--public-dark-faint)]">
                    {visibleGames.length} / {secretariatGames.length} {t('events')}
                </p>

                {visibleGames.length > 0 ? (
                    <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {visibleGames.map(game => <li key={game.bil}><CoordinatorCard game={game} t={t} locale={locale} /></li>)}
                    </ul>
                ) : (
                    <div className="rounded-2xl border border-dashed border-[var(--public-dark-border)] px-5 py-10 text-center">
                        <p className="text-sm font-semibold text-[var(--public-dark-faint)]">{t('No event contacts match your search.')}</p>
                        <button type="button" onClick={() => setQuery('')} className="mt-3 inline-flex min-h-11 items-center text-sm font-black text-[var(--public-primary)] underline-offset-4 hover:underline">{t('Clear search')}</button>
                    </div>
                )}
            </div>
        </section>
    );
}

function CoordinatorCard({ game, t, locale }: { game: SecretariatGame; t: Translate; locale: string }) {
    const staffAssigned = hasStaffCoordinator(game);

    return (
        <article className="public-card flex h-full flex-col p-5">
            <header className="flex items-center gap-3">
                <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[var(--public-primary-soft)]">
                    <SportIcon name={sportIconName(game.event)} className="size-6 text-[var(--public-primary)]" />
                </span>
                <div className="min-w-0">
                    <p className="text-[10px] font-black uppercase tracking-[.18em] text-[var(--public-dark-faint)]">{t('No.')} {game.bil}</p>
                    <h3 className="text-base font-black leading-6 text-[var(--public-text)]">{game.event}</h3>
                </div>
            </header>

            <div className="mt-4 flex flex-1 flex-col gap-3 border-t border-[var(--public-dark-border)] pt-4">
                <ContactPerson
                    role={t('Staff Event Coordinator')}
                    name={staffAssigned ? localizeSecretariatName(game.staffName, locale) : null}
                    phone={staffAssigned ? game.staffPhone : undefined}
                    emptyLabel={t('Not assigned yet')}
                    t={t}
                />
                <ContactPerson
                    role={t('Sports Event Chairperson')}
                    name={game.chairperson}
                    detail={localizeSecretariatRole(game.chairRole, locale)}
                    phone={game.chairPhone}
                    t={t}
                />
            </div>
        </article>
    );
}

function ContactPerson({ role, name, detail, phone, emptyLabel, t }: { role: string; name: string | null; detail?: string; phone?: string; emptyLabel?: string; t: Translate }) {
    return (
        <div className="flex items-start gap-3">
            <span aria-hidden="true" className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-[var(--public-dark-soft)] text-[var(--public-dark-faint)]"><UserRound className="size-4" /></span>
            <div className="min-w-0 flex-1">
                <p className="text-[10px] font-black uppercase tracking-wider text-[var(--public-dark-faint)]">{role}</p>
                {name ? (
                    <>
                        <p className="text-sm font-bold leading-5 text-[var(--public-text)]">{name}</p>
                        {detail && <p className="text-xs leading-5 text-[var(--public-dark-faint)]">{detail}</p>}
                        {phone && (
                            <a
                                href={telHref(phone)}
                                aria-label={`${t('Call')} ${name}, ${phone}`}
                                className="mt-1 inline-flex min-h-11 items-center gap-1.5 text-sm font-black tabular-nums text-[var(--public-primary)] underline-offset-4 hover:underline"
                            >
                                <Phone aria-hidden="true" className="size-3.5" />{phone}
                            </a>
                        )}
                    </>
                ) : (
                    <p className="text-sm italic leading-5 text-[var(--public-dark-faint)]">{emptyLabel}</p>
                )}
            </div>
        </div>
    );
}
