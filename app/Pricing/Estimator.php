<?php

namespace App\Pricing;

use App\Enums\Quality;
use App\Enums\Size;
use App\Money\TokenUsage;

final class Estimator
{
    public function estimate(PricingTable $table, string $prompt, Size $size, Quality $quality, int $refCount): Estimate
    {
        $text = intdiv(mb_strlen($prompt) + $table->charsPerToken - 1, $table->charsPerToken);
        $textMin = intdiv($text * (10000 - $table->varianceBp), 10000);
        $textMax = intdiv($text * (10000 + $table->varianceBp) + 9999, 10000);
        $image = $refCount * $table->tokensPerImage;
        $output = $table->outputTokens($size, $quality);
        $reasoning = $table->reasoningRange($quality);

        return new Estimate(
            (new TokenUsage($textMin, $image, $output, $reasoning['min']))->cost($table->rates),
            (new TokenUsage($textMax, $image, $output, $reasoning['max']))->cost($table->rates),
        );
    }
}
