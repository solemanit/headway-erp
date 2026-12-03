<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Password reset by email link, and password change by the signed-in user.
 */
class PasswordService
{
    public function __construct(
        private readonly SessionService $sessions,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Emails a reset link to an active account with that address. The work runs
     * after the response is sent so the response is identical (content and
     * timing) whether or not the account exists — no account enumeration.
     */
    public function sendResetLink(string $email): void
    {
        $email = User::normalizeEmail($email);

        defer(function () use ($email): void {
            $user = User::query()->active()->where('email', $email)->first();

            if ($user !== null) {
                Password::broker()->sendResetLink(['email' => $user->email]);
            }
        });
    }

    /**
     * Resets the password with a token from the reset email, then signs the
     * user out of every session and revokes all API tokens.
     *
     * @param  array{email: string, password: string, token: string}  $credentials
     *
     * @throws ValidationException when the token/email pair is invalid or expired (or the account is inactive)
     */
    public function reset(array $credentials): User
    {
        $credentials['email'] = User::normalizeEmail($credentials['email']);

        $account = User::query()->where('email', $credentials['email'])->first();
        if ($account !== null && ! $account->isActive()) {
            throw $this->invalidTokenException();
        }

        $resetUser = null;
        $status = Password::broker()->reset($credentials, function (User $user, string $password) use (&$resetUser): void {
            DB::transaction(function () use ($user, $password): void {
                $user->forceFill(['password' => $password])->saveQuietly();
                $this->sessions->terminateAll($user);
                $this->audit->log('auth.password_reset', $user, [], [], ['via' => 'email_link']);
            });

            event(new PasswordReset($user));
            $resetUser = $user;
        });

        if ($status !== Password::PASSWORD_RESET || ! $resetUser instanceof User) {
            throw $this->invalidTokenException();
        }

        return $resetUser;
    }

    /**
     * Changes the password of the signed-in user (current password already
     * verified by validation) and signs out every other session and token.
     */
    public function change(User $user, string $newPassword, ?string $currentSessionId): void
    {
        DB::transaction(function () use ($user, $newPassword, $currentSessionId): void {
            $user->forceFill(['password' => $newPassword])->saveQuietly();
            $this->sessions->terminateOthers($user, $currentSessionId, $this->sessions->currentTokenId($user));
            $this->audit->log('auth.password_changed', $user);
        });
    }

    /** Same message for every failure (unknown email, inactive account, bad/expired token). */
    private function invalidTokenException(): ValidationException
    {
        return ValidationException::withMessages(['email' => [__(Password::INVALID_TOKEN)]]);
    }
}
