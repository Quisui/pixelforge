<?php

use App\Money\Rates;

it('parses all four frozen rate strings', function () {
    $rates = Rates::fromApi([
        'input_text_tokens' => '5.00', 'input_image_tokens' => '10.00',
        'output_tokens' => '40.00', 'reasoning_tokens' => '12.50',
    ]);

    expect([$rates->text, $rates->image, $rates->output, $rates->reasoning])
        ->toBe([5000, 10000, 40000, 12500]);
});

it('rejects missing or non-string rate fields', function (string $field, mixed $value) {
    $rates = [
        'input_text_tokens' => '5.00', 'input_image_tokens' => '10.00',
        'output_tokens' => '40.00', 'reasoning_tokens' => '12.50',
    ];
    $rates[$field] = $value;

    expect(fn () => Rates::fromApi($rates))->toThrow(InvalidArgumentException::class);
})->with(['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'])
    ->with([null, 5, '5.0001']);

it('rejects negative per-token prices', function () {
    expect(fn () => new Rates(-1, 0, 0, 0))->toThrow(InvalidArgumentException::class);
});
