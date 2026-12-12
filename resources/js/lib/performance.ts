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

/** What a recorded value is: milliseconds of a timed event, points, encoded counts of 1st-2nd-3rd-4th places, or encoded race points. */
export type PerformanceKind = 'time' | 'points' | 'placings' | 'race_points';

/** A race-points value is the total points times 10 plus the tie-break score, as Event::encodeRacePoints(). */
const RACE_POINTS_TIEBREAK_BASE = 10;

/** Each place count is one base-100 digit of the stored value, as Event::encodePlacings(). */
const PLACINGS_BASE = 100;

/** Counts of 1st, 2nd, 3rd and 4th places as one sortable value, as Event::encodePlacings(). */
export function encodePlacings(first: number, second: number, third: number, fourth = 0): number {
    return ((first * PLACINGS_BASE + second) * PLACINGS_BASE + third) * PLACINGS_BASE + fourth;
}

/**
 * Parse counts of 1st, 2nd, 3rd and 4th places typed as "2-0-1-1" (or with
 * spaces, commas or slashes). The 4th-place count may be left out: "2-0-1".
 */
export function parsePlacings(input: string): number | null {
    const text = input.trim();
    if (text === '') return null;
    const match = /^(\d{1,2})\s*[-\s,/]\s*(\d{1,2})\s*[-\s,/]\s*(\d{1,2})(?:\s*[-\s,/]\s*(\d{1,2}))?$/.exec(text);
    if (!match) return Number.NaN;
    const [first, second, third, fourth] = match.slice(1).map((count) => Number(count ?? 0));

    return encodePlacings(first, second, third, fourth);
}

/** Counts of 1st, 2nd, 3rd and 4th places from a stored value. */
export function decodePlacings(value: number): [number, number, number, number] {
    const base = PLACINGS_BASE;

    return [Math.floor(value / base ** 3), Math.floor(value / base ** 2) % base, Math.floor(value / base) % base, value % base];
}

/** Parse typed text for the event's kind: a time, whole points (e.g. "492") or place counts (e.g. "2-0-1"). */
export function parsePerformance(input: string, kind: PerformanceKind = 'time'): number | null {
    if (kind === 'time') return parseTime(input);
    if (kind === 'placings') return parsePlacings(input);
    // Race points are worked out from the races, never typed; a typed total has no tie-break score.
    if (kind === 'race_points') {
        const text = input.trim();
        if (text === '') return null;

        return /^\d{1,6}$/.test(text) ? Number(text) * RACE_POINTS_TIEBREAK_BASE : Number.NaN;
    }
    const text = input.trim();
    if (text === '') return null;

    return /^\d{1,7}$/.test(text) ? Number(text) : Number.NaN;
}

export function formatPerformance(value: number | null | undefined, kind: PerformanceKind = 'time'): string {
    if (kind === 'time') return formatTime(value);
    if (value === null || value === undefined || Number.isNaN(value)) return '';
    if (kind === 'placings') return decodePlacings(value).join('-');
    if (kind === 'race_points') return String(Math.floor(value / RACE_POINTS_TIEBREAK_BASE));

    return String(value);
}

/** Format a gap to the leader, e.g. "+0:12.3" (time) or "-22" (points); none for place counts. */
export function formatPerformanceGap(value: number | null | undefined, kind: PerformanceKind = 'time'): string {
    if (kind === 'time') return formatGap(value);
    if (kind === 'placings' || kind === 'race_points') return '';

    return value ? `-${value}` : '';
}

/** Format a gap to the leader, e.g. "+0:12.3". */
export function formatGap(ms: number | null | undefined): string {
    if (!ms) return '';

    return `+${formatTime(ms)}`;
}

type RankableRow = { value: number | null; status: PerformanceStatus; participant_id?: string };

/**
 * Rank like PerformanceService::rank(): equal values share a rank, unless the
 * organisers decided the tie (tieOrder: participant ids, best first); rows
 * without a time or with DNF/DNS/DQ get no rank.
 */
export function rankPerformances<T extends RankableRow>(rows: T[], order: 'asc' | 'desc' = 'asc', tieOrder: string[] = []): Map<T, number | null> {
    const ranks = new Map<T, number | null>();
    const position = (row: T) => {
        const index = row.participant_id === undefined ? -1 : tieOrder.indexOf(row.participant_id);
        return index === -1 ? Number.MAX_SAFE_INTEGER : index;
    };
    const ranked = rows
        .filter((row) => row.status === 'ok' && row.value !== null && !Number.isNaN(row.value))
        .sort((a, b) => (order === 'desc' ? (b.value as number) - (a.value as number) : (a.value as number) - (b.value as number)) || position(a) - position(b));

    ranked.forEach((row, index) => {
        const previous = ranked[index - 1];
        const shares = previous && previous.value === row.value && position(previous) === position(row);
        ranks.set(row, shares ? (ranks.get(previous) ?? index + 1) : index + 1);
    });
    rows.forEach((row) => {
        if (!ranks.has(row)) ranks.set(row, null);
    });

    return ranks;
}
