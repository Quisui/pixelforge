<?php

use App\Pricing\PricingSource;
use App\Pricing\PricingUnavailable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.pixelforge.base_url' => 'https://example.test/v1']);
    Http::preventStrayRequests();
    Cache::flush();
});

it('fetches pricing without authentication and caches the raw JSON for ten minutes', function () {
    $payload = pricingFixture();
    Http::fake(['https://example.test/v1/pricing' => Http::response($payload)]);
    $source = app(PricingSource::class);

    expect($source->get()->rates->text)->toBe(5000)
        ->and($source->get()->rates->text)->toBe(5000)
        ->and(Cache::get('pixelforge.pricing'))->toBe($payload);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://example.test/v1/pricing'
        && $request->method() === 'GET' && ! $request->hasHeader('Authorization'));

    $this->travel(599)->seconds();
    expect($source->get()->rates->text)->toBe(5000);
    Http::assertSentCount(1);

    $this->travel(2)->seconds();
    expect($source->get()->rates->text)->toBe(5000);
    Http::assertSentCount(2);
});

it('does not cache HTTP failures or invalid payloads and recovers on the next fetch', function (string $failure) {
    $payload = pricingFixture();
    $sequence = Http::sequence();
    match ($failure) {
        'http' => $sequence->push(['error' => 'unavailable'], 500),
        'malformed' => $sequence->push(['rates' => []]),
        'invalid-json' => $sequence->push('not JSON'),
        'scalar-json' => $sequence->push('42', 200, ['Content-Type' => 'application/json']),
    };
    $sequence->push($payload);
    Http::fake(['https://example.test/v1/pricing' => $sequence]);
    $source = app(PricingSource::class);

    expect(fn () => $source->get())->toThrow(PricingUnavailable::class)
        ->and(Cache::has('pixelforge.pricing'))->toBeFalse()
        ->and($source->get()->rates->text)->toBe(5000);
    Http::assertSentCount(2);
})->with(['http', 'malformed', 'invalid-json', 'scalar-json']);

it('maps connection failures to pricing unavailability without caching them', function () {
    Http::fake(['https://example.test/v1/pricing' => Http::failedConnection()]);

    expect(fn () => (app(PricingSource::class))->get())->toThrow(PricingUnavailable::class)
        ->and(Cache::has('pixelforge.pricing'))->toBeFalse();
});

it('parses and validates raw cached pricing on every read', function () {
    Cache::put('pixelforge.pricing', ['rates' => []], 600);

    expect(fn () => (app(PricingSource::class))->get())->toThrow(PricingUnavailable::class);
    Http::assertNothingSent();
});

it('refreshes cached rates when pricing changes', function () {
    $payload = pricingFixture();
    $changed = $payload;
    $changed['rates']['input_text_tokens'] = '100.00';
    Http::fake(['https://example.test/v1/pricing' => Http::sequence()->push($payload)->push($changed)]);
    $source = app(PricingSource::class);

    expect($source->get()->rates->text)->toBe(5000);
    $this->travel(11)->minutes();
    expect($source->get()->rates->text)->toBe(100000);
    Http::assertSentCount(2);
});
