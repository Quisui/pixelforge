<?php

use App\Credits\CreditLedger;
use App\Enums\CreditKind;
use App\Enums\CreditPack;
use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

it('defines only fixed whole-cent packs', function () {
    expect(array_map(fn ($pack) => [$pack->value, $pack->cents(), $pack->label()], CreditPack::cases()))
        ->toBe([[5, 500, '$5'], [10, 1000, '$10'], [25, 2500, '$25']])
        ->and(CreditPack::tryFrom(7))->toBeNull();
});

it('sums only owned entries and makes topups idempotent per user', function () {
    $ledger = app(CreditLedger::class);
    $user = User::factory()->create();
    $other = User::factory()->create();
    expect($ledger->available($user))->toBe(0)
        ->and($ledger->topup($user, 100, 'signup'))->toBeTrue()
        ->and($ledger->topup($user, 100, 'signup'))->toBeFalse()
        ->and($ledger->topup($other, 1000, 'signup'))->toBeTrue()
        ->and($ledger->available($user))->toBe(100);
    for ($i = 0; $i < 20; $i++) {
        expect($ledger->topup($user, 100, 'signup'))->toBeFalse();
    }
    expect($user->creditEntries()->count())->toBe(1);
});

it('holds once and settles exact charges once', function (bool $succeeded, int $charge) {
    $ledger = app(CreditLedger::class);
    $generation = Generation::factory()->create();
    $ledger->topup($generation->user, 100, 'signup');
    $ledger->hold($generation->user, $generation);
    $ledger->hold($generation->user, $generation);
    expect($ledger->available($generation->user))->toBe(53)->and($ledger->held($generation->user))->toBe(47);
    $generation->forceFill(['status' => $succeeded ? 'succeeded' : 'failed', 'charged_cents' => $charge, 'provider_cost_nano' => 0, 'completed_at' => now()])->save();
    for ($i = 0; $i < 5; $i++) {
        $ledger->settle($generation);
    }
    expect($ledger->available($generation->user))->toBe(100 - ($succeeded ? $charge : 0))
        ->and($ledger->held($generation->user))->toBe(0)
        ->and($generation->creditEntries()->where('kind', 'release')->sole()->cents)->toBe(47)
        ->and($generation->creditEntries()->where('kind', 'charge')->count())->toBe($succeeded ? 1 : 0);
})->with([[true, 47], [false, 0], [true, 0]]);

it('charges an overrun exactly and logs only identifiers and cents', function () {
    Log::spy();
    $ledger = app(CreditLedger::class);
    $generation = Generation::factory()->create();
    $ledger->topup($generation->user, 47, 'signup');
    $ledger->hold($generation->user, $generation);
    $generation->forceFill(['status' => 'succeeded', 'charged_cents' => 49, 'provider_cost_nano' => 0, 'completed_at' => now()])->save();
    $ledger->settle($generation);
    $ledger->settle($generation);
    expect($ledger->available($generation->user))->toBe(-2)
        ->and($generation->creditEntries()->where('kind', 'charge')->sole()->cents)->toBe(-49);
    Log::shouldHaveReceived('warning')->once()->with('Credit charge exceeds hold.', [
        'user_id' => $generation->user_id, 'generation_id' => $generation->id, 'held_cents' => 47, 'charged_cents' => 49,
    ]);
});

it('handles legacy final rows without holds', function (bool $success) {
    $generation = Generation::factory()->create(['status' => $success ? 'succeeded' : 'failed', 'charged_cents' => $success ? 47 : 0, 'provider_cost_nano' => 0, 'completed_at' => now()]);
    app(CreditLedger::class)->settle($generation);
    expect($generation->creditEntries()->count())->toBe($success ? 1 : 0)
        ->and(app(CreditLedger::class)->available($generation->user))->toBe($success ? -47 : 0);
})->with([true, false]);

it('refuses settlement before final status', function () {
    $generation = Generation::factory()->create();
    expect(fn () => app(CreditLedger::class)->settle($generation))->toThrow(LogicException::class);
    expect(CreditEntry::count())->toBe(0);
});

it('makes model entries append only and retains them after anonymization', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->topup($user, 100, 'signup');
    $entry = $user->creditEntries()->sole();
    expect($entry->kind)->toBe(CreditKind::Topup)->and($entry->created_at)->not->toBeNull()
        ->and($entry->getAttributes())->not->toHaveKey('updated_at');
    expect(fn () => $entry->forceFill(['cents' => 200])->save())->toThrow(LogicException::class);
    expect(fn () => $entry->delete())->toThrow(LogicException::class);
    $before = $entry->getRawOriginal();
    $user->anonymize();
    expect($entry->fresh()->getRawOriginal())->toBe($before);
});

it('enforces signs kinds keys and generation shape in Postgres', function (string $kind, int $cents, bool $generation, ?string $key) {
    $row = Generation::factory()->create();
    DB::table('credit_entries')->insert(['user_id' => $row->user_id, 'kind' => 'topup', 'cents' => 100, 'request_key' => 'valid', 'created_at' => now()]);
    expect(fn () => DB::transaction(fn () => DB::table('credit_entries')->insert([
        'user_id' => $row->user_id, 'kind' => $kind, 'cents' => $cents,
        'generation_id' => $generation ? $row->id : null, 'request_key' => $key, 'created_at' => now(),
    ])))->toThrow(QueryException::class);
})->with([
    ['bogus', 1, false, 'key'], ['topup', -1, false, 'key'], ['topup', 0, false, 'key'],
    ['hold', 1, true, null], ['release', -1, true, null], ['charge', 1, true, null],
    ['hold', -1, false, null], ['release', 1, false, null], ['charge', -1, false, null],
    ['topup', 1, true, 'key'], ['topup', 1, false, null],
]);

it('enforces one entry of each kind per generation', function (string $kind, int $cents) {
    $generation = Generation::factory()->create();
    $row = ['user_id' => $generation->user_id, 'kind' => $kind, 'cents' => $cents, 'generation_id' => $generation->id, 'created_at' => now()];
    DB::table('credit_entries')->insert($row);
    expect(fn () => DB::transaction(fn () => DB::table('credit_entries')->insert($row)))->toThrow(QueryException::class);
})->with([['hold', 0], ['release', 0], ['charge', 0]]);

it('restricts hard deletion of users and generations with ledger history', function () {
    $generation = Generation::factory()->create();
    app(CreditLedger::class)->hold($generation->user, $generation);
    expect(fn () => DB::transaction(fn () => $generation->delete()))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $generation->user->delete()))->toThrow(QueryException::class);
});
