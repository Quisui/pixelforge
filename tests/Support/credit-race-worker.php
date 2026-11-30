<?php

use App\Credits\CreditLedger;
use App\Credits\InsufficientCredits;
use App\Generations\CreateGeneration;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! str_starts_with((string) config('database.connections.pgsql.database'), 'pixelforge_test')) {
    throw new RuntimeException('Credit race worker must run against a test database.');
}
DB::statement("SET application_name = 'credit_race_worker'");
DB::statement("SET lock_timeout = '6s'");
Http::preventStrayRequests();
Http::fake(['*/pricing' => Http::response(json_decode(file_get_contents(__DIR__.'/../Fixtures/pricing.json'), true, flags: JSON_THROW_ON_ERROR))]);
Queue::fake();
$user = User::findOrFail($argv[1]);
if ($argv[2] === 'purchase') {
    echo $app->make(CreditLedger::class)->topup($user, 1000, '019aaa00-0000-7000-8000-000000000001') ? 'added' : 'duplicate';
} else {
    try {
        $app->make(CreateGeneration::class)->create($user, [
            'prompt' => str_repeat('a', 400), 'size' => '1536x1024', 'quality' => 'high',
            'reference_images' => ['https://example.test/one.png', 'https://example.test/two.png'],
        ]);
        echo 'accepted';
    } catch (InsufficientCredits) {
        echo 'insufficient_credits';
    }
}
