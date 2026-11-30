<?php

use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['*/pricing' => Http::response(pricingFixture())]);
    Queue::fake();
    $this->actingAs(User::factory()->withCredits()->create());
});

it('keeps exactly the same prompt for estimate and persisted submission', function () {
    $input = array_replace(generationInput(), ['prompt' => '    a    ', 'size' => '1024x1024', 'quality' => 'low', 'reference_images' => []]);
    $estimate = $this->postJson('/estimate', $input)->assertOk()->json();
    $this->postJson('/generations', $input)->assertCreated();
    $generation = Generation::sole();
    expect($generation->prompt)->toBe('    a    ')
        ->and($generation->estimate_min_nano)->toBe($estimate['min']['provider_nano'])
        ->and($generation->estimate_min_nano)->toBe(11210000);
});

it('rejects whitespace-only prompts on both endpoints', function (string $route) {
    $this->postJson($route, array_replace(generationInput(), ['prompt' => " \t\n "]))
        ->assertUnprocessable()->assertJsonValidationErrors('prompt');
})->with(['/estimate', '/generations']);
