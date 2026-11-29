<?php

namespace App\Money;

use InvalidArgumentException;

final readonly class TokenUsage
{
    public function __construct(
        public int $text,
        public int $image,
        public int $output,
        public int $reasoning,
    ) {
        if (min($text, $image, $output, $reasoning) < 0) {
            throw new InvalidArgumentException('Token counts must be non-negative.');
        }
    }

    public function cost(Rates $rates): int
    {
        return $this->text * $rates->text
            + $this->image * $rates->image
            + $this->output * $rates->output
            + $this->reasoning * $rates->reasoning;
    }
}
