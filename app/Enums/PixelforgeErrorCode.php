<?php

namespace App\Enums;

enum PixelforgeErrorCode: string
{
    case InvalidApiKey = 'invalid_api_key';
    case ValidationFailed = 'validation_failed';
    case ContentPolicyViolation = 'content_policy_violation';
    case NotFound = 'not_found';
    case IdempotencyKeyReused = 'idempotency_key_reused';
    case RateLimitExceeded = 'rate_limit_exceeded';
    case ConcurrencyLimitExceeded = 'concurrency_limit_exceeded';
    case DailyLimitExceeded = 'daily_limit_exceeded';
    case Overloaded = 'overloaded';
    case UnconfirmedSubmit = 'unconfirmed_submit';
    case Unknown = 'unknown';

    public static function fromResponse(?string $code): self
    {
        return self::tryFrom($code ?? '') ?? self::Unknown;
    }

    public function isRetryable(): bool
    {
        return in_array($this, [self::RateLimitExceeded, self::ConcurrencyLimitExceeded, self::Overloaded], true);
    }

    public function shouldLog(): bool
    {
        return in_array($this, [self::InvalidApiKey, self::IdempotencyKeyReused, self::ValidationFailed, self::Unknown], true);
    }

    public function userMessage(): string
    {
        return match ($this) {
            self::UnconfirmedSubmit => 'Submission could not be confirmed. Please retry.',
            self::RateLimitExceeded, self::ConcurrencyLimitExceeded, self::Overloaded => 'Pixelforge is busy. Please retry shortly.',
            self::DailyLimitExceeded => "Pixelforge's daily limit is used up. Try after 00:00 UTC.",
            self::ContentPolicyViolation => 'The prompt was rejected. Change it and try again.',
            self::InvalidApiKey => 'Generation is temporarily unavailable',
            default => 'Generation could not be submitted. Please try again.',
        };
    }
}
