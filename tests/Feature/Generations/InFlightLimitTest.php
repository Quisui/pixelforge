<?php

use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['*/pricing' => Http::response(pricingFixture())]);
    Queue::fake();
    // Catch-up is already scheduled; these tests isolate submission dispatch.
    Cache::put('catch-up-generations', true, 60);
});

it('counts all unfinished states and rejects a third generation', function (string $state) {
    $user = User::factory()->withCredits()->create();
    Generation::factory()->for($user)->{$state}()->count(2)->create();
    $this->actingAs($user)->postJson('/generations', generationInput())->assertUnprocessable()
        ->assertJsonPath('errors.prompt.0', 'You already have 2 generations in progress. Wait for one to finish.');
    expect($user->generations()->count())->toBe(2);
    Queue::assertNothingPushed();
})->with(['pending', 'submitting', 'queued', 'processing']);

it('ignores final rows and other users when counting in-flight work', function () {
    $user = User::factory()->withCredits()->create();
    Generation::factory()->for($user)->processing()->create();
    Generation::factory()->for($user)->succeeded()->count(3)->create();
    Generation::factory()->for($user)->failed()->count(2)->create();
    Generation::factory()->pending()->count(2)->create();
    $this->actingAs($user)->postJson('/generations', generationInput())->assertCreated();
    expect($user->generations()->inFlight()->count())->toBe(2);
});
