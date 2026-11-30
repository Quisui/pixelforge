<?php

namespace App\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Money\Charge;
use App\Money\Nanodollars;

final class Receipt
{
    /** @return array{lines: list<array{label: string, tokens: int, rate: ?string, amount: ?string}>, subtotal: ?string, rounding: ?string, charged: string}|null */
    public static function fromGeneration(Generation $generation): ?array
    {
        if ($generation->status !== GenerationStatus::Succeeded || $generation->usage === null || $generation->rates === null || $generation->charged_cents === null) {
            return null;
        }

        $lines = [];
        $providerTotal = 0;
        $exact = true;
        foreach (['input_text_tokens' => 'Text input', 'input_image_tokens' => 'Image input', 'output_tokens' => 'Image output', 'reasoning_tokens' => 'Reasoning'] as $key => $label) {
            if (! isset($generation->usage[$key], $generation->rates[$key])) {
                return null;
            }
            $tokens = $generation->usage[$key];
            $rate = Nanodollars::parseRate($generation->rates[$key]);
            $providerLine = $tokens * $rate;
            $providerTotal += $providerLine;
            // Exact 5/4 markup needs provider nanodollars divisible by four.
            $exact = $exact && $providerLine % 4 === 0;
            $lines[] = ['label' => $label, 'tokens' => $tokens,
                'rate' => self::money(intdiv($rate * 5 * 1_000_000, 4)),
                'amount' => self::money(intdiv($providerLine * 5, 4))];
        }
        $exact = $exact && $providerTotal === $generation->provider_cost_nano
            && Charge::chargeCents($providerTotal) === $generation->charged_cents;
        if (! $exact) {
            foreach ($lines as &$line) {
                $line['rate'] = null;
                $line['amount'] = null;
            }
        }
        $subtotal = intdiv($providerTotal * 5, 4);

        return ['lines' => $lines, 'subtotal' => $exact ? self::money($subtotal) : null,
            'rounding' => $exact ? self::money($generation->charged_cents * 10_000_000 - $subtotal) : null,
            'charged' => Charge::formatCents($generation->charged_cents)];
    }

    /** @return array{basis_points: int, verdict: string}|null */
    public static function marker(Generation $generation): ?array
    {
        if ($generation->charged_cents === null) {
            return null;
        }
        $charge = $generation->charged_cents;
        $min = $generation->estimate_min_cents;
        $max = $generation->estimate_max_cents;
        $width = $max - $min;
        $position = $width <= 0 ? 10000 : intdiv(max(0, $charge - $min) * 10000 + intdiv($width, 2), $width);

        return ['basis_points' => min(10000, $position), 'verdict' => $charge < $min ? 'below' : ($charge > $max ? 'above' : 'within')];
    }

    private static function money(int $nano): string
    {
        return '$'.Nanodollars::formatNano($nano);
    }
}
