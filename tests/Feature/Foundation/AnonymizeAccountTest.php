<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

$foundationCredentials = function (User $user): void {
    DB::table('sessions')->insert([
        'id' => 'session-'.$user->id, 'user_id' => $user->id,
        'payload' => '', 'last_activity' => time(),
    ]);
    DB::table('passkeys')->insert([
        'user_id' => $user->id, 'name' => 'Key',
        'credential_id' => rtrim(strtr(base64_encode('credential-'.$user->id), '+/', '-_'), '='), 'credential' => '{}',
    ]);
};

it('retains the user and atomically wipes identity and every credential on account deletion', function () use ($foundationCredentials) {
    $user = User::factory()->create([
        'is_admin' => true, 'remember_token' => 'remember-me',
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code'])),
        'two_factor_confirmed_at' => now(),
    ]);
    $other = User::factory()->create();
    $foundationCredentials($user);
    $foundationCredentials($other);
    $email = $user->email;
    $oldHash = $user->password;
    $token = Password::createToken($user);

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()->assertRedirect('/');
    $this->assertGuest();
    $user->refresh();
    expect($user->name)->toBe('Deleted user');
    expect($user->email)->toMatch('/^deleted-[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}@invalid$/');
    expect($user->password)->not->toBe($oldHash);
    expect(Hash::check('password', $user->password))->toBeFalse();
    expect($user->is_admin)->toBeFalse();
    expect($user->anonymized_at)->not->toBeNull();
    foreach (['remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'email_verified_at'] as $field) {
        expect($user->$field)->toBeNull();
    }
    $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('passkeys', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $email]);
    $this->assertDatabaseHas('sessions', ['user_id' => $other->id]);
    $this->assertDatabaseHas('passkeys', ['user_id' => $other->id]);

    foreach ([$email, $user->email] as $loginEmail) {
        $this->post(route('login.store'), ['email' => $loginEmail, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
    expect(Auth::getProvider()->retrieveByToken($user->id, 'remember-me'))->toBeNull();
    $this->post(route('password.update'), [
        'email' => $email, 'token' => $token, 'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasErrors('email');
    $this->withSession(['login.id' => $user->id])->post(route('two-factor.login.store'), [
        'recovery_code' => 'recovery-code',
    ])->assertSessionHasErrors('recovery_code');
    $this->assertGuest();

    $this->post(route('register.store'), [
        'name' => 'Replacement', 'email' => $email, 'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors();
    expect(User::where('email', $email)->firstOrFail()->id)->not->toBe($user->id);
});

it('rejects an anonymized user at login even with a valid password', function () {
    $user = User::factory()->create();
    $user->anonymize();
    $user->forceFill(['password' => Hash::make('known-password')])->save();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'known-password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('can retry anonymization without changing its timestamp or affecting another deleted user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $user->anonymize();
    $attributes = $user->fresh()->getAttributes();
    $this->travel(5)->minutes();
    $user->anonymize();
    $other->anonymize();
    expect($user->fresh()->getAttributes())->toBe($attributes);
    expect($other->fresh()->email)->not->toBe($user->email);
});

it('rolls back anonymization if credential cleanup fails', function () use ($foundationCredentials) {
    $user = User::factory()->create();
    $foundationCredentials($user);
    $token = Password::createToken($user);
    $attributes = $user->fresh()->getAttributes();
    DB::unprepared("CREATE FUNCTION pg_temp.reject_session_delete() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'cleanup failed'; END; $$");
    DB::unprepared('CREATE TRIGGER reject_session_delete BEFORE DELETE ON sessions FOR EACH ROW EXECUTE FUNCTION pg_temp.reject_session_delete()');

    expect(fn () => $user->anonymize())->toThrow(QueryException::class, 'cleanup failed');
    expect($user->fresh()->getAttributes())->toBe($attributes);
    $this->assertDatabaseHas('sessions', ['user_id' => $user->id]);
    $this->assertDatabaseHas('passkeys', ['user_id' => $user->id]);
    expect(Password::tokenExists($user->fresh(), $token))->toBeTrue();
});

it('rejects a removed passkey through the login endpoint', function () use ($foundationCredentials) {
    $user = User::factory()->create();
    $foundationCredentials($user);
    $credentialId = DB::table('passkeys')->where('user_id', $user->id)->value('credential_id');
    $user->anonymize();
    $options = $this->getJson(route('passkey.login-options'))->assertOk()->json('options');
    $encode = fn (string $value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    $this->postJson(route('passkey.login'), ['credential' => [
        'id' => $credentialId,
        'rawId' => $credentialId,
        'type' => 'public-key',
        'response' => [
            'clientDataJSON' => $encode(json_encode([
                'type' => 'webauthn.get', 'challenge' => $options['challenge'],
                'origin' => config('app.url'),
            ])),
            'authenticatorData' => $encode(str_repeat("\0", 37)),
            'signature' => $encode('signature'),
            'userHandle' => null,
        ],
    ]])->assertUnprocessable()->assertJsonValidationErrors('credential')
        ->assertJsonPath('errors.credential.0', 'Passkey not recognized. It may have been removed from your account.');
    $this->assertGuest();
});
