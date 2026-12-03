<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Auth\UpdatePasswordRequest;
use App\Models\User;
use App\Services\Auth\PasswordService;
use Illuminate\Http\JsonResponse;

class PasswordController extends ApiController
{
    public function __construct(private readonly PasswordService $passwords) {}

    /** PUT /auth/password — other sessions and API tokens are signed out. */
    public function update(UpdatePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->passwords->change(
            $user,
            $request->string('password')->toString(),
            $request->hasSession() ? $request->session()->getId() : null,
        );

        return $this->message('Your password has been changed. Other sessions have been signed out.');
    }
}
