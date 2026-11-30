<?php

namespace App\Reviewer;

use App\Credits\CreditLedger;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

final class ReviewerAccount
{
    public function __construct(private CreditLedger $ledger, private ?Closure $generatePassword = null) {}

    /** @return array{User, ?string} */
    public function ensure(string $email, ?string $password, bool $reset, bool $force): array
    {
        $email = Str::lower($email);
        $password = $password === '' ? null : $password;
        if (strlen($email) > 255 || ! filter_var($email, FILTER_VALIDATE_EMAIL) || str_ends_with(strtolower($email), '@invalid')) {
            throw new InvalidArgumentException('A valid reviewer email is required.');
        }
        if ($password !== null && Validator::make(['password' => $password], ['password' => ['required', 'string', Password::default()]])->fails()) {
            throw new InvalidArgumentException('Reviewer password must satisfy the app password rules.');
        }

        return DB::transaction(function () use ($email, $password, $reset, $force): array {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            if ($user?->anonymized_at !== null) {
                throw new InvalidArgumentException('An anonymized account cannot be a reviewer.');
            }
            if ($user !== null && ! $user->is_admin && ! $force) {
                throw new InvalidArgumentException('Existing account is not admin. Use --force to promote it.');
            }
            $generated = null;
            if ($password === null && ($user === null || ! $user->is_admin || $reset)) {
                $password = $generated = ($this->generatePassword ?? Str::password(...))(24);
            }
            $user ??= new User(['name' => 'Reviewer', 'email' => $email]);
            $user->forceFill(['is_admin' => true]);
            if ($password !== null) {
                $user->password = $password;
            }
            $user->save();
            $user->revokeSessions();
            $this->ledger->topup($user, 1000, 'reviewer');

            return [$user, $generated];
        });
    }
}
