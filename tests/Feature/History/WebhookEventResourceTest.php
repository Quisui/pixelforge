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
