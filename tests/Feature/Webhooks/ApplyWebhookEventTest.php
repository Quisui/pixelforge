<?php

use App\Enums\GenerationStatus;
use App\Enums\WebhookEventStatus;
use App\Jobs\ApplyWebhookEvent;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Pixelforge\InvalidSnapshot;
use App\Webhooks\RecordWebhookEvent;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(fn () => Queue::fake([CallQueuedListener::class]));

function applyStoredWebhook(WebhookEvent $event): void
{
    app()->call([new ApplyWebhookEvent($event->event_id), 'handle']);
}

it('records processing as processed even though apply returns false for nonfinal moves', function (string $initial) {
    $generation = Generation::factory()->{$initial}()->create();
    $event = WebhookEvent::factory()->create(['payload' => webhookFixture($generation->id, 'processing')]);
    applyStoredWebhook($event);
    expect($generation->refresh()->status)->toBe(GenerationStatus::Processing)
        ->and($event->refresh()->status)->toBe(WebhookEventStatus::Processed)
        ->and($event->generation_id)->toBe($generation->id)->and($event->processed_at)->not->toBeNull()
        ->and($event->apply_attempts)->toBe(1);
})->with(['queued', 'pending']);

it('settles exact money and images or free provider failures', function (string $status, int $cost, int $cents) {
    $generation = Generation::factory()->processing()->create();
    $event = WebhookEvent::factory()->create(['payload' => webhookFixture($generation->id, $status)]);
    applyStoredWebhook($event);
    expect($generation->refresh()->status)->toBe(GenerationStatus::from($status))
        ->and($generation->provider_cost_nano)->toBe($cost)->and($generation->charged_cents)->toBe($cents)
        ->and($event->refresh()->status)->toBe(WebhookEventStatus::Processed);
    if ($status === 'succeeded') {
        expect($generation->image_url)->toBe('https://example.test/signed.png')
            ->and($generation->usage['output_tokens'])->toBe(6450);
    }
})->with([['succeeded', 373875000, 47], ['failed', 0, 0]]);

it('handles a webhook before the POST response without regressing or settling twice', function () {
    Http::preventStrayRequests();
    $generation = Generation::factory()->pending()->create();
    Http::fake(function () use ($generation) {
        $early = WebhookEvent::factory()->create(['payload' => webhookFixture($generation->id)]);
        applyStoredWebhook($early);

        return Http::response(generationFixture('queued'), 202);
    });
    app()->call([(new SubmitGeneration($generation))->withFakeQueueInteractions(), 'handle']);
    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->provider_cost_nano)->toBe(373875000)->and($generation->charged_cents)->toBe(47);
    Http::assertSentCount(1);
});

it('ignores out of order and conflicting final events without changing any generation bytes', function (string $later) {
    $generation = Generation::factory()->succeeded()->create();
    $before = $generation->refresh()->getRawOriginal();
    $this->travel(10)->seconds();
    $event = WebhookEvent::factory()->create(['payload' => webhookFixture($generation->id, $later)]);
    applyStoredWebhook($event);
    expect($generation->refresh()->getRawOriginal())->toBe($before)
        ->and($event->refresh()->status)->toBe(WebhookEventStatus::IgnoredStale)
        ->and($event->generation_id)->toBe($generation->id);
})->with(['queued', 'processing', 'failed', 'succeeded']);

it('settles once for every ordering with duplicate delivery and queue redelivery', function (array $states) {
    Queue::fake();
    $generation = Generation::factory()->pending()->create();
    $settlements = 0;
    Generation::updated(function (Generation $row) use ($generation, &$settlements) {
        if ($row->id === $generation->id && $row->status->isFinal()) {
            $settlements++;
        }
    });
    foreach ($states as $status) {
        $payload = webhookFixture($generation->id, $status);
        app(RecordWebhookEvent::class)($payload, 1);
        app(RecordWebhookEvent::class)($payload, 2);
        $event = WebhookEvent::where('event_id', $payload['id'])->sole();
        applyStoredWebhook($event);
        $before = $event->refresh()->getRawOriginal();
        applyStoredWebhook($event);
        expect($event->refresh()->getRawOriginal())->toBe($before)->and($event->deliveries)->toBe(2);
    }
    expect($settlements)->toBe(1)->and($generation->refresh()->charged_cents)->toBe(47)
        ->and($generation->provider_cost_nano)->toBe(373875000)
        ->and($generation->completed_at->toIso8601String())->toBe('2026-11-29T12:00:05+00:00');
})->with([
    [['queued', 'processing', 'succeeded']], [['queued', 'succeeded', 'processing']],
    [['processing', 'queued', 'succeeded']], [['processing', 'succeeded', 'queued']],
    [['succeeded', 'queued', 'processing']], [['succeeded', 'processing', 'queued']],
]);

it('uses object status when event type disagrees', function () {
    $generation = Generation::factory()->processing()->create();
    $payload = webhookFixture($generation->id);
    $payload['type'] = 'generation.processing';
    $event = WebhookEvent::factory()->create(['type' => 'generation.processing', 'payload' => $payload]);
    applyStoredWebhook($event);
    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($event->refresh()->status)->toBe(WebhookEventStatus::Processed);
});

it('rolls back all generation changes on poison payloads and persists bounded application attempts', function () {
    $generation = Generation::factory()->processing()->create();
    $before = $generation->refresh()->getRawOriginal();
    $payload = webhookFixture($generation->id);
    unset($payload['data']['object']['usage']);
    $event = WebhookEvent::factory()->create(['payload' => $payload]);
    for ($i = 1; $i <= 5; $i++) {
        expect(fn () => applyStoredWebhook($event))->toThrow(InvalidSnapshot::class);
        expect($generation->refresh()->getRawOriginal())->toBe($before)->and($event->refresh()->apply_attempts)->toBe($i);
        expect($event->status)->toBe($i === 5 ? WebhookEventStatus::Failed : WebhookEventStatus::Received);
    }
    expect($event->error)->toBe('Webhook event could not be applied.')->and($event->processed_at)->not->toBeNull();
    applyStoredWebhook($event);
    expect($event->refresh()->apply_attempts)->toBe(5);
});

it('marks exhausted queue retries failed without persisting exception secrets or overwriting terminal outcomes', function () {
    $event = WebhookEvent::factory()->create();
    $job = new ApplyWebhookEvent($event->event_id);
    expect($job->tries)->toBe(3)->and($job->backoff())->toBe([10, 60]);
    $job->failed(new RuntimeException('secret prompt signature'));
    expect($event->refresh()->status)->toBe(WebhookEventStatus::Failed)
        ->and($event->error)->toBe('Webhook event could not be applied.')->and($event->processed_at)->not->toBeNull();
    $before = $event->getRawOriginal();
    $job->failed(new RuntimeException('secret'));
    expect($event->refresh()->getRawOriginal())->toBe($before);
});

it('acknowledges unknown generations and logs only the event id', function (string $localId) {
    Log::spy();
    $payload = webhookFixture($localId === 'missing' ? null : $localId);
    if ($localId === 'missing') {
        unset($payload['data']['object']['metadata']);
    }
    $event = WebhookEvent::factory()->create(['payload' => $payload]);
    applyStoredWebhook($event);
    expect($event->refresh()->status)->toBe(WebhookEventStatus::UnknownGeneration)
        ->and($event->generation_id)->toBeNull()->and($event->processed_at)->not->toBeNull();
    applyStoredWebhook($event);
    Log::shouldHaveReceived('info')->once()->with('Unknown webhook generation.', ['event_id' => $event->event_id]);
})->with(['missing', 'not-a-uuid', fn () => (string) Str::uuid()]);
