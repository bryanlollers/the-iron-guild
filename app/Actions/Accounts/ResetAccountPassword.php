<?php

namespace App\Actions\Accounts;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ResetAccountPassword
{
    /** @param array{token: string, email: string, password: string, password_confirmation?: string} $input */
    public function handle(array $input): void
    {
        $status = Password::reset($input, function (User $user, string $password): void {
            $user->password = $password;
            $user->setRememberToken(Str::random(60));
            $user->save();

            event(new PasswordReset($user));
        });

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['token' => 'This reset link is invalid or has expired. Request a new link and try again.']);
        }
    }
}
