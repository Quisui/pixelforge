<?php

use App\Enums\GenerationStatus;
use App\Enums\WebhookEventStatus;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

function webhookRaceWorker(string $mode, string $data): Process
{
    return new Process([PHP_BINARY, __DIR__.'/../Support/webhook-race-worker.php', $mode, $data], base_path(), [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => config('database.connections.pgsql.database'),
        'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'PIXELFORGE_API_KEY' => 'test-key',
    ]);
}

/** @param list<Process> $workers */
function awaitWebhookRaceLocks(array $workers): void
{
    $deadline = microtime(true) + 4;
    do {
        DB::select('SELECT pg_stat_clear_snapshot()');
        $waiting = DB::selectOne("SELECT count(*) AS count FROM pg_stat_activity WHERE application_name = 'webhook_race_worker' AND wait_event_type = 'Lock'")->count;
        if (intval($waiting) === count($workers)) {
            break;
        }
        usleep(10000);
    } while (microtime(true) < $deadline);
    expect(intval($waiting))->toBe(count($workers));
}

it('accepts concurrent duplicate receipts with one row two deliveries and one queued apply', function () {
    $payload = json_encode(webhookFixture(), JSON_THROW_ON_ERROR);
    $workers = [webhookRaceWorker('record', $payload), webhookRaceWorker('record', $payload)];
    DB::beginTransaction();
    try {
        DB::statement('LOCK TABLE webhook_events IN SHARE MODE');
        foreach ($workers as $worker) {
            $worker->start();
        }
        awaitWebhookRaceLocks($workers);
        DB::commit();
        $insertions = 0;
        $jobs = 0;
        foreach ($workers as $worker) {
            expect($worker->wait())->toBe(0, $worker->getErrorOutput());
            $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $insertions += $result['inserted'] ? 1 : 0;
            $jobs += $result['jobs'];
        }
        expect(WebhookEvent::count())->toBe(1)->and(WebhookEvent::query()->sole()->deliveries)->toBe(2)
            ->and($insertions)->toBe(1)->and($jobs)->toBe(1);
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($workers as $worker) {
            $worker->stop();
        }
    }
});

it('settles the poll before a competing webhook and marks the webhook stale', function () {
    $generation = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_example', 'updated_at' => now()->subMinutes(3)]);
    $event = WebhookEvent::factory()->create(['payload' => webhookFixture($generation->id)]);
    $workers = [webhookRaceWorker('apply', $event->event_id), webhookRaceWorker('poll', json_encode(generationFixture('succeeded'), JSON_THROW_ON_ERROR))];
    DB::beginTransaction();
    try {
        DB::table('generations')->where('id', $generation->id)->lockForUpdate()->first();
        $workers[1]->start();
        awaitWebhookRaceLocks([$workers[1]]);
        $workers[0]->start();
        awaitWebhookRaceLocks($workers);
        DB::commit();
        foreach ($workers as $worker) {
            expect($worker->wait())->toBe(0, $worker->getErrorOutput());
        }
        expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
            ->and($generation->provider_cost_nano)->toBe(373875000)->and($generation->charged_cents)->toBe(47)
            ->and($generation->completed_at->toIso8601String())->toBe('2026-11-29T12:00:05+00:00')
            ->and($generation->webhookEvents()->where('status', WebhookEventStatus::Processed)->count())->toBe(1);
        expect($generation->webhookEvents()->where('source', 'poll')->count())->toBe(1)
            ->and($event->refresh()->status)->toBe(WebhookEventStatus::IgnoredStale);
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($workers as $worker) {
            $worker->stop();
        }
    }
});
