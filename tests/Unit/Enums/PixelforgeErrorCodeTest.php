<?php

use App\Enums\PixelforgeErrorCode;

it('maps provider codes with centralized retry logging and user messages', function (string $code, bool $retryable, bool $log) {
    $mapped = PixelforgeErrorCode::fromResponse($code);
    expect($mapped->value)->toBe($code)
        ->and($mapped->isRetryable())->toBe($retryable)
        ->and($mapped->shouldLog())->toBe($log)
        ->and($mapped->userMessage())->not->toBeEmpty();
})->with([
    ['invalid_api_key', false, true], ['validation_failed', false, true],
    ['content_policy_violation', false, false], ['not_found', false, false],
    ['idempotency_key_reused', false, true], ['rate_limit_exceeded', true, false],
    ['concurrency_limit_exceeded', true, false], ['daily_limit_exceeded', false, false],
    ['overloaded', true, false],
]);

it('maps undocumented or absent error codes safely', function () {
    foreach (['new_code', null] as $code) {
        $mapped = PixelforgeErrorCode::fromResponse($code);
        expect($mapped)->toBe(PixelforgeErrorCode::Unknown)
            ->and($mapped->isRetryable())->toBeFalse()
            ->and($mapped->shouldLog())->toBeTrue()
            ->and($mapped->userMessage())->not->toBeEmpty();
    }
});
