<?php

use App\Credits\CreditLedger;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['*/pricing' => Http::response(pricingFixture())]);
    Queue::fake();
});

it('returns exactly the original input fields to the owner and an admin', function () {
    $generation = Generation::factory()->failed()->create(generationInput());
    $this->actingAs($generation->user)->getJson('/generations/'.$generation->id.'/retry')
        ->assertOk()->assertExactJson(generationInput());
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();
    $this->actingAs($admin)->getJson('/generations/'.$generation->id.'/retry')
        ->assertOk()->assertExactJson(generationInput());
});

it('rejects guests other users and missing records', function () {
    $generation = Generation::factory()->create();
    $this->getJson('/generations/'.$generation->id.'/retry')->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson('/generations/'.$generation->id.'/retry')->assertForbidden();
    $this->getJson('/generations/019aaa00-0000-7000-8000-000000000001/retry')->assertNotFound();
});

it('submits prefill as a new generation leaving the old record byte-identical', function () {
    $generation = Generation::factory()->failed()->create(generationInput());
    $before = $generation->refresh()->getRawOriginal();
    $this->actingAs($generation->user);
    app(CreditLedger::class)->topup($generation->user, 100, 'signup');
    $input = $this->getJson('/generations/'.$generation->id.'/retry')->assertOk()->json();
    $response = $this->postJson('/generations', $input)->assertCreated();
    expect($response->json('id'))->not->toBe($generation->id)
        ->and(Generation::count())->toBe(2)
        ->and($generation->refresh()->getRawOriginal())->toBe($before);
});
