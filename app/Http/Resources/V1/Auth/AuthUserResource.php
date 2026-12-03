<?php

namespace App\Http\Resources\V1\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user as returned by auth/login and auth/me: profile, roles
 * and the full list of effective permission names (every permission for a
 * Super Admin) used by the SPA to build navigation and `v-can` checks.
 *
 * @property User $resource
 */
class AuthUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $this->resource;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar_url' => $user->avatar_url,
            'status' => $user->status->value,
            'status_label' => $user->status->label(),
            'roles' => $user->getRoleNames()->sort()->values()->all(),
            'permissions' => $user->effectivePermissionNames(),
            'is_super_admin' => $user->isSuperAdmin(),
            'employee_id' => $user->employee?->getKey(),
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
