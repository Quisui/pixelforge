<?php

use App\Models\Generation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Monolog\Handler\TestHandler;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-30 01:00:00 UTC'));
    config(['services.pixelforge.api_key' => 'private-report-008', 'services.pixelforge.webhook_secret' => 'private-webhook-008', 'inertia.ssr.enabled' => false]);
    Queue::fake();
    Http::preventStrayRequests();

});

it('redirects guests and forbids non-admins before report work', function (string $url) {
    $this->get($url)->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    Http::assertNothingSent();
})->with(['/admin/report', '/admin/report/export?table=daily', '/admin/report/export?table=users']);

it('renders exact page money and fetches usage anew on every request', function () {
    Http::fake(['*/usage*' => Http::response(['data' => [
        ['date' => '2026-11-01', 'cost_usd' => '0.017760001'],
        ['date' => '2026-11-02', 'cost_usd' => '0.000000000'],
    ]])]);
    $user = User::factory()->create(['is_admin' => true]);
    foreach ([[13760000, 2], [4000000, 1]] as [$nano, $cents]) {
        Generation::factory()->succeeded()->for($user)->create(['provider_cost_nano' => $nano, 'charged_cents' => $cents, 'completed_at' => '2026-11-01']);
    }
    for ($i = 0; $i < 2; $i++) {
        $response = $this->actingAs($user)->get('/admin/report?start=2026-11-01&end=2026-11-02')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Report')->where('range.start', '2026-11-01')->where('range.end', '2026-11-02')->where('range.days', 2)
            ->where('daily.rows.0.charged_label', '$0.03')->where('daily.rows.0.provider_label', '0.017760000')->where('daily.rows.0.profit_label', '0.012240000')
            ->where('daily.rows.0.reported_label', '0.017760001')->where('daily.rows.0.difference_label', '+0.000000001')->where('daily.rows.0.comparison', 'difference')
            ->where('daily.total.difference_label', '+0.000000001')->where('users.total.charged_cents', 3)->where('usage_available', true));
        expect($response->getContent())->not->toContain('private-report-008', 'private-webhook-008');
    }
    Http::assertSentCount(2);
    $user->forceFill(['is_admin' => false])->save();
    $this->get('/admin/report')->assertForbidden();
    Http::assertSentCount(2);
});

it('defaults to seven UTC days even when app time is yesterday locally', function () {
    Http::fake(['*' => Http::response(['data' => []])]);
    config(['app.timezone' => 'America/Guatemala']);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin/report')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('range.start', '2026-11-24')->where('range.end', '2026-11-30')->where('range.days', 7)->has('daily.rows', 7));
});

it('accepts one or exactly 92 inclusive days', function (string $start, string $end, int $days) {
    Http::fake(['*' => Http::response(['data' => []])]);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin/report?'.http_build_query(compact('start', 'end')))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('range.days', $days)->has('daily.rows', $days));
    Http::assertSentCount(1);
})->with([['2026-08-31', '2026-11-30', 92], ['2026-11-30', '2026-11-30', 1]]);

it('rejects invalid ranges before aggregate queries or provider requests', function (array $range, string $field) {
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    DB::enableQueryLog();
    DB::flushQueryLog();
    foreach (['/admin/report', '/admin/report/export?table=daily'] as $url) {
        $this->getJson($url.(str_contains($url, '?') ? '&' : '?').http_build_query($range))->assertUnprocessable()->assertJsonValidationErrors($field);
    }
    $queries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], '"generations"'));
    DB::disableQueryLog();
    expect($queries)->toBeEmpty();
    Http::assertNothingSent();
})->with([
    [['start' => '2026-08-30', 'end' => '2026-11-30'], 'end'],
    [['start' => '2026-11-02', 'end' => '2026-11-01'], 'end'],
    [['start' => '2026-11-01'], 'end'], [['end' => '2026-11-01'], 'start'],
    [['start' => '', 'end' => '2026-11-01'], 'start'],
    [['start' => '2026-13-01', 'end' => '2026-11-01'], 'start'],
    [['start' => '2026-02-30', 'end' => '2026-11-01'], 'start'],
    [['start' => '30-11-2026', 'end' => '2026-11-30'], 'start'],
    [['start' => '2026-11-30', 'end' => '2026-12-01'], 'end'],
    [['start' => ['2026-11-30'], 'end' => '2026-11-30'], 'start'],
]);

it('explains the 92 day bound and exposes shared admin state', function (bool $admin) {
    $user = User::factory()->create(['is_admin' => $admin]);
    $this->actingAs($user)->get('/generate')->assertInertia(fn (Assert $page) => $page->where('auth.user.is_admin', $admin));
    if ($admin) {
        $this->getJson('/admin/report?start=2026-08-30&end=2026-11-30')->assertUnprocessable()->assertJsonPath('errors.end.0', 'The range must cover at most 92 days.');
    }
})->with([true, false]);

it('degrades usage failures without losing local money or exposing secrets in logs', function (string $failure) {
    Http::fake(fn () => match ($failure) {
        'timeout' => throw new ConnectionException('private-report-008 private-webhook-008'),
        'unexpected' => throw new RuntimeException('private-report-008 private-webhook-008'),
        'malformed' => Http::response('private-report-008 private-webhook-008'),
        default => Http::response(['error' => ['code' => 'invalid_api_key', 'message' => 'private-report-008 private-webhook-008']], (int) $failure),
    });
    Generation::factory()->succeeded()->create(['provider_cost_nano' => 13760000, 'charged_cents' => 2, 'completed_at' => '2026-11-01']);
    $handler = new TestHandler;
    Log::getLogger()->pushHandler($handler);
    try {
        $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/admin/report?start=2026-11-01&end=2026-11-02')
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('usage_available', false)->where('daily.total.reported_nano', null)
            ->where('daily.total.provider_label', '0.013760000')->where('daily.rows.0.comparison', 'unavailable'));
        expect($response->getContent().json_encode($handler->getRecords()))->not->toContain('private-report-008', 'private-webhook-008');
    } finally {
        Log::getLogger()->popHandler();
    }
})->with(['401', '429', '500', '503', 'timeout', 'malformed', 'unexpected']);

it('shares a ten request per minute report limit across page and exports per admin', function (string $url) {
    Http::fake(['*' => Http::response(['data' => []])]);
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin);
    for ($i = 0; $i < 10; $i++) {
        $this->get($i % 2 === 0 ? '/admin/report' : '/admin/report/export?table=daily')->assertOk();
    }
    Http::assertSentCount(10);
    $this->get($url)->assertTooManyRequests();
    Http::assertSentCount(10);
    $this->actingAs(User::factory()->create(['is_admin' => true]))->get($url)->assertOk();
    Http::assertSentCount(str_contains($url, 'table=users') ? 10 : 11);
    $this->travel(61)->seconds();
    $this->actingAs($admin)->get('/admin/report')->assertOk();
    Http::assertSentCount(str_contains($url, 'table=users') ? 11 : 12);
})->with(['/admin/report', '/admin/report/export?table=daily', '/admin/report/export?table=users']);

it('keeps report and daily export available without an API key', function (string $url) {
    config(['services.pixelforge.api_key' => null]);
    Generation::factory()->succeeded()->create(['provider_cost_nano' => 13760000, 'charged_cents' => 2, 'completed_at' => '2026-11-01']);
    $response = $this->actingAs(User::factory()->create(['is_admin' => true]))->get($url.'&start=2026-11-01&end=2026-11-01')->assertOk();
    if (str_contains($url, 'export')) {
        expect($response->streamedContent())->toContain('2026-11-01,1,2,$0.02,0.013760000,0.006240000,,');
    } else {
        $response->assertInertia(fn (Assert $page) => $page->where('usage_available', false)
            ->where('daily.total.provider_label', '0.013760000')->where('daily.total.reported_nano', null)
            ->where('daily.rows.0.comparison', 'unavailable'));
    }
    Http::assertNothingSent();
})->with(['/admin/report?', '/admin/report/export?table=daily']);
