/**
 * Printed fixture location: physical venue plus optional court / table,
 * e.g. "Dewan Sukan · Gelanggang 1". Mirrors app/Support/VenueLabel.php.
 */
export const VENUE_LABEL_SEPARATOR = ' · ';

export function formatVenueLabel(venue?: string | null, unit?: string | null): string | null {
    const place = (venue ?? '').trim();
    const court = (unit ?? '').trim();

    if (!place && !court) return null;
    if (!place) return court;

    return court ? `${place}${VENUE_LABEL_SEPARATOR}${court}` : place;
}
