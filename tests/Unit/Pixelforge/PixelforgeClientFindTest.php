<?php

use App\Enums\GenerationStatus;
use App\Enums\PixelforgeErrorCode;
use App\Pixelforge\OutcomeUnknown;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeRejected;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config(['services.pixelforge.base_url' => 'https://provider.test/v1', 'services.pixelforge.api_key' => 'test-secret']);
    Http::preventStrayRequests();
});

it('retrieves a snapshot with bearer auth and a ten second timeout', function () {
    Http::fake(function (Request $request, array $options) {
        expect($request->url())->toBe('https://provider.test/v1/generations/gen_example')
            ->and($request->method())->toBe('GET')->and($request->hasHeader('Authorization', 'Bearer test-secret'))->toBeTrue()
            ->and($options['timeout'])->toBe(10);

        return Http::response(generationFixture('succeeded'));
    });
    $snapshot = (new PixelforgeClient)->find('gen_example');
    expect($snapshot->id)->toBe('gen_example')->and($snapshot->status)->toBe(GenerationStatus::Succeeded);
});

it('maps a coded not-found lookup to rejection', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 'not_found', 'message' => 'test-secret']], 404)]);
    try {
        (new PixelforgeClient)->find('gen_missing');
        $this->fail('Expected a not-found rejection.');
    } catch (PixelforgeRejected $exception) {
        expect($exception->errorCode)->toBe(PixelforgeErrorCode::NotFound)
            ->and($exception->getMessage())->not->toContain('test-secret');
    }
});

it('treats server failures timeouts malformed and mismatched lookup bodies as unknown', function (string $failure) {
    Http::fake(fn () => match ($failure) {
        '500' => Http::response(['message' => 'test-secret'], 500),
        'timeout' => throw new ConnectionException('test-secret'),
        'json' => Http::response('not JSON'),
        'status' => Http::response(['id' => 'gen_example', 'status' => 'bogus']),
        'mismatch' => Http::response(array_replace(generationFixture(), ['id' => 'gen_someone_else'])),
    });
    try {
        (new PixelforgeClient)->find('gen_example');
        $this->fail('Expected an unknown outcome.');
    } catch (OutcomeUnknown $exception) {
        expect($exception->getMessage())->not->toContain('test-secret')->and($exception->getPrevious())->toBeNull();
    }
})->with(['500', 'timeout', 'json', 'status', 'mismatch']);
