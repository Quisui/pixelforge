<?php

namespace App\Pricing;

use App\Enums\Quality;
use App\Enums\Size;
use App\Money\Rates;
use InvalidArgumentException;

final readonly class PricingTable
{
    /**
     * @param  array<string, array<string, int>>  $output
     * @param  array<string, array{min: int, max: int}>  $reasoning
     */
    private function __construct(
        public Rates $rates,
        public int $charsPerToken,
        public int $varianceBp,
        public int $tokensPerImage,
        private array $output,
        private array $reasoning,
    ) {}

    /** @param array<string, mixed> $payload */
    public static function fromApi(array $payload): self
    {
        $rates = $payload['rates'] ?? null;
        $tokens = $payload['tokens'] ?? null;
        if (! is_array($rates) || ! is_array($tokens)) {
            throw new PricingUnavailable('Missing pricing rates or token tables.');
        }

        try {
            $rates = Rates::fromApi($rates);
        } catch (InvalidArgumentException $exception) {
            throw new PricingUnavailable('Invalid pricing rates.', previous: $exception);
        }

        $charsPerToken = self::tokenCount($tokens['characters_per_text_token'] ?? null, 1);
        $tokensPerImage = self::tokenCount($tokens['per_reference_image'] ?? null);
        $varianceBp = self::varianceToBasisPoints($tokens['text_token_variance'] ?? null);

        $output = [];
        $reasoning = [];
        foreach (Quality::cases() as $quality) {
            foreach (Size::cases() as $size) {
                $output[$quality->value][$size->value] = self::tokenCount($tokens['output'][$quality->value][$size->value] ?? null);
            }

            $min = self::tokenCount($tokens['reasoning'][$quality->value]['min'] ?? null);
            $max = self::tokenCount($tokens['reasoning'][$quality->value]['max'] ?? null, $min);
            $reasoning[$quality->value] = ['min' => $min, 'max' => $max];
        }

        return new self($rates, $charsPerToken, $varianceBp, $tokensPerImage, $output, $reasoning);
    }

    public function outputTokens(Size $size, Quality $quality): int
    {
        return $this->output[$quality->value][$size->value];
    }

    /** @return array{min: int, max: int} */
    public function reasoningRange(Quality $quality): array
    {
        return $this->reasoning[$quality->value];
    }

    private static function varianceToBasisPoints(mixed $variance): int
    {
        if ((! is_float($variance) && ! is_int($variance)) || $variance < 0 || $variance > 1) {
            throw new PricingUnavailable('Invalid text token variance.');
        }

        $varianceBp = (int) round($variance * 10000);
        if ($variance != $varianceBp / 10000 || $varianceBp % 100 !== 0) {
            throw new PricingUnavailable('Text token variance must represent a whole percentage.');
        }

        return $varianceBp;
    }

    private static function tokenCount(mixed $value, int $minimum = 0): int
    {
        if (! is_int($value) || $value < $minimum) {
            throw new PricingUnavailable('Missing or invalid integer token count.');
        }

        return $value;
    }
}
