<?php

namespace App\Support;

/**
 * Printed fixture location: the physical venue plus the optional unit
 * (court / table / lane), e.g. "Dewan Sukan · Gelanggang 1".
 * Mirrors formatVenueLabel() in resources/js/lib/venue.ts.
 */
final class VenueLabel
{
    public const SEPARATOR = ' · ';

    public static function format(?string $venue, ?string $unit = null): ?string
    {
        $venue = trim((string) $venue);
        $unit = trim((string) $unit);

        if ($venue === '' && $unit === '') {
            return null;
        }

        if ($venue === '') {
            return $unit;
        }

        return $unit === '' ? $venue : $venue.self::SEPARATOR.$unit;
    }

    /** Legacy "Venue – Unit" / "Venue - Unit" strings (dash surrounded by whitespace). */
    public const LEGACY_SPLIT_PATTERN = '/^(.+?)\s+[–-]\s+(.+)$/u';

    /**
     * Split a legacy combined string such as "Dewan Sukan – Gelanggang A"
     * into [venue, unit], or null when it has no " – " / " - " separator.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function splitLegacy(?string $value): ?array
    {
        if (! preg_match(self::LEGACY_SPLIT_PATTERN, trim((string) $value), $matches)) {
            return null;
        }

        $venue = trim($matches[1]);
        $unit = trim($matches[2]);

        return $venue === '' || $unit === '' ? null : [$venue, $unit];
    }

    /**
     * Venue and unit used for clash detection: a legacy combined venue with
     * no separate unit is read as venue + unit, so fixtures compare the same
     * way before and after `stms:split-venue-units` has run.
     *
     * @return array{0: string, 1: string} lower-cased, trimmed keys
     */
    public static function clashKeys(?string $venue, ?string $unit): array
    {
        if (self::key($unit) === '' && ($split = self::splitLegacy($venue)) !== null) {
            [$venue, $unit] = $split;
        }

        return [self::key($venue), self::key($unit)];
    }

    /** Case-insensitive, whitespace-trimmed key used to compare venues and units. */
    public static function key(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
    }
}
