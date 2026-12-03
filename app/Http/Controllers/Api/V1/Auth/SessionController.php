<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Auth\LogoutOtherSessionsRequest;
use App\Http\Resources\V1\Auth\SessionResource;
use App\Models\User;
use App\Services\Auth\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionController extends ApiController
{
    public function __construct(private readonly SessionService $sessions) {}

    /** GET /auth/sessions — browser sessions (database session driver only). */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $sessions = $this->sessions->sessionsFor($user, $this->currentSessionId($request));

        return $this->success(
            $sessions->map(fn ($session) => new SessionResource($session)),
            null,
            200,
            ['supported' => $this->sessions->supportsSessionListing()],
        );
    }

    /** DELETE /auth/sessions/{session} — ends another session of the user. */
    public function destroy(Request $request, string $session): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->sessions->destroySession($user, $session, $this->currentSessionId($request));

        return $this->message('The session has been signed out.');
    }

    /** POST /auth/sessions/logout-others — keeps only the current session/token. */
    public function logoutOthers(LogoutOtherSessionsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->sessions->terminateOthers($user, $this->currentSessionId($request), $this->sessions->currentTokenId($user));

        return $this->message('All other sessions have been signed out.');
    }

    private function currentSessionId(Request $request): ?string
    {
        return $request->hasSession() ? $request->session()->getId() : null;
    }
}
