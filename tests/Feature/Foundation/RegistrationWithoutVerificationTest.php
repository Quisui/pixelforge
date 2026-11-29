<?php

use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Laravel\Fortify\Features;

it('registers and logs in without verification and ignores admin input', function () {
    $this->post(route('register.store'), [
        'name' => 'New User',
        'email' => 'new@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'is_admin' => true,
    ])->assertSessionHasNoErrors()->assertRedirect('/dashboard');

    $user = User::where('email', 'new@example.com')->firstOrFail();
    expect($user->is_admin)->toBeFalse();
    expect($user)->not->toBeInstanceOf(MustVerifyEmail::class);
    expect(Features::enabled(Features::emailVerification()))->toBeFalse();
    $this->get(route('dashboard'))->assertOk();
    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
});

it('does not allow admin mass assignment through the model or profile', function () {
    $user = User::factory()->create();
    $user->fill(['is_admin' => true])->save();
    expect($user->refresh()->is_admin)->toBeFalse();
    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Updated', 'email' => $user->email, 'is_admin' => true,
    ])->assertSessionHasNoErrors();
    expect($user->refresh()->is_admin)->toBeFalse();
});
