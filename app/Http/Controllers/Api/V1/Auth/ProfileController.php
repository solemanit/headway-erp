<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Auth\UpdateAvatarRequest;
use App\Http\Requests\Api\V1\Auth\UpdateProfileRequest;
use App\Http\Resources\V1\Auth\AuthUserResource;
use App\Models\User;
use App\Services\Auth\AuthenticationService;
use App\Services\Auth\ProfileService;
use Illuminate\Http\JsonResponse;

class ProfileController extends ApiController
{
    public function __construct(
        private readonly ProfileService $profiles,
        private readonly AuthenticationService $auth,
    ) {}

    /** PUT /auth/profile */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user = $this->profiles->update($user, $request->profileData());

        return $this->success(new AuthUserResource($this->auth->loadProfile($user)), 'Profile updated successfully.');
    }

    /** POST /auth/profile/avatar */
    public function updateAvatar(UpdateAvatarRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user = $this->profiles->updateAvatar($user, $request->file('avatar'));

        return $this->success(new AuthUserResource($this->auth->loadProfile($user)), 'Profile picture updated successfully.');
    }
}
