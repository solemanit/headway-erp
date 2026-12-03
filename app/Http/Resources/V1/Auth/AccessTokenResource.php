<?php

namespace App\Http\Resources\V1\Auth;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A personal access token of the signed-in user (the secret is never returned).
 *
 * @property PersonalAccessToken $resource
 */
class AccessTokenResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $token = $this->resource;
        $current = $request->user()?->currentAccessToken();

        return [
            'id' => $token->getKey(),
            'name' => $token->name,
            'abilities' => array_values((array) $token->abilities),
            'last_used_at' => $token->last_used_at?->toIso8601String(),
            'expires_at' => $token->expires_at?->toIso8601String(),
            'created_at' => $token->created_at?->toIso8601String(),
            'is_current' => $current instanceof PersonalAccessToken && $current->exists && $current->is($token),
        ];
    }
}
