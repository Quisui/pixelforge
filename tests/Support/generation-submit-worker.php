<?php

use App\Generations\CreateGeneration;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! str_starts_with((string) config('database.connections.pgsql.database'), 'pixelforge_test')) {
    throw new RuntimeException('Concurrency worker must run against a test database.');
}
DB::statement("SET application_name = 'generate_race_worker'");
DB::statement("SET lock_timeout = '5s'");
Http::preventStrayRequests();
Http::fake(['*/pricing' => Http::response(json_decode(file_get_contents(__DIR__.'/../Fixtures/pricing.json'), true, flags: JSON_THROW_ON_ERROR))]);
Queue::fake();
try {
    $app->make(CreateGeneration::class)->create(User::findOrFail($argv[1]), [
        'prompt' => 'A station', 'size' => '1536x1024', 'quality' => 'high', 'reference_images' => [],
    ]);
    echo 'accepted';
} catch (ValidationException) {
    echo 'limited';
}
