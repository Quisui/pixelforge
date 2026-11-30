<?php

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['*/pricing' => Http::response(pricingFixture())]);
    Queue::fake();
    // Catch-up is already scheduled; these tests isolate submission dispatch.
    Cache::put('catch-up-generations', true, 60);
});

it('creates a pending generation with the exact estimate and queues one send after commit', function () {
    $user = User::factory()->withCredits()->create();
    $response = $this->actingAs($user)->postJson('/generations', generationInput())->assertCreated();
    $generation = Generation::sole();
    $response->assertExactJson(['id' => $generation->id, 'status' => 'pending', 'label' => 'Queued']);
    expect($generation->user_id)->toBe($user->id)->and($generation->status)->toBe(GenerationStatus::Pending)
        ->and($generation->prompt)->toBe(str_repeat('a', 400))
        ->and($generation->size->value)->toBe('1536x1024')->and($generation->quality->value)->toBe('high')
        ->and($generation->reference_images)->toBe(generationInput()['reference_images'])
        ->and($generation->estimate_min_nano)->toBe(286225000)->and($generation->estimate_max_nano)->toBe(373875000)
        ->and($generation->estimate_min_cents)->toBe(36)->and($generation->estimate_max_cents)->toBe(47);
    Queue::assertPushed(SubmitGeneration::class, fn ($job) => $job->generation->id === $generation->id && $job->afterCommit === true);
    Queue::assertPushed(SubmitGeneration::class, 1);
});

it('redirects an Inertia submission to History with the new id', function () {
    $this->actingAs(User::factory()->withCredits()->create())->from('/generate')->post('/generations', generationInput(), ['X-Inertia' => 'true'])
        ->assertRedirect('/history')->assertSessionHas('generation_id', fn ($id) => $id === Generation::sole()->id);
});

it('rejects invalid inputs without records or jobs', function (array $changes, string $field) {
    $this->actingAs(User::factory()->withCredits()->create())->postJson('/generations', array_replace(generationInput(), $changes))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(Generation::count())->toBe(0);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
})->with([
    [['size' => 'bogus'], 'size'], [['quality' => 'ultra'], 'quality'],
    [['reference_images' => array_fill(0, 5, 'https://example.test/image.png')], 'reference_images'],
    [['reference_images' => ['not a url']], 'reference_images.0'],
    [['reference_images' => [12]], 'reference_images.0'], [['prompt' => ''], 'prompt'],
    [['prompt' => '   '], 'prompt'], [['prompt' => str_repeat('é', 4001)], 'prompt'],
]);

it('requires an authenticated user', function () {
    $this->postJson('/generations', generationInput())->assertUnauthorized();
    expect(Generation::count())->toBe(0);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

it('counts all submissions toward ten per minute per user', function () {
    $this->actingAs(User::factory()->withCredits()->create());
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/generations', ['prompt' => ''])->assertUnprocessable();
    }
    $this->postJson('/generations', generationInput())->assertTooManyRequests();
    $this->actingAs(User::factory()->withCredits()->create())->postJson('/generations', generationInput())->assertCreated();
});

it('returns a safe pricing outage without creating or dispatching anything', function () {
    Http::fake(['*/pricing' => Http::failedConnection()]);
    $this->actingAs(User::factory()->withCredits()->create())->postJson('/generations', generationInput())
        ->assertServiceUnavailable()->assertExactJson(['message' => 'Pricing is temporarily unavailable. Try again shortly.']);
    expect(Generation::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('ignores client ownership state metadata and money fields', function () {
    $user = User::factory()->withCredits()->create();
    $this->actingAs($user)->postJson('/generations', array_merge(generationInput(), [
        'user_id' => User::factory()->withCredits()->create()->id, 'status' => 'succeeded',
        'metadata' => ['local_id' => 'evil'], 'charged_cents' => 999, 'provider_cost_nano' => 999,
    ]))->assertCreated();
    $generation = Generation::sole();
    expect($generation->user_id)->toBe($user->id)->and($generation->status)->toBe(GenerationStatus::Pending)
        ->and($generation->charged_cents)->toBeNull()->and($generation->provider_cost_nano)->toBeNull();
});

it('requires reference images to be a JSON list on both endpoints', function (string $route, array $references) {
    $this->actingAs(User::factory()->withCredits()->create())->postJson($route, array_replace(generationInput(), ['reference_images' => $references]))
        ->assertUnprocessable()->assertJsonValidationErrors('reference_images');
    expect(Generation::count())->toBe(0);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
})->with(['/generations', '/estimate'])->with([
    [['named' => 'https://example.test/image.png']], [[1 => 'https://example.test/image.png']],
]);

it('redirects pricing outages back to the form for Inertia and HTML submissions', function (array $headers) {
    Http::fake(['*/pricing' => Http::failedConnection()]);
    $this->actingAs(User::factory()->withCredits()->create())->from('/generate')
        ->post('/generations', generationInput(), $headers)->assertRedirect('/generate')
        ->assertSessionHasErrors(['prompt' => 'Pricing is temporarily unavailable. Try again shortly.']);
    expect(Generation::count())->toBe(0);
    Queue::assertNothingPushed();
})->with([[['X-Inertia' => 'true']], [[]]]);

it('fetches pricing before opening the generation transaction', function () {
    $level = DB::transactionLevel();
    Http::fake(['*/pricing' => function () use ($level) {
        expect(DB::transactionLevel())->toBe($level);

        return Http::response(pricingFixture());
    }]);
    $this->actingAs(User::factory()->withCredits()->create())->postJson('/generations', generationInput())->assertCreated();
});
