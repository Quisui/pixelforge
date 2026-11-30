<?php

use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rules\Password;

beforeEach(function () {
    config(['reviewer.email' => 'reviewer@pixelforge.test', 'reviewer.password' => null]);
    Http::preventStrayRequests();
});

it('creates an unverified admin with one topup and prints a generated password once', function () {
    expect(Artisan::call('reviewer:create'))->toBe(0);
    $output = Artisan::output();
    preg_match('/Password: (\S+)/', $output, $matches);
    $password = $matches[1] ?? '';
    $user = User::sole();
    expect(strlen($password))->toBe(24)
        ->and(substr_count($output, $password))->toBe(1)
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and($user->email)->toBe('reviewer@pixelforge.test')
        ->and($user->is_admin)->toBeTrue()->and($user->email_verified_at)->toBeNull()
        ->and(CreditEntry::sole()->only(['cents', 'request_key']))->toBe(['cents' => 1000, 'request_key' => 'reviewer'])
        ->and(Generation::count())->toBe(0);
    $hash = $user->password;
    expect(Artisan::call('reviewer:create'))->toBe(0);
    expect(Artisan::output())->not->toContain('Password:');
    expect($user->refresh()->password)->toBe($hash)->and(CreditEntry::count())->toBe(1);
});

it('uses configured passwords without printing them and updates only when requested', function () {
    config(['reviewer.password' => 'Test-only-Password-007!']);
    expect(Artisan::call('reviewer:create'))->toBe(0);
    expect(Artisan::output())->not->toContain(config('reviewer.password'));
    $user = User::sole();
    expect(Hash::check(config('reviewer.password'), $user->password))->toBeTrue();
    config(['reviewer.password' => 'Different-test-Password-007!']);
    expect(Artisan::call('reviewer:create'))->toBe(0);
    expect(Hash::check(config('reviewer.password'), $user->refresh()->password))->toBeTrue();
    config(['reviewer.password' => null]);
    $hash = $user->password;
    expect(Artisan::call('reviewer:create', ['--reset-password' => true]))->toBe(0);
    expect(Artisan::output())->toContain('Password:');
    expect($user->refresh()->password)->not->toBe($hash)->and(CreditEntry::count())->toBe(1);
});

it('requires force before promoting an existing normal account', function () {
    $user = User::factory()->create(['email' => 'normal@example.test']);
    $this->artisan('reviewer:create', ['--email' => $user->email])->expectsOutputToContain('--force')->assertFailed();
    expect($user->refresh()->is_admin)->toBeFalse()->and(CreditEntry::count())->toBe(0);
    $hash = $user->password;
    $this->artisan('reviewer:create', ['--email' => $user->email, '--force' => true])->assertSuccessful();
    expect($user->refresh()->is_admin)->toBeTrue()->and($user->password)->toBe($hash);
});

it('rejects invalid emails before any write', function (?string $email) {
    config(['reviewer.email' => $email]);
    $this->artisan('reviewer:create')->expectsOutputToContain('email')->assertFailed();
    expect(User::count())->toBe(0)->and(CreditEntry::count())->toBe(0);
})->with([null, '', 'not-email', 'deleted-user@invalid', str_repeat('a', 250).'@example.test']);

it('refuses anonymized accounts even with force', function () {
    $user = User::factory()->create(['email' => 'old@example.test', 'anonymized_at' => now()]);
    $this->artisan('reviewer:create', ['--email' => $user->email, '--force' => true])->assertFailed();
    expect($user->refresh()->is_admin)->toBeFalse()->and(CreditEntry::count())->toBe(0);
});

it('validates configured passwords with the app password rule before writing', function () {
    Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->symbols());
    config(['reviewer.password' => 'short']);
    $this->artisan('reviewer:create')->expectsOutputToContain('password')->assertFailed();
    expect(User::count())->toBe(0)->and(CreditEntry::count())->toBe(0);
});

it('generates a password when the optional environment value is blank', function () {
    config(['reviewer.password' => '']);
    $this->artisan('reviewer:create')->expectsOutputToContain('Password:')->assertSuccessful();
    expect(User::count())->toBe(1);
});

it('normalizes reviewer email to match Fortify login and existing users', function () {
    config(['reviewer.password' => 'Test-only-Password-007!']);
    $this->artisan('reviewer:create', ['--email' => 'Reviewer@PIXELFORGE.test'])->assertSuccessful();
    $user = User::sole();
    expect($user->email)->toBe('reviewer@pixelforge.test');
    $this->post('/login', ['email' => 'Reviewer@PIXELFORGE.test', 'password' => config('reviewer.password')])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($user);
    $this->artisan('reviewer:create')->assertSuccessful();
    expect(User::count())->toBe(1)->and(CreditEntry::count())->toBe(1);
});
