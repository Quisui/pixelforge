<?php

use App\Jobs\ApplyWebhookEvent;
use App\Jobs\CatchUpGenerations;
use App\Webhooks\RecordWebhookEvent;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! str_starts_with((string) config('database.connections.pgsql.database'), 'pixelforge_test')
    || config('database.connections.pgsql.database') !== getenv('DB_DATABASE')) {
    throw new RuntimeException('Webhook race worker must use the exported test database.');
}
DB::statement("SET application_name = 'webhook_race_worker'");
DB::statement("SET lock_timeout = '5s'");
Http::preventStrayRequests();
Queue::fake();
if ($argv[1] === 'record') {
    $inserted = $app->make(RecordWebhookEvent::class)(json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR), 1);
    echo json_encode(['inserted' => $inserted, 'jobs' => Queue::pushed(ApplyWebhookEvent::class)->count()], JSON_THROW_ON_ERROR);
} elseif ($argv[1] === 'apply') {
    $app->call([new ApplyWebhookEvent($argv[2]), 'handle']);
    echo 'applied';
} elseif ($argv[1] === 'poll') {
    Http::fake(['*' => Http::response(json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR))]);
    $app->call([new CatchUpGenerations, 'handle']);
    echo 'polled';
} else {
    throw new RuntimeException('Unknown webhook race mode.');
}
