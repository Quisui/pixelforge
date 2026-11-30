<?php

namespace App\Money;

use InvalidArgumentException;

final class Nanodollars
{
    public static function parseRate(string $rate): int
    {
        if (! preg_match('/\A[0-9]+(?:\.[0-9]{1,3})?\z/', $rate)) {
            throw new InvalidArgumentException('Rate must be an unsigned decimal with at most three decimal places.');
        }

        [$whole, $fraction] = array_pad(explode('.', $rate, 2), 2, '');
        $nano = ltrim($whole.str_pad($fraction, 3, '0'), '0');
        $limit = (string) PHP_INT_MAX;

        if (strlen($nano) > strlen($limit) || (strlen($nano) === strlen($limit) && strcmp($nano, $limit) > 0)) {
            throw new InvalidArgumentException('Rate exceeds the integer range.');
        }

        return intval($nano);
    }

    public static function formatNano(int $nano): string
    {
        return ($nano < 0 ? '-' : '').abs(intdiv($nano, 1_000_000_000)).'.'.str_pad((string) abs($nano % 1_000_000_000), 9, '0', STR_PAD_LEFT);
    }

    public static function parseUsd(string $usd): int
    {
        if (! preg_match('/\A[0-9]+(?:\.[0-9]{1,9})?\z/', $usd)) {
            throw new InvalidArgumentException('Cost must be an unsigned decimal with at most nine decimal places.');
        }

        [$whole, $fraction] = array_pad(explode('.', $usd, 2), 2, '');
        $nano = ltrim($whole.str_pad($fraction, 9, '0'), '0');
        $limit = (string) PHP_INT_MAX;
        if (strlen($nano) > strlen($limit) || (strlen($nano) === strlen($limit) && strcmp($nano, $limit) > 0)) {
            throw new InvalidArgumentException('Cost exceeds the integer range.');
        }

        return intval($nano);
    }
}
