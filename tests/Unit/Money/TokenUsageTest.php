<?php

use App\Money\Nanodollars;
use App\Money\Rates;
use App\Money\TokenUsage;

it('matches the provider worked example in exact nanodollars', function () {
    expect((new TokenUsage(115, 1530, 6450, 8000))->cost(new Rates(5000, 10000, 40000, 12500)))
        ->toBe(373875000);
});

it('costs nothing for zero usage', function () {
    expect((new TokenUsage(0, 0, 0, 0))->cost(new Rates(5000, 10000, 40000, 12500)))->toBe(0);
});

it('matches the usage API example with exactly nine decimal places', function () {
    $cost = (new TokenUsage(41, 0, 3300, 2950))->cost(Rates::fromApi(pricingFixture()['rates']));

    expect(Nanodollars::formatNano($cost))->toBe('0.169080000');
});

it('uses only the supplied frozen rates for each token type', function () {
    $usage = new TokenUsage(1, 2, 3, 4);
    $frozen = new Rates(1, 10, 100, 1000);

    expect($usage->cost($frozen))->toBe(4321)
        ->and($usage->cost(new Rates(2, 20, 200, 2000)))->toBe(8642)
        ->and($usage->cost($frozen))->toBe(4321);
});

it('rejects negative token counts', function (int $text, int $image, int $output, int $reasoning) {
    expect(fn () => new TokenUsage($text, $image, $output, $reasoning))->toThrow(InvalidArgumentException::class);
})->with([[-1, 0, 0, 0], [0, -1, 0, 0], [0, 0, -1, 0], [0, 0, 0, -1]]);

it('round trips provider token counts without storing the redundant total', function () {
    $tokens = ['input_text_tokens' => 115, 'input_image_tokens' => 1530, 'output_tokens' => 6450, 'reasoning_tokens' => 8000];
    $usage = TokenUsage::fromApi($tokens + ['total_tokens' => 16095]);
    expect($usage->toArray())->toBe($tokens)
        ->and($usage->cost(new Rates(5000, 10000, 40000, 12500)))->toBe(373875000);
});

it('rejects missing or noninteger API token counts', function (mixed $value) {
    expect(fn () => TokenUsage::fromApi([
        'input_text_tokens' => $value, 'input_image_tokens' => 0, 'output_tokens' => 0, 'reasoning_tokens' => 0,
    ]))->toThrow(InvalidArgumentException::class);
})->with([null, -1, '1', 1.5, true]);
