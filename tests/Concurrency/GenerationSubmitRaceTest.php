<?php

use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

function generationRaceWorker(int $userId): Process
{
    return new Process([PHP_BINARY, __DIR__.'/../Support/generation-submit-worker.php', (string) $userId], base_path(), [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => config('database.connections.pgsql.database'),
        'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync',
    ]);
}

it('passes the configured database to race workers', function () {
    $database = config('database.connections.pgsql.database');
    try {
        config(['database.connections.pgsql.database' => 'configured_test_database']);
        expect(generationRaceWorker(1)->getEnv()['DB_DATABASE'])->toBe('configured_test_database');
    } finally {
        config(['database.connections.pgsql.database' => $database]);
    }
});

it('serializes simultaneous submissions from separate connections on the same user', function () {
    expect(DB::connection()->getDatabaseName())->toBe(config('database.connections.pgsql.database'));
    $user = User::factory()->withCredits()->create();
    Generation::factory()->for($user)->processing()->create();
    $workers = [];
    DB::beginTransaction();
    try {
        DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
        foreach ([1, 2] as $number) {
            $worker = generationRaceWorker($user->id);
            $worker->start();
            $workers[] = $worker;
        }
        $waiting = 0;
        $deadline = microtime(true) + 4;
        do {
            DB::select('SELECT pg_stat_clear_snapshot()');
            $waiting = DB::selectOne("SELECT count(*) AS count FROM pg_stat_activity WHERE application_name = 'generate_race_worker' AND wait_event_type = 'Lock'")->count;
            if (intval($waiting) === 2) {
                break;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        expect(intval($waiting))->toBe(2);
        DB::commit();
        $results = [];
        foreach ($workers as $worker) {
            expect($worker->wait())->toBe(0, $worker->getErrorOutput());
            $results[] = $worker->getOutput();
        }
        sort($results);
        expect($results)->toBe(['accepted', 'limited'])
            ->and($user->generations()->inFlight()->count())->toBe(2);
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($workers as $worker) {
            $worker->stop();
        }
    }
});
