<?php

use App\Enums\Quality;
use App\Enums\Size;
use App\Pricing\Estimator;
use App\Pricing\PricingTable;

it('pins both bounds of the documentation worked example', function () {
    $table = PricingTable::fromApi(pricingFixture());
    $estimate = (new Estimator)->estimate($table, str_repeat('a', 400), Size::Landscape, Quality::High, 2);

    expect([$estimate->minNano, $estimate->maxNano, $estimate->minCents, $estimate->maxCents])
        ->toBe([286225000, 373875000, 36, 47])
        ->and($estimate->toArray())->toBe([
            'min' => ['provider_nano' => 286225000, 'provider' => '0.286225000', 'charge_cents' => 36, 'charge' => '$0.36'],
            'max' => ['provider_nano' => 373875000, 'provider' => '0.373875000', 'charge_cents' => 47, 'charge' => '$0.47'],
        ]);
});

it('adds no image tokens for zero references and permits zero low-quality reasoning', function () {
    $table = PricingTable::fromApi(pricingFixture());
    $estimate = (new Estimator)->estimate($table, 'test', Size::Square, Quality::Low, 0);

    expect([$estimate->minNano, $estimate->maxNano, $estimate->minCents, $estimate->maxCents])
        ->toBe([11200000, 17460000, 2, 3]);
});

it('counts Unicode code points without normalization and rounds text token bounds outward', function (string $prompt, int $min, int $max) {
    $payload = pricingFixture();
    $payload['rates'] = ['input_text_tokens' => '0.001', 'input_image_tokens' => '0', 'output_tokens' => '0', 'reasoning_tokens' => '0'];
    $estimate = (new Estimator)->estimate(PricingTable::fromApi($payload), $prompt, Size::Square, Quality::Low, 0);

    expect([$estimate->minNano, $estimate->maxNano])->toBe([$min, $max]);
})->with([
    ['😀😀😀😀😀😀😀😀', 1, 3], ['éééééééé', 1, 3],
    ['a', 0, 2], [str_repeat('a', 4000), 850, 1150], ['abcdefghij', 2, 4],
    ['    a    ', 2, 4],
]);

it('uses the tables characters-per-token and variance instead of fixed defaults', function () {
    $payload = pricingFixture();
    $payload['rates'] = ['input_text_tokens' => '0.001', 'input_image_tokens' => '0', 'output_tokens' => '0', 'reasoning_tokens' => '0'];
    $payload['tokens']['characters_per_text_token'] = 2;
    $payload['tokens']['text_token_variance'] = 0;
    $estimate = (new Estimator)->estimate(PricingTable::fromApi($payload), 'abcde', Size::Square, Quality::Low, 0);

    expect([$estimate->minNano, $estimate->maxNano])->toBe([3, 3]);
});

it('selects output tokens for every size and quality', function (string $quality, string $size, int $expected) {
    $payload = pricingFixture();
    $payload['rates'] = ['input_text_tokens' => '0', 'input_image_tokens' => '0', 'output_tokens' => '0.001', 'reasoning_tokens' => '0'];
    $estimate = (new Estimator)->estimate(PricingTable::fromApi($payload), 'test', Size::from($size), Quality::from($quality), 0);

    expect([$estimate->minNano, $estimate->maxNano])->toBe([$expected, $expected]);
})->with([
    ['low', '1024x1024', 280], ['low', '1536x1024', 420], ['low', '1024x1536', 420],
    ['medium', '1024x1024', 1100], ['medium', '1536x1024', 1650], ['medium', '1024x1536', 1650],
    ['high', '1024x1024', 4300], ['high', '1536x1024', 6450], ['high', '1024x1536', 6450],
]);

it('selects reasoning bounds for each quality', function (string $quality, int $min, int $max) {
    $payload = pricingFixture();
    $payload['rates'] = ['input_text_tokens' => '0', 'input_image_tokens' => '0', 'output_tokens' => '0', 'reasoning_tokens' => '0.001'];
    $estimate = (new Estimator)->estimate(PricingTable::fromApi($payload), 'test', Size::Square, Quality::from($quality), 0);

    expect([$estimate->minNano, $estimate->maxNano])->toBe([$min, $max]);
})->with([['low', 0, 500], ['medium', 200, 2000], ['high', 1000, 8000]]);

it('uses the tables reference image token count', function () {
    $payload = pricingFixture();
    $payload['rates'] = ['input_text_tokens' => '0', 'input_image_tokens' => '0.001', 'output_tokens' => '0', 'reasoning_tokens' => '0'];
    $payload['tokens']['per_reference_image'] = 100;
    $estimate = (new Estimator)->estimate(PricingTable::fromApi($payload), 'test', Size::Square, Quality::Low, 4);

    expect([$estimate->minNano, $estimate->maxNano])->toBe([400, 400]);
});
