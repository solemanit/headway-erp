<?php

namespace App\Http\Resources\V1\Auth;

use App\Services\Auth\ActiveSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A browser session of the signed-in user. "id" is an opaque identifier
 * (keyed hash), never the session id itself.
 *
 * @property ActiveSession $resource
 */
class SessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $session = $this->resource;

        return [
            'id' => $session->id,
            'ip_address' => $session->ipAddress,
            'browser' => $session->browser,
            'platform' => $session->platform,
            'device' => $session->device,
            'user_agent' => $session->userAgent,
            'last_activity' => $session->lastActivity->toIso8601String(),
            'is_current' => $session->isCurrent,
        ];
    }
}
