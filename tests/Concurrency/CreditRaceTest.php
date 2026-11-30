<?php

use App\Credits\CreditLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

it('serializes concurrent credit limited submissions and deduplicates concurrent purchases', function (bool $purchase) {
    $user = User::factory()->create();
    app(CreditLedger::class)->topup($user, 47, 'signup');
    $workers = [];
    DB::beginTransaction();
    try {
        if ($purchase) {
            DB::statement('LOCK TABLE credit_entries IN SHARE MODE');
        } else {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
        }
        foreach ([1, 2] as $number) {
            $worker = new Process([PHP_BINARY, __DIR__.'/../Support/credit-race-worker.php', (string) $user->id, $purchase ? 'purchase' : 'submit'], base_path(), [
                'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => config('database.connections.pgsql.database'),
                'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync',
            ]);
            $worker->start();
            $workers[] = $worker;
        }
        $waiting = 0;
        $deadline = microtime(true) + 5;
        do {
            DB::select('SELECT pg_stat_clear_snapshot()');
            $waiting = (int) DB::selectOne("SELECT count(*) AS count FROM pg_stat_activity WHERE application_name = 'credit_race_worker' AND wait_event_type = 'Lock'")->count;
            if ($waiting === 2) {
                break;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        expect($waiting)->toBe(2);
        DB::commit();
        $results = [];
        foreach ($workers as $worker) {
            expect($worker->wait())->toBe(0, $worker->getErrorOutput());
            $results[] = trim($worker->getOutput());
        }
        sort($results);
        expect($results)->toBe($purchase ? ['added', 'duplicate'] : ['accepted', 'insufficient_credits']);
        expect($user->generations()->count())->toBe($purchase ? 0 : 1)
            ->and($user->creditEntries()->count())->toBe(2)
            ->and(app(CreditLedger::class)->available($user))->toBe($purchase ? 1047 : 0);
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($workers as $worker) {
            $worker->stop();
        }
    }
})->with([true, false]);
