<?php

namespace App\Support;

use App\Models\Sport;

/**
 * How a sport scores a league (round robin): the points a win, draw or loss
 * earns, the ordered tiebreakers used when points are level, and the smallest
 * step a match score may take (1 for goals, 0.5 for chess board points).
 *
 * Stored on the sport, in scoring_profile:
 *   score_step: 1 | 0.5
 *   league: { win_points, draw_points, loss_points, tiebreakers: [...] }
 *
 * A sport without these keys keeps the classic 3/1/0 table ranked on score
 * difference, then score for.
 */
final class LeagueRules
{
    /** Head-to-head points among the teams still level. */
    public const HEAD_TO_HEAD = 'head_to_head';

    /** Score for minus score against (goal difference, board difference). */
    public const SCORE_DIFFERENCE = 'goal_difference';

    /** Total score for (goals scored, board points). */
    public const SCORE_FOR = 'goals_for';

    public const WINS = 'wins';

    /** Points of every beaten opponent plus half of every drawn one. */
    public const SONNEBORN_BERGER = 'sonneborn_berger';

    public const TIEBREAKERS = [
        self::HEAD_TO_HEAD,
        self::SCORE_DIFFERENCE,
        self::SCORE_FOR,
        self::WINS,
        self::SONNEBORN_BERGER,
    ];

    public const DEFAULT_TIEBREAKERS = [self::SCORE_DIFFERENCE, self::SCORE_FOR];

    public const SCORE_STEPS = [1, 0.5];

    /** @param list<string> $tiebreakers */
    public function __construct(
        public readonly int|float $winPoints = 3,
        public readonly int|float $drawPoints = 1,
        public readonly int|float $lossPoints = 0,
        public readonly array $tiebreakers = self::DEFAULT_TIEBREAKERS,
        public readonly int|float $scoreStep = 1,
    ) {}

    public static function forSport(?Sport $sport): self
    {
        return self::fromProfile($sport?->scoring_profile);
    }

    public static function fromProfile(?array $profile): self
    {
        $profile ??= [];
        $league = is_array($profile['league'] ?? null) ? $profile['league'] : [];

        $tiebreakers = collect(is_array($league['tiebreakers'] ?? null) ? $league['tiebreakers'] : self::DEFAULT_TIEBREAKERS)
            ->filter(fn ($key) => in_array($key, self::TIEBREAKERS, true))
            ->unique()
            ->values()
            ->all();

        $step = self::number($profile['score_step'] ?? null, 1);

        return new self(
            winPoints: self::number($league['win_points'] ?? null, 3),
            drawPoints: self::number($league['draw_points'] ?? null, 1),
            lossPoints: self::number($league['loss_points'] ?? null, 0),
            tiebreakers: $tiebreakers,
            scoreStep: in_array($step, self::SCORE_STEPS, false) ? $step : 1,
        );
    }

    /**
     * Stores the number keys of a validated scoring_profile as numbers: form
     * posts send them as strings ("0.5").
     */
    public static function normalizeProfile(array $profile): array
    {
        // Max Score: a whole number, or null for no limit (never 0 or "0").
        if (array_key_exists('max_score', $profile)) {
            $max = is_numeric($profile['max_score']) ? (int) $profile['max_score'] : 0;
            $profile['max_score'] = $max > 0 ? $max : null;
        }

        if (array_key_exists('score_step', $profile) && $profile['score_step'] !== null) {
            $profile['score_step'] = self::number($profile['score_step'], 1);
        }

        if (is_array($profile['league'] ?? null)) {
            foreach (['win_points', 'draw_points', 'loss_points'] as $key) {
                if (array_key_exists($key, $profile['league'])) {
                    $profile['league'][$key] = self::number($profile['league'][$key], 0);
                }
            }
            $profile['league']['tiebreakers'] = array_values($profile['league']['tiebreakers'] ?? []);
        }

        return $profile;
    }

    public function pointsFor(string $outcome): int|float
    {
        return match ($outcome) {
            'win' => $this->winPoints,
            'draw' => $this->drawPoints,
            default => $this->lossPoints,
        };
    }

    public function allowsFractionalScores(): bool
    {
        return $this->scoreStep < 1;
    }

    /** Whether a score sits on this sport's step (e.g. 5.5 with step 0.5). */
    public function acceptsScore(int|float|string $score): bool
    {
        $scaled = (float) $score / $this->scoreStep;

        return abs($scaled - round($scaled)) < 1e-9;
    }

    private static function number(mixed $value, int|float $default): int|float
    {
        if (! is_numeric($value)) {
            return $default;
        }

        $number = round((float) $value, 2);

        return floor($number) === $number ? (int) $number : $number;
    }
}
