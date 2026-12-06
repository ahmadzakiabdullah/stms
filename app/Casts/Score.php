<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A match score: a whole number stays an int (3), a fractional one is a float
 * (5.5). Equal scores therefore always have the same PHP type, so strict
 * comparisons keep working, and JSON shows "3" rather than "3.00".
 */
class Score implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): int|float|null
    {
        return self::normalize($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): int|float|null
    {
        return self::normalize($value);
    }

    public static function normalize(mixed $value): int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        $number = round((float) $value, 2);

        return floor($number) === $number ? (int) $number : $number;
    }
}
