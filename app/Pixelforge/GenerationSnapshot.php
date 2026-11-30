<?php

namespace App\Pixelforge;

use App\Enums\GenerationStatus;
use App\Money\Rates;
use App\Money\TokenUsage;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Throwable;

final readonly class GenerationSnapshot
{
    /** @param array<string, string>|null $rates */
    private function __construct(
        public string $id,
        public GenerationStatus $status,
        public ?array $rates,
        public ?TokenUsage $usage,
        public ?string $errorCode,
        public ?string $errorMessage,
        public ?string $imageUrl,
        public ?CarbonImmutable $imageUrlExpiresAt,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $completedAt,
    ) {}

    /** @param array<string, mixed> $payload */
    public static function fromApi(array $payload): self
    {
        $id = $payload['id'] ?? null;
        $status = $payload['status'] ?? null;
        if (! is_string($id) || $id === '' || strlen($id) > 64 || ! is_string($status)
            || ! in_array($status, ['queued', 'processing', 'succeeded', 'failed'], true)) {
            throw new InvalidSnapshot('Invalid generation id or status.');
        }

        $rates = $payload['rates'] ?? null;
        $usage = $payload['usage'] ?? null;
        try {
            if ($rates !== null) {
                if (! is_array($rates)) {
                    throw new InvalidSnapshot('Invalid rates.');
                }
                Rates::fromApi($rates);
            }
            if ($usage !== null) {
                if (! is_array($usage)) {
                    throw new InvalidSnapshot('Invalid usage.');
                }
                $counts = [];
                foreach (['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'] as $key) {
                    if (! isset($usage[$key]) || ! is_int($usage[$key]) || $usage[$key] < 0) {
                        throw new InvalidSnapshot('Invalid token count.');
                    }
                    $counts[] = $usage[$key];
                }
                $usage = new TokenUsage(...$counts);
            }
        } catch (InvalidArgumentException) {
            throw new InvalidSnapshot('Invalid generation money fields.');
        }

        $error = $payload['error'] ?? null;
        if ($error !== null && ! is_array($error)) {
            throw new InvalidSnapshot('Invalid error.');
        }

        return new self(
            $id, GenerationStatus::from($status), $rates, $usage,
            self::nullableString($error['code'] ?? null), self::nullableString($error['message'] ?? null),
            self::nullableString($payload['image_url'] ?? null),
            self::date($payload['image_url_expires_at'] ?? null),
            self::date($payload['started_at'] ?? null), self::date($payload['completed_at'] ?? null),
        );
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value !== null && ! is_string($value)) {
            throw new InvalidSnapshot('Expected a string.');
        }

        return $value;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || trim($value) === '') {
            throw new InvalidSnapshot('Invalid timestamp.');
        }
        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            throw new InvalidSnapshot('Invalid timestamp.');
        }
    }
}
