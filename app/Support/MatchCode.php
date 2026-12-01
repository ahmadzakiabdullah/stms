<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Fixture;

/**
 * Single source of truth for printed match codes such as "BC9" (Badminton,
 * Campuran/Mixed, match 9). Mirrors resources/js/lib/matchNumber.ts line for
 * line; both are checked against tests/fixtures/match-code-vectors.json.
 *
 * Code = initials of the first two sport words + a category letter + the
 * match number. A fixture's custom `match_code` overrides the default.
 */
final class MatchCode
{
    /** Whole-category lookups (lower-case). */
    private const CATEGORY_CODES = [
        "men's" => 'M',
        'men' => 'M',
        'male' => 'M',
        "women's" => 'W',
        'women' => 'W',
        'female' => 'W',
        'wanita' => 'W',
        'mix' => 'C',
        'mixed' => 'C',
        'campuran' => 'C',
        'open' => 'O',
        'team' => 'T',
        'singles' => 'S',
        'doubles' => 'D',
    ];

    /** Words that decide the letter wherever they appear, e.g. "Badminton Campuran". */
    private const DIVISION_WORDS = [
        "men's" => 'M',
        'men' => 'M',
        'male' => 'M',
        "women's" => 'W',
        'women' => 'W',
        'female' => 'W',
        'wanita' => 'W',
        'mix' => 'C',
        'mixed' => 'C',
        'campuran' => 'C',
        'open' => 'O',
    ];

    public static function sportInitials(string $sportPart): string
    {
        $words = array_values(array_filter(
            preg_split('/\s+/', str_replace('-', ' ', $sportPart)) ?: [],
            fn (string $word) => $word !== '',
        ));

        return implode('', array_map(function (string $word) {
            $letters = preg_replace('/[^A-Za-z]/', '', $word) ?? '';

            return $letters !== '' ? strtoupper($letters[0]) : '';
        }, array_slice($words, 0, 2)));
    }

    public static function categoryCode(string $category, ?string $sportName = null): string
    {
        $category = trim($category);
        $key = mb_strtolower($category);
        if ($key === '') {
            return '';
        }

        if (isset(self::CATEGORY_CODES[$key])) {
            return self::CATEGORY_CODES[$key];
        }

        foreach (preg_split('/\s+/', $key) ?: [] as $word) {
            if (isset(self::DIVISION_WORDS[$word])) {
                return self::DIVISION_WORDS[$word];
            }
        }

        $sport = mb_strtolower(trim((string) $sportName));
        $rest = $sport !== '' && str_starts_with($key, $sport.' ')
            ? trim(mb_substr($category, mb_strlen($sport)))
            : $category;

        return mb_strtoupper(mb_substr($rest, 0, 1));
    }

    public static function eventCodeFromParts(?string $sportName, ?string $categoryName): string
    {
        return ($sportName ? self::sportInitials($sportName) : '')
            .($categoryName ? self::categoryCode($categoryName, $sportName) : '');
    }

    /** Fallback event code derived from an event name ("Hockey - Men's" -> "HM"). */
    public static function eventCode(?string $eventName): string
    {
        $trimmed = trim((string) $eventName);
        if ($trimmed === '') {
            return '';
        }

        $segments = array_values(array_filter(
            array_map('trim', preg_split('/\s*-\s*/', $trimmed) ?: []),
            fn (string $segment) => $segment !== '',
        ));

        if (count($segments) >= 2) {
            $last = mb_strtolower($segments[count($segments) - 1]);
            if (isset(self::CATEGORY_CODES[$last])) {
                $sportWords = array_slice($segments, 1, -1);

                return self::sportInitials(implode(' ', $sportWords !== [] ? $sportWords : [$segments[0]]))
                    .self::CATEGORY_CODES[$last];
            }

            return self::sportInitials(implode(' ', array_slice($segments, 1)));
        }

        preg_match_all('/\(([^)]*)\)/', $trimmed, $matches);
        $parens = array_values(array_filter(array_map('trim', $matches[1]), fn (string $p) => $p !== ''));
        if ($parens !== []) {
            $sportPart = trim(preg_replace('/\([^)]*\)/', '', $trimmed) ?? '');

            return self::sportInitials($sportPart).self::categoryCode($parens[count($parens) - 1]);
        }

        return self::sportInitials($trimmed);
    }

    /** Default printed label for a match number, e.g. "BC9"; "-" without a number. */
    public static function defaultLabel(?int $matchNumber, ?string $sportName, ?string $categoryName, ?string $eventName = null): string
    {
        if ($matchNumber === null) {
            return '-';
        }

        $code = self::eventCodeFromParts($sportName, $categoryName);
        if ($code === '') {
            $code = self::eventCode($eventName);
        }

        return $code.$matchNumber;
    }

    /** The custom code when set, otherwise the default label. */
    public static function effective(?string $matchCode, ?int $matchNumber, ?string $sportName, ?string $categoryName, ?string $eventName = null): string
    {
        $custom = trim((string) $matchCode);

        return $custom !== '' ? $custom : self::defaultLabel($matchNumber, $sportName, $categoryName, $eventName);
    }

    public static function forFixture(Fixture $fixture): string
    {
        $event = $fixture->relationLoaded('event') ? $fixture->event : $fixture->event()->with(['sport', 'sportCategory'])->first();
        $event?->loadMissing(['sport', 'sportCategory']);

        return self::effective(
            $fixture->match_code,
            $fixture->match_number,
            $event?->sport?->name,
            $event?->sportCategory?->name,
            $event?->name,
        );
    }

    public static function normalize(string $code): string
    {
        return mb_strtolower(trim($code));
    }

    /**
     * Effective codes (normalized) of every live fixture in the event, keyed
     * by fixture id.
     *
     * @return array<string, string>
     */
    public static function codesForEvent(Event $event, ?string $exceptId = null): array
    {
        $event->loadMissing(['sport', 'sportCategory']);

        return Fixture::query()
            ->where('event_id', $event->id)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->get(['id', 'match_number', 'match_code'])
            ->mapWithKeys(fn (Fixture $fixture) => [$fixture->id => self::normalize(self::effective(
                $fixture->match_code,
                $fixture->match_number,
                $event->sport?->name,
                $event->sportCategory?->name,
                $event->name,
            ))])
            ->all();
    }

    /** Effective code a fixture would print with the given number/custom code. */
    public static function candidate(Event $event, ?int $matchNumber, ?string $matchCode): string
    {
        $event->loadMissing(['sport', 'sportCategory']);

        return self::effective($matchCode, $matchNumber, $event->sport?->name, $event->sportCategory?->name, $event->name);
    }

    /** True when another live fixture of the event already prints this code (case-insensitive). */
    public static function isTaken(Event $event, string $code, ?string $exceptId = null): bool
    {
        return in_array(self::normalize($code), self::codesForEvent($event, $exceptId), true);
    }

    /**
     * Codes printed by more than one live fixture of the event.
     *
     * @return array<int, string>
     */
    public static function duplicates(Event $event): array
    {
        return array_keys(array_filter(array_count_values(self::codesForEvent($event)), fn (int $count) => $count > 1));
    }
}
