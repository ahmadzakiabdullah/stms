/**
 * The part of an event name that is not already said by the sport, e.g.
 * "SAF20 2026 - Bola Keranjang - Wanita" under "Bola Keranjang" → "Wanita".
 * Event names repeat the competition and sport, which made match rows read
 * "Bola Keranjang · SAF20 2026 - Bola Keranjang - Wanita".
 */
export const eventSuffix = (sport: string | null | undefined, event: string | null | undefined): string | null => {
    if (!event) return null;
    if (!sport) return event;

    const parts = event.split(/\s+-\s+/);
    const sportIndex = parts.findIndex((part) => part.trim().toLocaleLowerCase() === sport.trim().toLocaleLowerCase());
    if (sportIndex === -1) return event;

    const rest = parts.slice(sportIndex + 1).join(' - ').trim();

    return rest || null;
};

/** "Sport · Event" without repeating the sport inside the event name. */
export const sportEventLabel = (sport: string | null | undefined, event: string | null | undefined): string =>
    [sport, eventSuffix(sport, event)].filter(Boolean).join(' · ');
