<?php

use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

it('redirects guests from generate', function () {
    $this->get('/generate')->assertRedirect('/login');
});

it('provides defaults limits own inflight count and admin-only keywords', function (bool $admin) {
    $user = User::factory()->withCredits()->create(['is_admin' => $admin]);
    Generation::factory()->for($user)->pending()->create();
    Generation::factory()->for($user)->submitting()->create();
    Generation::factory()->for($user)->queued()->create();
    Generation::factory()->for($user)->processing()->create();
    Generation::factory()->for($user)->failed()->create();
    Generation::factory()->create();
    $this->actingAs($user)->get('/generate')->assertInertia(fn (Assert $page) => $page->component('Generate', false)
        ->where('prefill', null)->where('inFlightCount', 4)->where('maxInFlight', 2)->where('maxReferences', 4)
        ->where('isAdmin', $admin)->where('simulateKeywords', $admin ? ['[succeed]', '[fail]', '[slow]', '[duplicate]', '[blocked]', '[overloaded]'] : [])
        ->where('defaults', ['prompt' => '', 'size' => '1024x1024', 'quality' => 'medium', 'reference_images' => []]));
})->with([false, true]);

it('prefills exactly four fields for owner or admin and refuses others', function () {
    $g = Generation::factory()->failed()->create();
    $owner = User::findOrFail($g->user_id);
    foreach ([$owner, User::factory()->withCredits()->create(['is_admin' => true])] as $user) {
        $this->actingAs($user)->get('/generate?retry='.$g->id)->assertInertia(fn (Assert $page) => $page->where('prefill', $g->retryInput()));
    }
    $this->actingAs(User::factory()->withCredits()->create())->get('/generate?retry='.$g->id)->assertForbidden();
    $this->actingAs($owner)->get('/generate?retry=missing')->assertNotFound();
    $this->get('/generate?retry[]=bad')->assertSessionHasErrors('retry');
});

it('keeps the page usable at the inflight limit and enforces it on submit', function () {
    Http::preventStrayRequests();
    Http::fake(['*/pricing' => Http::response(pricingFixture())]);
    Queue::fake();
    $user = User::factory()->withCredits()->create();
    Generation::factory()->count(2)->for($user)->create();
    $this->actingAs($user)->get('/generate')->assertOk();
    $this->postJson('/generations', generationInput())->assertUnprocessable()->assertJsonValidationErrors('prompt');
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->method() === 'GET' && str_ends_with($request->url(), '/pricing'));
    expect($user->generations()->count())->toBe(2);
    Queue::assertNotPushed(SubmitGeneration::class);
});

it('accepts only https reference URLs without an allow-list', function () {
    Http::fake(['*/pricing' => Http::response(pricingFixture())]);
    Queue::fake();
    $this->actingAs(User::factory()->withCredits()->create())->postJson('/generations', array_replace(generationInput(), ['reference_images' => ['http://example.test/a.png']]))
        ->assertUnprocessable()->assertJsonValidationErrors('reference_images.0');
    $this->postJson('/generations', array_replace(generationInput(), ['reference_images' => ['https://any-host.test/a.png']]))->assertCreated();
});

it('renders the Generate title with Pixelforge branding', function () {
    config(['app.name' => 'Pixelforge']);
    $this->actingAs(User::factory()->withCredits()->create())->get('/generate')
        ->assertOk()->assertSee('<title>Generate - Pixelforge</title>', false);
});
