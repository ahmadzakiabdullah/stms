import PublicEmptyState from '@/components/PublicEmptyState';
import PublicErrorState from '@/components/PublicErrorState';
import PublicStaleDataNotice from '@/components/PublicStaleDataNotice';
import PublicLayout from '@/Layouts/PublicLayout';
import PublicPageHero from '@/components/PublicPageHero';
import PublicMatchRow from '@/components/PublicMatchRow';
import { type ScheduleMatch } from '@/components/PublicScheduleMatchCard';
import SafeImage from '@/components/SafeImage';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { useI18n } from '@/lib/i18n';
import { useMyFaculty } from '@/lib/myFaculty';
import { type FollowableFaculty } from '@/components/PublicMyFaculty';
import { sportEventLabel } from '@/lib/eventLabel';
import { matchNumberLabelFromParts } from '@/lib/matchNumber';
import { Link, router } from '@inertiajs/react';
import { CalendarDays, Clock3, List, MapPin, Printer, Radio, Rows3, Search, SlidersHorizontal, Star, Timer, Trophy, Users, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

type Props = {
    app_name: string;
    competition: { name: string; description: string | null; start_date: string | null; end_date: string | null; organization: string | null } | null;
    upcoming: ScheduleMatch[];
    completed: ScheduleMatch[];
    sports_catalog: { name: string; categories: string[]; events: { name: string }[] }[];
    venues: string[];
    updated_at: string;
    error?: string | null;
    /** The day the server sent matches for: YYYY-MM-DD, 'tbc' or 'all'. */
    day?: string;
    /** Every day with matches and how many, so the day picker works without loading them all. */
    days?: { key: string; count: number }[];
    total_matches?: number;
    faculties?: FollowableFaculty[];
    /** Timed events (e.g. cycling) running on the chosen day: they have no matches. */
    timed_events?: TimedScheduleEvent[];
    total_timed_events?: number;
};

type TimedScheduleEvent = {
    id: string;
    name: string;
    sport: string | null;
    sport_slug: string | null;
    category: string | null;
    start_date: string | null;
    end_date: string | null;
    venues: string[];
    entries: number;
    official: boolean;
};

type TabType = 'all' | 'live' | 'upcoming' | 'completed';
type ViewMode = 'list' | 'calendar';

const initialQueryParam = (key: string): string => {
    if (typeof window === 'undefined') return '';
    return new URLSearchParams(window.location.search).get(key)?.trim() ?? '';
};

const formatDateTime = (value: string | null, locale: string) => {
    if (!value) return '';
    return new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Asia/Kuala_Lumpur',
    }).format(new Date(value));
};

const TIME_ZONE = 'Asia/Kuala_Lumpur';
const ALL_DAYS = 'all';
const TBC_DAY = 'tbc';
const REFRESH_MS = 60000;
const language = (locale: string) => (locale === 'ms' ? 'ms-MY' : 'en-MY');

// en-CA formats as YYYY-MM-DD, which sorts and compares as a day key.
const dayKeyFormat = new Intl.DateTimeFormat('en-CA', { timeZone: TIME_ZONE, year: 'numeric', month: '2-digit', day: '2-digit' });
/** The competition day (Malaysian time) a match falls on, or TBC_DAY when it has no date yet. */
export const scheduleDayKey = (value: string | null) => (value ? dayKeyFormat.format(new Date(value)) : TBC_DAY);
const todayKey = () => dayKeyFormat.format(new Date());
/** Noon in Malaysia on that day, so formatting it can never slip to a neighbouring date. */
const dayDate = (key: string) => new Date(`${key}T12:00:00+08:00`);
const compareDays = (a: string, b: string) => (a === b ? 0 : a === TBC_DAY ? 1 : b === TBC_DAY ? -1 : a.localeCompare(b));
const matchTime = (match: ScheduleMatch) => (match.scheduled_at ? new Date(match.scheduled_at).getTime() : Number.MAX_SAFE_INTEGER);
const byTime = (a: ScheduleMatch, b: ScheduleMatch) => matchTime(a) - matchTime(b) || a.match_number - b.match_number;
const matchLabel = (match: ScheduleMatch) => match.display_code || match.match_code || matchNumberLabelFromParts(match.match_number, match.sport, match.category, match.event);

/** Props a day change or refresh asks the server for; the rest of the page stays as it is. */
const DAY_PROPS = ['upcoming', 'completed', 'day', 'days', 'total_matches', 'timed_events', 'total_timed_events', 'updated_at'];
const TAB_KEYS: TabType[] = ['all', 'live', 'upcoming', 'completed'];
/** Faculties appear in links by their short name (?faculty=FTMK), which reads better than an id. */
const facultyParam = (faculty: FollowableFaculty) => faculty.short_name || faculty.id;
const matchHash = () => (typeof window === 'undefined' ? null : window.location.hash.match(/^#match-(.+)$/)?.[1] ?? null);

const tabs: { key: TabType; label: string; icon: typeof CalendarDays }[] = [
    { key: 'all', label: 'All', icon: CalendarDays },
    { key: 'live', label: 'Live', icon: Radio },
    { key: 'upcoming', label: 'Upcoming', icon: Clock3 },
    { key: 'completed', label: 'Completed', icon: Trophy },
];

export default function SchedulePage({ app_name, competition, upcoming = [], completed = [], sports_catalog = [], venues = [], updated_at, error = null, day: activeDay = ALL_DAYS, days: dayList = [], total_matches, faculties = [], timed_events = [], total_timed_events = 0 }: Props) {
    const { t, locale } = useI18n();
    // Every filter starts from the URL, so a link shared from this page opens the same view.
    const [activeTab, setActiveTab] = useState<TabType>(() => TAB_KEYS.find(key => key === initialQueryParam('tab')) ?? 'all');
    const [sportFilter, setSportFilter] = useState(() => initialQueryParam('sport'));
    const [categoryFilter, setCategoryFilter] = useState(() => initialQueryParam('category'));
    const [venueFilter, setVenueFilter] = useState(() => initialQueryParam('venue'));
    const [searchQuery, setSearchQuery] = useState(() => initialQueryParam('q'));
    const [facultyFilter, setFacultyFilter] = useState(() => {
        const wanted = initialQueryParam('faculty').toLowerCase();
        return wanted ? faculties.find(faculty => facultyParam(faculty).toLowerCase() === wanted || faculty.id === wanted)?.id ?? '' : '';
    });
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [viewMode, setViewMode] = useState<ViewMode>(() => (initialQueryParam('view') === 'calendar' ? 'calendar' : 'list'));
    const [highlightId, setHighlightId] = useState<string | null>(null);
    const [pendingMatch, setPendingMatch] = useState<string | null>(matchHash);
    const askedServer = useRef(false);
    const [loadingDay, setLoadingDay] = useState<string | null>(null);
    const myFaculty = useMyFaculty(faculties.map(faculty => faculty.id));

    const allMatches = useMemo(() => {
        const live = upcoming.filter(m => m.status === 'in_progress');
        return { all: [...upcoming, ...completed], live, upcoming, completed };
    }, [upcoming, completed]);

    const sportCounts = useMemo(() => {
        const counts = new Map<string, number>();

        allMatches.all.forEach(match => {
            if (!match.sport) return;
            counts.set(match.sport, (counts.get(match.sport) ?? 0) + 1);
        });
        timed_events.forEach(event => {
            if (event.sport) counts.set(event.sport, (counts.get(event.sport) ?? 0) + 1);
        });

        return counts;
    }, [allMatches, timed_events]);

    const categoryOptions = useMemo(() => {
        const source = sportFilter ? sports_catalog.filter(s => s.name === sportFilter) : sports_catalog;

        return Array.from(new Set(source.flatMap(s => s.categories))).sort();
    }, [sports_catalog, sportFilter]);

    const categoryCounts = useMemo(() => {
        const counts = new Map<string, number>();
        const matches = sportFilter ? allMatches.all.filter(m => m.sport === sportFilter) : allMatches.all;

        matches.forEach(match => {
            if (!match.category) return;
            counts.set(match.category, (counts.get(match.category) ?? 0) + 1);
        });
        timed_events.forEach(event => {
            if (!event.category || (sportFilter && event.sport !== sportFilter)) return;
            counts.set(event.category, (counts.get(event.category) ?? 0) + 1);
        });

        return counts;
    }, [allMatches, sportFilter, timed_events]);

    const baseMatches = useMemo(() => {
        let matches = allMatches[activeTab];

        if (sportFilter) {
            matches = matches.filter(m => m.sport === sportFilter);
        }

        if (categoryFilter) {
            matches = matches.filter(m => m.category === categoryFilter);
        }

        if (venueFilter) {
            matches = matches.filter(m => m.venue === venueFilter);
        }

        if (facultyFilter) {
            matches = matches.filter(m => m.home?.id === facultyFilter || m.away?.id === facultyFilter);
        }

        if (searchQuery.trim()) {
            const query = searchQuery.toLowerCase();
            matches = matches.filter(m =>
                (m.home?.name || '').toLowerCase().includes(query) ||
                (m.away?.name || '').toLowerCase().includes(query) ||
                (m.event || '').toLowerCase().includes(query) ||
                (m.venue_label || m.venue || '').toLowerCase().includes(query) ||
                String(m.match_number).includes(query) ||
                (m.match_code || '').toLowerCase().includes(query) ||
                (m.display_code || '').toLowerCase().includes(query)
            );
        }

        return matches;
    }, [allMatches, activeTab, sportFilter, categoryFilter, venueFilter, facultyFilter, searchQuery]);

    // The server sends only the chosen day, so the filters above already work on that day.
    const filteredMatches = baseMatches;

    // Timed events follow the same filters; they are never live, and count as completed once official.
    const filteredTimed = useMemo(() => {
        if (activeTab === 'live') return [];
        const query = searchQuery.trim().toLowerCase();

        return timed_events.filter(event =>
            (activeTab !== 'completed' || event.official) &&
            (activeTab !== 'upcoming' || !event.official) &&
            (!sportFilter || event.sport === sportFilter) &&
            (!categoryFilter || event.category === categoryFilter) &&
            (!venueFilter || event.venues.includes(venueFilter)) &&
            (!query || [event.name, event.sport, ...event.venues].some(value => (value || '').toLowerCase().includes(query)))
        );
    }, [timed_events, activeTab, sportFilter, categoryFilter, venueFilter, searchQuery]);
    const today = todayKey();
    const shownDay = loadingDay ?? activeDay;
    const selectedFaculty = faculties.find(faculty => faculty.id === facultyFilter);

    const query = (): Record<string, string> => {
        const values: Record<string, string> = {
            tab: activeTab === 'all' ? '' : activeTab,
            q: searchQuery.trim(),
            sport: sportFilter,
            category: categoryFilter,
            venue: venueFilter,
            faculty: selectedFaculty ? facultyParam(selectedFaculty) : '',
            view: viewMode === 'calendar' ? 'calendar' : '',
        };

        return Object.fromEntries(Object.entries(values).filter(([, value]) => value));
    };

    const showDay = (key: string) => {
        if (key === activeDay) return;
        setLoadingDay(key);
        router.get(route('public.schedule'), { ...query(), day: key }, {
            only: DAY_PROPS,
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onFinish: () => setLoadingDay(null),
        });
    };

    // Keep the address bar in step with the filters so the view can be shared or bookmarked.
    useEffect(() => {
        // Debounced so typing a search does not rewrite history on every key.
        const timer = window.setTimeout(() => {
            const url = new URL(window.location.href);
            const fromMatchLink = url.searchParams.has('match');
            ['tab', 'q', 'sport', 'category', 'venue', 'faculty', 'view', 'match'].forEach(key => url.searchParams.delete(key));
            Object.entries(query()).forEach(([key, value]) => url.searchParams.set(key, value));
            // ?match= only picked the day; name that day instead so a refresh stays on it.
            if (fromMatchLink) url.searchParams.set('day', activeDay);
            // Through Inertia, not history.replaceState: Inertia keeps its own copy of the URL
            // and would otherwise push the old one back (and reload it) on its next visit.
            if (url.href !== window.location.href) router.replace({ url: url.pathname + url.search + url.hash, preserveScroll: true, preserveState: true });
        }, 250);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [activeTab, searchQuery, sportFilter, categoryFilter, venueFilter, facultyFilter, viewMode, activeDay]);

    const dayGroups = useMemo(() => {
        const groups = new Map<string, ScheduleMatch[]>();
        [...filteredMatches].sort(byTime).forEach(match => {
            const key = scheduleDayKey(match.scheduled_at);
            const group = groups.get(key);
            if (group) group.push(match);
            else groups.set(key, [match]);
        });
        const longDate = new Intl.DateTimeFormat(language(locale), { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: TIME_ZONE });
        const entries = [...groups.entries()].sort(([a], [b]) => compareDays(a, b));
        // Results read newest day first; fixtures in the order they will be played.
        if (activeTab === 'completed') entries.reverse();

        return entries.map(([key, matches]) => ({ key, label: key === TBC_DAY ? t('Date to be confirmed') : longDate.format(dayDate(key)), matches }));
    }, [filteredMatches, activeTab, locale, t]);

    const dayChipLabel = (key: string) => {
        if (key === ALL_DAYS) return t('All days');
        if (key === TBC_DAY) return t('Date TBC');
        const date = new Intl.DateTimeFormat(language(locale), { day: 'numeric', month: 'short', timeZone: TIME_ZONE }).format(dayDate(key));
        if (key === today) return `${t('Today')} · ${date}`;

        return `${new Intl.DateTimeFormat(language(locale), { weekday: 'short', timeZone: TIME_ZONE }).format(dayDate(key))}, ${date}`;
    };

    // Scores change during match days only; outside them a reload would only resend the same schedule.
    const matchDay = dayList.some(item => item.key === today) || allMatches.live.length > 0;

    useEffect(() => {
        if (!matchDay) return;
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: DAY_PROPS });
        }, REFRESH_MS);

        return () => window.clearInterval(timer);
    }, [matchDay]);

    // A link such as /schedule#match-<id> must land on that match even when a filter from the
    // URL would hide it, or it is on a day not loaded yet (then the server is asked for its day).
    useEffect(() => {
        if (!pendingMatch) return;
        const id = decodeURIComponent(pendingMatch);
        const match = allMatches.all.find(item => item.id === id);

        if (!match) {
            if (askedServer.current) setPendingMatch(null);
            else {
                askedServer.current = true;
                router.get(route('public.schedule'), { ...query(), match: id }, { only: DAY_PROPS, preserveState: true, preserveScroll: true, replace: true });
            }
            return;
        }

        setPendingMatch(null);
        setActiveTab('all');
        if (sportFilter && match.sport !== sportFilter) setSportFilter('');
        if (categoryFilter && match.category !== categoryFilter) setCategoryFilter('');
        if (venueFilter && match.venue !== venueFilter) setVenueFilter('');
        if (facultyFilter && match.home?.id !== facultyFilter && match.away?.id !== facultyFilter) setFacultyFilter('');
        setSearchQuery('');
        setHighlightId(match.id);
        // Runs when the match arrives; later filter changes are the visitor's own.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pendingMatch, allMatches]);

    useEffect(() => {
        if (!highlightId) return;
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        document.getElementById(`match-${highlightId}`)?.scrollIntoView({ block: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
        const timer = window.setTimeout(() => setHighlightId(null), 4000);

        return () => window.clearTimeout(timer);
    }, [highlightId]);

    const hasActiveFilters = sportFilter || categoryFilter || venueFilter || facultyFilter || searchQuery.trim();

    const clearFilters = () => {
        setFacultyFilter('');
        setSportFilter('');
        setCategoryFilter('');
        setVenueFilter('');
        setSearchQuery('');
    };

    const liveCount = allMatches.live.length;
    const upcomingCount = allMatches.upcoming.length;
    const completedCount = allMatches.completed.length;

    return (
        <PublicLayout title={`${t('Competition Schedule')} | ${competition?.name || app_name}`} appName={app_name} current="schedule" description={t('Find official upcoming fixtures, live matches and completed results by sport, venue and time.')} canonical={route('public.schedule')}>
            <main>
                {error && <div className="mx-auto max-w-7xl px-4 pt-8 sm:px-6"><PublicErrorState title={t('Schedule unavailable')} description={error} onRetry={() => router.reload()} /></div>}
                <PublicPageHero
                    eyebrow={competition?.organization || t('Official competition')}
                    title={t('Competition Schedule')}
                    intro={t('Find upcoming fixtures by sport, event, venue and time.')}
                    icon={<CalendarDays className="size-4" />}
                    compact={matchDay}
                >
                    {matchDay ? (
                        competition?.start_date ? (
                            <p className="mt-4 inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/5 px-4 py-2.5 text-sm text-white/75">
                                <CalendarDays className="size-4 text-[var(--public-highlight)]" />
                                {formatDateRange(competition.start_date, competition.end_date, locale)}
                            </p>
                        ) : null
                    ) : (
                    <div className="mt-6 flex min-h-48 items-end justify-between gap-4 sm:min-h-56 lg:min-h-64">
                        {competition?.start_date ? (
                            <p className="mb-2 inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-white/75">
                                <CalendarDays className="size-4 text-[var(--public-highlight)]" />
                                {formatDateRange(competition.start_date, competition.end_date, locale)}
                            </p>
                        ) : <span />}
                        <SafeImage src="/images/mascots/pose-run.webp" alt={locale === 'ms' ? 'Maskot SAF 20 sedang berlari' : 'SAF 20 mascot running'} loading="lazy" decoding="async" className="h-48 w-auto max-w-[48%] object-contain drop-shadow-xl sm:h-56 sm:max-w-[40%] lg:h-64" />
                    </div>
                    )}
                </PublicPageHero>

                {!error && upcoming.length === 0 && completed.length === 0 && timed_events.length === 0 && (
                    <div role="status" className="mx-auto mt-8 flex max-w-7xl flex-col gap-4 rounded-2xl border border-[var(--public-primary-border)] bg-[var(--public-primary-soft)] px-5 py-4 text-sm text-[var(--public-text)] sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div className="flex items-start gap-3">
                            <CalendarDays className="mt-0.5 size-5 shrink-0 text-[var(--public-primary)]" aria-hidden="true" />
                            <p className="font-semibold">
                                {t('Fixtures have not been published yet.')}
                                {competition?.start_date ? ` ${t('Competition dates')}: ${formatDateRange(competition.start_date, competition.end_date, locale)}.` : ''}
                                {' '}{t('Check the official dates and sports programme while you wait.')}
                            </p>
                        </div>
                        <div className="flex shrink-0 flex-wrap gap-2 pl-8 sm:pl-0">
                            <Button asChild variant="outline" className="min-h-11 bg-white">
                                <Link href={`${route('public.general-information')}#student-documents-title`}>{t('Download general schedule')}</Link>
                            </Button>
                            <Button asChild variant="outline" className="min-h-11 bg-white">
                                <Link href={route('public.important-dates')}>{t('Important Dates')}</Link>
                            </Button>
                            <Button asChild variant="outline" className="min-h-11 bg-white">
                                <Link href={route('public.sports')}>{t('Sports Programme')}</Link>
                            </Button>
                        </div>
                    </div>
                )}

                <div className="mx-auto max-w-7xl px-4 py-8 print:max-w-none print:px-0 print:py-0 sm:px-6 sm:py-12">
                    <div className="mb-6 hidden border-b pb-4 print:block">
                        <p className="text-sm font-semibold text-muted-foreground">{competition?.organization || app_name}</p>
                        <h1 className="mt-1 text-2xl font-black">{t('Competition Schedule')}</h1>
                        {competition?.start_date && <p className="mt-1 text-sm">{formatDateRange(competition.start_date, competition.end_date, locale)}</p>}
                    </div>
                    <div className="lg:grid lg:grid-cols-[17rem_minmax(0,1fr)] lg:items-start lg:gap-8">
                        <aside className="mb-8 hidden print:hidden lg:sticky lg:top-24 lg:block">
                            <FilterPanel
                                t={t}
                                searchQuery={searchQuery}
                                setSearchQuery={setSearchQuery}
                                sportFilter={sportFilter}
                                setSportFilter={setSportFilter}
                                setCategoryFilter={setCategoryFilter}
                                categoryFilter={categoryFilter}
                                setVenueFilter={setVenueFilter}
                                venueFilter={venueFilter}
                                sportsCatalog={sports_catalog}
                                sportCounts={sportCounts}
                                categoryOptions={categoryOptions}
                                categoryCounts={categoryCounts}
                                venues={venues}
                                faculties={faculties}
                                facultyFilter={facultyFilter}
                                setFacultyFilter={setFacultyFilter}
                                locale={locale}
                                hasActiveFilters={Boolean(hasActiveFilters)}
                                clearFilters={clearFilters}
                            />
                        </aside>
                        <div className="min-w-0">
                    <div className="mb-6 space-y-4 print:hidden sm:mb-8 sm:space-y-6">
                        {dayList.length > 1 && (
                            <div role="group" aria-label={t('Pick a day')} className="-mx-4 flex snap-x scroll-px-4 gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0">
                                <DayChip pressed={shownDay === ALL_DAYS} onClick={() => showDay(ALL_DAYS)} label={t('All days')} count={total_matches !== undefined ? total_matches + total_timed_events : dayList.reduce((sum, item) => sum + item.count, 0)} />
                                {dayList.map(({ key, count }) => (
                                    <DayChip key={key} pressed={shownDay === key} onClick={() => showDay(key)} label={dayChipLabel(key)} count={count} today={key === today} />
                                ))}
                            </div>
                        )}
                        <div className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                            {/* One scrolling row on phones so the matches start higher up. */}
                            <div className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0 sm:pb-0">
                                {tabs.filter(tab => tab.key !== 'live' || liveCount > 0 || activeTab === 'live').map(tab => {
                                    const Icon = tab.icon;
                                    let count = 0;
                                    if (tab.key === 'all') count = allMatches.all.length + timed_events.length;
                                    else if (tab.key === 'live') count = liveCount;
                                    else if (tab.key === 'upcoming') count = upcomingCount + timed_events.filter(event => !event.official).length;
                                    else if (tab.key === 'completed') count = completedCount + timed_events.filter(event => event.official).length;

                                    return (
                                        <Button
                                            type="button"
                                            variant={activeTab === tab.key ? 'default' : 'outline'}
                                            size="lg"
                                            key={tab.key}
                                            onClick={() => setActiveTab(tab.key)}
                                            aria-pressed={activeTab === tab.key}
                                            className="shrink-0"
                                        >
                                            <Icon className="size-4" />
                                            <span>{t(tab.label)}</span>
                                            <span className={`inline-flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-xs font-black tabular-nums ${
                                                activeTab === tab.key
                                                    ? 'bg-white/20 text-white'
                                                    : 'bg-[var(--public-dark-soft)] text-[var(--public-dark-faint)]'
                                            }`}>
                                                {count}
                                            </span>
                                        </Button>
                                    );
                                })}
                                {myFaculty.facultyId && (
                                    <Button
                                        type="button"
                                        variant={facultyFilter === myFaculty.facultyId ? 'default' : 'outline'}
                                        size="lg"
                                        aria-pressed={facultyFilter === myFaculty.facultyId}
                                        onClick={() => setFacultyFilter(facultyFilter === myFaculty.facultyId ? '' : myFaculty.facultyId!)}
                                        className="shrink-0"
                                    >
                                        <Star className="size-4 fill-current" />
                                        {t('My faculty')}
                                    </Button>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <div className="inline-flex rounded-xl border bg-white p-1">
                                    <Button type="button" variant={viewMode === 'list' ? 'default' : 'ghost'} size="sm" onClick={() => setViewMode('list')}>
                                        <Rows3 className="size-4" />
                                        {t('List')}
                                    </Button>
                                    <Button type="button" variant={viewMode === 'calendar' ? 'default' : 'ghost'} size="sm" onClick={() => setViewMode('calendar')}>
                                        <CalendarDays className="size-4" />
                                        {t('Calendar')}
                                    </Button>
                                </div>
                                <Button type="button" variant="outline" size="lg" onClick={() => window.print()} className="hidden sm:inline-flex">
                                    <Printer className="size-4" />
                                    {t('Print')}
                                </Button>
                            </div>
                        </div>

                        <Sheet open={filtersOpen} onOpenChange={setFiltersOpen}>
                            <div className="flex items-center justify-between gap-3 lg:hidden">
                                <p className="text-sm font-bold text-[var(--public-dark-faint)]">{hasActiveFilters ? t('Filters applied') : t('Refine schedule')}</p>
                                <SheetTrigger asChild>
                                    <Button type="button" variant="outline" size="lg" className="shrink-0">
                                        <SlidersHorizontal className="size-4" />
                                        {t('Filters')}
                                    </Button>
                                </SheetTrigger>
                            </div>
                            <SheetContent side="bottom" className="max-h-[85vh] overflow-y-auto rounded-t-2xl">
                                <SheetHeader><SheetTitle>{t('Refine schedule')}</SheetTitle></SheetHeader>
                                <div className="mt-6 flex flex-col gap-4">
                            <div className="relative flex-1">
                                <Search className="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-[var(--public-dark-faint)]" />
                                <Input
                                    type="search"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    placeholder={t('Search team, venue, match #...')}
                                    aria-label={t('Search team, venue, match #...')}
                                    className="h-11 w-full rounded-xl bg-white py-2.5 pl-10 pr-9 text-sm font-semibold"
                                />
                                {searchQuery && (
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        type="button"
                                        onClick={() => setSearchQuery('')}
                                        aria-label={t('Clear search')}
                                        className="absolute right-2.5 top-1/2 size-8 -translate-y-1/2 text-[var(--public-dark-faint)]"
                                    >
                                        <X className="size-3.5" />
                                    </Button>
                                )}
                            </div>

                            <div className="flex flex-col gap-3 sm:flex-row">
                                <Select value={sportFilter || 'all'} onValueChange={(value) => {
                                        setSportFilter(value === 'all' ? '' : value);
                                        setCategoryFilter('');
                                    }}><SelectTrigger aria-label={t('Filter by sport')} className="h-11 rounded-xl bg-white text-sm font-semibold"><SelectValue placeholder={t('All Sports')} /></SelectTrigger><SelectContent><SelectItem value="all">{t('All Sports')}</SelectItem>{sports_catalog.map(sport => <SelectItem key={sport.name} value={sport.name}>{sport.name} ({sportCounts.get(sport.name) ?? 0})</SelectItem>)}</SelectContent></Select>

                                <Select value={categoryFilter || 'all'} onValueChange={(value) => setCategoryFilter(value === 'all' ? '' : value)}><SelectTrigger aria-label={t('Filter by category')} className="h-11 rounded-xl bg-white text-sm font-semibold"><SelectValue placeholder={t('All Categories')} /></SelectTrigger><SelectContent><SelectItem value="all">{t('All Categories')}</SelectItem>{categoryOptions.map(category => <SelectItem key={category} value={category}>{category} ({categoryCounts.get(category) ?? 0})</SelectItem>)}</SelectContent></Select>

                                {faculties.length > 0 && <Select value={facultyFilter || 'all'} onValueChange={(value) => setFacultyFilter(value === 'all' ? '' : value)}><SelectTrigger aria-label={t('Filter by faculty')} className="h-11 rounded-xl bg-white text-sm font-semibold"><SelectValue placeholder={t('All Faculties')} /></SelectTrigger><SelectContent><SelectItem value="all">{t('All Faculties')}</SelectItem>{faculties.map(faculty => <SelectItem key={faculty.id} value={faculty.id}>{faculty.short_name ? `${faculty.short_name} · ${locale === 'ms' ? faculty.name_ms || faculty.name : faculty.name}` : faculty.name}</SelectItem>)}</SelectContent></Select>}

                                <Select value={venueFilter || 'all'} onValueChange={(value) => setVenueFilter(value === 'all' ? '' : value)}><SelectTrigger aria-label={t('Filter by venue')} className="h-11 rounded-xl bg-white text-sm font-semibold"><SelectValue placeholder={t('All Venues')} /></SelectTrigger><SelectContent><SelectItem value="all">{t('All Venues')}</SelectItem>{venues.map(venue => <SelectItem key={venue} value={venue}>{venue}</SelectItem>)}</SelectContent></Select>

                                {hasActiveFilters && (
                                    <Button
                                        variant="outline"
                                        size="lg"
                                        type="button"
                                        onClick={clearFilters}
                                    >
                                        <X className="size-4" />
                                        {t('Clear')}
                                    </Button>
                                )}
                            </div>
                                </div>
                            </SheetContent>
                        </Sheet>

                        {(hasActiveFilters || matchDay) && (
                            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-xs font-semibold text-[var(--public-dark-faint)]">
                                <p role="status" aria-live="polite">
                                    {t('Showing')} <span className="font-black text-[var(--public-text)]">{filteredMatches.length}</span> {t('of')} <span className="font-black text-[var(--public-text)]">{allMatches.all.length}</span> {t('matches')}
                                </p>
                                {matchDay && (
                                    <p className="inline-flex items-center gap-1.5">
                                        <span className="size-1.5 animate-pulse rounded-full bg-emerald-500 motion-reduce:animate-none" aria-hidden="true" />
                                        {t('Scores update automatically')}
                                    </p>
                                )}
                            </div>
                        )}
                    </div>

                    <div aria-busy={loadingDay !== null} className={`transition-opacity ${loadingDay !== null ? 'opacity-50' : ''}`}>
                    {filteredTimed.length > 0 && (
                        <section aria-labelledby="timed-events-title" className="mb-8">
                            <div className="mb-4 flex items-center gap-3">
                                <div className="flex size-10 items-center justify-center rounded-xl bg-[var(--public-primary-soft)] text-[var(--public-primary)]">
                                    <Timer className="size-5" />
                                </div>
                                <div>
                                    <h2 id="timed-events-title" className="text-lg font-black tracking-[-.02em] text-[var(--public-text)]">{t('Timed and scored events')}</h2>
                                    <p className="text-xs font-semibold text-[var(--public-dark-faint)]">{t('Ranked by recorded time or score, with no head-to-head matches.')}</p>
                                </div>
                            </div>
                            <div className="grid gap-3 md:grid-cols-2">
                                {filteredTimed.map(event => <TimedEventCard key={event.id} event={event} locale={locale} t={t} />)}
                            </div>
                        </section>
                    )}
                    {dayGroups.length === 0 && filteredTimed.length > 0 ? null : dayGroups.length === 0 ? (
                        <div className="space-y-4">
                            <PublicEmptyState text={t('No matches match your current filters.')} />
                            {activeDay !== ALL_DAYS && (
                                <div className="flex justify-center">
                                    <Button type="button" variant="outline" size="lg" onClick={() => showDay(ALL_DAYS)}>{t('Show all days')}</Button>
                                </div>
                            )}
                        </div>
                    ) : viewMode === 'calendar' ? (
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {dayGroups.map(({ key, label: dateLabel, matches }) => (
                                <section key={key} className="public-card p-4 print:break-inside-avoid print:rounded-none print:border print:shadow-none">
                                    <div className="mb-4 flex items-start justify-between gap-3">
                                        <div>
                                            <h2 className="text-base font-black tracking-[-.01em] text-[var(--public-text)]">{dateLabel}</h2>
                                            <p className="mt-1 text-xs font-semibold text-[var(--public-dark-faint)]">{matches.length} {matches.length === 1 ? t('match') : t('matches')}</p>
                                        </div>
                                        <CalendarDays className="size-5 shrink-0 text-[var(--public-primary)]" />
                                    </div>
                                    <div className="space-y-3">
                                        {matches.map(match => <CalendarMatchRow key={match.id} match={match} locale={locale} t={t} highlight={highlightId === match.id} />)}
                                    </div>
                                </section>
                            ))}
                        </div>
                    ) : (
                        <div className="space-y-8">
                            {dayGroups.map(({ key, label: dateLabel, matches }) => (
                                <section key={key}>
                                    <div className="mb-4 flex items-center gap-3">
                                        <div className="flex size-10 items-center justify-center rounded-xl bg-[var(--public-primary-soft)] text-[var(--public-primary)]">
                                            <CalendarDays className="size-5" />
                                        </div>
                                        <div>
                                            <h2 className="text-lg font-black tracking-[-.02em] text-[var(--public-text)]">
                                                {dateLabel}
                                            </h2>
                                            <p className="text-xs font-semibold text-[var(--public-dark-faint)]">
                                                {matches.length} {matches.length === 1 ? t('match') : t('matches')}
                                            </p>
                                        </div>
                                    </div>
                                    <TimeSlots matches={matches} highlightId={highlightId} locale={locale} t={t} />
                                </section>
                            ))}
                        </div>
                    )}
                    </div>

                    <div className="mt-10 flex justify-end print:justify-start"><PublicStaleDataNotice updatedAt={updated_at} /></div>
                        </div>
                </div>
                </div>
            </main>
        </PublicLayout>
    );
}

function TimedEventCard({ event, locale, t }: { event: TimedScheduleEvent; locale: string; t: (key: string) => string }) {
    return (
        <article className="public-card flex flex-col gap-3 p-4 print:break-inside-avoid print:rounded-none print:border print:shadow-none">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-xs font-bold uppercase tracking-wide text-[var(--public-primary)]">
                        {[event.sport, event.category].filter(Boolean).join(' · ')}
                    </p>
                    <h3 className="mt-1 text-base font-black text-[var(--public-text)]">{event.name}</h3>
                </div>
                <span className={`shrink-0 rounded-full px-2.5 py-1 text-xs font-black ${event.official ? 'bg-emerald-600 text-white' : 'bg-[var(--public-dark-soft)] text-[var(--public-text)]'}`}>
                    {event.official ? t('Official results') : t('Timed (fastest wins)')}
                </span>
            </div>
            <ul className="space-y-1.5 text-sm font-semibold text-[var(--public-dark-faint)]">
                {event.start_date && (
                    <li className="flex items-center gap-2"><CalendarDays className="size-4 shrink-0" aria-hidden="true" />{formatDateRange(event.start_date, event.end_date && event.end_date !== event.start_date ? event.end_date : null, locale)}</li>
                )}
                {event.venues.length > 0 && (
                    <li className="flex items-center gap-2"><MapPin className="size-4 shrink-0" aria-hidden="true" />{event.venues.join(', ')}</li>
                )}
                {event.entries > 0 && (
                    <li className="flex items-center gap-2"><Users className="size-4 shrink-0" aria-hidden="true" />{event.entries} {t('faculties taking part')}</li>
                )}
            </ul>
            {event.sport_slug && (
                <div className="mt-auto">
                    <Button asChild variant={event.official ? 'default' : 'outline'} size="sm">
                        <Link href={route('public.sports.show', event.sport_slug)}>{event.official ? t('View results') : t('Event details')}</Link>
                    </Button>
                </div>
            )}
        </article>
    );
}

function DayChip({ pressed, onClick, label, count, today = false }: { pressed: boolean; onClick: () => void; label: string; count: number; today?: boolean }) {
    return (
        <button
            type="button"
            aria-pressed={pressed}
            onClick={onClick}
            disabled={count === 0 && !pressed}
            className={`inline-flex min-h-11 shrink-0 snap-start items-center gap-2 whitespace-nowrap rounded-xl border px-3.5 text-sm font-black transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--public-primary)] disabled:cursor-not-allowed disabled:opacity-40 ${pressed ? 'border-[var(--public-primary)] bg-[var(--public-primary)] text-white' : `bg-white text-[var(--public-text)] hover:border-[var(--public-primary-border)] ${today ? 'border-[var(--public-primary-border)]' : 'border-[var(--public-dark-border)]'}`}`}
        >
            {label}
            <span className={`rounded-full px-1.5 text-xs tabular-nums ${pressed ? 'bg-white/20 text-white' : 'bg-[var(--public-dark-soft)] text-[var(--public-dark-faint)]'}`}>{count}</span>
        </button>
    );
}

/** One day's matches as compact rows, grouped under their start time. */
function TimeSlots({ matches, highlightId, locale, t }: { matches: ScheduleMatch[]; highlightId: string | null; locale: string; t: (key: string) => string }) {
    const slots = useMemo(() => {
        const format = new Intl.DateTimeFormat(language(locale), { hour: '2-digit', minute: '2-digit', timeZone: TIME_ZONE });
        const groups = new Map<string, ScheduleMatch[]>();
        matches.forEach(match => {
            const slot = match.scheduled_at ? format.format(new Date(match.scheduled_at)) : t('Time to be confirmed');
            const group = groups.get(slot);
            if (group) group.push(match);
            else groups.set(slot, [match]);
        });

        return [...groups.entries()];
    }, [matches, locale, t]);

    return (
        <div className="divide-y divide-[var(--public-dark-border)] overflow-hidden rounded-2xl border border-[var(--public-dark-border)] bg-white shadow-[0_18px_50px_-40px_rgba(7,27,51,.7)] print:rounded-none print:shadow-none">
            {slots.map(([slot, slotMatches]) => (
                <div key={slot} className="print:break-inside-avoid">
                    <h3 className="flex items-center gap-2 border-b border-[var(--public-dark-border)] bg-[var(--public-background)] px-4 py-2 text-sm font-black tabular-nums text-[var(--public-text)] sm:px-5">
                        <Clock3 className="size-4 text-[var(--public-primary)]" aria-hidden="true" />
                        {slot}
                        <span className="text-xs font-semibold text-[var(--public-dark-faint)]">· {slotMatches.length} {slotMatches.length === 1 ? t('match') : t('matches')}</span>
                    </h3>
                    <ul className="grid gap-px bg-[var(--public-dark-border)] lg:grid-cols-2 [&>li]:bg-white lg:[&>li:last-child:nth-child(odd)]:col-span-2">
                        {slotMatches.map(match => (
                            <PublicMatchRow key={match.id} match={match} code={matchLabel(match)} highlight={highlightId === match.id} details={<Scorers match={match} t={t} locale={locale} />} />
                        ))}
                    </ul>
                </div>
            ))}
        </div>
    );
}

/** Who scored, for finished matches that record it; the compact row has no room for more. */
function Scorers({ match, t, locale }: { match: ScheduleMatch; t: (key: string) => string; locale: string }) {
    const events = match.status === 'completed' ? match.scoring_events ?? [] : [];
    if (events.length === 0) return null;
    const side = (team: ScheduleMatch['home']) => {
        const names = events.filter(event => team?.id && event.participant_id === team.id).map(event => `${event.name || t('Unknown')}${event.minute != null ? ` ${event.minute}'` : ''}`);
        const teamName = team ? team.short_name || (locale === 'ms' ? team.name_ms || team.name : team.name) : t('TBD');

        return names.length > 0 ? `${teamName}: ${names.join(', ')}` : null;
    };
    const lines = [side(match.home), side(match.away)].filter(Boolean);
    if (lines.length === 0) return null;

    return (
        <p className="px-4 pb-3 text-xs text-[var(--public-dark-faint)] sm:px-5">
            <span className="font-black uppercase tracking-wide">{t('Scorers')}</span> · {lines.join(' · ')}
        </p>
    );
}

function CalendarMatchRow({ match, locale, t, highlight = false }: { match: ScheduleMatch; locale: string; t: (key: string) => string; highlight?: boolean }) {
    const time = match.scheduled_at
        ? new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Kuala_Lumpur' }).format(new Date(match.scheduled_at))
        : t('TBC');
    const teams = `${match.home?.name || t('TBC')} vs ${match.away?.name || t('TBC')}`;

    return (
        <div id={`match-${match.id}`} className={`scroll-mt-28 rounded-xl border bg-white p-3 transition-colors duration-700 print:rounded-none ${highlight ? 'border-[var(--public-primary)] ring-2 ring-[var(--public-primary)]' : 'border-[var(--public-dark-border)]'}`}>
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="truncate text-sm font-black text-[var(--public-text)]">{teams}</p>
                    <p className="mt-1 truncate text-xs font-semibold text-[var(--public-dark-faint)]">{sportEventLabel(match.sport, match.event)}</p>
                    <p className="mt-1 truncate text-xs text-[var(--public-dark-faint)]">{match.venue_label || match.venue || t('Venue TBC')}</p>
                </div>
                <span className="shrink-0 rounded-lg bg-[var(--public-primary-soft)] px-2 py-1 text-xs font-black text-[var(--public-primary)]">{time}</span>
            </div>
            {match.status === 'completed' && (
                <p className="mt-2 text-xs font-black text-[var(--public-text)]">
                    {match.score_home ?? 0} - {match.score_away ?? 0}
                </p>
            )}
        </div>
    );
}

type FilterPanelProps = {
    t: (key: string) => string;
    searchQuery: string;
    setSearchQuery: (value: string) => void;
    sportFilter: string;
    setSportFilter: (value: string) => void;
    categoryFilter: string;
    setCategoryFilter: (value: string) => void;
    venueFilter: string;
    setVenueFilter: (value: string) => void;
    sportsCatalog: Props['sports_catalog'];
    sportCounts: Map<string, number>;
    categoryOptions: string[];
    categoryCounts: Map<string, number>;
    venues: string[];
    faculties: FollowableFaculty[];
    facultyFilter: string;
    setFacultyFilter: (value: string) => void;
    locale: string;
    hasActiveFilters: boolean;
    clearFilters: () => void;
};

function FilterPanel({
    t, searchQuery, setSearchQuery, sportFilter, setSportFilter, categoryFilter, setCategoryFilter,
    venueFilter, setVenueFilter, sportsCatalog, sportCounts, categoryOptions, categoryCounts,
    venues, faculties, facultyFilter, setFacultyFilter, locale, hasActiveFilters, clearFilters,
}: FilterPanelProps) {
    const selectClass = 'h-11 rounded-xl bg-white text-sm font-semibold';

    return (
        <div className="public-card p-4">
            <div className="mb-4 flex items-center justify-between gap-3">
                <div>
                    <h2 className="text-sm font-black text-[var(--public-text)]">{t('Filters')}</h2>
                    <p className="mt-1 text-xs font-medium text-[var(--public-dark-faint)]">{t('Refine the schedule')}</p>
                </div>
                <SlidersHorizontal className="size-4 text-[var(--public-primary)]" />
            </div>
            <div className="space-y-3">
                <div className="relative">
                    <Search className="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-[var(--public-dark-faint)]" />
                    <Input type="search" value={searchQuery} onChange={(e) => setSearchQuery(e.target.value)} placeholder={t('Search team, venue, match #...')} aria-label={t('Search team, venue, match #...')} className={`${selectClass} pl-10 pr-9`} />
                    {searchQuery && <Button type="button" variant="ghost" size="icon-xs" onClick={() => setSearchQuery('')} aria-label={t('Clear search')} className="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-full text-[var(--public-dark-faint)] hover:bg-[var(--public-dark-soft)] hover:text-[var(--public-text)]"><X className="size-3.5" /></Button>}
                </div>
                <Select value={sportFilter || 'all'} onValueChange={(value) => { setSportFilter(value === 'all' ? '' : value); setCategoryFilter(''); }}><SelectTrigger aria-label={t('Filter by sport')} className={selectClass}><SelectValue placeholder={t('All Sports')} /></SelectTrigger><SelectContent><SelectItem value="all">{t('All Sports')}</SelectItem>{sportsCatalog.map(sport => <SelectItem key={sport.name} value={sport.name}>{sport.name} ({sportCounts.get(sport.name) ?? 0})</SelectItem>)}</SelectContent></Select>
                <Select value={categoryFilter || 'all'} onValueChange={(value) => setCategoryFilter(value === 'all' ? '' : value)}><SelectTrigger aria-label={t('Filter by category')} className={selectClass}><SelectValue placeholder={t('All Categories')} /></SelectTrigger><SelectContent><SelectItem value="all">{t('All Categories')}</SelectItem>{categoryOptions.map(category => <SelectItem key={category} value={category}>{category} ({categoryCounts.get(category) ?? 0})</SelectItem>)}</SelectContent></Select>
                {faculties.length > 0 && <Select value={facultyFilter || 'all'} onValueChange={(value) => setFacultyFilter(value === 'all' ? '' : value)}><SelectTrigger aria-label={t('Filter by faculty')} className={selectClass}><SelectValue placeholder={t('All Faculties')} /></SelectTrigger><SelectContent><SelectItem value="all">{t('All Faculties')}</SelectItem>{faculties.map(faculty => <SelectItem key={faculty.id} value={faculty.id}>{faculty.short_name ? `${faculty.short_name} · ${locale === 'ms' ? faculty.name_ms || faculty.name : faculty.name}` : faculty.name}</SelectItem>)}</SelectContent></Select>}
                <Select value={venueFilter || 'all'} onValueChange={(value) => setVenueFilter(value === 'all' ? '' : value)}><SelectTrigger aria-label={t('Filter by venue')} className={selectClass}><SelectValue placeholder={t('All Venues')} /></SelectTrigger><SelectContent><SelectItem value="all">{t('All Venues')}</SelectItem>{venues.map(venue => <SelectItem key={venue} value={venue}>{venue}</SelectItem>)}</SelectContent></Select>
                {hasActiveFilters && <Button type="button" variant="outline" onClick={clearFilters} className="w-full gap-2 rounded-xl text-sm font-bold text-[var(--public-dark-faint)] hover:border-red-200 hover:text-red-600"><X className="size-4" />{t('Clear')}</Button>}
            </div>
        </div>
    );
}

function formatDateRange(start: string, end: string | null, locale: string) {
    const fmt = (d: string) => new Intl.DateTimeFormat(locale === 'ms' ? 'ms-MY' : 'en-MY', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'Asia/Kuala_Lumpur',
    }).format(new Date(d));

    return end ? `${fmt(start)} — ${fmt(end)}` : fmt(start);
}
