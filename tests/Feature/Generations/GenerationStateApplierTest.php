<?php

use App\Enums\GenerationStatus;
use App\Generations\GenerationStateApplier;
use App\Generations\SubmissionRecorder;
use App\Models\Generation;
use App\Pixelforge\GenerationSnapshot;
use App\Pixelforge\InvalidSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake([CallQueuedListener::class]);
    $this->applier = app(GenerationStateApplier::class);
    $this->recorder = new SubmissionRecorder($this->applier);
});

it('advances states and freezes provider identity and rates before settling exact money', function () {
    $generation = Generation::factory()->create();
    expect($this->applier->apply($generation, GenerationSnapshot::fromApi(generationFixture())))->toBeFalse();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued)
        ->and($generation->pixelforge_id)->toBe('gen_example')
        ->and($generation->rates)->toBe(['output_tokens' => '40.00', 'reasoning_tokens' => '12.50', 'input_text_tokens' => '5.00', 'input_image_tokens' => '10.00']);
    expect($this->applier->apply($generation, GenerationSnapshot::fromApi(generationFixture('processing'))))->toBeFalse();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Processing);
    expect($this->applier->apply($generation, GenerationSnapshot::fromApi(generationFixture('succeeded'))))->toBeTrue();
    expect($generation->refresh()->provider_cost_nano)->toBe(373875000)
        ->and($generation->charged_cents)->toBe(47)
        ->and($generation->usage)->toBe(['output_tokens' => 6450, 'reasoning_tokens' => 8000, 'input_text_tokens' => 115, 'input_image_tokens' => 1530])
        ->and($generation->image_url)->toBe('https://example.test/signed.png')
        ->and($generation->image_url_expires_at->toIso8601String())->toBe('2026-11-30T12:00:00+00:00')
        ->and($generation->completed_at->toIso8601String())->toBe('2026-11-29T12:00:05+00:00');
});

it('settles provider failure at zero with errors and a completion timestamp', function () {
    $generation = Generation::factory()->create();
    $payload = array_replace(generationFixture('failed'), ['completed_at' => null]);
    expect($this->applier->apply($generation, GenerationSnapshot::fromApi($payload)))->toBeTrue();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->provider_cost_nano)->toBe(0)->and($generation->charged_cents)->toBe(0)
        ->and($generation->completed_at)->not->toBeNull()
        ->and($generation->usage)->toBeNull()
        ->and($generation->error_code)->toBe('content_policy_violation')
        ->and($generation->error_message)->toBe('The prompt was rejected. Change it and try again.');
});

it('never modifies terminal rows including updated_at', function (string $final, string $later) {
    $generation = Generation::factory()->{$final}()->create();
    $before = $generation->refresh()->getRawOriginal();
    $this->travel(10)->minutes();
    expect($this->applier->apply($generation, GenerationSnapshot::fromApi(generationFixture($later))))->toBeFalse();
    expect($generation->refresh()->getRawOriginal())->toBe($before);
})->with(['succeeded', 'failed'])->with(['queued', 'processing', 'succeeded', 'failed']);

it('ignores equal and lower ranked snapshots completely', function (string $status) {
    $generation = Generation::factory()->processing()->create();
    $before = $generation->refresh()->getRawOriginal();
    expect($this->applier->apply($generation, GenerationSnapshot::fromApi(generationFixture($status))))->toBeFalse();
    expect($generation->refresh()->getRawOriginal())->toBe($before);
})->with(['queued', 'processing']);

it('uses frozen rates rather than later provider rates', function () {
    $generation = Generation::factory()->create(['rates' => pricingFixture()['rates']]);
    $payload = generationFixture('succeeded');
    $payload['rates']['output_tokens'] = '999.00';
    $this->applier->apply($generation, GenerationSnapshot::fromApi($payload));
    expect($generation->refresh()->provider_cost_nano)->toBe(373875000)
        ->and($generation->rates)->toBe(['output_tokens' => '40.00', 'reasoning_tokens' => '12.50', 'input_text_tokens' => '5.00', 'input_image_tokens' => '10.00'])
        ->and($generation->ratesObject()->output)->toBe(40000);
});

it('rolls back incomplete settlement snapshots', function (string $field) {
    $generation = Generation::factory()->create();
    $before = $generation->refresh()->getRawOriginal();
    $payload = array_replace(generationFixture('succeeded'), [$field => null]);
    expect(fn () => $this->applier->apply($generation, GenerationSnapshot::fromApi($payload)))->toThrow(InvalidSnapshot::class);
    expect($generation->refresh()->getRawOriginal())->toBe($before);
})->with(['usage', 'rates']);

it('settles from stored rates when the final snapshot omits rates', function () {
    $generation = Generation::factory()->create(['rates' => pricingFixture()['rates']]);
    $this->applier->apply($generation, GenerationSnapshot::fromApi(array_replace(generationFixture('succeeded'), ['rates' => null])));
    expect($generation->refresh()->provider_cost_nano)->toBe(373875000);
});

it('settles exactly once for every order and duplicate of provider states', function (array $order) {
    $generation = Generation::factory()->create();
    $finalizations = 0;
    foreach (array_merge($order, $order) as $status) {
        $finalizations += $this->applier->apply($generation, GenerationSnapshot::fromApi(generationFixture($status))) ? 1 : 0;
    }
    expect($finalizations)->toBe(1)
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->provider_cost_nano)->toBe(373875000)->and($generation->charged_cents)->toBe(47)
        ->and($generation->started_at->toIso8601String())->toBe('2026-11-29T12:00:01+00:00')
        ->and($generation->completed_at->toIso8601String())->toBe('2026-11-29T12:00:05+00:00')
        ->and($generation->rates)->toBe(['output_tokens' => '40.00', 'reasoning_tokens' => '12.50', 'input_text_tokens' => '5.00', 'input_image_tokens' => '10.00']);
})->with([
    [['queued', 'processing', 'succeeded']], [['queued', 'succeeded', 'processing']],
    [['processing', 'queued', 'succeeded']], [['processing', 'succeeded', 'queued']],
    [['succeeded', 'queued', 'processing']], [['succeeded', 'processing', 'queued']],
]);

it('fails through the same terminal guard and never overwrites a final row', function () {
    $generation = Generation::factory()->create();
    expect($this->recorder->failSubmission($generation, 'local_error', 'Please retry.'))->toBeTrue();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->charged_cents)->toBe(0)->and($generation->provider_cost_nano)->toBe(0)
        ->and($generation->completed_at)->not->toBeNull();
    $before = $generation->refresh()->getRawOriginal();
    expect($this->recorder->failSubmission($generation, 'different', 'Different message.'))->toBeFalse();
    expect($generation->refresh()->getRawOriginal())->toBe($before);
});

it('marks only pending submissions as confirming', function (string $state, string $expected) {
    $generation = Generation::factory()->{$state}()->create();
    $this->recorder->markSubmitting($generation);
    expect($generation->refresh()->status->value)->toBe($expected);
})->with([
    ['pending', 'submitting'], ['submitting', 'submitting'], ['queued', 'queued'],
    ['processing', 'processing'], ['succeeded', 'succeeded'], ['failed', 'failed'],
]);

it('reloads under the lock so a stale instance cannot overwrite settlement', function () {
    $generation = Generation::factory()->create();
    $stale = Generation::findOrFail($generation->id);
    expect($this->applier->apply($generation, GenerationSnapshot::fromApi(generationFixture('succeeded'))))->toBeTrue();
    $before = $generation->refresh()->getRawOriginal();
    expect($this->recorder->failSubmission($stale, 'late_failure', 'Late failure.'))->toBeFalse()
        ->and($this->applier->apply($stale, GenerationSnapshot::fromApi(generationFixture('failed'))))->toBeFalse();
    expect($generation->refresh()->getRawOriginal())->toBe($before);
});

it('settles with a warning and local time when succeeded completion time is missing', function () {
    $this->travelTo(now()->startOfSecond());
    Log::spy();
    $generation = Generation::factory()->create();
    $snapshot = GenerationSnapshot::fromApi(array_replace(generationFixture('succeeded'), ['completed_at' => null]));
    expect($this->applier->apply($generation, $snapshot))->toBeTrue();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->completed_at->equalTo(now()))->toBeTrue()
        ->and($generation->provider_cost_nano)->toBe(373875000)->and($generation->charged_cents)->toBe(47)
        ->and($generation->creditEntries()->where('kind', 'charge')->sole()->cents)->toBe(-47);
    Log::shouldHaveReceived('warning')->once()->with('Succeeded generation missing provider completion time.', ['generation_id' => $generation->id]);
});

it('keeps the provider completion day even when finalization happens after UTC midnight', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-02 00:01:00 UTC'));
    $generation = Generation::factory()->create();
    $snapshot = GenerationSnapshot::fromApi(array_replace(generationFixture('succeeded'), ['completed_at' => '2026-11-01T23:59:59Z']));
    $this->applier->apply($generation, $snapshot);
    expect($generation->refresh()->completed_at->toIso8601String())->toBe('2026-11-01T23:59:59+00:00');
});

it('never charges failed snapshots even with billable usage', function (int $output) {
    $generation = Generation::factory()->create();
    $payload = generationFixture('succeeded');
    $payload['status'] = 'failed';
    $payload['usage']['output_tokens'] = $output;
    $this->applier->apply($generation, GenerationSnapshot::fromApi($payload));
    expect($generation->refresh()->charged_cents)->toBe(0)
        ->and($generation->provider_cost_nano)->toBe(0)->and($generation->usage)->toBeNull();
})->with([0, 1, 6450]);
