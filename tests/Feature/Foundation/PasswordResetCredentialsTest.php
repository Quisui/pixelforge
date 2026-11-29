<?php

use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->user = User::factory()->withTwoFactor()->create(['remember_token' => 'old-token']);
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

it('revokes every existing credential when resetting a password', function () {
    $otherAttributes = $this->other->refresh()->getAttributes();
    $email = $this->user->email;

    app(ResetUserPassword::class)->reset($this->user, [
        'password' => 'new-password', 'password_confirmation' => 'new-password',
    ]);

    $this->user->refresh();
    foreach (['remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'] as $field) {
        expect($this->user->$field)->toBeNull();
    }
    $this->assertDatabaseMissing('sessions', ['user_id' => $this->user->id]);
    $this->assertDatabaseMissing('passkeys', ['user_id' => $this->user->id]);
    $this->assertDatabaseCount('sessions', 2);
    $this->assertDatabaseHas('passkeys', ['user_id' => $this->other->id]);
    expect($this->other->refresh()->getAttributes())->toBe($otherAttributes);
    expect(Hash::check('password', $this->user->password))->toBeFalse();
    expect(Hash::check('new-password', $this->user->password))->toBeTrue();

    $this->post(route('login.store'), ['email' => $email, 'password' => 'new-password'])
        ->assertSessionHasNoErrors()->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($this->user);
});

it('rolls back a password reset if session cleanup fails', function () {
    $attributes = $this->user->refresh()->getAttributes();
    DB::unprepared("CREATE FUNCTION pg_temp.reject_reset_session_delete() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'cleanup failed'; END; $$");
    DB::unprepared('CREATE TRIGGER reject_reset_session_delete BEFORE DELETE ON sessions FOR EACH ROW EXECUTE FUNCTION pg_temp.reject_reset_session_delete()');

    expect(fn () => app(ResetUserPassword::class)->reset($this->user, [
        'password' => 'new-password', 'password_confirmation' => 'new-password',
    ]))->toThrow(QueryException::class, 'cleanup failed');

    expect($this->user->refresh()->getAttributes())->toBe($attributes);
    $this->assertDatabaseHas('sessions', ['user_id' => $this->user->id]);
    $this->assertDatabaseHas('passkeys', ['user_id' => $this->user->id]);
});

it('rolls back credential revocation if saving the new password fails', function () {
    $attributes = $this->user->refresh()->getAttributes();
    DB::unprepared("CREATE FUNCTION pg_temp.reject_password_update() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'password save failed'; END; $$");
    DB::unprepared('CREATE TRIGGER reject_password_update BEFORE UPDATE ON users FOR EACH ROW EXECUTE FUNCTION pg_temp.reject_password_update()');

    expect(fn () => app(ResetUserPassword::class)->reset($this->user, [
        'password' => 'new-password', 'password_confirmation' => 'new-password',
    ]))->toThrow(QueryException::class, 'password save failed');

    expect($this->user->refresh()->getAttributes())->toBe($attributes);
    $this->assertDatabaseHas('sessions', ['user_id' => $this->user->id]);
    $this->assertDatabaseHas('passkeys', ['user_id' => $this->user->id]);
});

it('keeps credentials when password reset validation fails', function () {
    $attributes = $this->user->refresh()->getAttributes();

    expect(fn () => app(ResetUserPassword::class)->reset($this->user, [
        'password' => 'new-password', 'password_confirmation' => 'different-password',
    ]))->toThrow(ValidationException::class);

    expect($this->user->refresh()->getAttributes())->toBe($attributes);
    $this->assertDatabaseHas('sessions', ['user_id' => $this->user->id]);
    $this->assertDatabaseHas('passkeys', ['user_id' => $this->user->id]);
});
