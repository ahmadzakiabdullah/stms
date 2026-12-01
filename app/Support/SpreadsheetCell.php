<?php

namespace App\Support;

/**
 * Neutralises spreadsheet formula injection (CSV/Excel "DDE") in exported
 * user-controlled text: a string starting with = + - @ tab or CR gets a
 * leading single quote so Excel/LibreOffice treat it as text. Real numbers
 * (ints, floats, numeric strings such as "-3") and the "-" placeholder are
 * left untouched.
 */
final class SpreadsheetCell
{
    private const TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    public static function safe(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || $value === '-' || is_numeric($value)) {
            return $value;
        }

        return in_array($value[0], self::TRIGGERS, true) ? "'".$value : $value;
    }

    /**
     * @param  array<int|string, mixed>  $row
     * @return array<int|string, mixed>
     */
    public static function row(array $row): array
    {
        return array_map(self::safe(...), $row);
    }
}
