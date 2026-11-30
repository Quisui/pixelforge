<?php

use App\Enums\WebhookEventStatus;
use App\Jobs\ApplyWebhookEvent;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['services.pixelforge.webhook_secret' => 'whsec_test']);
    Queue::fake();
});

it('acknowledges duplicate deliveries once and preserves original payload and outcome', function () {
    $payload = webhookFixture();
    signedWebhook($payload, attempt: 2)->assertOk();
    $first = WebhookEvent::query()->sole();
    $first->update(['status' => WebhookEventStatus::Processed, 'generation_id' => Generation::factory()->create()->id, 'processed_at' => now()]);
    $this->travel(1)->seconds();
    $changed = $payload;
    $changed['data']['object']['prompt'] = 'Changed duplicate';
    signedWebhook($changed, attempt: 4)->assertOk();
    signedWebhook($changed, attempt: 1)->assertOk();
    expect(WebhookEvent::count())->toBe(1)->and($first->refresh()->deliveries)->toBe(3)
        ->and($first->attempt)->toBe(4)->and(canonicalWebhookPayload($first->payload))->toBe(canonicalWebhookPayload($payload))
        ->and($first->status)->toBe(WebhookEventStatus::Processed)
        ->and($first->last_received_at->greaterThan($first->received_at))->toBeTrue();
    Queue::assertPushed(ApplyWebhookEvent::class, 1);
});

it('does not enqueue a second job for received duplicates', function () {
    $payload = webhookFixture();
    signedWebhook($payload)->assertOk();
    signedWebhook($payload)->assertOk();
    expect(WebhookEvent::query()->sole()->deliveries)->toBe(2);
    Queue::assertPushed(ApplyWebhookEvent::class, 1);
});

it('uses the unique index to decide conflicting inserts', function () {
    $event = WebhookEvent::factory()->create();
    $raw = $event->getRawOriginal();
    unset($raw['id']);
    expect(DB::transaction(fn () => DB::table('webhook_events')->insertOrIgnore($raw)))->toBe(0);
    signedWebhook(['id' => $event->event_id, 'type' => 'x', 'data' => ['object' => (object) []]])->assertOk();
    expect(WebhookEvent::count())->toBe(1)->and($event->refresh()->deliveries)->toBe(2);
});
