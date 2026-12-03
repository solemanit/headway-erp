<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\V1\Auth\AccessTokenResource;
use App\Models\User;
use App\Services\Auth\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TokenController extends ApiController
{
    public function __construct(private readonly SessionService $sessions) {}

    /** GET /auth/tokens — personal access tokens of the signed-in user. */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->success(
            $this->sessions->tokensFor($user)->toBase()->map(fn ($token) => new AccessTokenResource($token)),
        );
    }

    /** DELETE /auth/tokens/{token} */
    public function destroy(Request $request, int $token): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->sessions->revokeToken($user, $token);

        return $this->message('The access token has been revoked.');
    }
}
