<?php

namespace App\Money;

use InvalidArgumentException;

final readonly class Rates
{
    public function __construct(
        public int $text,
        public int $image,
        public int $output,
        public int $reasoning,
    ) {
        if (min($text, $image, $output, $reasoning) < 0) {
            throw new InvalidArgumentException('Rates must be non-negative.');
        }
    }

    /** @param array<string, mixed> $rates */
    public static function fromApi(array $rates): self
    {
        $parsed = [];
        foreach (TokenUsage::KEYS as $key) {
            if (! isset($rates[$key]) || ! is_string($rates[$key])) {
                throw new InvalidArgumentException("Missing or non-string rate: {$key}.");
            }

            $parsed[] = Nanodollars::parseRate($rates[$key]);
        }

        return new self(...$parsed);
    }
}
