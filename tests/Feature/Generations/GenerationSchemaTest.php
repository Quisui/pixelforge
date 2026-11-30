<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

it('inserts each factory state with proper casts and ownership', function (string $state) {
    $generation = Generation::factory()->{$state}()->create();
    expect($generation->refresh()->status)->toBe(GenerationStatus::from($state))
        ->and($generation->user->generations()->sole()->id)->toBe($generation->id)
        ->and($generation->reference_images)->toBeArray()
        ->and(Schema::hasColumn('generations', 'metadata'))->toBeFalse();
    if ($generation->status->isFinal()) {
        expect($generation->completed_at)->not->toBeNull()
            ->and($generation->charged_cents)->toBeInt()
            ->and($generation->provider_cost_nano)->toBeInt();
    }
})->with(['pending', 'submitting', 'queued', 'processing', 'succeeded', 'failed']);

it('enforces state and money invariants in PostgreSQL', function (array $changes) {
    $generation = Generation::factory()->create();
    expect(fn () => DB::transaction(fn () => DB::table('generations')->where('id', $generation->id)->update($changes)))
        ->toThrow(QueryException::class);
})->with([
    [['status' => 'bogus']], [['provider_cost_nano' => -1]], [['charged_cents' => -1]],
    [['status' => 'failed', 'provider_cost_nano' => 0, 'charged_cents' => 1, 'completed_at' => '2026-11-29']],
    [['status' => 'failed', 'provider_cost_nano' => 1, 'charged_cents' => 0, 'completed_at' => '2026-11-29']],
    [['status' => 'succeeded']],
    [['status' => 'succeeded', 'provider_cost_nano' => 0, 'charged_cents' => 0]],
    [['status' => 'succeeded', 'completed_at' => '2026-11-29', 'charged_cents' => 0]],
]);

it('allows null provider ids but refuses duplicate assigned ids', function () {
    Generation::factory()->count(2)->create();
    Generation::factory()->create(['pixelforge_id' => 'gen_unique']);
    expect(fn () => DB::transaction(fn () => Generation::factory()->create(['pixelforge_id' => 'gen_unique'])))
        ->toThrow(QueryException::class);
});

it('restricts hard deletion of users with generations', function () {
    $generation = Generation::factory()->create();
    expect(fn () => DB::transaction(fn () => DB::table('users')->where('id', $generation->user_id)->delete()))
        ->toThrow(QueryException::class);
    expect($generation->fresh())->not->toBeNull();
});

it('keeps generation records byte-identical when anonymizing their user', function () {
    $generation = Generation::factory()->processing()->create();
    $before = DB::table('generations')->where('id', $generation->id)->first();
    $generation->user->anonymize();
    expect(DB::table('generations')->where('id', $generation->id)->first())->toEqual($before);
});

it('rejects nonzero money on raw inserts unless succeeded', function (string $status, ?int $cost, ?int $charge) {
    $row = Generation::factory()->create()->refresh()->getRawOriginal();
    $row = array_replace($row, [
        'id' => (string) Str::uuid(), 'status' => $status, 'provider_cost_nano' => $cost,
        'charged_cents' => $charge, 'completed_at' => '2026-11-29',
    ]);
    expect(fn () => DB::transaction(fn () => DB::table('generations')->insert($row)))->toThrow(QueryException::class);
})->with(['pending', 'submitting', 'queued', 'processing', 'failed'])
    ->with([[1, 0], [0, 1], [1, 1], [null, 1], [1, null]]);

it('requires both money values on raw succeeded inserts', function (?int $cost, ?int $charge) {
    $row = Generation::factory()->create()->refresh()->getRawOriginal();
    $row = array_replace($row, [
        'id' => (string) Str::uuid(), 'status' => 'succeeded', 'provider_cost_nano' => $cost,
        'charged_cents' => $charge, 'completed_at' => '2026-11-29',
    ]);
    expect(fn () => DB::transaction(fn () => DB::table('generations')->insert($row)))->toThrow(QueryException::class);
})->with([[null, null], [null, 0], [0, null]]);

it('allows zero money in every state and positive money only on succeeded raw inserts', function (string $status) {
    $row = Generation::factory()->create()->refresh()->getRawOriginal();
    $id = (string) Str::uuid();
    DB::table('generations')->insert(array_replace($row, [
        'id' => $id, 'status' => $status, 'provider_cost_nano' => $status === 'succeeded' ? 373875000 : 0,
        'charged_cents' => $status === 'succeeded' ? 47 : 0, 'completed_at' => '2026-11-29',
    ]));
    expect(DB::table('generations')->where('id', $id)->value('charged_cents'))->toBe($status === 'succeeded' ? 47 : 0);
})->with(['pending', 'submitting', 'queued', 'processing', 'failed', 'succeeded']);
