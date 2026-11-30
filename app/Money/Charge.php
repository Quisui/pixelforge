<?php

namespace App\Money;

use InvalidArgumentException;

final class Charge
{
    private const MARKUP_PERCENT = 125;

    public static function chargeCents(int $providerNano, bool $succeeded = true): int
    {
        if (! $succeeded) {
            return 0;
        }

        if ($providerNano < 0) {
            throw new InvalidArgumentException('Provider cost must be non-negative.');
        }

        return intdiv($providerNano * self::MARKUP_PERCENT + 999_999_999, 1_000_000_000);
    }

    public static function formatCents(int $cents): string
    {
        return ($cents < 0 ? '-' : '').'$'.intdiv(abs($cents), 100).'.'.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }
}
