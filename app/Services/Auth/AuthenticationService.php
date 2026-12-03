<?php

namespace App\Services\Auth;

use App\Enums\LoginStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sign in / sign out for both authentication modes:
 *  - SPA: Sanctum stateful cookie session on the "web" guard (no device_name).
 *  - Token: a Sanctum personal access token for external clients (device_name given).
 *
 * Unknown email and wrong password produce the same generic error; an inactive
 * account is only revealed after the correct password was supplied.
 */
class AuthenticationService
{
    public function __construct(
        private readonly LoginActivityRecorder $activities,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws ValidationException on invalid credentials (422, field "email")
     * @throws BusinessRuleException on an inactive account (403, code "account_inactive")
     *                               or a cookie login without a session (422, code "session_required")
     */
    public function login(Request $request, string $email, string $password, bool $remember = false, ?string $deviceName = null): LoginResult
    {
        $email = User::normalizeEmail($email);
        $deviceName = $deviceName === null ? null : trim($deviceName);
        $tokenMode = $deviceName !== null && $deviceName !== '';

        if (! $tokenMode && ! $request->hasSession()) {
            throw new BusinessRuleException(
                'Cookie-based sign in requires a browser session. Request /sanctum/csrf-cookie from the web application first, or provide a device name to receive an API token.',
                422,
                ['device_name' => ['A device name is required when signing in without a browser session.']],
                'session_required',
            );
        }

        $guard = $this->guard();
        $credentials = ['email' => $email, 'password' => $password];
        $inactive = false;

        if ($tokenMode) {
            $valid = $guard->validate($credentials);
            $user = $guard->getLastAttempted();
            $inactive = $valid && $user instanceof User && ! $user->isActive();
        } else {
            $loggedIn = $guard->attemptWhen($credentials, function (User $user) use (&$inactive): bool {
                $inactive = ! $user->isActive();

                return ! $inactive;
            }, $remember);
            $valid = $loggedIn || $inactive;
            $user = $guard->getLastAttempted();
        }

        if (! $valid || ! $user instanceof User) {
            $this->activities->record(
                LoginStatus::Failed,
                $request,
                $email,
                $user instanceof User ? $user : null,
                $user instanceof User ? LoginActivityRecorder::REASON_INVALID_PASSWORD : LoginActivityRecorder::REASON_UNKNOWN_EMAIL,
            );

            throw ValidationException::withMessages(['email' => [__('auth.failed')]]);
        }

        if ($inactive) {
            $this->activities->record(LoginStatus::Blocked, $request, $email, $user, LoginActivityRecorder::REASON_ACCOUNT_INACTIVE);

            throw new BusinessRuleException(
                'Your account has been deactivated. Please contact the administrator.',
                403,
                [],
                'account_inactive',
            );
        }

        if ($tokenMode) {
            if (config('hashing.rehash_on_login', true)) {
                $guard->getProvider()->rehashPasswordIfRequired($user, $credentials);
            }

            // Authenticate the remainder of this request so the audit trail is attributed to the user.
            $guard->setUser($user);
        } else {
            $request->session()->regenerate();
        }

        $plainTextToken = DB::transaction(function () use ($request, $user, $email, $tokenMode, $deviceName): ?string {
            $token = $tokenMode
                ? $user->createToken(Str::limit((string) $deviceName, 100, ''), ['*'], $this->tokenExpiry())->plainTextToken
                : null;

            $user->forceFill([
                'last_login_at' => CarbonImmutable::now(),
                'last_login_ip' => $request->ip(),
            ])->save();

            $this->activities->record(LoginStatus::Success, $request, $email, $user);
            $this->audit->log('auth.login', $user, [], [], array_filter([
                'method' => $tokenMode ? 'token' : 'session',
                'device_name' => $tokenMode ? $deviceName : null,
            ]));

            return $token;
        });

        return new LoginResult($this->loadProfile($user), $plainTextToken);
    }

    /**
     * Ends the current session (SPA) and/or revokes the current access token (token mode).
     */
    public function logout(Request $request, User $user): void
    {
        $this->activities->record(LoginStatus::Logout, $request, $user->email, $user);

        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        if ($request->hasSession()) {
            $this->guard()->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    /** Eager-load what the AuthUserResource needs. */
    public function loadProfile(User $user): User
    {
        return $user->loadMissing(['roles', 'permissions', 'employee']);
    }

    private function guard(): SessionGuard
    {
        return Auth::guard('web');
    }

    private function tokenExpiry(): ?CarbonImmutable
    {
        $minutes = config('sanctum.expiration');

        return is_numeric($minutes) && (int) $minutes > 0
            ? CarbonImmutable::now()->addMinutes((int) $minutes)
            : null;
    }
}
