/**
 * Recorded times of timed events are stored as whole milliseconds.
 * These helpers turn typed text ("1:02:03.45", "12:34.5", "75.2") into
 * milliseconds and back, and rank rows the same way as PerformanceService.
 */

export type PerformanceStatus = 'ok' | 'dnf' | 'dns' | 'dq';

export const PERFORMANCE_STATUSES: PerformanceStatus[] = ['ok', 'dnf', 'dns', 'dq'];

/** Parse h:mm:ss.fff, m:ss.fff or seconds. Returns null for empty input, NaN for invalid input. */
export function parseTime(input: string): number | null {
    const text = input.trim().replace(',', '.');
    if (text === '') return null;
    if (!/^\d+(:\d{1,2}){0,2}(\.\d{1,3})?$/.test(text)) return Number.NaN;

    const [clock, fraction = ''] = text.split('.');
    const parts = clock.split(':').map(Number);
    if (parts.slice(1).some((part) => part >= 60)) return Number.NaN;

    const seconds = parts.reduce((total, part) => total * 60 + part, 0);
    const millis = fraction === '' ? 0 : Number(fraction.padEnd(3, '0'));

    return seconds * 1000 + millis;
}

/** Format milliseconds as h:mm:ss.fff or m:ss.fff, dropping trailing zero decimals. */
export function formatTime(ms: number | null | undefined): string {
    if (ms === null || ms === undefined || Number.isNaN(ms)) return '';

    const totalSeconds = Math.floor(ms / 1000);
    const hours = Math.floor(totalSeconds / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const seconds = totalSeconds % 60;
    const fraction = String(ms % 1000).padStart(3, '0').replace(/0+$/, '');
    const pad = (value: number) => String(value).padStart(2, '0');

    const clock = hours > 0 ? `${hours}:${pad(minutes)}:${pad(seconds)}` : `${minutes}:${pad(seconds)}`;

    return fraction ? `${clock}.${fraction}` : clock;
}

/** What a recorded value is: milliseconds of a timed event, or qualification points. */
export type PerformanceKind = 'time' | 'points';

/** Parse typed text for the event's kind: a time, or whole points (e.g. "492"). */
export function parsePerformance(input: string, kind: PerformanceKind = 'time'): number | null {
    if (kind === 'time') return parseTime(input);
    const text = input.trim();
    if (text === '') return null;

    return /^\d{1,7}$/.test(text) ? Number(text) : Number.NaN;
}

export function formatPerformance(value: number | null | undefined, kind: PerformanceKind = 'time'): string {
    if (kind === 'time') return formatTime(value);

    return value === null || value === undefined || Number.isNaN(value) ? '' : String(value);
}

/** Format a gap to the leader, e.g. "+0:12.3" (time) or "-22" (points). */
export function formatPerformanceGap(value: number | null | undefined, kind: PerformanceKind = 'time'): string {
    if (kind === 'time') return formatGap(value);

    return value ? `-${value}` : '';
}

/** Format a gap to the leader, e.g. "+0:12.3". */
export function formatGap(ms: number | null | undefined): string {
    if (!ms) return '';

    return `+${formatTime(ms)}`;
}

type RankableRow = { value: number | null; status: PerformanceStatus };

/**
 * Rank like PerformanceService::rank(): equal values share a rank, rows
 * without a time or with DNF/DNS/DQ get no rank.
 */
export function rankPerformances<T extends RankableRow>(rows: T[], order: 'asc' | 'desc' = 'asc'): Map<T, number | null> {
    const ranks = new Map<T, number | null>();
    const ranked = rows
        .filter((row) => row.status === 'ok' && row.value !== null && !Number.isNaN(row.value))
        .sort((a, b) => (order === 'desc' ? (b.value as number) - (a.value as number) : (a.value as number) - (b.value as number)));

    ranked.forEach((row, index) => {
        const previous = ranked[index - 1];
        ranks.set(row, previous && previous.value === row.value ? (ranks.get(previous) ?? index + 1) : index + 1);
    });
    rows.forEach((row) => {
        if (!ranks.has(row)) ranks.set(row, null);
    });

    return ranks;
}
