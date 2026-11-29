<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property bool $is_admin
 * @property Carbon|null $anonymized_at
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    public function anonymize(): void
    {
        DB::transaction(function () {
            $this->refresh();

            if ($this->anonymized_at !== null) {
                return;
            }

            DB::table('password_reset_tokens')->where('email', $this->email)->delete();

            $this->forceFill([
                'name' => 'Deleted user',
                'email' => 'deleted-'.Str::uuid().'@invalid',
                'email_verified_at' => null,
                'password' => Str::random(64),
                'is_admin' => false,
                'anonymized_at' => now(),
            ]);

            $this->revokeSessions();
            $this->revokeSecondFactors();
        });
    }

    public function revokeSessions(?string $except = null): void
    {
        DB::table('sessions')->where('user_id', $this->id)
            ->when($except !== null, fn ($query) => $query->where('id', '!=', $except))
            ->delete();

        $this->forceFill([
            'remember_token' => null,
        ])->save();
    }

    public function revokeSecondFactors(): void
    {
        $this->passkeys()->delete();

        $this->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_admin' => 'boolean',
            'anonymized_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
