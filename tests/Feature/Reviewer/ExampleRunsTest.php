<?php

use App\Credits\CreditLedger;
use App\Enums\GenerationStatus;
use App\Enums\PixelforgeErrorCode;
use App\Generations\GenerationStateApplier;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function () {
    config(['reviewer.email' => 'reviewer@pixelforge.test', 'reviewer.password' => 'Test-only-Password-007!',
        'services.pixelforge.base_url' => 'https://example.test/v1', 'services.pixelforge.api_key' => 'test-key', 'queue.default' => 'sync']);
    Cache::flush();
    Queue::fake([CallQueuedListener::class]);
    Http::preventStrayRequests();
    Http::fake([
        '*/pricing' => Http::response(pricingFixture()),
        '*/generations' => function (Request $request) {
            $row = Generation::findOrFail($request['metadata']['local_id']);
            expect($row->user->generations()->inFlight()->count())->toBeLessThanOrEqual(2)
                ->and($request->header('Idempotency-Key'))->toBe([$row->id])
                ->and($row->creditEntries()->where('kind', 'hold')->count())->toBe(1);

            return Http::response(array_replace(generationFixture(), $request->data(), ['id' => 'gen_'.$row->id]), 202);
        },
    ]);
    Sleep::fake(syncWithCarbon: true);
});

it('submits all four real examples through the normal hold and provider path and skips reruns', function () {
    Sleep::whenFakingSleep(function () {
        expect(Generation::inFlight()->count())->toBe(2);
        app(GenerationStateApplier::class)->transition(Generation::inFlight()->firstOrFail(), GenerationStatus::Failed, fn () => null);
    });
    $this->artisan('reviewer:create', ['--examples' => true])->assertSuccessful();
    expect(Generation::count())->toBe(4);
    foreach (['[succeed]', '[fail]', '[duplicate]', '[slow]'] as $keyword) {
        $row = Generation::where('prompt', 'like', '%'.$keyword.'%')->sole();
        expect($row->prompt)->toBe('A lighthouse on a cliff at dawn, oil painting '.$keyword)
            ->and($row->size->value)->toBe('1024x1024')->and($row->quality->value)->toBe('low')
            ->and($row->pixelforge_id)->not->toBeNull();
    }
    Sleep::assertSleptTimes(2);
    $this->artisan('reviewer:create', ['--examples' => true])->assertSuccessful();
    expect(Generation::count())->toBe(4);
    Http::assertSentCount(5);
});

it('reports missing keywords on timeout and resumes only those keywords', function () {
    $this->freezeTime();
    $this->artisan('reviewer:create', ['--examples' => true, '--timeout' => '1'])
        ->expectsOutputToContain('[duplicate], [slow]')->assertFailed();
    expect(Generation::count())->toBe(2);
    Sleep::assertSleptTimes(1);
    Sleep::assertSlept(fn ($duration) => $duration->totalSeconds === 1.0);
    foreach (Generation::all() as $row) {
        app(GenerationStateApplier::class)->transition($row, GenerationStatus::Failed, fn () => null);
    }
    $this->artisan('reviewer:create', ['--examples' => true, '--timeout' => '0'])->assertSuccessful();
    expect(Generation::count())->toBe(4);
});

it('skips existing keywords except unconfirmed failures', function () {
    $user = User::factory()->create(['email' => config('reviewer.email'), 'is_admin' => true]);
    Generation::factory()->for($user)->failed()->create(['prompt' => 'earlier [succeed]']);
    Generation::factory()->for($user)->failed()->create(['prompt' => 'earlier [fail]', 'error_code' => PixelforgeErrorCode::UnconfirmedSubmit->value]);
    $this->artisan('reviewer:create', ['--examples' => true, '--timeout' => '0'])
        ->expectsOutputToContain('[slow]')->assertFailed();
    expect(Generation::where('prompt', 'like', '%[succeed]%')->count())->toBe(1)
        ->and(Generation::where('prompt', 'like', '%[fail]%')->count())->toBe(2)
        ->and(Generation::count())->toBe(4);
});

it('reports pricing outages without creating generations', function () {
    Http::fake(['*/pricing' => Http::failedConnection()]);
    $this->artisan('reviewer:create', ['--examples' => true])->expectsOutputToContain('Pricing')->assertFailed();
    expect(Generation::count())->toBe(0);
});

it('reports insufficient credits without topping up twice', function () {
    $user = User::factory()->create(['email' => config('reviewer.email'), 'is_admin' => true]);
    app(CreditLedger::class)->topup($user, 1, 'reviewer');
    $this->artisan('reviewer:create', ['--examples' => true])->expectsOutputToContain('Buy credits')->assertFailed();
    expect(Generation::count())->toBe(0)->and($user->creditEntries()->sum('cents'))->toBe(1);
});

it('rejects invalid timeouts before account creation', function (string $timeout) {
    $this->artisan('reviewer:create', ['--examples' => true, '--timeout' => $timeout])
        ->expectsOutputToContain('timeout')->assertFailed();
    expect(User::count())->toBe(0);
})->with(['-1', 'bad', '1.5']);
