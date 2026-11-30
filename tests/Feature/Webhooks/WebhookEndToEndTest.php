<?php

use App\Enums\GenerationStatus;
use App\Enums\WebhookEventStatus;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

it('settles a signed delivery through the sync queue once despite duplicate HTTP deliveries', function () {
    Queue::fake([CallQueuedListener::class]);
    config(['services.pixelforge.webhook_secret' => 'whsec_test', 'queue.default' => 'sync']);
    Http::preventStrayRequests();
    Http::fake();
    $generation = Generation::factory()->processing()->create();
    $payload = webhookFixture($generation->id);
    signedWebhook($payload)->assertOk();
    $before = $generation->refresh()->getRawOriginal();
    $this->travel(1)->seconds();
    signedWebhook($payload)->assertOk();
    expect($generation->refresh()->getRawOriginal())->toBe($before)
        ->and($generation->status)->toBe(GenerationStatus::Succeeded)->and($generation->provider_cost_nano)->toBe(373875000)
        ->and($generation->charged_cents)->toBe(47)
        ->and(WebhookEvent::query()->sole()->status)->toBe(WebhookEventStatus::Processed)
        ->and(WebhookEvent::query()->sole()->deliveries)->toBe(2);
    Http::assertNothingSent();
});
