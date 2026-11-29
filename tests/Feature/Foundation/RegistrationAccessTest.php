<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

it('opens the dashboard immediately after registration and login and ignores admin input', function () {
    Notification::fake();
    $this->post(route('register.store'), [
        'name' => 'New User', 'email' => 'new@example.com',
        'password' => 'password', 'password_confirmation' => 'password', 'is_admin' => true,
    ])->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $user = User::where('email', 'new@example.com')->firstOrFail();
    expect($user->is_admin)->toBeFalse();
    expect($user->email_verified_at)->toBeNull();
    Notification::assertNothingSent();
    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertOk();
    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.edit'))->assertOk();
    $this->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('settings/Profile')->missing('mustVerifyEmail'));
    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertOk();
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
