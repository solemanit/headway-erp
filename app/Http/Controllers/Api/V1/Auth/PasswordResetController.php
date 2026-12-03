<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Auth\ForgotPasswordRequest;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use App\Services\Auth\PasswordService;
use Illuminate\Http\JsonResponse;

class PasswordResetController extends ApiController
{
    public function __construct(private readonly PasswordService $passwords) {}

    /** POST /auth/forgot-password — identical response whether or not the account exists. */
    public function sendResetLink(ForgotPasswordRequest $request): JsonResponse
    {
        $this->passwords->sendResetLink($request->string('email')->toString());

        return $this->message('If an account exists for that email address, a password reset link has been sent to it.');
    }

    /** POST /auth/reset-password */
    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $this->passwords->reset($request->credentials());

        return $this->message('Your password has been reset. You can now sign in with your new password.');
    }
}
