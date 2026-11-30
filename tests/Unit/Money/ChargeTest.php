<?php

use App\Money\Charge;

it('rounds the marked-up provider cost up to whole cents using exact boundaries', function (int $nano, int $expected) {
    expect(Charge::chargeCents($nano))->toBe($expected);
})->with([[0, 0], [1, 1], [8000000, 1], [8000001, 2], [373875000, 47], [286225000, 36]]);

it('never charges a failed generation', function (int $nano) {
    expect(Charge::chargeCents($nano, succeeded: false))->toBe(0);
})->with([0, 1, 373875000]);

it('rejects negative provider costs', function () {
    expect(fn () => Charge::chargeCents(-1))->toThrow(InvalidArgumentException::class);
});

it('formats cents as plain USD without floating-point arithmetic', function (int $cents, string $expected) {
    expect(Charge::formatCents($cents))->toBe($expected);
})->with([[0, '$0.00'], [47, '$0.47'], [1234, '$12.34'], [5, '$0.05'], [-1, '-$0.01'], [-100, '-$1.00'], [-102, '-$1.02']]);
