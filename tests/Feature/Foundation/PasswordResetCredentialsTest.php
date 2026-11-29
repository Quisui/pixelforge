<?php

use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->user = User::factory()->create(['remember_token' => 'old-token', 'email_verified_at' => now()]);
    $this->other = User::factory()->create();

    foreach ([$this->user, $this->other] as $user) {
        DB::table('sessions')->insert([
            ['id' => 'session-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'other-session-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ]);
    }
});

it('revokes sessions and remember tokens when resetting a password', function () {
    $attributes = $this->user->refresh()->getAttributes();
    $otherAttributes = $this->other->refresh()->getAttributes();
    $email = $this->user->email;

    app(ResetUserPassword::class)->reset($this->user, [
        'password' => 'new-password', 'password_confirmation' => 'new-password',
    ]);

    $this->user->refresh();
    expect($this->user->remember_token)->toBeNull();
    expect($this->user->getRawOriginal('email_verified_at'))->toBe($attributes['email_verified_at']);
    $this->assertDatabaseMissing('sessions', ['user_id' => $this->user->id]);
    $this->assertDatabaseCount('sessions', 2);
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
});

it('keeps credentials when password reset validation fails', function () {
    $attributes = $this->user->refresh()->getAttributes();

    expect(fn () => app(ResetUserPassword::class)->reset($this->user, [
        'password' => 'new-password', 'password_confirmation' => 'different-password',
    ]))->toThrow(ValidationException::class);

    expect($this->user->refresh()->getAttributes())->toBe($attributes);
    $this->assertDatabaseHas('sessions', ['user_id' => $this->user->id]);
});

it('rejects email changes without the current password and preserves credentials and sessions', function (array $passwordInput) {
    $attributes = $this->user->refresh()->getAttributes();
    $sessions = DB::table('sessions')->orderBy('id')->get()->toArray();

    $this->actingAs($this->user)->patchJson(route('profile.update'), [
        'name' => 'Attacker', 'email' => 'attacker@example.com',
        ...$passwordInput,
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

    expect($this->user->refresh()->getAttributes())->toBe($attributes);
    expect(DB::table('sessions')->orderBy('id')->get()->toArray())->toEqual($sessions);
    $this->assertAuthenticatedAs($this->user);
})->with([
    'missing password' => [[]],
    'wrong password' => [['current_password' => 'wrong-password']],
]);

it('rolls back an email change if session or remember token revocation fails', function (string $failure) {
    $this->withoutExceptionHandling();
    $attributes = $this->user->refresh()->getAttributes();
    $sessions = DB::table('sessions')->orderBy('id')->get()->toArray();
    DB::unprepared("CREATE FUNCTION pg_temp.reject_email_change() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'email change failed'; END; $$");
    $trigger = match ($failure) {
        'sessions' => 'BEFORE DELETE ON sessions FOR EACH ROW',
        'remember token' => 'BEFORE UPDATE ON users FOR EACH ROW WHEN (OLD.remember_token IS NOT NULL AND NEW.remember_token IS NULL)',
    };
    DB::unprepared('CREATE TRIGGER reject_email_change '.$trigger.' EXECUTE FUNCTION pg_temp.reject_email_change()');

    expect(fn () => $this->actingAs($this->user)->patch(route('profile.update'), [
        'name' => 'Changed Name', 'email' => 'changed@example.com', 'current_password' => 'password',
    ]))->toThrow(QueryException::class, 'email change failed');

    expect($this->user->refresh()->getAttributes())->toBe($attributes);
    expect(DB::table('sessions')->orderBy('id')->get()->toArray())->toEqual($sessions);
})->with(['sessions', 'remember token']);

it('fully reclaims a pre-hijacked account through password reset', function () {
    config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
    app()->forgetInstance('session.store');
    Auth::forgetGuards();
    Notification::fake();

    $registration = $this->post(route('register.store'), [
        'name' => 'Attacker', 'email' => 'victim@example.com',
        'password' => 'attacker-password', 'password_confirmation' => 'attacker-password',
    ])->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $user = User::where('email', 'victim@example.com')->firstOrFail();
    $attackerSession = session()->getId();
    $attackerCookie = $registration->getCookie(config('session.cookie'))->getValue();
    $this->assertDatabaseHas('sessions', ['id' => $attackerSession, 'user_id' => $user->id]);

    $this->withCredentials()->withCookie(config('session.cookie'), '');
    session()->flush();
    Auth::forgetGuards();
    $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
    $notification = Notification::sent($user, ResetPassword::class)->sole();
    $this->post(route('password.update'), [
        'email' => $user->email, 'token' => $notification->token,
        'password' => 'victim-password', 'password_confirmation' => 'victim-password',
    ])->assertSessionHasNoErrors()->assertRedirect(route('login'));
    $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
    expect(Hash::check('attacker-password', $user->refresh()->password))->toBeFalse();
    expect(Hash::check('victim-password', $user->password))->toBeTrue();
    expect(Password::tokenExists($user, $notification->token))->toBeFalse();

    $this->withCookie(config('session.cookie'), $attackerCookie);
    Auth::forgetGuards();
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'attacker-password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->withCookie(config('session.cookie'), '');
    Auth::forgetGuards();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'victim-password'])
        ->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
});

it('revokes only other sessions on email changes and preserves sessions on name changes', function (bool $changeEmail) {
    config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
    app()->forgetInstance('session.store');
    Auth::forgetGuards();
    $login = $this->post(route('login.store'), ['email' => $this->user->email, 'password' => 'password'])
        ->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    $this->withCredentials()->withCookie(config('session.cookie'), $login->getCookie(config('session.cookie'))->getValue());
    Auth::forgetGuards();
    $currentSession = session()->getId();
    $this->assertDatabaseHas('sessions', ['id' => $currentSession, 'user_id' => $this->user->id]);
    $attributes = $this->user->refresh()->getAttributes();
    $otherAttributes = $this->other->refresh()->getAttributes();
    $otherSessions = DB::table('sessions')->where('user_id', $this->other->id)->orderBy('id')->get()->toArray();

    $this->patch(route('profile.update'), [
        'name' => 'Updated Owner', 'email' => $changeEmail ? 'changed@example.com' : $this->user->email,
        ...($changeEmail ? ['current_password' => 'password'] : []),
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($this->user->refresh()->name)->toBe('Updated Owner');
    expect(session()->getId())->toBe($currentSession);
    $this->assertDatabaseHas('sessions', ['id' => $currentSession, 'user_id' => $this->user->id]);
    $this->assertAuthenticatedAs($this->user);
    expect($this->other->refresh()->getAttributes())->toBe($otherAttributes);
    expect(DB::table('sessions')->where('user_id', $this->other->id)->orderBy('id')->get()->toArray())->toEqual($otherSessions);
    if ($changeEmail) {
        expect($this->user->email)->toBe('changed@example.com');
        expect($this->user->remember_token)->toBeNull();
        $this->assertDatabaseMissing('sessions', ['id' => 'session-'.$this->user->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-session-'.$this->user->id]);
        expect(DB::table('sessions')->where('user_id', $this->user->id)->count())->toBe(1);
    } else {
        expect($this->user->getRawOriginal('email_verified_at'))->toBe($attributes['email_verified_at']);
        expect($this->user->remember_token)->toBe('old-token');
        $this->assertDatabaseHas('sessions', ['id' => 'session-'.$this->user->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'other-session-'.$this->user->id]);
    }
    Auth::forgetGuards();
    $this->get(route('dashboard'))->assertOk();
})->with(['email change' => true, 'name change' => false]);
