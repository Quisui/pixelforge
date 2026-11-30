<?php

use App\Credits\CreditLedger;
use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Cache::put('catch-up-generations', true, 60);
});

it('buys fixed packs once per user token without requiring verification', function (int $pack, int $cents) {
    $user = User::factory()->create();
    $token = (string) Str::uuid();
    $this->actingAs($user)->postJson('/credits/purchase', ['pack' => $pack, 'token' => $token, 'cents' => 999999, 'user_id' => 0])
        ->assertCreated()->assertExactJson(['available_cents' => $cents, 'added' => true]);
    $this->postJson('/credits/purchase', ['pack' => $pack, 'token' => $token])
        ->assertOk()->assertExactJson(['available_cents' => $cents, 'added' => false]);
    expect($user->creditEntries()->sole()->request_key)->toBe($token);
    $this->actingAs(User::factory()->create())->postJson('/credits/purchase', ['pack' => $pack, 'token' => $token])->assertCreated();
    expect(CreditEntry::count())->toBe(2);
})->with([[5, 500], [10, 1000], [25, 2500]]);

it('redirects purchases with a success flash', function () {
    $this->actingAs(User::factory()->create())->from('/credits')->post('/credits/purchase', ['pack' => 10, 'token' => (string) Str::uuid()])
        ->assertRedirect('/credits')->assertSessionHasNoErrors();
    expect(CreditEntry::sole()->cents)->toBe(1000);
});

it('validates pack and uuid before adding money', function (array $input, string $field) {
    $this->actingAs(User::factory()->create())->postJson('/credits/purchase', $input)->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(CreditEntry::count())->toBe(0);
})->with([
    [['pack' => 7, 'token' => '019aaa00-0000-7000-8000-000000000001'], 'pack'],
    [['pack' => 10], 'token'], [['pack' => 10, 'token' => 'bad'], 'token'],
    [['pack' => 10, 'token' => ['bad']], 'token'], [['pack' => '10.5', 'token' => '019aaa00-0000-7000-8000-000000000001'], 'pack'],
]);

it('requires login for purchases and page', function () {
    $this->postJson('/credits/purchase', ['pack' => 10, 'token' => (string) Str::uuid()])->assertUnauthorized();
    $this->get('/credits')->assertRedirect('/login');
});

it('limits purchases to six attempts per minute per user', function () {
    $this->actingAs(User::factory()->create());
    for ($i = 0; $i < 6; $i++) {
        $this->postJson('/credits/purchase', [])->assertUnprocessable();
    }
    $this->postJson('/credits/purchase', [])->assertTooManyRequests();
    $this->actingAs(User::factory()->create())->postJson('/credits/purchase', [])->assertUnprocessable();
});

it('paginates only owned ledger entries newest first and issues fresh purchase tokens', function () {
    $user = User::factory()->create();
    $ledger = app(CreditLedger::class);
    for ($i = 0; $i < 23; $i++) {
        $ledger->topup($user, 100, 'purchase-'.$i);
    }
    $generation = Generation::factory()->for($user)->create();
    $ledger->hold($user, $generation);
    $ledger->topup(User::factory()->create(), 99999, 'hidden');
    $expectedIds = $user->creditEntries()->orderByDesc('id')->limit(20)->pluck('id')->all();
    $first = $this->actingAs($user)->get('/credits')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('credits/Index')->where('balance_cents', 2253)->where('held_cents', 47)
        ->where('packs', [['value' => 5, 'cents' => 500, 'label' => '$5'], ['value' => 10, 'cents' => 1000, 'label' => '$10'], ['value' => 25, 'cents' => 2500, 'label' => '$25']])
        ->where('purchase_token', fn ($token) => Str::isUuid($token))
        ->has('entries.data', 20)->where('entries.data', fn ($rows) => collect($rows)->pluck('id')->all() === $expectedIds)
        ->where('entries.total', 24)->where('entries.data.0.kind', 'hold')->where('entries.data.0.cents', -47)
        ->where('entries.data.0.generation_id', $generation->id));
    $token = $first->inertiaProps('purchase_token');
    $this->get('/credits?page=2')->assertInertia(fn (Assert $page) => $page->has('entries.data', 4)
        ->where('purchase_token', fn ($next) => $next !== $token && Str::isUuid($next)));
});
