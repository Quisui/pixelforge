<?php

use App\Actions\Fortify\CreateNewUser;
use App\Models\CreditEntry;
use App\Models\User;
use Illuminate\Validation\ValidationException;

it('rejects registration with the reserved reviewer email', function (string $reserved, string $email) {
    config(['reviewer.email' => $reserved]);

    $this->postJson(route('register.store'), [
        'name' => 'Attacker', 'email' => $email,
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');

    $this->assertGuest();
    expect(User::count())->toBe(0)->and(CreditEntry::count())->toBe(0);
})->with([
    ['reviewer@pixelforge.test', 'reviewer@pixelforge.test'],
    ['reviewer@pixelforge.test', 'Reviewer@PIXELFORGE.test'],
    ['Operator@Example.test', 'operator@example.test'],
]);

it('enforces the reservation when CreateNewUser is called directly', function () {
    config(['reviewer.email' => 'Reviewer@pixelforge.test']);

    expect(fn () => app(CreateNewUser::class)->create([
        'name' => 'Attacker', 'email' => 'REVIEWER@pixelforge.test',
        'password' => 'password', 'password_confirmation' => 'password',
    ]))->toThrow(ValidationException::class);

    expect(User::count())->toBe(0)->and(CreditEntry::count())->toBe(0);
});

it('rejects changing a profile email to the reserved reviewer email', function (string $reserved, string $email) {
    config(['reviewer.email' => $reserved]);
    $user = User::factory()->create();
    $before = $user->refresh()->getRawOriginal();

    $this->actingAs($user)->patchJson(route('profile.update'), [
        'name' => 'Attacker', 'email' => $email, 'current_password' => 'password',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');

    expect($user->refresh()->getRawOriginal())->toBe($before);
})->with([
    ['reviewer@pixelforge.test', 'reviewer@pixelforge.test'],
    ['reviewer@pixelforge.test', 'Reviewer@PIXELFORGE.test'],
    ['Operator@Example.test', 'operator@example.test'],
]);

it('allows a reviewer to update their name without changing their reserved email', function () {
    config(['reviewer.email' => 'reviewer@pixelforge.test']);
    $user = User::factory()->create(['email' => 'reviewer@pixelforge.test', 'is_admin' => true]);

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Updated reviewer', 'email' => $user->email,
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

    expect($user->refresh()->name)->toBe('Updated reviewer')
        ->and($user->email)->toBe('reviewer@pixelforge.test');
});
