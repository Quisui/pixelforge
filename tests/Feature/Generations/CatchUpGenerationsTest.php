<?php

use App\Enums\GenerationStatus;
use App\Enums\WebhookEventStatus;
use App\Jobs\ApplyWebhookEvent;
use App\Jobs\CatchUpGenerations;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    config(['services.pixelforge.base_url' => 'https://provider.test/v1', 'services.pixelforge.api_key' => 'test-secret']);
});

function runCatchUp(): void
{
    app()->call([new CatchUpGenerations, 'handle']);
}

it('repairs a lost webhook and records exactly one poll timeline entry with settlement', function () {
    $generation = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_example', 'updated_at' => now()->subMinutes(3)]);
    Http::fake(['*' => Http::response(generationFixture('succeeded'))]);
    runCatchUp();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->provider_cost_nano)->toBe(373875000)->and($generation->charged_cents)->toBe(47);
    $event = $generation->webhookEvents()->sole();
    expect($event->event_id)->toBe('poll_'.$generation->id.'_succeeded')->and($event->source)->toBe('poll')
        ->and($event->status)->toBe(WebhookEventStatus::Processed)
        ->and($event->payload['data']['object']['status'])->toBe('succeeded');
    $before = $generation->getRawOriginal();
    runCatchUp();
    $webhook = WebhookEvent::factory()->create(['payload' => webhookFixture($generation->id)]);
    app()->call([new ApplyWebhookEvent($webhook->event_id), 'handle']);
    expect($generation->refresh()->getRawOriginal())->toBe($before)
        ->and($webhook->refresh()->status)->toBe(WebhookEventStatus::IgnoredStale)
        ->and(WebhookEvent::where('source', 'poll')->count())->toBe(1);
    Http::assertSentCount(1);
});

it('records nonfinal poll advances as processed but creates no timeline entries for stale polls', function () {
    $generation = Generation::factory()->queued()->create(['pixelforge_id' => 'gen_example', 'updated_at' => now()->subMinutes(3)]);
    Http::fake(['*' => Http::response(generationFixture('processing'))]);
    runCatchUp();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Processing)
        ->and($generation->webhookEvents()->sole()->status)->toBe(WebhookEventStatus::Processed);
    $generation->update(['updated_at' => now()->subMinutes(3)]);
    runCatchUp();
    expect(WebhookEvent::count())->toBe(1);
});

it('does not poll final recent or unidentified generations', function () {
    Generation::factory()->processing()->create(['pixelforge_id' => 'gen_recent', 'updated_at' => now()->subMinute()]);
    Generation::factory()->processing()->create(['updated_at' => now()->subMinutes(3)]);
    Generation::factory()->succeeded()->create(['pixelforge_id' => 'gen_final', 'updated_at' => now()->subMinutes(3)]);
    Generation::factory()->failed()->create(['updated_at' => now()->subMinutes(3)]);
    Http::fake();
    runCatchUp();
    Http::assertNothingSent();
    Queue::assertNothingPushed();
    expect(WebhookEvent::count())->toBe(0);
});

it('waits over six minutes before replaying pending or submitting work', function () {
    $old = [];
    foreach (['pending', 'submitting'] as $status) {
        $old[] = Generation::factory()->{$status}()->create(['updated_at' => now()->subMinutes(7)]);
        Generation::factory()->{$status}()->create(['updated_at' => now()->subMinutes(5)]);
        Generation::factory()->{$status}()->create(['updated_at' => now()->subMinutes(6)]);
    }
    Http::fake();
    runCatchUp();
    Queue::assertPushed(SubmitGeneration::class, 2);
    foreach ($old as $generation) {
        Queue::assertPushed(SubmitGeneration::class, fn ($job) => $job->generation->id === $generation->id);
    }
    Http::assertNothingSent();
});

it('makes submission dispatch unique per generation for at least six minutes', function () {
    $generation = Generation::factory()->create();
    $job = new SubmitGeneration($generation);
    expect($job)->toBeInstanceOf(ShouldBeUnique::class)->and($job->uniqueId())->toBe($generation->id)
        ->and($job->uniqueFor)->toBeGreaterThanOrEqual(360);
    SubmitGeneration::dispatch($generation);
    SubmitGeneration::dispatch($generation);
    Queue::assertPushed(SubmitGeneration::class, 1);
});

it('keeps a real submission lock until 400 seconds then permits recovery', function () {
    Queue::fake()->except([SubmitGeneration::class]);
    config(['queue.default' => 'database']);
    $this->freezeTime();
    $generation = Generation::factory()->create();
    SubmitGeneration::dispatch($generation);
    expect(DB::table('jobs')->count())->toBe(1);
    SubmitGeneration::dispatch($generation);
    expect(DB::table('jobs')->count())->toBe(1);
    $this->travel(399)->seconds();
    SubmitGeneration::dispatch($generation);
    expect(DB::table('jobs')->count())->toBe(1);
    $this->travel(1)->seconds();
    SubmitGeneration::dispatch($generation);
    expect(DB::table('jobs')->count())->toBe(2);
});

it('redispatches only stale received events below the poison retry limit', function () {
    $old = WebhookEvent::factory()->create(['received_at' => now()->subMinutes(3), 'apply_attempts' => 4]);
    WebhookEvent::factory()->create(['received_at' => now()->subMinute()]);
    $exhausted = WebhookEvent::factory()->create(['received_at' => now()->subMinutes(3), 'apply_attempts' => 5]);
    WebhookEvent::factory()->create(['status' => 'failed', 'received_at' => now()->subMinutes(3), 'processed_at' => now()]);
    Http::fake();
    runCatchUp();
    Queue::assertPushed(ApplyWebhookEvent::class, 1);
    Queue::assertPushed(ApplyWebhookEvent::class, fn ($job) => $job->eventId === $old->event_id);
    expect($exhausted->refresh()->status)->toBe(WebhookEventStatus::Failed)->and($exhausted->error)->not->toBeNull();
});

it('isolates lookup errors and continues later rows while logging only UUIDs', function () {
    Log::spy();
    $rows = [];
    foreach (['missing', 'server', 'timeout', 'json', 'ok'] as $index => $id) {
        $rows[$id] = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_'.$id, 'updated_at' => now()->subMinutes(10 - $index)]);
    }
    Http::fake([
        '*/gen_missing' => Http::response(['error' => ['code' => 'not_found', 'message' => 'secret']], 404),
        '*/gen_server' => Http::response('secret', 500),
        '*/gen_timeout' => Http::failedConnection('secret'),
        '*/gen_json' => Http::response('secret'),
        '*/gen_ok' => Http::response(array_replace(generationFixture('succeeded'), ['id' => 'gen_ok'])),
    ]);
    runCatchUp();
    expect($rows['ok']->refresh()->status)->toBe(GenerationStatus::Succeeded);
    foreach (['missing', 'server', 'timeout', 'json'] as $id) {
        expect($rows[$id]->refresh()->status)->toBe(GenerationStatus::Processing);
        Log::shouldHaveReceived('warning')->with('Could not reconcile generation.', ['generation_id' => $rows[$id]->id])->once();
    }
    Log::shouldHaveReceived('warning')->times(4);
    Http::assertSentCount(5);
});

it('bounds candidate work at 25 and selects oldest first across submission and poll candidates', function () {
    $old = Generation::factory()->pending()->count(24)->create(['updated_at' => now()->subMinutes(10)]);
    $polled = Generation::factory()->queued()->create(['pixelforge_id' => 'gen_example', 'updated_at' => now()->subMinutes(8)]);
    $skipped = Generation::factory()->pending()->create(['updated_at' => now()->subMinutes(7)]);
    Http::fake(['*' => Http::response(generationFixture('processing'))]);
    runCatchUp();
    Queue::assertPushed(SubmitGeneration::class, 24);
    Queue::assertNotPushed(SubmitGeneration::class, fn ($job) => $job->generation->id === $skipped->id);
    expect($polled->refresh()->status)->toBe(GenerationStatus::Processing);
    Http::assertSentCount(1);
});

it('rolls back a poll settlement if its timeline insertion fails', function () {
    $generation = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_example', 'updated_at' => now()->subMinutes(3)]);
    $before = $generation->refresh()->getRawOriginal();
    Http::fake(['*' => Http::response(generationFixture('succeeded'))]);
    WebhookEvent::creating(fn () => throw new RuntimeException('timeline unavailable'));
    runCatchUp();
    expect($generation->refresh()->getRawOriginal())->toBe($before)->and(WebhookEvent::count())->toBe(0);
});

it('advances beyond 25 persistently unchanged or failing rows and wraps its scan', function () {
    $blocked = Generation::factory()->processing()->count(25)->sequence(fn ($sequence) => [
        'pixelforge_id' => 'gen_blocked_'.$sequence->index, 'updated_at' => now()->subMinutes(10),
    ])->create();
    $later = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_example', 'updated_at' => now()->subMinutes(3)]);
    Http::fake(['*/gen_blocked_*' => Http::response(['error' => ['code' => 'not_found']], 404),
        '*/gen_example' => Http::response(generationFixture('succeeded'))]);
    runCatchUp();
    expect($later->refresh()->status)->toBe(GenerationStatus::Processing);
    runCatchUp();
    expect($later->refresh()->status)->toBe(GenerationStatus::Succeeded);
    Http::assertSentCount(26);
    runCatchUp();
    Http::assertSentCount(51);
});

it('reserves time for event recovery and continues polling after a bounded slow batch', function () {
    Generation::factory()->processing()->count(7)->sequence(fn ($sequence) => [
        'pixelforge_id' => 'gen_slow_'.$sequence->index, 'updated_at' => now()->subMinutes(10),
    ])->create();
    $event = WebhookEvent::factory()->create(['received_at' => now()->subMinutes(3)]);
    Http::fake(function ($request) {
        $this->travel(10)->seconds();

        return Http::response(array_replace(generationFixture('processing'), ['id' => basename($request->url())]));
    });
    runCatchUp();
    Http::assertSentCount(4);
    Queue::assertPushed(ApplyWebhookEvent::class, fn ($job) => $job->eventId === $event->event_id);
    runCatchUp();
    Http::assertSentCount(7);
});

it('honours provider Retry-After across jobs while still recovering received events', function (int $httpStatus, string $code) {
    Generation::factory()->processing()->create(['pixelforge_id' => 'gen_example', 'updated_at' => now()->subMinutes(10)]);
    Http::fakeSequence()->push(['error' => ['code' => $code]], $httpStatus, ['Retry-After' => '300'])
        ->push(generationFixture('succeeded'));
    runCatchUp();
    $event = WebhookEvent::factory()->create(['received_at' => now()->subMinutes(3)]);
    $this->travel(61)->seconds();
    runCatchUp();
    Http::assertSentCount(1);
    Queue::assertPushed(ApplyWebhookEvent::class, fn ($job) => $job->eventId === $event->event_id);
    $this->travel(240)->seconds();
    runCatchUp();
    Http::assertSentCount(2);
    expect(Generation::query()->sole()->status)->toBe(GenerationStatus::Succeeded);
})->with([[429, 'rate_limit_exceeded'], [503, 'overloaded']]);

it('settles succeeded work without provider completion time and logs only its generation id', function () {
    $this->travelTo(now()->startOfSecond());
    Log::spy();
    Http::fake(['*' => Http::response(array_replace(generationFixture('succeeded'), ['completed_at' => null]))]);
    $generation = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_example', 'updated_at' => now()->subMinutes(3)]);
    runCatchUp();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->completed_at->equalTo(now()))->toBeTrue()
        ->and($generation->provider_cost_nano)->toBe(373875000)->and($generation->charged_cents)->toBe(47)
        ->and($generation->creditEntries()->where('kind', 'charge')->sole()->cents)->toBe(-47);
    Log::shouldHaveReceived('warning')->once()->with('Succeeded generation missing provider completion time.', ['generation_id' => $generation->id]);
    Log::shouldHaveReceived('warning')->once();
    Http::assertSentCount(1);
});
