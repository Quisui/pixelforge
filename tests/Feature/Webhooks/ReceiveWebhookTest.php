<?php

use App\Enums\WebhookEventStatus;
use App\Jobs\ApplyWebhookEvent;
use App\Models\WebhookEvent;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->trustedProxiesEnvironment = [getenv('TRUSTED_PROXIES'), $_ENV['TRUSTED_PROXIES'] ?? null, $_SERVER['TRUSTED_PROXIES'] ?? null];
    unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
    putenv('TRUSTED_PROXIES');
    config(['trustedproxy' => require config_path('trustedproxy.php')]);
    config(['services.pixelforge.webhook_secret' => 'whsec_test']);
    Queue::fake();
    Http::preventStrayRequests();
    Http::fake();
});

afterEach(function () {
    [$value, $env, $server] = $this->trustedProxiesEnvironment;
    $value === false ? putenv('TRUSTED_PROXIES') : putenv('TRUSTED_PROXIES='.$value);
    unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
    if ($env !== null) {
        $_ENV['TRUSTED_PROXIES'] = $env;
    }
    if ($server !== null) {
        $_SERVER['TRUSTED_PROXIES'] = $server;
    }
});

it('accepts a valid raw signed event without sessions CSRF or outbound calls', function () {
    $payload = webhookFixture();
    $payload['data']['object']['prompt'] = "  Exact whitespace \n";
    signedWebhook($payload)->assertOk()->assertCookieMissing(config('session.cookie'));
    $event = WebhookEvent::query()->sole();
    expect(canonicalWebhookPayload($event->payload))->toBe(canonicalWebhookPayload($payload))->and($event->status)->toBe(WebhookEventStatus::Received)
        ->and($event->deliveries)->toBe(1)->and($event->attempt)->toBe(1);
    Queue::assertPushed(ApplyWebhookEvent::class, fn ($job) => $job->eventId === $payload['id'] && $job->afterCommit === true);
    Queue::assertCount(1);
    Http::assertNothingSent();
});

it('rejects bad signatures before any DB query', function (string $failure) {
    config(['cache.default' => 'database', 'cache.limiter' => 'database']);
    app()->forgetInstance(RateLimiter::class);
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });
    $body = json_encode(webhookFixture(), JSON_THROW_ON_ERROR);
    $timestamp = now()->timestamp;
    $header = match ($failure) {
        'missing' => '',
        'wrong' => 't='.$timestamp.',v1='.str_repeat('a', 64),
        'tampered' => 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body.' ', 'whsec_test'),
        'secret' => 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, 'another_secret'),
    };
    postRawWebhook($body, header: $header)->assertStatus(400);
    expect($queries)->toBe([])->and(WebhookEvent::count())->toBe(0);
    Queue::assertNothingPushed();
})->with(['missing', 'wrong', 'tampered', 'secret']);

it('rejects stale and future delivery timestamps', function (int $offset) {
    signedWebhook(webhookFixture(), now()->timestamp + $offset)->assertStatus(400);
    expect(WebhookEvent::count())->toBe(0);
    Queue::assertNothingPushed();
})->with([-301, 301]);

it('accepts ping without storing or dispatching', function () {
    signedWebhook(['id' => 'evt_ping', 'type' => 'ping'])->assertOk();
    expect(WebhookEvent::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('rejects invalid JSON and invalid event envelopes', function (string $raw) {
    postRawWebhook($raw)->assertStatus(400);
    expect(WebhookEvent::count())->toBe(0);
    Queue::assertNothingPushed();
})->with(['{', 'null', '[]', '{"type":"ping"}', '{"id":1,"type":"ping"}', '{"id":"","type":"ping"}', '{"id":"evt_x","type":"generation.processing"}', '{"id":"evt_x","type":"x","data":{"object":[]}}']);

it('fails loudly without the secret and logs no signature or payload', function () {
    config(['services.pixelforge.webhook_secret' => null]);
    Log::spy();
    config(['cache.default' => 'database', 'cache.limiter' => 'database']);
    app()->forgetInstance(RateLimiter::class);
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });
    signedWebhook(webhookFixture())->assertStatus(500);
    expect($queries)->toBe([])->and(WebhookEvent::count())->toBe(0);
    Queue::assertNothingPushed();
    Log::shouldHaveReceived('error')->once()->with('Pixelforge webhook secret is not configured.');
});

it('throttles spoofed forwarded IPs from an untrusted client', function (?string $proxies) {
    if ($proxies !== null) {
        $_ENV['TRUSTED_PROXIES'] = $proxies;
    }
    config(['trustedproxy' => require config_path('trustedproxy.php')]);
    $this->freezeTime();
    for ($i = 0; $i < 305; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10', 'HTTP_X_FORWARDED_FOR' => '203.0.113.'.($i % 250 + 1)]);
        signedWebhook(['id' => 'evt_ping', 'type' => 'ping'])->assertStatus($i < 300 ? 200 : 429);
    }
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.11']);
    signedWebhook(['id' => 'evt_ping', 'type' => 'ping'])->assertOk();
})->with([null, '', '10.0.0.1, 10.0.0.2']);

it('throttles the 301st delivery per real client IP behind trusted proxies', function (string $proxies) {
    $_ENV['TRUSTED_PROXIES'] = $proxies;
    config(['trustedproxy' => require config_path('trustedproxy.php')]);
    $this->freezeTime();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.4']);
    for ($i = 0; $i < 300; $i++) {
        signedWebhook(['id' => 'evt_ping', 'type' => 'ping'])->assertOk();
    }
    signedWebhook(['id' => 'evt_ping', 'type' => 'ping'])->assertStatus(429);
    $this->withServerVariables(['HTTP_X_FORWARDED_FOR' => '203.0.113.5']);
    signedWebhook(['id' => 'evt_ping', 'type' => 'ping'])->assertOk();
})->with(['10.0.0.2, 10.0.0.1', '*']);

it('returns a safe 500 when storage fails without reporting the payload-bearing DB exception', function () {
    Log::spy();
    $payload = webhookFixture();
    $payload['data']['object']['prompt'] = 'PRIVATE PROMPT';
    DB::shouldReceive('transaction')->once()->andThrow(new QueryException(
        'pgsql', 'insert into webhook_events (payload) values (?)', ['PRIVATE PROMPT'], new PDOException('database unavailable'),
    ));
    signedWebhook($payload)->assertStatus(500)->assertDontSee('PRIVATE PROMPT');
    Log::shouldHaveReceived('error')->with('Could not record Pixelforge webhook.', ['event_id' => $payload['id']])->once();
    Log::shouldNotHaveReceived('error', [Mockery::on(fn ($message) => str_contains($message, 'PRIVATE PROMPT')), Mockery::any()]);
});
