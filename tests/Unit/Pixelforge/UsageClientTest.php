<?php

use App\Enums\PixelforgeErrorCode;
use App\Pixelforge\OutcomeUnknown;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeRejected;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config(['services.pixelforge.base_url' => 'https://provider.test/v1', 'services.pixelforge.api_key' => 'private-008']);
    Http::preventStrayRequests();
});

it('reads usage once with exact dates bearer authentication and timeout', function () {
    Http::fake(function (Request $request, array $options) {
        expect($request->method())->toBe('GET')
            ->and(strtok($request->url(), '?'))->toBe('https://provider.test/v1/usage')
            ->and($request['start_date'])->toBe('2026-09-01')->and($request['end_date'])->toBe('2026-12-01')
            ->and($request->hasHeader('Authorization', 'Bearer private-008'))->toBeTrue()
            ->and($request->hasHeader('Accept', 'application/json'))->toBeTrue()
            ->and($options['timeout'])->toBe(10);

        return Http::response(['data' => [
            ['date' => '2026-09-01', 'cost_usd' => '0.169080000'],
            ['date' => '2026-12-01', 'cost_usd' => '0.000000000'],
        ]]);
    });
    expect((new PixelforgeClient)->usage(CarbonImmutable::parse('2026-09-01', 'UTC'), CarbonImmutable::parse('2026-12-01', 'UTC')))
        ->toBe(['2026-09-01' => 169080000, '2026-12-01' => 0]);
    Http::assertSentCount(1);
});

it('maps usage rejections without leaking provider messages', function (int $status, string $code, PixelforgeErrorCode $expected) {
    Http::fake(['*' => Http::response(['error' => ['code' => $code, 'message' => 'private-008']], $status, ['Retry-After' => '7'])]);
    try {
        (new PixelforgeClient)->usage(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-02'));
        $this->fail('Expected usage rejection.');
    } catch (PixelforgeRejected $exception) {
        expect($exception->errorCode)->toBe($expected)->and($exception->retryAfter)->toBe(7)
            ->and($exception->getMessage())->not->toContain('private-008');
    }
})->with([[401, 'invalid_api_key', PixelforgeErrorCode::InvalidApiKey], [422, 'date_range_too_long', PixelforgeErrorCode::Unknown], [429, 'rate_limit_exceeded', PixelforgeErrorCode::RateLimitExceeded], [503, 'overloaded', PixelforgeErrorCode::Overloaded]]);

it('rejects unknown failures and malformed usage without leaking secrets', function (string $failure) {
    $row = ['date' => '2026-11-01', 'cost_usd' => '0.000000001'];
    Http::fake(fn () => match ($failure) {
        '500' => Http::response(['message' => 'private-008'], 500),
        '503' => Http::response([], 503),
        'timeout' => throw new ConnectionException('private-008'),
        'json' => Http::response('private-008'),
        'missing' => Http::response([]),
        'object' => Http::response(['data' => $row]),
        'numeric' => Http::response(['data' => [array_replace($row, ['cost_usd' => 1])]]),
        'precision' => Http::response(['data' => [array_replace($row, ['cost_usd' => '0.1'])]]),
        'overflow' => Http::response(['data' => [array_replace($row, ['cost_usd' => '9223372036.854775808'])]]),
        'date' => Http::response(['data' => [array_replace($row, ['date' => '2026-02-30'])]]),
        'outside' => Http::response(['data' => [array_replace($row, ['date' => '2026-11-03'])]]),
        'duplicate' => Http::response(['data' => [$row, $row]]),
    });
    try {
        (new PixelforgeClient)->usage(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-02'));
        $this->fail('Expected unknown usage outcome.');
    } catch (OutcomeUnknown $exception) {
        expect($exception->getMessage())->not->toContain('private-008')->and($exception->getPrevious())->toBeNull();
    }
})->with(['500', '503', 'timeout', 'json', 'missing', 'object', 'numeric', 'precision', 'overflow', 'date', 'outside', 'duplicate']);
