<?php

namespace App\Money;

use InvalidArgumentException;

final readonly class TokenUsage
{
    public const KEYS = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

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

    /** @param array<string, mixed> $usage */
    public static function fromApi(array $usage): self
    {
        $counts = [];
        foreach (self::KEYS as $key) {
            if (! isset($usage[$key]) || ! is_int($usage[$key]) || $usage[$key] < 0) {
                throw new InvalidArgumentException('Invalid token count.');
            }
            $counts[] = $usage[$key];
        }

        return new self(...$counts);
    }

    /** @return array<string, int> */
    public function toArray(): array
    {
        return array_combine(self::KEYS, [$this->text, $this->image, $this->output, $this->reasoning]);
    }

    public function cost(Rates $rates): int
    {
        return $this->text * $rates->text
            + $this->image * $rates->image
            + $this->output * $rates->output
            + $this->reasoning * $rates->reasoning;
    }
}
