<?php

namespace App\Money;

use InvalidArgumentException;

final class Nanodollars
{
    public static function parseRate(string $rate): int
    {
        return self::parseDecimal($rate, 3);
    }

    public static function formatNano(int $nano): string
    {
        return ($nano < 0 ? '-' : '').abs(intdiv($nano, 1_000_000_000)).'.'.str_pad((string) abs($nano % 1_000_000_000), 9, '0', STR_PAD_LEFT);
    }

    public static function parseUsd(string $usd): int
    {
        return self::parseDecimal($usd, 9);
    }

    private static function parseDecimal(string $value, int $places): int
    {
        $name = $places === 3 ? 'Rate' : 'Cost';
        $precision = $places === 3 ? 'three' : 'nine';
        if (! preg_match('/\A[0-9]+(?:\.[0-9]{1,'.$places.'})?\z/', $value)) {
            throw new InvalidArgumentException($name.' must be an unsigned decimal with at most '.$precision.' decimal places.');
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $nano = ltrim($whole.str_pad($fraction, $places, '0'), '0');
        $limit = (string) PHP_INT_MAX;
        if (strlen($nano) > strlen($limit) || (strlen($nano) === strlen($limit) && strcmp($nano, $limit) > 0)) {
            throw new InvalidArgumentException($name.' exceeds the integer range.');
        }

        return intval($nano);
    }
}
