<?php

use App\Credits\CreditLedger;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['services.pixelforge.base_url' => 'https://example.test/v1']);
    Http::preventStrayRequests();
    Http::fake(['https://example.test/v1/pricing' => Http::response(pricingFixture())]);
    Queue::fake();
    Cache::put('catch-up-generations', true, 60);
});

it('logs in and shows a live estimate after typing a prompt', function () {
    $user = User::factory()->create();

    visit('/generate')
        ->assertPathIs('/login')
        ->type('email', $user->email)
        ->type('password', 'password')
        ->press('Log in')
        ->assertPathIs('/generate')
        ->assertSee('Estimate appears when you type a prompt.')
        ->type('prompt', str_repeat('a', 400))
        ->assertSeeIn('[aria-label="Price estimate"]', '$0.06 - $0.09')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();

    Http::assertSent(fn ($request) => $request->url() === 'https://example.test/v1/pricing');
});

it('submits a generation and redirects to its new History card', function () {
    $user = User::factory()->withCredits()->create();
    $this->actingAs($user);
    $prompt = 'A small observatory above the clouds';

    $page = visit('/generate')
        ->type('prompt', $prompt)
        ->press('Submit generation')
        ->assertPathIs('/history')
        ->assertSee('Your generations');

    $generation = $user->generations()->sole();
    $page->assertSeeIn('#generation-'.$generation->id, $prompt)
        ->assertSeeIn('#generation-'.$generation->id, 'New')
        ->assertSeeIn('#generation-'.$generation->id.' [data-status="pending"]', 'queued')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();

    expect($generation->status)->toBe(GenerationStatus::Pending);
    Queue::assertPushed(SubmitGeneration::class, 1);
});

it('adds a credit pack exactly once on double click', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $page = visit('/credits')->assertSeeIn('#balance-title + p', '$0.00');
    $page->page()->getByRole('button', ['name' => 'Buy $10', 'exact' => true])->dblclick();
    $page->assertSeeIn('[role="status"]', 'Credits added.')
        ->assertSeeIn('#balance-title + p', '$10.00')
        ->assertButtonDisabled('Buy $10')
        ->assertCount('[aria-labelledby="ledger-title"] ol li', 1)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();

    expect($user->creditEntries()->sole()->cents)->toBe(1000)
        ->and(app(CreditLedger::class)->available($user))->toBe(1000);
    Http::assertNothingSent();
});

it('renders Generate and History without console errors in both themes', function (string $theme) {
    $user = User::factory()->create();
    $generation = Generation::factory()->for($user)->create(['prompt' => 'An observatory at sunrise']);
    $this->actingAs($user);

    $page = visit('/generate');
    $page = $theme === 'dark' ? $page->inDarkMode() : $page->inLightMode();
    $page->assertSee('Generate an image')
        ->assertScript('document.documentElement.classList.contains("dark")', $theme === 'dark')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->click('Open History')
        ->assertPathIs('/history')
        ->assertSee('Your generations')
        ->assertSeeIn('#generation-'.$generation->id, 'An observatory at sunrise')
        ->assertScript('document.documentElement.classList.contains("dark")', $theme === 'dark')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
})->with(['dark', 'light']);
