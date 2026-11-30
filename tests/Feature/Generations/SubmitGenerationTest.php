<?php

use App\Credits\CreditLedger;
use App\Enums\GenerationStatus;
use App\Enums\PixelforgeErrorCode;
use App\Generations\GenerationStateApplier;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pixelforge\GenerationSnapshot;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->queueManager = Queue::getFacadeRoot();
    Queue::fake([CallQueuedListener::class]);
    config(['services.pixelforge.base_url' => 'https://example.test/v1', 'services.pixelforge.api_key' => 'test-secret']);
    Http::preventStrayRequests();
});

function runGenerationJob(Generation $generation): SubmitGeneration
{
    $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

it('applies successful submissions once and ignores duplicate dispatch', function () {
    Http::fake(['*' => Http::response(generationFixture(), 202)]);
    $generation = Generation::factory()->create();
    runGenerationJob($generation)->assertNotReleased();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued)
        ->and($generation->pixelforge_id)->toBe('gen_example')
        ->and($generation->ratesObject()->output)->toBe(40000);
    runGenerationJob($generation)->assertNotReleased();
    Http::assertSentCount(1);
});

it('fails permanent rejections at zero with safe code-specific messages', function (int $status, string $code, string $message, bool $logged) {
    Log::spy();
    $generation = Generation::factory()->create(['prompt' => '[blocked]']);
    Http::fake(['*' => Http::response(['error' => ['code' => $code, 'message' => 'test-secret']], $status)]);
    runGenerationJob($generation)->assertNotReleased();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->charged_cents)->toBe(0)->and($generation->provider_cost_nano)->toBe(0)
        ->and($generation->completed_at)->not->toBeNull()
        ->and($generation->error_message)->toBe($message);
    if ($logged) {
        Log::shouldHaveReceived('error')->once()->withArgs(fn ($text, $context) => $context['generation_id'] === $generation->id
            && ! str_contains(json_encode([$text, $context]), 'test-secret'));
    } else {
        Log::shouldNotHaveReceived('error');
    }
})->with([
    [400, 'content_policy_violation', 'The prompt was rejected. Change it and try again.', false],
    [429, 'daily_limit_exceeded', "Pixelforge's daily limit is used up. Try after 00:00 UTC.", false],
    [401, 'invalid_api_key', 'Generation is temporarily unavailable', true],
    [409, 'idempotency_key_reused', 'Generation could not be submitted. Please try again.', true],
    [422, 'validation_failed', 'Generation could not be submitted. Please try again.', true],
    [404, 'not_found', 'Generation could not be submitted. Please try again.', false],
    [418, 'new_code', 'Generation could not be submitted. Please try again.', true],
]);

it('backs off coded rejections and fails exactly the eighth pending attempt', function (int $status, string $code) {
    $generation = Generation::factory()->create(['prompt' => '[overloaded]']);
    Http::fake(['*' => Http::response(['error' => ['code' => $code]], $status, ['Retry-After' => '2'])]);
    foreach ([5, 10, 20, 40, 80, 160, 300] as $i => $delay) {
        runGenerationJob($generation)->assertReleased(delay: $delay);
        expect($generation->refresh()->status)->toBe(GenerationStatus::Pending)
            ->and($generation->submit_attempts)->toBe($i + 1)->and($generation->charged_cents)->toBeNull();
    }
    runGenerationJob($generation)->assertNotReleased();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->submit_attempts)->toBe(8)->and($generation->charged_cents)->toBe(0)
        ->and($generation->provider_cost_nano)->toBe(0)->and($generation->completed_at)->not->toBeNull()
        ->and($generation->error_message)->toBe('Pixelforge is busy. Please retry shortly.');
})->with([[429, 'rate_limit_exceeded'], [429, 'concurrency_limit_exceeded'], [503, 'overloaded']]);

it('honors Retry-After with a five-minute ceiling', function (string $header, int $delay) {
    Http::fake(['*' => Http::response(['error' => ['code' => 'overloaded']], 503, ['Retry-After' => $header])]);
    runGenerationJob(Generation::factory()->create())->assertReleased(delay: $delay);
})->with([['13', 13], ['3600', 300], ['nonsense', 5]]);

it('reuses byte-identical body and key across retries including prompt whitespace', function () {
    Http::fake(['*' => Http::sequence()
        ->push(['error' => ['code' => 'overloaded']], 503)
        ->push(['error' => ['code' => 'overloaded']], 503)
        ->push(generationFixture(), 202)]);
    $generation = Generation::factory()->create(['prompt' => '   preserve me   ']);
    runGenerationJob($generation)->assertReleased(delay: 5);
    runGenerationJob($generation)->assertReleased(delay: 10);
    runGenerationJob($generation)->assertNotReleased();
    $requests = Http::recorded()->map(fn ($pair) => $pair[0]);
    expect($requests)->toHaveCount(3)
        ->and($requests->map(fn ($request) => $request->body())->unique()->count())->toBe(1);
    foreach ($requests as $request) {
        expect($request->header('Idempotency-Key'))->toBe([$generation->id])
            ->and($request['metadata'])->toBe(['local_id' => $generation->id])
            ->and($request['prompt'])->toBe('   preserve me   ');
    }
    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued);
});

it('keeps unknown outcomes confirming then resolves by replay', function () {
    Http::fake(['*' => Http::sequence()->pushFailedConnection()->push(generationFixture(), 202, ['Idempotent-Replayed' => 'true'])]);
    $generation = Generation::factory()->create();
    runGenerationJob($generation)->assertReleased(delay: 30);
    expect($generation->refresh()->status)->toBe(GenerationStatus::Submitting)
        ->and($generation->charged_cents)->toBeNull()->and($generation->submit_attempts)->toBe(0);
    runGenerationJob($generation)->assertNotReleased();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued);
    Http::assertSentCount(2);
});

it('replays a submitting row even after the hour and pending attempt cap', function () {
    Http::fake(['*' => Http::response(generationFixture('succeeded'), 202)]);
    $generation = Generation::factory()->submitting()->create(['created_at' => now()->subMinutes(61), 'submit_attempts' => 8]);
    runGenerationJob($generation)->assertNotReleased();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->provider_cost_nano)->toBe(373875000)->and($generation->charged_cents)->toBe(47);
    Http::assertSentCount(1);
});

it('never applies the pending cap to retryable replays even after the hour', function (int $status, string $code) {
    Http::fake(['*' => Http::response(['error' => ['code' => $code]], $status, ['Retry-After' => '17'])]);
    $generation = Generation::factory()->submitting()->create(['created_at' => now()->subMinutes(61), 'submit_attempts' => 8]);
    runGenerationJob($generation)->assertReleased(delay: 30);
    expect($generation->refresh()->status)->toBe(GenerationStatus::Submitting)
        ->and($generation->submit_attempts)->toBe(8)->and($generation->charged_cents)->toBeNull();
    Http::assertSentCount(1);
})->with([[429, 'rate_limit_exceeded'], [429, 'concurrency_limit_exceeded'], [503, 'overloaded']]);

it('fails only a still-unknown attempt after the hour with an unconfirmed uuid log', function () {
    Log::spy();
    Http::fake(['*' => Http::failedConnection()]);
    $generation = Generation::factory()->submitting()->create(['created_at' => now()->subMinutes(61)]);
    runGenerationJob($generation)->assertNotReleased();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->provider_cost_nano)->toBe(0)->and($generation->charged_cents)->toBe(0)
        ->and($generation->error_message)->toBe('Submission could not be confirmed. Please retry.')
        ->and($generation->completed_at)->not->toBeNull();
    Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => str_contains($message, 'unconfirmed') && $context['generation_id'] === $generation->id);
    Http::assertSentCount(1);
});

it('does not give up at the exact one-hour boundary', function () {
    $this->travelTo(now()->startOfSecond());
    Http::fake(['*' => Http::failedConnection()]);
    $generation = Generation::factory()->submitting()->create(['created_at' => now()->subHour()]);
    runGenerationJob($generation)->assertReleased(delay: 30);
    expect($generation->refresh()->status)->toBe(GenerationStatus::Submitting);
});

it('handles malformed accepted responses and uncoded server failures as unknown', function (string $failure) {
    Log::spy();
    Http::fake(['*' => match ($failure) {
        '500' => Http::response(['error' => ['code' => 'other']], 500),
        'malformed' => Http::response('invalid JSON', 202),
        'status' => Http::response(array_replace(generationFixture(), ['status' => 'unknown']), 202),
        'usage' => Http::response(array_replace(generationFixture('succeeded'), ['usage' => null]), 202),
    }]);
    $generation = Generation::factory()->create();
    runGenerationJob($generation)->assertReleased(delay: 30);
    expect($generation->refresh()->status)->toBe(GenerationStatus::Submitting)->and($generation->charged_cents)->toBeNull();
    Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $context['generation_id'] === $generation->id);
})->with(['500', 'malformed', 'status', 'usage']);

it('never calls the provider for a row already queued or later', function (string $state) {
    runGenerationJob(Generation::factory()->{$state}()->create())->assertNotReleased();
    Http::assertNothingSent();
})->with(['queued', 'processing', 'succeeded', 'failed']);

it('does not let a late POST response overwrite an already final snapshot', function () {
    $generation = Generation::factory()->create();
    Http::fake(function () use ($generation) {
        app(GenerationStateApplier::class)->apply($generation, GenerationSnapshot::fromApi(generationFixture('succeeded')));

        return Http::response(generationFixture(), 202);
    });
    runGenerationJob($generation);
    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)->and($generation->charged_cents)->toBe(47);
});

it('continues settling work belonging to an anonymized user', function () {
    Http::fake(['*' => Http::response(generationFixture('succeeded'), 202)]);
    $generation = Generation::factory()->create();
    $userId = $generation->user_id;
    $generation->user->anonymize();
    runGenerationJob($generation);
    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)->and($generation->user_id)->toBe($userId);
});

it('uses the failed hook for unexpected exceptions without logging their sensitive details', function () {
    Log::spy();
    Http::fake(fn () => throw new RuntimeException('test-secret'));
    $generation = Generation::factory()->create();
    $job = new SubmitGeneration($generation);
    try {
        app()->call([$job, 'handle']);
        $this->fail('Expected the unexpected exception to reach the worker.');
    } catch (RuntimeException $exception) {
        $job->failed($exception);
    }
    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->charged_cents)->toBe(0)->and($generation->completed_at)->not->toBeNull();
    Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => ! str_contains(json_encode([$message, $context]), 'test-secret'));
});

it('defers the failed hook until after one hour and then preserves terminal rows', function () {
    $this->travelTo(now()->startOfSecond());
    Log::spy();
    $generation = Generation::factory()->submitting()->create();
    $before = $generation->refresh()->getRawOriginal();
    foreach ([0, 60] as $minutes) {
        $this->travelTo($generation->created_at->addMinutes($minutes));
        (new SubmitGeneration($generation))->failed(new RuntimeException('test-secret'));
        expect($generation->refresh()->getRawOriginal())->toBe($before);
        Log::shouldNotHaveReceived('error');
    }
    $this->travel(1)->seconds();
    (new SubmitGeneration($generation))->failed(new RuntimeException('test-secret'));
    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe(PixelforgeErrorCode::UnconfirmedSubmit->value)
        ->and($generation->error_message)->toBe('Submission could not be confirmed. Please retry.')
        ->and($generation->charged_cents)->toBe(0)->and($generation->provider_cost_nano)->toBe(0)
        ->and($generation->completed_at)->not->toBeNull();
    Log::shouldHaveReceived('error')->once()->withArgs(fn ($message, $context) => str_contains($message, 'unconfirmed')
        && $context['generation_id'] === $generation->id && ! str_contains(json_encode([$message, $context]), 'test-secret'));
    $before = $generation->getRawOriginal();
    (new SubmitGeneration($generation))->failed(new RuntimeException('test-secret'));
    expect($generation->refresh()->getRawOriginal())->toBe($before);
});

it('keeps ambiguous replay outcomes submitting until the hour expires', function (string $failure, int $age) {
    Log::spy();
    $calls = 0;
    Http::fake(function () use ($failure, &$calls) {
        $calls++;

        return match ($failure) {
            '409' => Http::response(['error' => ['code' => 'idempotency_key_reused', 'message' => 'test-secret']], 409),
            '401' => Http::response(['error' => ['code' => 'invalid_api_key', 'message' => 'test-secret']], 401),
            'unexpected' => throw new RuntimeException('test-secret'),
            'malformed' => Http::response('invalid JSON', 202),
        };
    });
    $generation = Generation::factory()->submitting()->create(['created_at' => now()->subMinutes($age), 'submit_attempts' => 8]);
    $job = runGenerationJob($generation);
    expect($calls)->toBe(1)->and($generation->refresh()->submit_attempts)->toBe(8);
    if ($age > 60) {
        $job->assertNotReleased();
        expect($generation->status)->toBe(GenerationStatus::Failed)
            ->and($generation->error_code)->toBe(PixelforgeErrorCode::UnconfirmedSubmit->value)
            ->and($generation->error_message)->toBe('Submission could not be confirmed. Please retry.')
            ->and($generation->charged_cents)->toBe(0)->and($generation->provider_cost_nano)->toBe(0)
            ->and($generation->completed_at)->not->toBeNull();
        Log::shouldHaveReceived('error')->once()->withArgs(fn ($message, $context) => str_contains($message, 'unconfirmed')
            && $context['generation_id'] === $generation->id && ! str_contains(json_encode([$message, $context]), 'test-secret'));
    } else {
        $job->assertReleased(delay: 30);
        expect($generation->status)->toBe(GenerationStatus::Submitting)
            ->and($generation->charged_cents)->toBeNull()->and($generation->provider_cost_nano)->toBeNull()
            ->and($generation->completed_at)->toBeNull()->and($generation->error_code)->toBeNull();
        Log::shouldNotHaveReceived('error');
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message, $context) => $context['generation_id'] === $generation->id
            && ! str_contains(json_encode([$message, $context]), 'test-secret'));
    }
})->with(['409', '401', 'unexpected', 'malformed'])->with([59, 61]);

it('fails definitive replay rejections immediately at zero', function (int $status, string $code) {
    Http::fake(['*' => Http::response(['error' => ['code' => $code]], $status)]);
    $generation = Generation::factory()->submitting()->create();
    runGenerationJob($generation)->assertNotReleased();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe($code)
        ->and($generation->charged_cents)->toBe(0)->and($generation->provider_cost_nano)->toBe(0)
        ->and($generation->completed_at)->not->toBeNull();
    Http::assertSentCount(1);
})->with([[400, 'content_policy_violation'], [422, 'validation_failed'], [429, 'daily_limit_exceeded']]);

it('serializes duplicate sends so the pending cap cannot fail an unresolved POST', function () {
    $generation = Generation::factory()->create(['submit_attempts' => 7]);
    $calls = 0;
    Http::fake(function () use ($generation, &$calls) {
        $calls++;
        if ($calls === 1) {
            $duplicate = (new SubmitGeneration(Generation::findOrFail($generation->id)))->withFakeQueueInteractions();
            app(Pipeline::class)->send($duplicate)
                ->through(method_exists($duplicate, 'middleware') ? $duplicate->middleware() : [])
                ->then(fn ($job) => app()->call([$job, 'handle']));
            $duplicate->assertReleased(delay: 5);
            throw new ConnectionException('Connection lost after provider accepted.');
        }

        return Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429);
    });
    $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
    app(Pipeline::class)->send($job)
        ->through(method_exists($job, 'middleware') ? $job->middleware() : [])
        ->then(fn ($job) => app()->call([$job, 'handle']));
    $job->assertReleased(delay: 30);
    expect($calls)->toBe(1)->and($generation->refresh()->status)->toBe(GenerationStatus::Submitting)
        ->and($generation->submit_attempts)->toBe(7)->and($generation->charged_cents)->toBeNull();
});

it('never lets failed hook overwrite provider-owned queued or processing work', function (string $state) {
    $generation = Generation::factory()->{$state}()->create();
    $before = $generation->refresh()->getRawOriginal();
    (new SubmitGeneration($generation))->failed(new RuntimeException('Unexpected worker failure.'));
    expect($generation->refresh()->getRawOriginal())->toBe($before);
})->with(['queued', 'processing']);

it('reports unexpected pending failures as unconfirmed with the uuid', function () {
    Log::spy();
    $generation = Generation::factory()->create();
    (new SubmitGeneration($generation))->failed(new RuntimeException('test-secret'));
    expect($generation->refresh()->error_message)->toBe('Submission could not be confirmed. Please retry.');
    Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => str_contains($message, 'unconfirmed')
        && $context['generation_id'] === $generation->id);
});

it('settles succeeded work without provider completion time and logs only its generation id', function () {
    $this->travelTo(now()->startOfSecond());
    Log::spy();
    Http::fake(['*' => Http::response(array_replace(generationFixture('succeeded'), ['completed_at' => null]), 202)]);
    $generation = Generation::factory()->submitting()->create(['created_at' => now()->subMinutes(61)]);
    runGenerationJob($generation)->assertNotReleased();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->completed_at->equalTo(now()))->toBeTrue()
        ->and($generation->provider_cost_nano)->toBe(373875000)->and($generation->charged_cents)->toBe(47)
        ->and($generation->creditEntries()->where('kind', 'charge')->sole()->cents)->toBe(-47);
    Log::shouldHaveReceived('warning')->once()->with('Succeeded generation missing provider completion time.', ['generation_id' => $generation->id]);
    Log::shouldHaveReceived('warning')->once();
    Http::assertSentCount(1);
});

it('bounds unexpected pending retries to one hour and releases the hold through the worker', function () {
    $this->travelTo(now()->startOfSecond());
    $attempts = 0;
    Http::fake(function () use (&$attempts) {
        $attempts++;
        throw new RuntimeException('Test transport failure.');
    });
    $generation = Generation::factory()->create(['created_at' => now()->subMinutes(30)]);
    $ledger = app(CreditLedger::class);
    $ledger->topup($generation->user, 100, 'test');
    $ledger->hold($generation->user, $generation);
    $job = new SubmitGeneration($generation);
    config(['queue.default' => 'database']);
    $job->onConnection('database');
    $this->queueManager->connection('database')->push($job, queue: 'pending-retries');
    $worker = app('queue.worker');
    $worker->setManager($this->queueManager);
    $options = new WorkerOptions(sleep: 0, maxTries: 0);
    $worker->runNextJob('database', 'pending-retries', $options);
    expect($generation->refresh()->status)->toBe(GenerationStatus::Pending)
        ->and($ledger->held($generation->user))->toBe($generation->estimate_max_cents)
        ->and(DB::table('jobs')->sole()->available_at)->toBe(now()->addSeconds(5)->timestamp);
    $this->travel(5)->seconds();
    $worker->runNextJob('database', 'pending-retries', $options);
    expect($generation->refresh()->status)->toBe(GenerationStatus::Pending)
        ->and($attempts)->toBe(2)
        ->and(DB::table('jobs')->sole()->available_at)->toBe(now()->addSeconds(10)->timestamp);
    $this->travel(31)->minutes();
    $worker->runNextJob('database', 'pending-retries', $options);
    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe(PixelforgeErrorCode::UnconfirmedSubmit->value)
        ->and($generation->provider_cost_nano)->toBe(0)->and($generation->charged_cents)->toBe(0)
        ->and($generation->completed_at)->not->toBeNull()
        ->and($ledger->held($generation->user))->toBe(0)
        ->and($ledger->available($generation->user))->toBe(100)
        ->and(DB::table('jobs')->count())->toBe(0)->and($attempts)->toBe(2);
});
