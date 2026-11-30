<?php

use App\Money\Nanodollars;

it('parses decimal rates into exact nanodollars per token', function (string $rate, int $expected) {
    expect(Nanodollars::parseRate($rate))->toBe($expected);
})->with([
    ['5.00', 5000], ['12.50', 12500], ['0.001', 1], ['7', 7000],
    ['0', 0], ['0.000', 0], ['01.01', 1010],
]);

it('rejects rates that are not complete unsigned decimals with at most three places', function (string $rate) {
    expect(fn () => Nanodollars::parseRate($rate))->toThrow(InvalidArgumentException::class);
})->with(['5.0001', '', 'abc', '-1', '1e2', ' 5', "5.00\n", '5 ', '+1', '.5', '5.', '999999999999999999999999']);

it('formats nanodollars with exactly nine decimal places', function (int $nano, string $expected) {
    expect(Nanodollars::formatNano($nano))->toBe($expected);
})->with([[373875000, '0.373875000'], [5, '0.000000005'], [0, '0.000000000'], [1000000000, '1.000000000'], [12345678901, '12.345678901']]);

it('formats negative nanodollars with a single sign and nine places', function (int $nano, string $label) {
    expect(Nanodollars::formatNano($nano))->toBe($label);
})->with([[-1, '-0.000000001'], [-1500000000, '-1.500000000'], [PHP_INT_MIN, '-9223372036.854775808'], [0, '0.000000000']]);
