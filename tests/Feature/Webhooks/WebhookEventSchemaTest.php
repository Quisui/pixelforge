<?php

use App\Enums\WebhookEventStatus;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('uses only the isolated PostgreSQL database and casts stored events', function () {
    expect(DB::connection()->getDatabaseName())->toBe(getenv('DB_DATABASE'))
        ->and(DB::connection()->getDriverName())->toBe('pgsql');
    $event = WebhookEvent::factory()->create()->refresh();
    expect($event->status)->toBe(WebhookEventStatus::Received)
        ->and($event->payload)->toBeArray()->and($event->received_at)->not->toBeNull()
        ->and($event->source)->toBe('webhook')->and($event->apply_attempts)->toBe(0);
});

it('enforces event invariants in PostgreSQL', function (array $changes) {
    $event = WebhookEvent::factory()->create();
    expect(fn () => DB::transaction(fn () => DB::table('webhook_events')->where('id', $event->id)->update($changes)))
        ->toThrow(QueryException::class);
})->with([
    [['status' => 'bogus']], [['deliveries' => 0]], [['apply_attempts' => -1]], [['source' => 'bogus']],
    [['status' => 'processed', 'generation_id' => null, 'processed_at' => null]],
    [['status' => 'processed', 'processed_at' => '2026-11-29', 'generation_id' => null]],
    [['status' => 'failed', 'processed_at' => null]],
]);

it('requires processed timestamps even with an assigned generation', function () {
    $event = WebhookEvent::factory()->for(Generation::factory())->create();
    expect(fn () => DB::transaction(fn () => DB::table('webhook_events')->where('id', $event->id)->update(['status' => 'processed'])))
        ->toThrow(QueryException::class);
});

it('rejects duplicate event ids and restricts deleting a linked generation', function () {
    $generation = Generation::factory()->create();
    $event = WebhookEvent::factory()->for($generation)->create();
    expect(fn () => DB::transaction(fn () => WebhookEvent::factory()->create(['event_id' => $event->event_id])))
        ->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $generation->delete()))->toThrow(QueryException::class);
});

it('accepts unlinked unknown and failed events', function (string $status) {
    $event = WebhookEvent::factory()->create(['status' => $status, 'processed_at' => now()]);
    expect($event->refresh()->generation_id)->toBeNull();
})->with(['unknown_generation', 'failed']);

it('returns only linked timeline entries ordered by receipt time then id', function () {
    $generation = Generation::factory()->create();
    $later = WebhookEvent::factory()->for($generation)->create(['received_at' => now()]);
    $first = WebhookEvent::factory()->for($generation)->create(['received_at' => now()->subMinute()]);
    $second = WebhookEvent::factory()->for($generation)->create(['received_at' => $first->received_at]);
    WebhookEvent::factory()->for(Generation::factory())->create();
    WebhookEvent::factory()->create();
    expect($generation->webhookEvents->modelKeys())->toBe([$first->id, $second->id, $later->id])
        ->and($first->generation->id)->toBe($generation->id);
    foreach (WebhookEventStatus::cases() as $status) {
        expect($status->label())->not->toBe('');
    }
});
