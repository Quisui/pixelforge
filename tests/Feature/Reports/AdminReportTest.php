<?php

use App\Models\Generation;
use App\Models\User;
use App\Reports\AdminReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('aggregates once by UTC completion day and user with exact money and matching totals', function () {
    $a = User::factory()->create(['name' => 'Ada', 'email' => 'ada@example.test']);
    $b = User::factory()->create(['name' => 'Bea']);
    $c = User::factory()->create();
    foreach ([[13760000, 2, '2026-11-01 12:00:00+00'], [4000000, 1, '2026-11-01 23:59:59+00']] as [$cost, $charge, $date]) {
        Generation::factory()->succeeded()->for($a)->create(['provider_cost_nano' => $cost, 'charged_cents' => $charge, 'completed_at' => $date, 'created_at' => '2026-10-30']);
    }
    Generation::factory()->succeeded()->for($b)->create(['provider_cost_nano' => 4000000, 'charged_cents' => 1, 'completed_at' => '2026-11-02 00:00:00+00']);
    Generation::factory()->succeeded()->for($c)->create(['provider_cost_nano' => 4000000, 'charged_cents' => 1, 'completed_at' => '2026-11-02 00:01:00+00']);
    $c->anonymize();
    foreach (['pending', 'submitting', 'queued', 'processing', 'failed'] as $state) {
        Generation::factory()->{$state}()->create(['created_at' => '2026-11-01', 'completed_at' => $state === 'failed' ? '2026-11-01' : null]);
    }
    foreach (['2026-10-31 23:59:59+00', '2026-11-04 00:00:00+00'] as $date) {
        Generation::factory()->succeeded()->for($a)->create(['completed_at' => $date]);
    }
    config(['app.timezone' => 'America/Guatemala']);
    DB::statement("SET LOCAL TIME ZONE 'Asia/Tokyo'");
    DB::enableQueryLog();
    DB::flushQueryLog();
    $report = app(AdminReport::class)->build(CarbonImmutable::parse('2026-11-01', 'UTC'), CarbonImmutable::parse('2026-11-03', 'UTC'), [
        '2026-11-01' => 17760000, '2026-11-02' => 8000000, '2026-11-03' => 0,
    ]);
    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect($queries)->toHaveCount(2);
    expect($report['daily']['rows'])->toHaveCount(3);
    $first = $report['daily']['rows'][0];
    expect($first)->toMatchArray([
        'date' => '2026-11-01', 'generations' => 2, 'charged_cents' => 3, 'provider_nano' => 17760000, 'profit_nano' => 12240000,
        'charged_label' => '$0.03', 'provider_label' => '0.017760000', 'profit_label' => '0.012240000',
        'reported_nano' => 17760000, 'difference_nano' => 0, 'comparison' => 'match',
    ]);
    expect($report['daily']['rows'][1])->toMatchArray(['date' => '2026-11-02', 'generations' => 2, 'provider_nano' => 8000000]);
    expect($report['daily']['rows'][2])->toMatchArray(['date' => '2026-11-03', 'generations' => 0, 'charged_cents' => 0, 'provider_nano' => 0, 'profit_nano' => 0, 'comparison' => 'match']);
    expect($report['daily']['total'])->toMatchArray(['generations' => 4, 'charged_cents' => 5, 'provider_nano' => 25760000, 'profit_nano' => 24240000, 'reported_nano' => 25760000, 'difference_nano' => 0, 'comparison' => 'match']);
    expect(array_column($report['users']['rows'], 'user_id'))->toBe([$a->id, $b->id, $c->id]);
    expect($report['users']['rows'][0])->toMatchArray(['label' => 'Ada', 'email' => 'ada@example.test', 'charged_label' => '$0.03']);
    expect($report['users']['rows'][2])->toMatchArray(['label' => 'Deleted user', 'email' => null]);
    foreach (['generations', 'charged_cents', 'provider_nano', 'profit_nano'] as $field) {
        expect($report['users']['total'][$field])->toBe($report['daily']['total'][$field])->toBeInt();
    }
});

it('keeps exact signed differences and flags possible midnight shifts only when the full range matches', function (array $usage, array $comparisons, string $total) {
    Generation::factory()->succeeded()->create(['provider_cost_nano' => 13760000, 'charged_cents' => 2, 'completed_at' => '2026-11-01']);
    Generation::factory()->succeeded()->create(['provider_cost_nano' => 4000000, 'charged_cents' => 1, 'completed_at' => '2026-11-02']);
    $report = app(AdminReport::class)->build(CarbonImmutable::parse('2026-11-01', 'UTC'), CarbonImmutable::parse('2026-11-02', 'UTC'), $usage);
    expect(array_column($report['daily']['rows'], 'comparison'))->toBe($comparisons)
        ->and($report['daily']['total']['comparison'])->toBe($total);
    if (isset($usage['2026-11-01'])) {
        expect($report['daily']['rows'][0]['difference_label'])->toBe('+0.000000001');
    }
})->with([
    [['2026-11-01' => 13760001, '2026-11-02' => 3999999], ['possible midnight shift', 'possible midnight shift'], 'match'],
    [['2026-11-01' => 13760001, '2026-11-02' => 4000000], ['difference', 'match'], 'difference'],
    [['2026-11-01' => 13760001], ['difference', 'unavailable'], 'unavailable'],
]);

it('does not turn missing usage into zero or a partial range total', function (?array $usage) {
    $report = app(AdminReport::class)->build(CarbonImmutable::parse('2026-11-01', 'UTC'), CarbonImmutable::parse('2026-11-02', 'UTC'), $usage);
    expect($report['daily']['rows'][1])->toMatchArray(['reported_nano' => null, 'difference_nano' => null, 'reported_label' => null, 'difference_label' => null, 'comparison' => 'unavailable']);
    expect($report['daily']['total'])->toMatchArray(['generations' => 0, 'charged_cents' => 0, 'provider_nano' => 0, 'profit_nano' => 0, 'reported_nano' => null, 'comparison' => 'unavailable']);
    expect($report['users']['rows'])->toBe([])->and($report['users']['total']['charged_label'])->toBe('$0.00')
        ->and($report['usage_available'])->toBeFalse();
})->with([[null], [[]], [['2026-11-01' => 0]]]);

it('includes range start at exactly midnight UTC and excludes the preceding second', function () {
    foreach (['2026-10-31T23:59:59Z', '2026-11-01T00:00:00Z'] as $date) {
        Generation::factory()->succeeded()->create(['completed_at' => $date, 'provider_cost_nano' => 4000000, 'charged_cents' => 1]);
    }
    DB::statement("SET LOCAL TIME ZONE 'Asia/Tokyo'");
    $report = app(AdminReport::class)->build(CarbonImmutable::parse('2026-11-01', 'UTC'), CarbonImmutable::parse('2026-11-01', 'UTC'), ['2026-11-01' => 4000000]);
    expect($report['daily']['rows'][0])->toMatchArray(['date' => '2026-11-01', 'generations' => 1, 'charged_cents' => 1, 'provider_nano' => 4000000, 'comparison' => 'match']);
    expect($report['daily']['total']['generations'])->toBe(1)->and($report['users']['rows'])->toHaveCount(1);
});
