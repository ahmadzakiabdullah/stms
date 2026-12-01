/**
 * Printed match codes, e.g. Badminton + Campuran/Mixed, match 9 -> "BC9".
 *
 * This is a line-for-line mirror of app/Support/MatchCode.php (the server is
 * the source of truth for validation and exports). Keep both in sync; the
 * shared vectors live in tests/fixtures/match-code-vectors.json.
 *
 * Code = initials of the first two sport words + a category letter
 * (Men's=M, Women's/Wanita=W, Mixed/Campuran=C, Open=O, Team=T; other Malay names
 * such as Lelaki/Terbuka keep their first letter: Bola Sepak Lelaki -> BSL)
 * + the match number. A custom `match_code` overrides the default label.
 *
 * When sport/category are unknown, the code falls back to the event name:
 *   1. Dash-separated with category: "SAF 2026 Fasa 1 - Hockey - Men's"
 *   2. Dash-separated without category: "SAF 2026 Fasa 1 - Hockey"
 *   3. Parenthesized category: "Hockey (Men's)"
 */

const CATEGORY_CODES = new Map<string, string>([
    ["men's", 'M'],
    ['men', 'M'],
    ['male', 'M'],
    ["women's", 'W'],
    ['women', 'W'],
    ['female', 'W'],
    ['wanita', 'W'],
    ['mix', 'C'],
    ['mixed', 'C'],
    ['campuran', 'C'],
    ['open', 'O'],
    ['team', 'T'],
    ['singles', 'S'],
    ['doubles', 'D'],
]);

/** Words that decide the letter wherever they appear, e.g. "Badminton Campuran". */
const DIVISION_WORDS = new Map<string, string>([
    ["men's", 'M'],
    ['men', 'M'],
    ['male', 'M'],
    ["women's", 'W'],
    ['women', 'W'],
    ['female', 'W'],
    ['wanita', 'W'],
    ['mix', 'C'],
    ['mixed', 'C'],
    ['campuran', 'C'],
    ['open', 'O'],
]);

export const sportInitials = (sportPart: string): string =>
    sportPart
        .replace(/-/g, ' ')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => {
            const letter = word.replace(/[^A-Za-z]/g, '')[0];
            return letter ? letter.toUpperCase() : '';
        })
        .join('');

export const categoryCode = (rawCategory: string, sportName?: string | null): string => {
    const category = rawCategory.trim();
    const key = category.toLowerCase();
    if (!key) return '';

    const whole = CATEGORY_CODES.get(key);
    if (whole) return whole;

    for (const word of key.split(/\s+/)) {
        const division = DIVISION_WORDS.get(word);
        if (division) return division;
    }

    const sport = (sportName ?? '').trim().toLowerCase();
    const rest = sport && key.startsWith(`${sport} `) ? category.slice(sport.length).trim() : category;

    return (rest[0] ?? '').toUpperCase();
};

export const eventCodeFromParts = (sportName?: string | null, categoryName?: string | null): string =>
    `${sportName ? sportInitials(sportName) : ''}${categoryName ? categoryCode(categoryName, sportName) : ''}`;

/** Fallback event code derived from an event name ("Hockey - Men's" -> "HM"). */
export const eventCode = (eventName?: string | null): string => {
    const trimmed = (eventName ?? '').trim();
    if (!trimmed) return '';

    const segments = trimmed
        .split(/\s*-\s*/)
        .map((segment) => segment.trim())
        .filter(Boolean);

    if (segments.length >= 2) {
        const last = segments[segments.length - 1].toLowerCase();
        const letter = CATEGORY_CODES.get(last);

        if (letter) {
            const sportWords = segments.slice(1, -1);

            return `${sportInitials((sportWords.length > 0 ? sportWords : [segments[0]]).join(' '))}${letter}`;
        }

        return sportInitials(segments.slice(1).join(' '));
    }

    const parens = [...trimmed.matchAll(/\(([^)]*)\)/g)]
        .map((m) => m[1].trim())
        .filter(Boolean);

    if (parens.length > 0) {
        const sportPart = trimmed.replace(/\([^)]*\)/g, '').trim();

        return `${sportInitials(sportPart)}${categoryCode(parens[parens.length - 1])}`;
    }

    return sportInitials(trimmed);
};

/** Default printed label for a match number, e.g. "BC9"; "-" without a number. */
export const matchNumberLabelFromParts = (
    matchNumber?: number | null,
    sportName?: string | null,
    categoryName?: string | null,
    fallbackEventName?: string | null,
): string => {
    if (matchNumber == null) return '-';

    const code = eventCodeFromParts(sportName, categoryName) || eventCode(fallbackEventName);

    return `${code}${matchNumber}`;
};

/** The custom code when set, otherwise the default label. */
export const effectiveMatchCode = (
    matchCode?: string | null,
    matchNumber?: number | null,
    sportName?: string | null,
    categoryName?: string | null,
    fallbackEventName?: string | null,
): string => matchCode?.trim() || matchNumberLabelFromParts(matchNumber, sportName, categoryName, fallbackEventName);

type CodedMatch = {
    match_code?: string | null;
    match_number?: number | null;
    event?: {
        name?: string | null;
        sport?: { name?: string | null } | null;
        sport_category?: { name?: string | null } | null;
    } | null;
};

/** Effective label of a match row carrying its event with sport + category. */
export const matchLabel = (match?: CodedMatch | null, fallbackEvent?: CodedMatch['event']): string => {
    const event = match?.event ?? fallbackEvent;

    return effectiveMatchCode(match?.match_code, match?.match_number, event?.sport?.name, event?.sport_category?.name, event?.name);
};
