<?php

namespace App\Support;

/**
 * Country codes accepted for campaign targeting (lower-case ISO 3166-1
 * alpha-2, matching the GeoIP lookup).
 */
final class Countries
{
    /**
     * @return array<string, string> code => name
     */
    public static function all(): array
    {
        return require __DIR__.'/countries-list.php';
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::all());
    }
}
