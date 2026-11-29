<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.pixelforge.base_url' => 'https://example.test/v1']);
    Cache::flush();
    Http::preventStrayRequests();
    $this->pricing = pricingFixture();
    $this->input = [
        'prompt' => str_repeat('a', 400), 'size' => '1536x1024', 'quality' => 'high',
        'reference_images' => ['https://example.test/one.png', 'https://example.test/two.png'],
    ];
});

it('returns the exact estimate contract for a verified user', function () {
    Http::fake(['https://example.test/v1/pricing' => Http::response($this->pricing)]);
    $this->actingAs(User::factory()->create())->postJson('/estimate', $this->input)
        ->assertOk()->assertExactJson([
            'min' => ['provider_nano' => 286225000, 'provider' => '0.286225000', 'charge_cents' => 36, 'charge' => '$0.36'],
            'max' => ['provider_nano' => 373875000, 'provider' => '0.373875000', 'charge_cents' => 47, 'charge' => '$0.47'],
        ]);
    Http::assertSentCount(1);
});

it('rejects unauthenticated JSON requests before fetching pricing', function () {
    $this->postJson('/estimate', $this->input)->assertUnauthorized();
    Http::assertNothingSent();
});

it('rejects unverified users before fetching pricing', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->postJson('/estimate', $this->input)->assertForbidden();
    Http::assertNothingSent();
});

it('names invalid fields and never fetches pricing for invalid input', function (array $changes, string $field) {
    $this->actingAs(User::factory()->create())
        ->postJson('/estimate', array_replace($this->input, $changes))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    Http::assertNothingSent();
})->with([
    [['size' => '512x512'], 'size'], [['quality' => 'ultra'], 'quality'],
    [['size' => ['1024x1024']], 'size'], [['quality' => null], 'quality'],
    [['reference_images' => array_fill(0, 5, 'https://example.test/image.png')], 'reference_images'],
    [['reference_images' => 'image.png'], 'reference_images'],
    [['reference_images' => [123]], 'reference_images.0'],
    [['prompt' => str_repeat('é', 4001)], 'prompt'], [['prompt' => ''], 'prompt'],
    [['prompt' => null], 'prompt'], [['prompt' => ['test']], 'prompt'], [['prompt' => '   '], 'prompt'],
]);

it('accepts the exact 4000-code-point boundary and optional references', function () {
    Http::fake(['https://example.test/v1/pricing' => Http::response($this->pricing)]);
    $this->actingAs(User::factory()->create())->postJson('/estimate', [
        'prompt' => str_repeat('😀', 4000), 'size' => '1024x1024', 'quality' => 'low',
    ])->assertOk()->assertJsonPath('min.provider_nano', 15450000)->assertJsonPath('max.provider_nano', 23200000);
});

it('accepts one character and four reference images', function () {
    Http::fake(['https://example.test/v1/pricing' => Http::response($this->pricing)]);
    $this->actingAs(User::factory()->create())->postJson('/estimate', [
        'prompt' => 'a', 'size' => '1024x1024', 'quality' => 'low',
        'reference_images' => array_fill(0, 4, 'https://example.test/image.png'),
    ])->assertOk()->assertJsonPath('min.provider_nano', 41800000)->assertJsonPath('max.provider_nano', 48060000);
});

it('preserves prompt whitespace when computing the estimate', function () {
    Http::fake(['https://example.test/v1/pricing' => Http::response($this->pricing)]);
    $this->actingAs(User::factory()->create())->postJson('/estimate', [
        'prompt' => '    a    ', 'size' => '1024x1024', 'quality' => 'low',
    ])->assertOk()->assertJsonPath('min.provider_nano', 11210000)->assertJsonPath('max.provider_nano', 17470000);
});

it('returns a safe 503 JSON error when pricing cannot be fetched or parsed', function (string $failure) {
    Http::fake(['https://example.test/v1/pricing' => match ($failure) {
        'http' => Http::response(['error' => 'private upstream detail'], 500),
        'malformed' => Http::response(['rates' => []]),
        'connection' => Http::failedConnection(),
    }]);
    $this->actingAs(User::factory()->create())->postJson('/estimate', $this->input)
        ->assertServiceUnavailable()->assertExactJson(['message' => 'Pricing is temporarily unavailable. Try again shortly.']);
})->with(['http', 'malformed', 'connection']);

it('limits estimates to 30 per minute per user and resets after a minute', function () {
    Http::fake(['https://example.test/v1/pricing' => Http::response($this->pricing)]);
    $user = User::factory()->create();
    $this->actingAs($user);
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $this->postJson('/estimate', $this->input)->assertOk();
    }
    $this->postJson('/estimate', $this->input)->assertTooManyRequests();
    $this->actingAs(User::factory()->create())->postJson('/estimate', $this->input)->assertOk();
    $this->travel(61)->seconds();
    $this->actingAs($user)->postJson('/estimate', $this->input)->assertOk();
    Http::assertSentCount(1);
});
