<?php

use App\Money\Nanodollars;

it('parses exact dollar strings without rounding or overflow', function (string $usd, int $nano) {
    expect(Nanodollars::parseUsd($usd))->toBe($nano);
})->with([
    ['0.169080000', 169080000], ['0.000000001', 1], ['12.5', 12500000000],
    ['0', 0], ['0.000000000', 0], ['9223372036.854775807', PHP_INT_MAX],
    ['00012.5', 12500000000],
]);

it('rejects invalid or overflowing dollar strings', function (string $usd) {
    expect(fn () => Nanodollars::parseUsd($usd))->toThrow(InvalidArgumentException::class);
})->with(['-1.000000000', '1e-9', '1.0000000001', '', 'abc', ' 1.0', '1.', '+1', '9223372036.854775808', '999999999999999999999999']);

it('formats negative nanodollars with a single sign and nine places', function (int $nano, string $label) {
    expect(Nanodollars::formatNano($nano))->toBe($label);
})->with([[-1, '-0.000000001'], [-1500000000, '-1.500000000'], [PHP_INT_MIN, '-9223372036.854775808'], [0, '0.000000000']]);
