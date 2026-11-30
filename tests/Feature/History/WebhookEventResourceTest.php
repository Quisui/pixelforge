<?php

use App\Enums\WebhookEventStatus;
use App\Http\Resources\WebhookEventResource;
use App\Models\Generation;
use App\Models\WebhookEvent;

it('exposes only timeline fields with the status label and delivery count', function (WebhookEventStatus $status, string $label) {
    $event = WebhookEvent::factory()->create([
        'status' => $status, 'deliveries' => 3,
        'received_at' => '2026-11-29 12:00:00', 'last_received_at' => '2026-11-29 12:02:00',
        'error' => 'PRIVATE ERROR', 'apply_attempts' => 7,
        'processed_at' => $status === WebhookEventStatus::Received ? null : now(),
        'generation_id' => in_array($status, [WebhookEventStatus::Processed, WebhookEventStatus::IgnoredStale], true) ? Generation::factory()->create()->id : null,
    ])->refresh();

    expect((new WebhookEventResource($event))->resolve())->toBe([
        'type' => 'generation.processing', 'outcome_label' => $label, 'source' => 'webhook',
        'deliveries' => 3, 'first_received_at' => '2026-11-29T12:00:00+00:00',
        'last_received_at' => '2026-11-29T12:02:00+00:00',
    ]);
})->with([
    [WebhookEventStatus::Received, 'received'],
    [WebhookEventStatus::Processed, 'applied'],
    [WebhookEventStatus::IgnoredStale, 'ignored (older)'],
    [WebhookEventStatus::UnknownGeneration, 'unknown generation'],
    [WebhookEventStatus::Failed, 'failed'],
]);

it('identifies a poll repair without changing its outcome', function () {
    $event = WebhookEvent::factory()->for(Generation::factory())->create(['source' => 'poll', 'status' => WebhookEventStatus::Processed, 'processed_at' => now()])->refresh();

    expect((new WebhookEventResource($event))->resolve())
        ->toMatchArray(['source' => 'poll', 'outcome_label' => 'applied', 'deliveries' => 1]);
});

it('orders events by first receipt then id regardless of delivery time', function () {
    $generation = Generation::factory()->create();
    $later = WebhookEvent::factory()->for($generation)->create(['received_at' => now(), 'last_received_at' => now()]);
    $first = WebhookEvent::factory()->for($generation)->create(['received_at' => now()->subMinute(), 'last_received_at' => now()->addMinute()]);
    $tied = WebhookEvent::factory()->for($generation)->create(['received_at' => $first->received_at, 'last_received_at' => now()]);

    expect($generation->webhookEvents->modelKeys())->toBe([$first->id, $tied->id, $later->id]);
    expect(WebhookEventResource::collection($generation->webhookEvents)->resolve()[0]['first_received_at'])
        ->toBe($first->received_at->utc()->toIso8601String());
});
