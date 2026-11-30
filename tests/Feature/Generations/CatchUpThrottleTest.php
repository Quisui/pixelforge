<?php

use App\Jobs\CatchUpGenerations;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    config(['services.pixelforge.webhook_secret' => 'whsec_test']);
});

it('queues catch-up once per minute across authenticated requests', function () {
    $this->actingAs(User::factory()->create());
    $this->get('/dashboard')->assertOk();
    $this->get('/dashboard')->assertOk();
    $this->get('/dashboard')->assertOk();
    Queue::assertPushed(CatchUpGenerations::class, 1);
    $this->travel(61)->seconds();
    $this->get('/dashboard')->assertOk();
    Queue::assertPushed(CatchUpGenerations::class, 2);
});

it('never triggers catch-up from guests or any webhook including accepted events', function () {
    $this->get('/')->assertRedirect('/login');
    postRawWebhook('{}', header: 'bad')->assertStatus(400);
    signedWebhook(['id' => 'evt_ping', 'type' => 'ping'])->assertOk();
    signedWebhook(webhookFixture())->assertOk();
    Queue::assertNotPushed(CatchUpGenerations::class);
});

it('uses an atomic cache add to coalesce callers', function () {
    CatchUpGenerations::dispatchThrottled();
    CatchUpGenerations::dispatchThrottled();
    Queue::assertPushed(CatchUpGenerations::class, 1);
});

it('skips cache writes while the catch-up throttle is held', function () {
    Cache::shouldReceive('has')->once()->with('catch-up-generations')->andReturn(true);
    Cache::shouldNotReceive('add');
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk();
    Queue::assertNotPushed(CatchUpGenerations::class);
});

it('keeps authenticated requests successful when catch-up cache or queue is unavailable', function (string $failure) {
    Log::spy();
    if ($failure === 'cache') {
        Cache::shouldReceive('has')->with('catch-up-generations')->andReturn(false);
        Cache::shouldReceive('add')->once()->with('catch-up-generations', true, 60)->andThrow(new RuntimeException('secret'));
    } elseif ($failure === 'cache-read') {
        Cache::shouldReceive('has')->once()->with('catch-up-generations')->andThrow(new RuntimeException('secret'));
    } else {
        Queue::shouldReceive('connection')->andThrow(new RuntimeException('secret'));
    }
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk();
    Log::shouldHaveReceived('warning')->once()->with('Could not queue generation catch-up.');
})->with(['cache', 'cache-read', 'queue']);
