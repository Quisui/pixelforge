<?php

use App\Enums\PixelforgeErrorCode;
use App\Models\Generation;
use App\Pixelforge\InvalidSnapshot;
use App\Pixelforge\OutcomeUnknown;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeRejected;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config(['services.pixelforge.base_url' => 'https://example.test/v1/', 'services.pixelforge.api_key' => 'test-secret']);
    Http::preventStrayRequests();
    $this->generation = (new Generation)->forceFill(array_merge(generationInput(), ['id' => '019aaa00-0000-7000-8000-000000000001']));
});

it('sends only immutable inputs with authentication idempotency and a ten second timeout', function () {
    Http::fake(function (Request $request, array $options) {
        expect($options['timeout'])->toBe(10);

        return Http::response(generationFixture(), 202);
    });
    $snapshot = (new PixelforgeClient)->create($this->generation);
    expect($snapshot->id)->toBe('gen_example');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://example.test/v1/generations'
        && $request->method() === 'POST' && $request->hasHeader('Authorization', 'Bearer test-secret')
        && $request->hasHeader('Idempotency-Key', $this->generation->id)
        && $request->data() === array_merge(generationInput(), ['metadata' => ['local_id' => $this->generation->id]]));
    Http::assertSentCount(1);
});

it('maps every coded rejection without exposing provider text or the key', function (int $status, string $code) {
    Http::fake(['*' => Http::response(['error' => ['code' => $code, 'message' => 'test-secret']], $status, ['Retry-After' => '13'])]);
    try {
        (new PixelforgeClient)->create($this->generation);
        $this->fail('Expected a coded rejection.');
    } catch (PixelforgeRejected $exception) {
        expect($exception->errorCode)->toBe(PixelforgeErrorCode::tryFrom($code) ?? PixelforgeErrorCode::Unknown)
            ->and($exception->retryAfter)->toBe(13)
            ->and($exception->getMessage())->not->toContain('test-secret');
    }
})->with([
    [400, 'content_policy_violation'], [401, 'invalid_api_key'], [404, 'not_found'],
    [409, 'idempotency_key_reused'], [422, 'validation_failed'], [429, 'rate_limit_exceeded'],
    [429, 'concurrency_limit_exceeded'], [429, 'daily_limit_exceeded'], [503, 'overloaded'], [418, 'new_code'],
]);

it('parses Retry-After integer seconds and defaults malformed values', function (?string $header, int $expected) {
    Http::fake(['*' => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429, $header === null ? [] : ['Retry-After' => $header])]);
    try {
        (new PixelforgeClient)->create($this->generation);
        $this->fail('Expected a rejection.');
    } catch (PixelforgeRejected $exception) {
        expect($exception->retryAfter)->toBe($expected);
    }
})->with([[null, 5], ['bad', 5], ['-1', 5], ['1.5', 5], ['3600', 3600], ['0', 0]]);

it('treats network errors server failures and malformed success as unknown outcomes', function (string $failure, string $exceptionClass) {
    Http::fake(function () use ($failure) {
        return match ($failure) {
            'connection', 'timeout' => throw new ConnectionException('test-secret'),
            '500' => Http::response(['error' => ['code' => 'new_code', 'message' => 'test-secret']], 500),
            '503' => Http::response(['error' => ['code' => 'new_code']], 503),
            'json' => Http::response('not JSON', 202),
            'scalar' => Http::response('42', 202),
            'status' => Http::response(array_replace(generationFixture(), ['status' => 'unknown']), 202),
        };
    });
    expect(fn () => (new PixelforgeClient)->create($this->generation))->toThrow($exceptionClass);
    try {
        (new PixelforgeClient)->create($this->generation);
    } catch (OutcomeUnknown|InvalidSnapshot $exception) {
        expect($exception->getMessage())->not->toContain('test-secret')
            ->and($exception->getPrevious())->toBeNull();
    }
})->with([
    ['connection', OutcomeUnknown::class], ['timeout', OutcomeUnknown::class], ['500', OutcomeUnknown::class],
    ['503', OutcomeUnknown::class], ['json', OutcomeUnknown::class], ['scalar', OutcomeUnknown::class],
    ['status', InvalidSnapshot::class],
]);

it('fetches public pricing with the same JSON timeout contract and no credentials', function () {
    Http::fake(function (Request $request, array $options) {
        expect($request->url())->toBe('https://example.test/v1/pricing')
            ->and($request->method())->toBe('GET')
            ->and($request->hasHeader('Accept', 'application/json'))->toBeTrue()
            ->and($request->hasHeader('Authorization'))->toBeFalse()
            ->and($request->hasHeader('Idempotency-Key'))->toBeFalse()
            ->and($options['timeout'])->toBe(10);

        return Http::response(pricingFixture());
    });
    expect((new PixelforgeClient)->pricing())->toBe(pricingFixture());
    Http::assertSentCount(1);
});

it('maps pricing HTTP failures through the safe provider exception contract', function (int $status, string $code, string $exceptionClass) {
    Http::fake(['*' => Http::response(['error' => ['code' => $code, 'message' => 'test-secret']], $status)]);
    expect(fn () => (new PixelforgeClient)->pricing())->toThrow($exceptionClass);
})->with([
    [401, 'invalid_api_key', PixelforgeRejected::class],
    [503, 'overloaded', PixelforgeRejected::class],
    [500, 'overloaded', OutcomeUnknown::class],
]);
