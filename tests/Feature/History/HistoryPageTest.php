<?php

use App\Enums\WebhookEventStatus;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

it('redirects guests from history', function () {
    $this->get('/history')->assertRedirect('/login');
});

it('lists only own records newest first with fifteen per page even for admins', function (bool $admin) {
    $user = User::factory()->withCredits()->create(['is_admin' => $admin]);
    $other = Generation::factory()->succeeded()->create(['prompt' => 'PRIVATE OTHER PROMPT', 'image_url' => 'https://private.test/secret']);
    Generation::factory()->count(15)->for($user)->failed()->create(['created_at' => now()->subDay()]);
    $latest = Generation::factory()->for($user)->create();
    $this->actingAs($user)->get('/history')->assertInertia(fn (Assert $page) => $page->component('History', false)
        ->has('generations.data', 15)->where('generations.data.0.id', $latest->id)
        ->where('generations.links.prev', null)->where('generations.links.next', fn ($url) => str_contains($url, 'page=2')))
        ->assertDontSee($other->prompt)->assertDontSee('https://private.test/secret');
    $this->get('/history?page=2')->assertInertia(fn (Assert $page) => $page->has('generations.data', 1));
})->with([false, true]);

it('loads each page timeline once and never exposes another users events', function (bool $admin) {
    Queue::fake();
    $user = User::factory()->withCredits()->create(['is_admin' => $admin]);
    $generations = Generation::factory()->count(16)->for($user)->failed()->create();
    foreach ($generations as $generation) {
        WebhookEvent::factory()->for($generation)->create([
            'status' => WebhookEventStatus::IgnoredStale, 'deliveries' => 3, 'processed_at' => now(),
            'received_at' => now()->subMinute(),
        ]);
        WebhookEvent::factory()->for($generation)->create(['source' => 'poll', 'status' => WebhookEventStatus::Processed, 'processed_at' => now()]);
    }
    WebhookEvent::factory()->for(Generation::factory())->create(['type' => 'PRIVATE OTHER EVENT']);

    foreach ([1 => 15, 2 => 1] as $number => $count) {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->actingAs($user)->get('/history?page='.$number);
        $queries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], '"webhook_events"'));
        DB::disableQueryLog();

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('generations.data', $count)
            ->has('generations.data.0.events', 2)
            ->where('generations.data.0.events.0.deliveries', 3)
            ->where('generations.data.0.events.0.outcome_label', 'ignored (older)')
            ->where('generations.data.0.events.1.source', 'poll'))
            ->assertDontSee('PRIVATE OTHER EVENT');
        expect($queries)->toHaveCount(1);
    }
})->with([false, true]);

it('flashes the submitted record for exactly one history visit and preserves JSON creation', function () {
    Http::fake(['*/pricing' => Http::response(pricingFixture())]);
    Queue::fake();
    $user = User::factory()->withCredits()->create();
    $this->actingAs($user)->post('/generations', generationInput())->assertRedirect('/history');
    $id = Generation::sole()->id;
    $this->get('/history')->assertInertia(fn (Assert $page) => $page->where('highlight', $id));
    $this->get('/history')->assertInertia(fn (Assert $page) => $page->where('highlight', null));
    $this->postJson('/generations', generationInput())->assertCreated();
});

it('supports an empty history and partial reload on the current page', function () {
    $this->actingAs(User::factory()->withCredits()->create())->get('/history')->assertInertia(fn (Assert $page) => $page->has('generations.data', 0)->where('highlight', null));
    $this->get('/history?page=2', ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion(), 'X-Inertia-Partial-Component' => 'History', 'X-Inertia-Partial-Data' => 'generations'])
        ->assertJsonPath('component', 'History')->assertJsonPath('props.generations.data', [])->assertJsonMissingPath('props.highlight');
});
