<?php

use App\Models\User;

it('promotes by exact email and succeeds again', function () {
    $user = User::factory()->create(['email' => 'owner@example.com']);
    $this->artisan('user:make-admin', ['email' => $user->email])
        ->expectsOutputToContain('Admin')->assertSuccessful();
    expect($user->refresh()->is_admin)->toBeTrue();
    $this->artisan('user:make-admin', ['email' => $user->email])->assertSuccessful();
    expect($user->refresh()->is_admin)->toBeTrue();
});

it('rejects a differently-cased email without promoting anyone', function () {
    User::factory()->create(['email' => 'owner@example.com']);
    User::factory()->create();

    $this->artisan('user:make-admin', ['email' => 'OWNER@EXAMPLE.COM'])
        ->expectsOutputToContain('User not found')->assertFailed();

    expect(User::where('is_admin', true)->count())->toBe(0);
});

it('fails visibly for an unknown email without changing users', function () {
    $user = User::factory()->create();
    $this->artisan('user:make-admin', ['email' => 'missing@example.com'])
        ->expectsOutputToContain('User not found')->assertFailed();
    expect($user->refresh()->is_admin)->toBeFalse();
});
