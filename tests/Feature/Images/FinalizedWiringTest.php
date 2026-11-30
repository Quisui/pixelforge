<?php

use App\Events\GenerationFinalized;
use App\Generations\GenerationStateApplier;
use App\Generations\SubmissionRecorder;
use App\Listeners\StoreGenerationImage;
use App\Models\Generation;
use App\Pixelforge\GenerationSnapshot;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake();
    Queue::fake();
});

it('dispatches one final event after commit and none after rollback', function () {
    Event::fake([GenerationFinalized::class]);
    $g = Generation::factory()->queued()->create();
    DB::transaction(function () use ($g) {
        app(GenerationStateApplier::class)->apply($g, GenerationSnapshot::fromApi(generationFixture('succeeded')));
        Event::assertNotDispatched(GenerationFinalized::class);
    });
    Event::assertDispatchedTimes(GenerationFinalized::class, 1);
    Event::assertDispatched(GenerationFinalized::class, fn ($event) => $event->generation->status->value === 'succeeded');
    app(GenerationStateApplier::class)->apply($g, GenerationSnapshot::fromApi(generationFixture('succeeded')));
    Event::assertDispatchedTimes(GenerationFinalized::class, 1);
    $other = Generation::factory()->queued()->create();
    try {
        DB::transaction(function () use ($other) {
            app(GenerationStateApplier::class)->apply($other, GenerationSnapshot::fromApi(array_replace(generationFixture('failed'), ['id' => 'gen_failed'])));
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }
    Event::assertDispatchedTimes(GenerationFinalized::class, 1);
});

it('queues only the succeeded image listener once', function () {
    $g = Generation::factory()->queued()->create();
    $applier = app(GenerationStateApplier::class);
    $applier->apply($g, GenerationSnapshot::fromApi(generationFixture('succeeded')));
    $applier->apply($g, GenerationSnapshot::fromApi(generationFixture('succeeded')));
    $applier->apply(Generation::factory()->queued()->create(), GenerationSnapshot::fromApi(array_replace(generationFixture('failed'), ['id' => 'gen_failed'])));
    Queue::assertPushed(CallQueuedListener::class, fn ($job) => $job->class === StoreGenerationImage::class);
    Queue::assertPushed(CallQueuedListener::class, 1);
    Http::assertNothingSent();
});

it('also dispatches failed submissions from the shared transition', function () {
    Event::fake([GenerationFinalized::class]);
    app(SubmissionRecorder::class)->failSubmission(Generation::factory()->create(), 'blocked', 'Please retry.');
    Event::assertDispatchedTimes(GenerationFinalized::class, 1);
});
