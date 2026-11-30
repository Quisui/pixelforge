<?php

use App\Enums\GenerationStatus;
use App\Enums\Quality;
use App\Enums\Size;
use App\Generations\Receipt;
use App\Models\Generation;
use App\Money\Charge;
use App\Money\Rates;
use App\Money\TokenUsage;

function receiptGeneration(array $overrides = []): Generation
{
    return (new Generation)->forceFill(array_replace([
        'status' => GenerationStatus::Succeeded,
        'rates' => ['input_text_tokens' => '5', 'input_image_tokens' => '10', 'output_tokens' => '40', 'reasoning_tokens' => '12.50'],
        'usage' => ['input_text_tokens' => 115, 'input_image_tokens' => 1530, 'output_tokens' => 6450, 'reasoning_tokens' => 8000],
        'provider_cost_nano' => 373875000, 'charged_cents' => 47,
        'estimate_min_cents' => 36, 'estimate_max_cents' => 47,
    ], $overrides));
}

it('prints exact user prices including markup without exposing provider prices', function () {
    $receipt = Receipt::fromGeneration(receiptGeneration());
    expect(array_column($receipt['lines'], 'amount'))->toBe(['$0.000718750', '$0.019125000', '$0.322500000', '$0.125000000'])
        ->and(array_column($receipt['lines'], 'rate'))->toBe(['$6.250000000', '$12.500000000', '$50.000000000', '$15.625000000'])
        ->and($receipt['subtotal'])->toBe('$0.467343750')->and($receipt['rounding'])->toBe('$0.002656250')
        ->and($receipt['charged'])->toBe('$0.47')->and($receipt)->not->toHaveKey('fee');
});

it('falls back to token counts when money cannot be verified', function (array $overrides) {
    $receipt = Receipt::fromGeneration(receiptGeneration($overrides));
    expect($receipt['charged'])->toBe(Charge::formatCents($overrides['charged_cents'] ?? 47))
        ->and($receipt['subtotal'])->toBeNull()->and($receipt['rounding'])->toBeNull();
    foreach ($receipt['lines'] as $line) {
        expect($line['rate'])->toBeNull()->and($line['amount'])->toBeNull();
    }
})->with([
    [['charged_cents' => 48]], [['provider_cost_nano' => 1]],
    [['rates' => ['input_text_tokens' => '0.001', 'input_image_tokens' => '10', 'output_tokens' => '40', 'reasoning_tokens' => '12.50']]],
]);

it('has no receipt without usage or frozen rates or success', function (array $overrides) {
    expect(Receipt::fromGeneration(receiptGeneration($overrides)))->toBeNull();
})->with([[['usage' => null]], [['rates' => null]], [['status' => GenerationStatus::Failed]]]);

it('keeps line totals and stored charge exact across options and token counts', function () {
    foreach (Size::cases() as $size) {
        foreach (Quality::cases() as $quality) {
            foreach ([0, 1, 17, 1001, 8000, 1000000] as $tokens) {
                $usage = new TokenUsage($tokens, $tokens + 1, $tokens * 2, $tokens * 3);
                $cost = $usage->cost(new Rates(5000, 10000, 40000, 12500));
                $g = receiptGeneration(['size' => $size, 'quality' => $quality, 'usage' => [
                    'input_text_tokens' => $usage->text, 'input_image_tokens' => $usage->image,
                    'output_tokens' => $usage->output, 'reasoning_tokens' => $usage->reasoning,
                ], 'provider_cost_nano' => $cost, 'charged_cents' => Charge::chargeCents($cost)]);
                $receipt = Receipt::fromGeneration($g);
                $parse = fn (string $money): int => (int) str_replace(['$', '.'], '', $money);
                expect(array_sum(array_map($parse, array_column($receipt['lines'], 'amount'))))->toBe($parse($receipt['subtotal']))
                    ->and($parse($receipt['subtotal']) + $parse($receipt['rounding']))->toBe($g->charged_cents * 10000000);
            }
        }
    }
    $zero = Receipt::fromGeneration(receiptGeneration(['usage' => array_fill_keys(['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'], 0), 'provider_cost_nano' => 0, 'charged_cents' => 0]));
    expect($zero['lines'][0]['amount'])->toBe('$0.000000000');
});

it('computes clamped integer marker positions', function (int $charge, int $min, int $max, int $position, string $verdict) {
    expect(Receipt::marker(receiptGeneration(['charged_cents' => $charge, 'estimate_min_cents' => $min, 'estimate_max_cents' => $max])))
        ->toBe(['basis_points' => $position, 'verdict' => $verdict]);
})->with([[36, 36, 47, 0, 'within'], [47, 36, 47, 10000, 'within'], [40, 36, 47, 3636, 'within'], [0, 36, 47, 0, 'below'], [50, 36, 47, 10000, 'above'], [36, 36, 36, 10000, 'within']]);

it('prints fractional user rates when each token line still divides exactly', function () {
    $receipt = Receipt::fromGeneration(receiptGeneration([
        'rates' => ['input_text_tokens' => '0.001', 'input_image_tokens' => '10', 'output_tokens' => '40', 'reasoning_tokens' => '12.50'],
        'usage' => ['input_text_tokens' => 4, 'input_image_tokens' => 0, 'output_tokens' => 0, 'reasoning_tokens' => 0],
        'provider_cost_nano' => 4, 'charged_cents' => 1,
    ]));
    expect($receipt['lines'][0]['rate'])->toBe('$0.001250000')
        ->and($receipt['lines'][0]['amount'])->toBe('$0.000000005')
        ->and($receipt['subtotal'])->toBe('$0.000000005');
});
