<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Resources\V1\Auth\AuthUserResource;
use App\Models\User;
use App\Services\Auth\AuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends ApiController
{
    public function __construct(private readonly AuthenticationService $auth) {}

    /** POST /auth/login → {user} (SPA session) or {user, token} (device_name given). */
    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login(
            $request,
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->boolean('remember'),
            $request->filled('device_name') ? $request->string('device_name')->toString() : null,
        );

        $data = ['user' => (new AuthUserResource($result->user))->resolve($request)];
        if ($result->issuedToken()) {
            $data['token'] = $result->plainTextToken;
        }

        return $this->success($data, 'Signed in successfully.');
    }

    /** POST /auth/logout */
    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->auth->logout($request, $user);

        return $this->message('Signed out successfully.');
    }

    /** GET /auth/me */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(new AuthUserResource($this->auth->loadProfile($user)));
    }
}
