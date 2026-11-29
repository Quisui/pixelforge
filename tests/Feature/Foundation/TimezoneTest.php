<?php

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('uses the Postgres test database in UTC with timezone-aware timestamps', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql');
    expect(DB::connection()->getDatabaseName())->toStartWith('pixelforge_test');
    expect(config('app.timezone'))->toBe('UTC');
    $columns = DB::select("select table_name, column_name, data_type from information_schema.columns where table_schema = 'public' and data_type like 'timestamp%'");
    expect($columns)->not->toBeEmpty();
    foreach ($columns as $column) {
        expect($column->data_type)->toBe('timestamp with time zone', $column->table_name.'.'.$column->column_name);
    }
});

it('defaults users to non-admin with no anonymization timestamp', function () {
    $user = User::factory()->create()->refresh();
    expect($user->is_admin)->toBeFalse();
    expect($user->anonymized_at)->toBeNull();
});

it('writes UTC instants using a UTC Postgres session', function () {
    expect(DB::selectOne('SHOW timezone')->TimeZone)->toBe('UTC');
    $this->travelTo(Carbon::parse('2026-11-28 12:00:00', 'UTC'));
    $user = User::factory()->create();
    $stored = DB::selectOne('SELECT extract(epoch from created_at)::bigint AS epoch FROM users WHERE id = ?', [$user->id]);
    expect((int) $stored->epoch)->toBe(now()->timestamp);
});

it('reverses and reapplies the foundation columns without removing users', function () {
    $user = User::factory()->create()->refresh();
    $createdAt = $user->created_at->toIso8601String();
    $migration = require database_path('migrations/2026_11_28_000000_add_is_admin_and_anonymized_at_to_users.php');
    $migration->down();
    expect(Schema::hasColumn('users', 'is_admin'))->toBeFalse();
    expect(Schema::hasColumn('users', 'anonymized_at'))->toBeFalse();
    $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => $user->email]);
    $migration->up();
    $user->refresh();
    expect($user->is_admin)->toBeFalse();
    expect($user->anonymized_at)->toBeNull();
    expect($user->created_at->toIso8601String())->toBe($createdAt);
});
