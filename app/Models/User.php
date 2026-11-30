<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property bool $is_admin
 * @property Carbon|null $anonymized_at
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @return HasMany<Generation, $this> */
    public function generations(): HasMany
    {
        return $this->hasMany(Generation::class);
    }

    /** @return HasMany<CreditEntry, $this> */
    public function creditEntries(): HasMany
    {
        return $this->hasMany(CreditEntry::class);
    }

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
        ];
    }
}
