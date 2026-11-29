<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

it('requires verification after registration and login and ignores admin input', function () {
    Notification::fake();

    $this->post(route('register.store'), [
        'name' => 'New User',
        'email' => 'new@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'is_admin' => true,
    ])->assertSessionHasNoErrors()->assertRedirect('/dashboard');

    $user = User::where('email', 'new@example.com')->firstOrFail();
    expect($user->is_admin)->toBeFalse();
    expect($user)->toBeInstanceOf(MustVerifyEmail::class);
    expect($user->email_verified_at)->toBeNull();
    expect(Features::enabled(Features::emailVerification()))->toBeTrue();
    Notification::assertSentTo($user, VerifyEmail::class);
    $this->get(route('dashboard'))->assertRedirect('/email/verify');
    $this->get('/email/verify')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/VerifyEmail'));
    $this->get(route('security.edit'))->assertRedirect('/email/verify');
    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertRedirect('/email/verify');
    $this->get(route('security.edit'))->assertRedirect('/email/verify');
});

it('blocks unverified users from dashboard and security even after password confirmation', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $this->get(route('dashboard'))->assertRedirect('/email/verify');
    $this->get(route('security.edit'))->assertRedirect('/email/verify');

    $this->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('settings/Profile')->where('mustVerifyEmail', true));
});

it('allows verified users to reach dashboard and security', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $this->get(route('dashboard'))->assertOk();
    $this->get(route('security.edit'))->assertOk();
});

it('blocks unverified users from enrolling second factors directly', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $this->postJson(route('two-factor.enable'))->assertForbidden();
    $this->postJson(route('two-factor.confirm'), ['code' => '123456'])->assertForbidden();
    $this->getJson(route('passkey.registration-options'))->assertForbidden();
    $this->postJson(route('passkey.store'), [])->assertForbidden();

    expect($user->refresh()->two_factor_secret)->toBeNull();
    expect($user->two_factor_recovery_codes)->toBeNull();
    expect($user->two_factor_confirmed_at)->toBeNull();
    $this->assertDatabaseMissing('passkeys', ['user_id' => $user->id]);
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
