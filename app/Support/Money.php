<?php

namespace App\Support;

/**
 * All money is stored as integer cents. These helpers convert at the edges.
 */
final class Money
{
    /**
     * Format cents as a plain decimal dollar string, e.g. 1234 => "12.34".
     */
    public static function format(int|float|string|null $cents): string
    {
        return number_format(((float) $cents) / 100, 2, '.', ',');
    }

    /**
     * Same as format() but without thousands separators (CSV friendly).
     */
    public static function plain(int|float|string|null $cents): string
    {
        return number_format(((float) $cents) / 100, 2, '.', '');
    }

    /**
     * Convert a user supplied dollar amount ("12.34") to integer cents.
     */
    public static function toCents(int|float|string $dollars): int
    {
        return (int) round(((float) $dollars) * 100);
    }
}
