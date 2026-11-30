<?php

use App\Credits\CreditLedger;
use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use App\Reviewer\ReviewerAccount;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rules\Password;

beforeEach(function () {
    config(['reviewer.email' => 'reviewer@pixelforge.test', 'reviewer.password' => null]);
    Http::preventStrayRequests();
});

it('prints generated password bytes unchanged by console formatting', function () {
    $password = 'Review007!\\<tag>\\>abcdef';
    $this->app->instance(ReviewerAccount::class, new ReviewerAccount(
        $this->app->make(CreditLedger::class), fn () => $password,
    ));

    expect(Artisan::call('reviewer:create'))->toBe(0);
    preg_match('/^Password: (.*)$/m', Artisan::output(), $matches);
    $printed = $matches[1] ?? '';

    expect($printed)->toBe($password)
        ->and(Hash::check($printed, User::sole()->password))->toBeTrue();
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

it('requires force before promoting an existing normal account', function (array $options, string $email) {
    $user = User::factory()->create(['email' => $email]);
    DB::table('sessions')->insert(['id' => 'attacker', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $before = $user->refresh()->getRawOriginal();
    $sessions = DB::table('sessions')->get()->toArray();

    $this->artisan('reviewer:create', $options)->expectsOutputToContain('Existing account is not admin. Use --force')->assertFailed();

    expect($user->refresh()->is_admin)->toBeFalse()
        ->and($user->getRawOriginal())->toBe($before)
        ->and(DB::table('sessions')->get()->toArray())->toEqual($sessions)
        ->and(CreditEntry::count())->toBe(0);
})->with([
    'configured email' => [[], 'reviewer@pixelforge.test'],
    'email override' => [['--email' => 'override@example.test'], 'override@example.test'],
]);

it('resets credentials and revokes attacker sessions when forced to promote', function (?string $configuredPassword) {
    config(['reviewer.password' => $configuredPassword]);
    $user = User::factory()->create(['email' => 'reviewer@pixelforge.test']);
    $other = User::factory()->create();
    DB::table('sessions')->insert([
        ['id' => 'attacker-one', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'attacker-two', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'other-user', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
    ]);
    $hash = $user->password;

    expect(Artisan::call('reviewer:create', ['--force' => true]))->toBe(0);
    $output = Artisan::output();
    preg_match('/Password: (\S+)/', $output, $matches);
    $password = $configuredPassword ?? ($matches[1] ?? '');

    expect($user->refresh()->is_admin)->toBeTrue()
        ->and($user->password)->not->toBe($hash)
        ->and(Hash::check('password', $user->password))->toBeFalse()
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and($user->remember_token)->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('id', 'other-user')->exists())->toBeTrue()
        ->and($user->creditEntries()->sole()->only(['cents', 'request_key']))->toBe(['cents' => 1000, 'request_key' => 'reviewer']);
    if ($configuredPassword !== null) {
        expect($output)->not->toContain($configuredPassword);
    } else {
        expect(strlen($password))->toBe(24);
    }

    $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->assertGuest();

    $this->artisan('reviewer:create')->assertSuccessful();
    expect($user->creditEntries()->count())->toBe(1)
        ->and($user->creditEntries()->sole()->cents)->toBe(1000);
})->with([null, 'Configured-Reviewer-Password-007!']);

it('rolls promotion back if session revocation fails', function () {
    $user = User::factory()->create(['email' => 'reviewer@pixelforge.test']);
    DB::table('sessions')->insert(['id' => 'attacker', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $before = $user->refresh()->getRawOriginal();
    DB::statement("CREATE FUNCTION reject_reviewer_revocation() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'revocation rejected'; END $$");
    DB::statement('CREATE TRIGGER reject_reviewer_revocation BEFORE DELETE ON sessions FOR EACH ROW EXECUTE FUNCTION reject_reviewer_revocation()');

    expect(fn () => Artisan::call('reviewer:create', ['--force' => true]))->toThrow(QueryException::class);

    expect($user->refresh()->getRawOriginal())->toBe($before)
        ->and(DB::table('sessions')->where('id', 'attacker')->exists())->toBeTrue()
        ->and(CreditEntry::count())->toBe(0);
});

it('rolls credentials and session revocation back if reviewer funding fails', function () {
    $user = User::factory()->create(['email' => 'reviewer@pixelforge.test']);
    DB::table('sessions')->insert(['id' => 'attacker', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $before = $user->refresh()->getRawOriginal();
    DB::statement("CREATE FUNCTION reject_reviewer_credit() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'credit rejected'; END $$");
    DB::statement('CREATE TRIGGER reject_reviewer_credit BEFORE INSERT ON credit_entries FOR EACH ROW EXECUTE FUNCTION reject_reviewer_credit()');

    expect(fn () => Artisan::call('reviewer:create', ['--force' => true]))->toThrow(QueryException::class);

    expect($user->refresh()->getRawOriginal())->toBe($before)
        ->and(DB::table('sessions')->where('id', 'attacker')->exists())->toBeTrue()
        ->and(CreditEntry::count())->toBe(0);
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
