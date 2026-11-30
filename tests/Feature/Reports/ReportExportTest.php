<?php

use App\Models\Generation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpFoundation\StreamedResponse;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-30', 'UTC'));
    Queue::fake();
    Http::preventStrayRequests();
    config(['services.pixelforge.api_key' => 'export-key']);
    $this->actingAs(User::factory()->create(['is_admin' => true]));
});

it('streams exact daily CSV bytes including signed nano drift and range total', function () {
    Generation::factory()->succeeded()->create(['completed_at' => '2026-11-01', 'provider_cost_nano' => 13760000, 'charged_cents' => 2]);
    Http::fake(['*' => Http::response(['data' => [['date' => '2026-11-01', 'cost_usd' => '0.013759999'], ['date' => '2026-11-02', 'cost_usd' => '0.000000000']]])]);
    $response = $this->get('/admin/report/export?table=daily&start=2026-11-01&end=2026-11-02')->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertDownload('pixelforge-report-daily-2026-11-01_2026-11-02.csv');
    expect($response->baseResponse)->toBeInstanceOf(StreamedResponse::class);
    expect($response->streamedContent())->toBe(
        "date,generations,charged_cents,charged_usd,provider_cost_usd,profit_usd,pixelforge_cost_usd,difference_usd\r\n".
        "2026-11-01,1,2,$0.02,0.013760000,0.006240000,0.013759999,-0.000000001\r\n".
        "2026-11-02,0,0,$0.00,0.000000000,0.000000000,0.000000000,0.000000000\r\n".
        "total,1,2,$0.02,0.013760000,0.006240000,0.013759999,-0.000000001\r\n"
    );
    Http::assertSentCount(1);
});

it('leaves unavailable usage CSV cells blank', function () {
    Http::fake(['*' => Http::response([], 500)]);
    $response = $this->get('/admin/report/export?table=daily&start=2026-11-01&end=2026-11-01')->assertOk();
    expect($response->streamedContent())->toBe(
        "date,generations,charged_cents,charged_usd,provider_cost_usd,profit_usd,pixelforge_cost_usd,difference_usd\r\n".
        "2026-11-01,0,0,$0.00,0.000000000,0.000000000,,\r\n".
        "total,0,0,$0.00,0.000000000,0.000000000,,\r\n"
    );
});

it('exports rectangular per-user CSV with anonymization and safe text quoting', function () {
    $a = User::factory()->create(['name' => '=cmd', 'email' => '+x@example.test']);
    $b = User::factory()->create();
    $c = User::factory()->create(['name' => "A, \"B\"\nC", 'email' => 'c@example.test']);
    foreach ([$a, $b, $c] as $user) {
        Generation::factory()->succeeded()->for($user)->create(['completed_at' => '2026-11-01', 'provider_cost_nano' => 4000000, 'charged_cents' => 1]);
    }
    $b->anonymize();
    $response = $this->get('/admin/report/export?table=users&start=2026-11-01&end=2026-11-01')->assertOk()
        ->assertDownload('pixelforge-report-users-2026-11-01_2026-11-01.csv');
    expect($response->streamedContent())->toBe(
        "user_id,name,email,generations,charged_cents,charged_usd,provider_cost_usd,profit_usd\r\n".
        "{$a->id},'=cmd,'+x@example.test,1,1,$0.01,0.004000000,0.006000000\r\n".
        "{$b->id},\"Deleted user\",,1,1,$0.01,0.004000000,0.006000000\r\n".
        "{$c->id},\"A, \"\"B\"\"\nC\",c@example.test,1,1,$0.01,0.004000000,0.006000000\r\n".
        "total,,,3,3,$0.03,0.012000000,0.018000000\r\n"
    );
    Http::assertNothingSent();
});

it('neutralizes formula prefixes in exported names', function (string $name) {
    $user = User::factory()->create(['name' => $name]);
    Generation::factory()->succeeded()->for($user)->create(['completed_at' => '2026-11-01']);
    $csv = $this->get('/admin/report/export?table=users&start=2026-11-01&end=2026-11-01')->assertOk()->streamedContent();
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, $csv);
    rewind($stream);
    fgetcsv($stream, escape: '');
    expect(fgetcsv($stream, escape: '')[1])->toBe("'".$name);
    fclose($stream);
})->with(['=cmd', '+1', '-1', '@x', "\t=cmd", ' =cmd']);

it('validates export table before any work', function (string $query) {
    $this->getJson('/admin/report/export?'.$query)->assertUnprocessable()->assertJsonValidationErrors('table');
    Http::assertNothingSent();
})->with(['table=all', '', 'table[]=daily']);
