<?php

use App\Enums\Quality;
use App\Enums\Size;
use App\Pricing\PricingTable;
use App\Pricing\PricingUnavailable;

it('parses the complete public pricing table into exact units', function () {
    $table = PricingTable::fromApi(pricingFixture());

    expect($table->rates->text)->toBe(5000)
        ->and($table->rates->image)->toBe(10000)
        ->and($table->rates->output)->toBe(40000)
        ->and($table->rates->reasoning)->toBe(12500)
        ->and($table->charsPerToken)->toBe(4)
        ->and($table->varianceBp)->toBe(1500)
        ->and($table->tokensPerImage)->toBe(765)
        ->and($table->outputTokens(Size::Landscape, Quality::High))->toBe(6450)
        ->and($table->reasoningRange(Quality::Low))->toBe(['min' => 0, 'max' => 500]);
});

it('rejects incomplete or malformed pricing without partial results', function (string $path, mixed $value) {
    $payload = pricingFixture();
    data_set($payload, $path, $value);

    expect(fn () => PricingTable::fromApi($payload))->toThrow(PricingUnavailable::class);
})->with([
    ['rates', null], ['rates.input_text_tokens', 5], ['rates.input_image_tokens', null],
    ['rates.output_tokens', '5.0001'], ['rates.reasoning_tokens', "5.00\n"],
    ['tokens', null], ['tokens.characters_per_text_token', 0], ['tokens.characters_per_text_token', '4'],
    ['tokens.per_reference_image', -1], ['tokens.per_reference_image', 765.5],
    ['tokens.output', null], ['tokens.output.high', null], ['tokens.output.medium.1536x1024', null],
    ['tokens.output.low.1024x1536', '420'], ['tokens.output.high.1024x1024', -1],
    ['tokens.reasoning.low', null], ['tokens.reasoning.medium.min', null],
    ['tokens.reasoning.high.max', 999], ['tokens.reasoning.high.max', '8000'],
    ['tokens.text_token_variance', null], ['tokens.text_token_variance', '0.15'],
    ['tokens.text_token_variance', -0.15], ['tokens.text_token_variance', 1.01],
    ['tokens.text_token_variance', 0.15555],
    ['tokens.text_token_variance', 0.155],
]);

it('converts whole-percentage variance into exact basis points', function (int|float $variance, int $expected) {
    $payload = pricingFixture();
    $payload['tokens']['text_token_variance'] = $variance;

    expect(PricingTable::fromApi($payload)->varianceBp)->toBe($expected);
})->with([[0, 0], [1, 10000], [0.15, 1500], [0.16, 1600], [0.07, 700]]);
