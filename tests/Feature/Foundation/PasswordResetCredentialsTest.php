<?php

use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use CBOR\ByteStringObject;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\TextStringObject;
use CBOR\UnsignedIntegerObject;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use ParagonIE\ConstantTime\Base64UrlSafe;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->user = User::factory()->withTwoFactor()->create(['remember_token' => 'old-token', 'email_verified_at' => now()]);
    $this->other = User::factory()->withTwoFactor()->create();

    foreach ([$this->user, $this->other] as $user) {
        DB::table('sessions')->insert([
            ['id' => 'session-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'other-session-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $user->id, 'name' => 'Key',
            'credential_id' => 'credential-'.$user->id, 'credential' => '{}',
        ]);
    }
});

it('revokes sessions but preserves second factors when resetting a password', function () {
    $attributes = $this->user->refresh()->getAttributes();
    $passkeys = DB::table('passkeys')->orderBy('id')->get()->toArray();
    $otherAttributes = $this->other->refresh()->getAttributes();
    $email = $this->user->email;

    app(ResetUserPassword::class)->reset($this->user, [
        'password' => 'new-password', 'password_confirmation' => 'new-password',
    ]);

    $this->user->refresh();
    expect($this->user->remember_token)->toBeNull();
    foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'email_verified_at'] as $field) {
        expect($this->user->getRawOriginal($field))->toBe($attributes[$field]);
    }
    $this->assertDatabaseMissing('sessions', ['user_id' => $this->user->id]);
    expect(DB::table('passkeys')->orderBy('id')->get()->toArray())->toEqual($passkeys);
    $this->assertDatabaseCount('sessions', 2);
    $this->assertDatabaseHas('passkeys', ['user_id' => $this->other->id]);
    expect($this->other->refresh()->getAttributes())->toBe($otherAttributes);
    expect(Hash::check('password', $this->user->password))->toBeFalse();
    expect(Hash::check('new-password', $this->user->password))->toBeTrue();

    $this->post(route('login.store'), ['email' => $email, 'password' => 'new-password'])
        ->assertSessionHasNoErrors()->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('login.id', $this->user->id);
    $this->assertGuest();
    $this->get(route('two-factor.login'))->assertOk();

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
        ->assertSessionHasNoErrors()->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($this->user);
});

it('rolls back a password reset if session cleanup fails', function (bool $verified) {
    $this->user->forceFill(['email_verified_at' => $verified ? now() : null])->save();
    $attributes = $this->user->refresh()->getAttributes();
    DB::unprepared("CREATE FUNCTION pg_temp.reject_reset_session_delete() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'cleanup failed'; END; $$");
    DB::unprepared('CREATE TRIGGER reject_reset_session_delete BEFORE DELETE ON sessions FOR EACH ROW EXECUTE FUNCTION pg_temp.reject_reset_session_delete()');

    expect(fn () => app(ResetUserPassword::class)->reset($this->user, [
        'password' => 'new-password', 'password_confirmation' => 'new-password',
    ]))->toThrow(QueryException::class, 'cleanup failed');

    expect($this->user->refresh()->getAttributes())->toBe($attributes);
    $this->assertDatabaseHas('sessions', ['user_id' => $this->user->id]);
    $this->assertDatabaseHas('passkeys', ['user_id' => $this->user->id]);
})->with(['verified' => true, 'unverified' => false]);

it('rolls back credential revocation if saving the new password fails', function (bool $verified) {
    $this->user->forceFill(['email_verified_at' => $verified ? now() : null])->save();
    $attributes = $this->user->refresh()->getAttributes();
    DB::unprepared("CREATE FUNCTION pg_temp.reject_password_update() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'password save failed'; END; $$");
    DB::unprepared('CREATE TRIGGER reject_password_update BEFORE UPDATE ON users FOR EACH ROW EXECUTE FUNCTION pg_temp.reject_password_update()');

    expect(fn () => app(ResetUserPassword::class)->reset($this->user, [
        'password' => 'new-password', 'password_confirmation' => 'new-password',
    ]))->toThrow(QueryException::class, 'password save failed');

    expect($this->user->refresh()->getAttributes())->toBe($attributes);
    $this->assertDatabaseHas('sessions', ['user_id' => $this->user->id]);
    $this->assertDatabaseHas('passkeys', ['user_id' => $this->user->id]);
})->with(['verified' => true, 'unverified' => false]);

it('keeps credentials when password reset validation fails', function () {
    $attributes = $this->user->refresh()->getAttributes();

    expect(fn () => app(ResetUserPassword::class)->reset($this->user, [
        'password' => 'new-password', 'password_confirmation' => 'different-password',
    ]))->toThrow(ValidationException::class);

    expect($this->user->refresh()->getAttributes())->toBe($attributes);
    $this->assertDatabaseHas('sessions', ['user_id' => $this->user->id]);
    $this->assertDatabaseHas('passkeys', ['user_id' => $this->user->id]);
});

it('revokes factors on email changes and preserves them on name changes and verified resets after real enrollment', function (bool $changeEmail) {
    config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
    app()->forgetInstance('session.store');
    Auth::forgetGuards();
    Notification::fake();
    $carrySession = function (TestResponse $response) {
        $this->withCredentials()->withCookie(config('session.cookie'), $response->getCookie(config('session.cookie'))->getValue());
        Auth::forgetGuards();
    };

    $registration = $this->post(route('register.store'), [
        'name' => 'Inbox Owner', 'email' => 'original@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $carrySession($registration);
    $user = User::where('email', 'original@example.com')->firstOrFail();
    expect($user->hasVerifiedEmail())->toBeFalse();
    $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]))->assertRedirect('/dashboard?verified=1');
    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();

    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertSessionHasNoErrors();
    $this->postJson(route('two-factor.enable'))->assertSuccessful();
    $this->postJson(route('two-factor.confirm'), [
        'code' => app(Google2FA::class)->getCurrentOtp(decrypt($user->refresh()->two_factor_secret)),
    ])->assertSuccessful();
    expect($user->refresh()->two_factor_confirmed_at)->not->toBeNull();

    $options = $this->getJson(route('passkey.registration-options'))->assertOk()->json('options');
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $publicKey = openssl_pkey_get_details($key)['ec'];
    $coseKey = MapObject::create()
        ->add(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2))
        ->add(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(-7))
        ->add(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(1))
        ->add(NegativeIntegerObject::create(-2), ByteStringObject::create($publicKey['x']))
        ->add(NegativeIntegerObject::create(-3), ByteStringObject::create($publicKey['y']));
    $credentialId = random_bytes(32);
    // User presence, verification and attested credential data, followed by an ES256 public key.
    $authenticatorData = hash('sha256', $options['rp']['id'], true)."\x45".pack('N', 0)
        .str_repeat("\0", 16).pack('n', strlen($credentialId)).$credentialId.$coseKey;
    $attestation = MapObject::create()
        ->add(TextStringObject::create('fmt'), TextStringObject::create('none'))
        ->add(TextStringObject::create('attStmt'), MapObject::create())
        ->add(TextStringObject::create('authData'), ByteStringObject::create($authenticatorData));
    $this->postJson(route('passkey.store'), [
        'name' => 'Original owner key',
        'credential' => [
            'id' => Base64UrlSafe::encodeUnpadded($credentialId),
            'rawId' => Base64UrlSafe::encodeUnpadded($credentialId), 'type' => 'public-key',
            'response' => [
                'clientDataJSON' => Base64UrlSafe::encodeUnpadded(json_encode([
                    'type' => 'webauthn.create', 'challenge' => $options['challenge'], 'origin' => config('app.url'),
                ])),
                'attestationObject' => Base64UrlSafe::encodeUnpadded((string) $attestation),
            ],
        ],
    ])->assertOk()->assertJsonPath('status', 'passkey-registered');
    $this->assertDatabaseHas('passkeys', ['user_id' => $user->id]);

    $attributes = $user->refresh()->getAttributes();
    $passkeys = $user->passkeys()->get()->toArray();
    $otherAttributes = $this->other->refresh()->getAttributes();
    $otherSessions = DB::table('sessions')->where('user_id', $this->other->id)->orderBy('id')->get()->toArray();
    $otherPasskeys = $this->other->passkeys()->get()->toArray();
    $user->forceFill(['remember_token' => 'original-owner-token'])->save();
    DB::table('sessions')->insert([
        'id' => 'original-owner-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
    ]);
    $currentSession = session()->getId();
    $this->assertDatabaseHas('sessions', ['id' => $currentSession, 'user_id' => $user->id]);
    Auth::forgetGuards();

    $this->patch(route('profile.update'), [
        'name' => 'Updated Owner', 'email' => $changeEmail ? 'victim@example.com' : $user->email,
        ...($changeEmail ? ['current_password' => 'password'] : []),
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($user->refresh()->name)->toBe('Updated Owner');
    expect(session()->getId())->toBe($currentSession);
    $this->assertDatabaseHas('sessions', ['id' => $currentSession, 'user_id' => $user->id]);
    $this->assertAuthenticatedAs($user);
    Auth::forgetGuards();
    expect($this->other->refresh()->getAttributes())->toBe($otherAttributes);
    expect(DB::table('sessions')->where('user_id', $this->other->id)->orderBy('id')->get()->toArray())->toEqual($otherSessions);
    expect($this->other->passkeys()->get()->toArray())->toBe($otherPasskeys);
    if ($changeEmail) {
        expect($user->refresh()->hasVerifiedEmail())->toBeFalse();
        expect($user->email)->toBe('victim@example.com');
        expect($user->remember_token)->toBeNull();
        expect($user->two_factor_secret)->toBeNull();
        expect($user->two_factor_recovery_codes)->toBeNull();
        expect($user->two_factor_confirmed_at)->toBeNull();
        $this->assertDatabaseMissing('passkeys', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 'original-owner-session']);
        expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(1);
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk();
    } else {
        foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'email_verified_at'] as $field) {
            expect($user->getRawOriginal($field))->toBe($attributes[$field]);
        }
        expect($user->passkeys()->get()->toArray())->toBe($passkeys);
        expect($user->remember_token)->toBe('original-owner-token');
        $this->assertDatabaseHas('sessions', ['id' => 'original-owner-session']);
    }

    $carrySession($this->post(route('logout'))->assertRedirect('/'));
    $this->assertGuest();
    $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
    $notification = Notification::sent($user, ResetPassword::class)->sole();
    $this->post(route('password.update'), [
        'email' => $user->email, 'token' => $notification->token,
        'password' => 'new-password', 'password_confirmation' => 'new-password',
    ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

    expect($user->refresh()->hasVerifiedEmail())->toBe(! $changeEmail);
    expect($user->remember_token)->not->toBe('original-owner-token');
    expect(Hash::check('new-password', $user->password))->toBeTrue();
    expect(Hash::check('password', $user->password))->toBeFalse();
    $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
    if ($changeEmail) {
        expect($user->two_factor_secret)->toBeNull();
        expect($user->two_factor_recovery_codes)->toBeNull();
        expect($user->two_factor_confirmed_at)->toBeNull();
        $this->assertDatabaseMissing('passkeys', ['user_id' => $user->id]);
        $carrySession($this->post(route('login.store'), ['email' => $user->email, 'password' => 'new-password'])
            ->assertSessionHasNoErrors()->assertRedirect('/dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1('victim@example.com'),
        ]))->assertRedirect('/dashboard');
        expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
        $this->get(route('dashboard'))->assertOk();
        $carrySession($this->post(route('logout'))->assertRedirect('/'));

        $options = $this->getJson(route('passkey.login-options'))->assertOk()->json('options');
        $clientData = json_encode([
            'type' => 'webauthn.get', 'challenge' => $options['challenge'], 'origin' => config('app.url'),
        ]);
        $authenticatorData = hash('sha256', $options['rpId'], true)."\x05".pack('N', 1);
        openssl_sign($authenticatorData.hash('sha256', $clientData, true), $signature, $key, OPENSSL_ALGO_SHA256);
        $this->postJson(route('passkey.login'), ['credential' => [
            'id' => Base64UrlSafe::encodeUnpadded($credentialId),
            'rawId' => Base64UrlSafe::encodeUnpadded($credentialId), 'type' => 'public-key',
            'response' => [
                'clientDataJSON' => Base64UrlSafe::encodeUnpadded($clientData),
                'authenticatorData' => Base64UrlSafe::encodeUnpadded($authenticatorData),
                'signature' => Base64UrlSafe::encodeUnpadded($signature), 'userHandle' => null,
            ],
        ]])->assertUnprocessable()->assertJsonValidationErrors('credential')
            ->assertJsonPath('errors.credential.0', 'Passkey not recognized. It may have been removed from your account.');
        $this->assertGuest();
    } else {
        foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'email_verified_at'] as $field) {
            expect($user->getRawOriginal($field))->toBe($attributes[$field]);
        }
        expect($user->passkeys()->get()->toArray())->toBe($passkeys);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'new-password'])
            ->assertSessionHasNoErrors()->assertRedirect(route('two-factor.login'))
            ->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }
})->with(['email change and victim verification' => true, 'same email and verified reset' => false]);

it('rejects email changes without the current password and preserves credentials and sessions', function (array $passwordInput) {
    $attributes = $this->user->refresh()->getAttributes();
    $passkeys = DB::table('passkeys')->orderBy('id')->get()->toArray();
    $sessions = DB::table('sessions')->orderBy('id')->get()->toArray();

    $this->actingAs($this->user)->patchJson(route('profile.update'), [
        'name' => 'Attacker', 'email' => 'attacker@example.com',
        ...$passwordInput,
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

    expect($this->user->refresh()->getAttributes())->toBe($attributes);
    expect(DB::table('passkeys')->orderBy('id')->get()->toArray())->toEqual($passkeys);
    expect(DB::table('sessions')->orderBy('id')->get()->toArray())->toEqual($sessions);
    $this->assertAuthenticatedAs($this->user);
})->with([
    'missing password' => [[]],
    'wrong password' => [['current_password' => 'wrong-password']],
]);

it('rolls back an email change if factor or session revocation fails', function (string $failure) {
    $this->withoutExceptionHandling();
    $attributes = $this->user->refresh()->getAttributes();
    $passkeys = DB::table('passkeys')->orderBy('id')->get()->toArray();
    $sessions = DB::table('sessions')->orderBy('id')->get()->toArray();
    DB::unprepared("CREATE FUNCTION pg_temp.reject_email_change() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'email change failed'; END; $$");
    $trigger = match ($failure) {
        'passkeys' => 'BEFORE DELETE ON passkeys FOR EACH ROW',
        '2FA' => 'BEFORE UPDATE ON users FOR EACH ROW WHEN (OLD.two_factor_secret IS NOT NULL AND NEW.two_factor_secret IS NULL)',
        'sessions' => 'BEFORE DELETE ON sessions FOR EACH ROW',
        'remember token' => 'BEFORE UPDATE ON users FOR EACH ROW WHEN (OLD.remember_token IS NOT NULL AND NEW.remember_token IS NULL)',
    };
    DB::unprepared('CREATE TRIGGER reject_email_change '.$trigger.' EXECUTE FUNCTION pg_temp.reject_email_change()');

    expect(fn () => $this->actingAs($this->user)->patch(route('profile.update'), [
        'name' => 'Changed Name', 'email' => 'changed@example.com', 'current_password' => 'password',
    ]))->toThrow(QueryException::class, 'email change failed');

    expect($this->user->refresh()->getAttributes())->toBe($attributes);
    expect(DB::table('passkeys')->orderBy('id')->get()->toArray())->toEqual($passkeys);
    expect(DB::table('sessions')->orderBy('id')->get()->toArray())->toEqual($sessions);
})->with(['passkeys', '2FA', 'sessions', 'remember token']);
