<?php

namespace App\Services\Auth;

use App\Enums\LoginStatus;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Writes the login_activities trail (every login attempt and sign-out).
 */
class LoginActivityRecorder
{
    public const string REASON_UNKNOWN_EMAIL = 'unknown_email';

    public const string REASON_INVALID_PASSWORD = 'invalid_password';

    public const string REASON_ACCOUNT_INACTIVE = 'account_inactive';

    public const string REASON_TOO_MANY_ATTEMPTS = 'too_many_attempts';

    /** @var array<string, string> */
    private const array REASON_LABELS = [
        self::REASON_UNKNOWN_EMAIL => 'Unknown email address',
        self::REASON_INVALID_PASSWORD => 'Incorrect password',
        self::REASON_ACCOUNT_INACTIVE => 'Account deactivated',
        self::REASON_TOO_MANY_ATTEMPTS => 'Too many attempts',
    ];

    public static function reasonLabel(?string $reason): ?string
    {
        return $reason === null ? null : (self::REASON_LABELS[$reason] ?? str_replace('_', ' ', ucfirst($reason)));
    }

    public function record(LoginStatus $status, Request $request, ?string $email = null, ?User $user = null, ?string $reason = null): LoginActivity
    {
        $email = User::normalizeEmail($email ?? $user?->email);

        return LoginActivity::create([
            'user_id' => $user?->getKey(),
            'email' => mb_substr($email, 0, 255),
            'status' => $status,
            'reason' => $reason,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent() !== null ? mb_substr($request->userAgent(), 0, 500) : null,
        ]);
    }

    /**
     * Response used by the "login" rate limiter once the limit is exceeded:
     * records the blocked attempt and returns the standard 429 error envelope.
     *
     * @param  array<string, int|string>  $headers  Retry-After / X-RateLimit-* headers from the throttle middleware.
     */
    public function throttledResponse(Request $request, array $headers): JsonResponse
    {
        $email = User::normalizeEmail(is_string($request->input('email')) ? $request->input('email') : '');

        $this->record(
            LoginStatus::Blocked,
            $request,
            $email,
            $email === '' ? null : User::query()->where('email', $email)->first(),
            self::REASON_TOO_MANY_ATTEMPTS,
        );

        $seconds = (int) ($headers['Retry-After'] ?? 60);

        return response()->json([
            'success' => false,
            'message' => trans_choice(
                'Too many login attempts. Please try again in :seconds second.|Too many login attempts. Please try again in :seconds seconds.',
                $seconds,
                ['seconds' => $seconds],
            ),
            'code' => 'too_many_attempts',
        ], 429, $headers);
    }
}
