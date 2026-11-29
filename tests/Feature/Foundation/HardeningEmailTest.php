<?php

use App\Models\User;

it('rejects reserved email domains during registration', function (string $email) {
    config(['fortify.lowercase_usernames' => false]);

    $this->post(route('register.store'), [
        'name' => 'Test User', 'email' => $email,
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => $email]);
})->with(['deleted-123@invalid', 'deleted-123@INVALID', 'deleted-123@InVaLiD']);

it('rejects reserved email domains during profile updates', function (string $email) {
    config(['fortify.lowercase_usernames' => false]);
    $user = User::factory()->create();
    $originalEmail = $user->email;

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name, 'email' => $email, 'current_password' => 'password',
    ])->assertSessionHasErrors('email');

    expect($user->refresh()->email)->toBe($originalEmail);
})->with(['deleted-123@invalid', 'deleted-123@INVALID', 'deleted-123@InVaLiD']);

it('anonymizes with an unguessable email even when the predictable email is occupied', function () {
    $user = User::factory()->create();
    $occupant = User::factory()->create(['email' => 'deleted-'.$user->id.'@invalid']);
    $occupantAttributes = $occupant->refresh()->getAttributes();

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()->assertRedirect('/');

    $this->assertGuest();
    expect($user->refresh()->email)->toMatch('/^deleted-[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}@invalid$/');
    expect($user->anonymized_at)->not->toBeNull();
    expect($occupant->refresh()->getAttributes())->toBe($occupantAttributes);
});
